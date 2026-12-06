<?php

namespace App\Services;

use RuntimeException;

/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG generator (Byte mode, ECC Level L, Versions 1-6).
 *
 * Encodes verification URLs up to 134 bytes into crisp vector SVG modules without
 * relying on external libraries or binaries.
 */
class QrCodeSvgService
{
    /**
     * Version capacities for ECC Level L in Byte mode:
     * [version => [size, totalDataCodewords, ecCodewordsPerBlock, alignmentCenters]]
     *
     * @var array<int, array{size: int, data_cw: int, ec_cw: int, align: list<int>}>
     */
    private const VERSIONS = [
        1 => ['size' => 21, 'data_cw' => 19, 'ec_cw' => 7, 'align' => []],
        2 => ['size' => 25, 'data_cw' => 34, 'ec_cw' => 10, 'align' => [6, 18]],
        3 => ['size' => 29, 'data_cw' => 55, 'ec_cw' => 15, 'align' => [6, 22]],
        4 => ['size' => 33, 'data_cw' => 80, 'ec_cw' => 20, 'align' => [6, 26]],
        5 => ['size' => 37, 'data_cw' => 108, 'ec_cw' => 26, 'align' => [6, 30]],
        6 => ['size' => 41, 'data_cw' => 136, 'ec_cw' => 18, 'align' => [6, 34]],
    ];

    public function generateSvg(string $payload, int $quietZone = 4): string
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $byteCount = count($bytes);

        $version = $this->selectVersion($byteCount);
        $spec = self::VERSIONS[$version];
        $size = $spec['size'];

        $codewords = $this->encodeDataCodewords($bytes, $spec['data_cw']);

        // Version 6 uses 2 blocks of 68 data codewords + 18 EC codewords each;
        // Versions 1-5 use 1 block.
        $allCodewords = $version === 6
            ? $this->interleaveBlocks([
                array_slice($codewords, 0, 68),
                array_slice($codewords, 68, 68),
            ], $spec['ec_cw'])
            : array_merge($codewords, $this->reedSolomonEc($codewords, $spec['ec_cw']));

        $bits = $this->bytesToBits($allCodewords);
        $matrix = array_fill(0, $size, array_fill(0, $size, null));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        $this->placeFinderPatterns($matrix, $reserved, $size);
        $this->placeAlignmentPatterns($matrix, $reserved, $spec['align']);
        $this->placeTimingPatterns($matrix, $reserved, $size);
        $this->reserveFormatAndDarkModule($matrix, $reserved, $size);
        $this->placeDataBits($matrix, $reserved, $bits, $size);

        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $this->applyMask($matrix, $reserved, $size, $mask);
            $this->writeFormatInfo($candidate, $size, $mask);
            $penalty = $this->evaluatePenalty($candidate, $size);

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        $this->writeFormatInfo($bestMatrix, $size, $bestMask);

