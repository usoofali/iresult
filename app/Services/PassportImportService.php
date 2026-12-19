<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class PassportImportService
{
    private const MAX_DIMENSION = 400;

    /**
     * Process a ZIP archive of passport photos and match them to students.
     *
     * @return array{
     *     processed_images: int,
     *     matched_count: int,
     *     unmatched_files: list<string>,
     *     invalid_files: list<string>,
     *     matched_students: list<array{exam_number: string, full_name: string, filename: string}>,
     *     students_missing_passport_count: int,
     *     students_missing_passport: list<array{exam_number: string, full_name: string}>
     * }
     */
    public function importZip(UploadedFile $zipFile): array
    {
        $zipPath = $zipFile->getRealPath();
        if ($zipPath === false) {
            throw new RuntimeException('Unable to read the uploaded ZIP archive.');
        }

        return $this->importZipFromPath($zipPath);
    }

    /**
     * Process and store a single student passport photo as a resized JPEG.
     *
     * @throws RuntimeException
     */
    public function importSingleForStudent(Student $student, UploadedFile $photo): string
    {
        $realPath = $photo->getRealPath();
        $binary = $realPath !== false ? @file_get_contents($realPath) : false;
        if ($binary === false || $binary === '') {
            throw new RuntimeException('Unable to read the uploaded passport photo.');
        }

        $jpegBinary = $this->reencodeAndResizeToJpeg($binary);
        if ($jpegBinary === null) {
            throw new RuntimeException('Invalid or unsupported image file. Upload a valid JPG, PNG, or WEBP photo.');
        }

        $storagePath = 'passports/'.$student->normalized_exam_number.'.jpg';
        Storage::disk('public')->put($storagePath, $jpegBinary);

        $student->update(['passport_path' => $storagePath]);

        return $storagePath;
    }

    /**
     * Process a ZIP archive from a filesystem path and match photos to students.
     *
     * @return array{
     *     processed_images: int,
     *     matched_count: int,
     *     unmatched_files: list<string>,
     *     invalid_files: list<string>,
     *     matched_students: list<array{exam_number: string, full_name: string, filename: string}>,
     *     students_missing_passport_count: int,
     *     students_missing_passport: list<array{exam_number: string, full_name: string}>
     * }
     */
    public function importZipFromPath(string $zipPath): array
    {
        @set_time_limit(180);

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Invalid or corrupted ZIP archive.');
        }

        $allStudents = Student::query()->get();
        $studentsByNormalized = $allStudents->keyBy('normalized_exam_number');
        $studentsByMatric = $allStudents
            ->filter(static fn (Student $s): bool => $s->normalized_matric_number !== null && $s->normalized_matric_number !== '')
            ->keyBy('normalized_matric_number');

        $processedImages = 0;
        $matchedStudents = [];
        $unmatchedFiles = [];
        $invalidFiles = [];

        try {
            $manifestMap = $this->readManifest($zip);

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if ($entryName === false || str_ends_with($entryName, '/')) {
                    continue;
                }

                $basename = basename($entryName);
                if (str_starts_with($basename, '.') || str_starts_with($entryName, '__MACOSX/')) {
                    continue;
                }

                if (strtolower($basename) === 'manifest.csv') {
                    continue;
                }

                $extension = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
                if (! in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                    $invalidFiles[] = $basename;

                    continue;
                }

                $processedImages++;

                $contents = $zip->getFromIndex($i);
                if ($contents === false) {
                    $invalidFiles[] = $basename;

                    continue;
                }

                // Resolve exam number via manifest.csv first, then normalized filename stem
                $lookupKey = $manifestMap[strtolower($basename)]
                    ?? $manifestMap[strtolower($entryName)]
                    ?? Student::normalizeForMatching(pathinfo($basename, PATHINFO_FILENAME));

                /** @var Student|null $student */
                $student = $studentsByNormalized->get($lookupKey) ?? $studentsByMatric->get($lookupKey);
                if ($student === null) {
                    $unmatchedFiles[] = $basename;

                    continue;
                }

                $jpegBinary = $this->reencodeAndResizeToJpeg($contents);
                if ($jpegBinary === null) {
                    $invalidFiles[] = $basename;

                    continue;
                }

                $storagePath = 'passports/'.$student->normalized_exam_number.'.jpg';
                Storage::disk('public')->put($storagePath, $jpegBinary);

                $student->update(['passport_path' => $storagePath]);

                $matchedStudents[] = [
                    'exam_number' => $student->exam_number,
                    'full_name' => $student->full_name,
                    'filename' => $basename,
                ];
            }
        } finally {
            $zip->close();
        }

        $missingQuery = Student::query()->whereNull('passport_path')->orderBy('exam_number');
        $missingCount = (clone $missingQuery)->count();
        $missingPreview = array_values(
            $missingQuery->limit(50)->get(['exam_number', 'full_name'])
                ->map(static fn (Student $s): array => [
                    'exam_number' => $s->exam_number,
                    'full_name' => $s->full_name,
                ])
                ->all(),
        );

        return [
            'processed_images' => $processedImages,
            'matched_count' => count($matchedStudents),
            'unmatched_files' => $unmatchedFiles,
            'invalid_files' => $invalidFiles,
            'matched_students' => $matchedStudents,
            'students_missing_passport_count' => $missingCount,
            'students_missing_passport' => $missingPreview,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function readManifest(ZipArchive $zip): array
    {
        $map = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false || strtolower(basename($name)) !== 'manifest.csv') {
                continue;
            }

            $raw = $zip->getFromIndex($i);
            if ($raw === false) {
                continue;
            }

            $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
            foreach ($lines as $index => $line) {
                if (trim($line) === '') {
                    continue;
                }

                $cells = str_getcsv($line);
                if (count($cells) < 2) {
                    continue;
                }

                $first = trim((string) ($cells[0] ?? ''));
                $second = trim((string) ($cells[1] ?? ''));

                if ($index === 0 && str_contains(strtolower($first), 'file')) {
                    continue;
                }

                if ($first !== '' && $second !== '') {
                    $map[strtolower(basename($first))] = Student::normalizeForMatching($second);
                }
            }

            break;
        }

        return $map;
    }

    private function reencodeAndResizeToJpeg(string $binary): ?string
    {
        $source = @imagecreatefromstring($binary);
        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);

        $target = $source;
        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            $ratio = min(self::MAX_DIMENSION / $width, self::MAX_DIMENSION / $height);
            $newWidth = max(1, (int) round($width * $ratio));
            $newHeight = max(1, (int) round($height * $ratio));

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            if ($resized !== false) {
                $white = imagecolorallocate($resized, 255, 255, 255);
                if ($white !== false) {
                    imagefill($resized, 0, 0, $white);
                }
                imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagedestroy($source);
                $target = $resized;
            }
        }

        ob_start();
        imagejpeg($target, null, 88);
        $output = ob_get_clean();
        imagedestroy($target);

        return is_string($output) && $output !== '' ? $output : null;
    }
}
