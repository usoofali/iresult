<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class SpreadsheetReader
{
    /**
     * Read a CSV or XLSX uploaded file into normalized headers and data rows.
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if ($path === false) {
            throw new RuntimeException('Unable to locate the uploaded file on disk.');
        }

        return match ($extension) {
            'csv', 'txt' => $this->readCsv($path),
            'xlsx' => $this->readXlsx($path),
            default => throw new RuntimeException("Unsupported spreadsheet format [.{$extension}]. Upload a .csv or .xlsx file."),
        };
    }

    /**
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function readCsv(string $filepath): array
    {
        $handle = fopen($filepath, 'r');
        if ($handle === false) {
            throw new RuntimeException('Unable to open CSV file for reading.');
        }

        $headers = [];
        $rows = [];

        try {
            $headerRow = fgetcsv($handle);
            if ($headerRow === false || $headerRow === [null]) {
                throw new RuntimeException('The uploaded CSV file is empty.');
            }

            $headers = array_map(
                static fn (?string $cell): string => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)),
                $headerRow,
            );

            while (($data = fgetcsv($handle)) !== false) {
                if ($data === [null]) {
                    continue;
                }

                $normalized = array_map(
                    static fn (?string $cell): string => trim((string) $cell),
                    $data,
                );

                if ($this->isBlankRow($normalized)) {
                    continue;
                }

                $rows[] = $normalized;
            }
        } finally {
            fclose($handle);
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function readXlsx(string $filepath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filepath) !== true) {
            throw new RuntimeException('Unable to open the uploaded XLSX archive.');
        }

        try {
            $sharedStrings = [];
            $sharedXmlRaw = $zip->getFromName('xl/sharedStrings.xml');
            if ($sharedXmlRaw !== false) {
                $sharedXml = @simplexml_load_string($sharedXmlRaw);
                if ($sharedXml instanceof SimpleXMLElement) {
                    foreach ($sharedXml->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = trim((string) $si->t);
                        } else {
                            $text = '';
                            foreach ($si->r as $run) {
                                $text .= (string) $run->t;
                            }
                            $sharedStrings[] = trim($text);
                        }
                    }
                }
            }

            $sheetXmlRaw = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXmlRaw === false) {
                throw new RuntimeException('Could not locate worksheet data inside the XLSX file.');
            }

            $sheetXml = @simplexml_load_string($sheetXmlRaw);
            if (! $sheetXml instanceof SimpleXMLElement || ! isset($sheetXml->sheetData)) {
                throw new RuntimeException('Invalid worksheet XML inside the XLSX file.');
            }

            $allRows = [];
            foreach ($sheetXml->sheetData->row as $rowElement) {
                $rowCells = [];
                $maxIndex = -1;

                foreach ($rowElement->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    $colIndex = $ref !== '' ? $this->columnRefToIndex($ref) : ($maxIndex + 1);
                    $maxIndex = max($maxIndex, $colIndex);

                    $type = (string) ($cell['t'] ?? '');
                    $value = '';

                    if ($type === 's') {
                        $idx = (int) ($cell->v ?? -1);
                        $value = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $value = trim((string) ($cell->is->t ?? ''));
                    } else {
                        $value = trim((string) ($cell->v ?? ''));
                    }

                    $rowCells[$colIndex] = $value;
                }

                if ($maxIndex < 0) {
                    continue;
                }

                $denseRow = [];
                for ($i = 0; $i <= $maxIndex; $i++) {
                    $denseRow[] = $rowCells[$i] ?? '';
                }

                if (! $this->isBlankRow($denseRow)) {
                    $allRows[] = $denseRow;
                }
            }

            if ($allRows === []) {
                throw new RuntimeException('The uploaded XLSX worksheet is empty.');
            }

            $headers = array_shift($allRows);

            return [
                'headers' => $headers,
                'rows' => $allRows,
            ];
        } finally {
            $zip->close();
        }
    }

    private function columnRefToIndex(string $cellReference): int
    {
        $letters = preg_replace('/[^A-Za-z]/', '', $cellReference);
        if ($letters === null || $letters === '') {
            return 0;
        }

        $letters = strtoupper($letters);
        $index = 0;
        $length = strlen($letters);

        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    /**
     * @param  list<string>  $row
     */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }
}