        return $this->renderSvg($bestMatrix, $size, $quietZone);
    }

    private function selectVersion(int $byteCount): int
    {
        foreach (self::VERSIONS as $version => $spec) {
            // Byte mode overhead: 4 bits mode + 8 bits length = 2 bytes max before data
            if ($byteCount + 2 <= $spec['data_cw']) {
                return $version;
            }
        }

        throw new RuntimeException("QR payload length ({$byteCount} bytes) exceeds supported capacity.");
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private function encodeDataCodewords(array $bytes, int $capacity): array
    {
        $bits = [];
        // Mode indicator: Byte (0100)
        $this->appendBits($bits, 0b0100, 4);
        // Character count indicator (8 bits for versions 1-9)
        $this->appendBits($bits, count($bytes), 8);

        foreach ($bytes as $byte) {
            $this->appendBits($bits, $byte, 8);
        }

        $maxBits = $capacity * 8;
        $terminatorLen = min(4, $maxBits - count($bits));
        $this->appendBits($bits, 0, $terminatorLen);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($b = 0; $b < 8; $b++) {
                $val = ($val << 1) | $bits[$i + $b];
            }
            $codewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIndex = 0;
        while (count($codewords) < $capacity) {
            $codewords[] = $padBytes[$padIndex % 2];
            $padIndex++;
        }

        return $codewords;
    }

    /**
     * @param  list<int>  $bits
     */
    private function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * @param  list<list<int>>  $blocks
     * @return list<int>
     */
    private function interleaveBlocks(array $blocks, int $ecCount): array
    {
        $ecBlocks = array_map(
            fn (array $block): array => $this->reedSolomonEc($block, $ecCount),
            $blocks,
        );

        $result = [];
        $blockLengths = array_map('count', $blocks);
        $maxDataLen = $blockLengths !== [] ? max($blockLengths) : 0;
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($blocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $ecCount; $i++) {
            foreach ($ecBlocks as $ecBlock) {
                $result[] = $ecBlock[$i];
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $data
     * @return list<int>
     */
    private function reedSolomonEc(array $data, int $ecCount): array
    {
        $generator = $this->rsGeneratorPoly($ecCount);
        $buffer = array_merge($data, array_fill(0, $ecCount, 0));

        for ($i = 0; $i < count($data); $i++) {
            $factor = $buffer[$i];
            if ($factor === 0) {
                continue;
            }

            for ($j = 0; $j < count($generator); $j++) {
                $buffer[$i + $j] ^= $this->gfMultiply($generator[$j], $factor);
            }
        }

        return array_slice($buffer, count($data));
    }

    /**
     * @return list<int>
     */
    private function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $poly = $this->polyMultiply($poly, [1, $this->gfPow(2, $i)]);
        }

        return $poly;
    }

    /**
     * @param  list<int>  $p1
     * @param  list<int>  $p2
     * @return list<int>
     */
    private function polyMultiply(array $p1, array $p2): array
    {
        $result = array_fill(0, count($p1) + count($p2) - 1, 0);
        foreach ($p1 as $i => $a) {
            foreach ($p2 as $j => $b) {
                $result[$i + $j] ^= $this->gfMultiply($a, $b);
            }
        }

        return array_values($result);
    }

    private function gfMultiply(int $a, int $b): int
    {
        $res = 0;
        while ($b > 0) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $a <<= 1;
            if (($a & 0x100) !== 0) {
                $a ^= 0x11D;
            }
            $b >>= 1;
        }

        return $res;
    }

    private function gfPow(int $base, int $exp): int
    {
        $res = 1;
        for ($i = 0; $i < $exp; $i++) {
            $res = $this->gfMultiply($res, $base);
        }

        return $res;
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private function bytesToBits(array $bytes): array
    {
        $bits = [];
        foreach ($bytes as $byte) {
            $this->appendBits($bits, $byte, 8);
        }

        return $bits;
    }

    /**
     * @param  array<int, array<int, int|null>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function placeFinderPatterns(array &$matrix, array &$reserved, int $size): void
    {
        $origins = [[0, 0], [0, $size - 7], [$size - 7, 0]];

        foreach ($origins as [$row0, $col0]) {
            for ($r = -1; $r <= 7; $r++) {
                for ($c = -1; $c <= 7; $c++) {
                    $rr = $row0 + $r;
                    $cc = $col0 + $c;
                    if ($rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size) {
                        continue;
                    }

                    $inOuter = $r >= 0 && $r <= 6 && $c >= 0 && $c <= 6;
                    $isBorder = $r === 0 || $r === 6 || $c === 0 || $c === 6;
                    $isCore = $r >= 2 && $r <= 4 && $c >= 2 && $c <= 4;

                    $matrix[$rr][$cc] = ($inOuter && ($isBorder || $isCore)) ? 1 : 0;
                    $reserved[$rr][$cc] = true;
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int|null>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     * @param  list<int>  $centers
     */
    private function placeAlignmentPatterns(array &$matrix, array &$reserved, array $centers): void
    {
        if ($centers === []) {
            return;
        }

        foreach ($centers as $rCenter) {
            foreach ($centers as $cCenter) {
                $overlaps = false;
                for ($r = -2; $r <= 2 && ! $overlaps; $r++) {
                    for ($c = -2; $c <= 2; $c++) {
                        if ($reserved[$rCenter + $r][$cCenter + $c]) {
                            $overlaps = true;

                            break;
                        }
                    }
                }

                if ($overlaps) {
                    continue;
                }

                for ($r = -2; $r <= 2; $r++) {
                    for ($c = -2; $c <= 2; $c++) {
                        $rr = $rCenter + $r;
                        $cc = $cCenter + $c;
                        $isDark = abs($r) === 2 || abs($c) === 2 || ($r === 0 && $c === 0);
                        $matrix[$rr][$cc] = $isDark ? 1 : 0;
                        $reserved[$rr][$cc] = true;
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int|null>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function placeTimingPatterns(array &$matrix, array &$reserved, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            if (! $reserved[6][$i]) {
                $matrix[6][$i] = $bit;
                $reserved[6][$i] = true;
            }
            if (! $reserved[$i][6]) {
                $matrix[$i][6] = $bit;
                $reserved[$i][6] = true;
            }
        }
    }

    /**
     * @param  array<int, array<int, int|null>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function reserveFormatAndDarkModule(array &$matrix, array &$reserved, int $size): void
    {
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }

        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // Fixed dark module at (size - 8, 8)
        $matrix[$size - 8][8] = 1;
        $reserved[$size - 8][8] = true;
    }

    /**
     * @param  array<int, array<int, int|null>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     * @param  list<int>  $bits
     */
    private function placeDataBits(array &$matrix, array $reserved, array $bits, int $size): void
    {
        $bitIdx = 0;
        $totalBits = count($bits);
        $upward = true;

        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }

            for ($step = 0; $step < $size; $step++) {
                $row = $upward ? ($size - 1 - $step) : $step;

                for ($offset = 0; $offset < 2; $offset++) {
                    $c = $col - $offset;
                    if ($reserved[$row][$c]) {
                        continue;
                    }

                    $matrix[$row][$c] = $bitIdx < $totalBits ? $bits[$bitIdx] : 0;
                    $bitIdx++;
                }
            }

            $upward = ! $upward;
        }
    }

    /**
     * @param  array<int, array<int, int|null>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     * @return array<int, array<int, int|null>>
     */
    private function applyMask(array $matrix, array $reserved, int $size, int $mask): array
    {
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($reserved[$r][$c]) {
                    continue;
                }

                $invert = match ($mask) {
                    0 => ($r + $c) % 2 === 0,
                    1 => $r % 2 === 0,
                    2 => $c % 3 === 0,
                    3 => ($r + $c) % 3 === 0,
                    4 => (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0,
                    5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
                    6 => ((($r * $c) % 2) + (($r * $c) % 3)) % 2 === 0,
                    default => ((($r + $c) % 2) + (($r * $c) % 3)) % 2 === 0,
                };

                if ($invert) {
                    $matrix[$r][$c] = ($matrix[$r][$c] ?? 0) ^ 1;
                }
            }
        }

        return $matrix;
    }

    /**
     * Write 15-bit BCH format string for ECC Level L (01) and mask (0..7).
     *
     * @param  array<int, array<int, int|null>>  $matrix
     */
    private function writeFormatInfo(array &$matrix, int $size, int $mask): void
    {
        // ECC L = 01
        $data = (0b01 << 3) | ($mask & 0b111);
        $rem = $data << 10;
        $poly = 0b10100110111;

        for ($i = 14; $i >= 10; $i--) {
            if (($rem & (1 << $i)) !== 0) {
                $rem ^= $poly << ($i - 10);
            }
        }

        $format = (($data << 10) | $rem) ^ 0b101010000010010;

        $bits = [];
        for ($i = 14; $i >= 0; $i--) {
            $bits[] = ($format >> $i) & 1;
        }

        // First copy around top-left finder: bits[0..7] horizontally, bits[8..14] vertically
        $rowCoords = [8, 8, 8, 8, 8, 8, 8, 8, 7, 5, 4, 3, 2, 1, 0];
        $colCoords = [0, 1, 2, 3, 4, 5, 7, 8, 8, 8, 8, 8, 8, 8, 8];
        for ($i = 0; $i < 15; $i++) {
            $matrix[$rowCoords[$i]][$colCoords[$i]] = $bits[$i];
        }

        // Second copy: bits[0..6] vertically on bottom-left, bits[7..14] horizontally on top-right
        for ($i = 0; $i < 7; $i++) {
            $matrix[$size - 1 - $i][8] = $bits[$i];
        }
        for ($i = 7; $i < 15; $i++) {
            $matrix[8][$size - 15 + $i] = $bits[$i];
        }
    }

    /**
     * @param  array<int, array<int, int|null>>  $matrix
     */
    private function evaluatePenalty(array $matrix, int $size): int
    {
        $penalty = 0;

        // Horizontal and vertical runs of >= 5 identical modules
        for ($r = 0; $r < $size; $r++) {
            $runVal = -1;
            $runLen = 0;
            for ($c = 0; $c < $size; $c++) {
                $val = $matrix[$r][$c] ?? 0;
                if ($val === $runVal) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) {
                        $penalty += 3 + ($runLen - 5);
                    }
                    $runVal = $val;
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) {
                $penalty += 3 + ($runLen - 5);
            }
        }

        for ($c = 0; $c < $size; $c++) {
            $runVal = -1;
            $runLen = 0;
            for ($r = 0; $r < $size; $r++) {
                $val = $matrix[$r][$c] ?? 0;
                if ($val === $runVal) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) {
                        $penalty += 3 + ($runLen - 5);
                    }
                    $runVal = $val;
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) {
                $penalty += 3 + ($runLen - 5);
            }
        }

        return $penalty;
    }

    /**
     * @param  array<int, array<int, int|null>>  $matrix
     */
    private function renderSvg(array $matrix, int $size, int $quietZone): string
    {
        $total = $size + ($quietZone * 2);
        $paths = [];

        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if (($matrix[$r][$c] ?? 0) === 1) {
                    $x = $c + $quietZone;
                    $y = $r + $quietZone;
                    $paths[] = "M{$x} {$y}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$total} {$total}\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"Verification QR Code\">"
            ."<rect width=\"{$total}\" height=\"{$total}\" fill=\"#ffffff\"/>"
            ."<path d=\"{$d}\" fill=\"#111827\"/>"
            .'</svg>';
    }
}
