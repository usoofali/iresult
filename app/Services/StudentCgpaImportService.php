<?php

namespace App\Services;

use App\Models\Program;
use App\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class StudentCgpaImportService
{
    public function __construct(private SpreadsheetReader $reader) {}

    public function buildTemplateCsv(Program $program): string
    {
        $headers = [
            'S/N',
            'Matric Number',
            'Full Name',
            'CGPA',
            'Graduation Session',
            'Exam Number (Optional)',
        ];

        $sample = [
            '1',
            'CSHT/'.$program->cadre_code.'/23/001',
            'SAMPLE CANDIDATE',
            '3.65',
            '2025/2026',
            '',
        ];

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }

        fputcsv($stream, $headers);
        fputcsv($stream, $sample);
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * @return array{
     *     token: string,
     *     program_id: int,
     *     program_name: string,
     *     grading_system_name: string,
     *     scale_max: float,
     *     total_rows: int,
     *     passed_count: int,
     *     failed_count: int,
     *     error_count: int,
     *     errors: list<string>,
     *     rows_preview: list<array<string, mixed>>
     * }
     */
    public function preview(
        Program $program,
        UploadedFile $file,
        int $userId,
        ?string $defaultSession = null,
    ): array {
        $program->loadMissing('gradingSystem.bands');
        $gradingSystem = $program->gradingSystem;

        if ($gradingSystem === null) {
            throw new RuntimeException(
                "Programme [{$program->name}] has no CGPA Grading System assigned. Assign one in Academic Setup first.",
            );
        }

        if ($gradingSystem->bands->isEmpty()) {
            throw new RuntimeException(
                "Grading system [{$gradingSystem->name}] has no CGPA bands configured.",
            );
        }

        $parsed = $this->reader->read($file);
        $headers = $parsed['headers'];
        $rows = $parsed['rows'];

        if ($rows === []) {
            throw new RuntimeException('The uploaded spreadsheet contains no student rows.');
        }

        $colMap = $this->mapColumns($headers);
        if ($colMap['matric_number'] === null || $colMap['full_name'] === null || $colMap['cgpa'] === null) {
            throw new RuntimeException(
                'Spreadsheet must include columns for Matric Number, Full Name, and CGPA (plus Graduation Session or set a default session).',
            );
        }

        $scaleMax = (float) $gradingSystem->scale_max;
        $normalizedRows = [];
        $errors = [];
        $passedCount = 0;
        $failedCount = 0;

        foreach ($rows as $rowIndex => $row) {
            $lineNo = $rowIndex + 2;
            $matricNumber = strtoupper(trim((string) ($row[$colMap['matric_number']] ?? '')));
            $fullName = trim((string) ($row[$colMap['full_name']] ?? ''));
            $cgpaRaw = trim((string) ($row[$colMap['cgpa']] ?? ''));
            $sessionRaw = $colMap['graduation_session'] !== null
                ? trim((string) ($row[$colMap['graduation_session']] ?? ''))
                : '';
            $graduationSession = $sessionRaw !== '' ? $sessionRaw : trim((string) $defaultSession);
            $examNumber = $colMap['exam_number'] !== null
                ? strtoupper(trim((string) ($row[$colMap['exam_number']] ?? '')))
                : '';

            if ($matricNumber === '' || $fullName === '') {
                $errors[] = "Row {$lineNo}: Matric Number and Full Name are required.";

                continue;
            }

            if ($graduationSession === '') {
                $errors[] = "Row {$lineNo} ({$matricNumber}): Graduation Session is required.";

                continue;
            }

            if ($cgpaRaw === '' || ! is_numeric($cgpaRaw)) {
                $errors[] = "Row {$lineNo} ({$matricNumber}): Invalid CGPA value [{$cgpaRaw}].";

                continue;
            }

            $cgpa = round((float) $cgpaRaw, 2);
            if ($cgpa < 0.0 || $cgpa > $scaleMax) {
                $errors[] = "Row {$lineNo} ({$matricNumber}): CGPA {$cgpa} is outside programme scale 0.00 – {$scaleMax}.";

                continue;
            }

            $band = $gradingSystem->classifyCgpa($cgpa);
            if ($band === null) {
                $errors[] = "Row {$lineNo} ({$matricNumber}): No grading band covers CGPA {$cgpa} in [{$gradingSystem->name}].";

                continue;
            }

            if ($band->is_passing) {
                $passedCount++;
            } else {
                $failedCount++;
            }

            $normalizedRows[] = [
                'matric_number' => $matricNumber,
                'full_name' => $fullName,
                'cgpa' => $cgpa,
                'graduation_session' => $graduationSession,
                'exam_number' => $examNumber !== '' ? $examNumber : null,
                'classification' => $band->classification,
                'is_passed' => $band->is_passing,
            ];
        }

        if ($normalizedRows === [] && $errors !== []) {
            throw new RuntimeException($errors[0]);
        }

        $token = (string) Str::uuid();
        Cache::put("student_cgpa_import_preview:{$userId}:{$token}", [
            'program_id' => $program->id,
            'rows' => $normalizedRows,
        ], now()->addMinutes(45));

        return [
            'token' => $token,
            'program_id' => $program->id,
            'program_name' => $program->name,
            'grading_system_name' => $gradingSystem->name,
            'scale_max' => $scaleMax,
            'total_rows' => count($normalizedRows),
            'passed_count' => $passedCount,
            'failed_count' => $failedCount,
            'error_count' => count($errors),
            'errors' => array_slice($errors, 0, 20),
            'rows_preview' => array_slice($normalizedRows, 0, 30),
        ];
    }

    /**
     * @return array{imported_count: int, passed_count: int, failed_count: int}
     */
    public function commit(string $token, int $userId): array
    {
        $cacheKey = "student_cgpa_import_preview:{$userId}:{$token}";

        /** @var array{program_id: int, rows: list<array{matric_number: string, full_name: string, cgpa: float, graduation_session: string, exam_number: ?string, classification: string, is_passed: bool}>}|null $payload */
        $payload = Cache::get($cacheKey);
        if ($payload === null) {
            throw new RuntimeException('Import preview expired. Please re-upload the spreadsheet.');
        }

        $program = Program::query()->with('gradingSystem.bands')->findOrFail($payload['program_id']);

        $importedCount = 0;
        $passedCount = 0;
        $failedCount = 0;

        DB::transaction(function () use ($payload, $program, &$importedCount, &$passedCount, &$failedCount): void {
            foreach ($payload['rows'] as $row) {
                $cleanMatric = Student::normalizeExamNumber($row['matric_number']);
                $normalizedMatric = Student::normalizeForMatching($cleanMatric);
                $cleanExam = $row['exam_number'] !== null && trim($row['exam_number']) !== ''
                    ? Student::normalizeExamNumber($row['exam_number'])
                    : null;
                $normalizedExam = $cleanExam !== null ? Student::normalizeForMatching($cleanExam) : null;

                $student = Student::query()
                    ->where('normalized_matric_number', $normalizedMatric)
                    ->when(
                        $normalizedExam !== null,
                        fn ($q) => $q->orWhere('normalized_exam_number', $normalizedExam),
                        fn ($q) => $q->orWhere('normalized_exam_number', $normalizedMatric),
                    )
                    ->first();

                if ($student === null) {
                    $student = Student::query()->create([
                        'program_id' => $program->id,
                        'exam_number' => $cleanExam ?? $cleanMatric,
                        'matric_number' => $cleanMatric,
                        'full_name' => trim($row['full_name']),
                        'cgpa' => round($row['cgpa'], 2),
                        'graduation_session' => trim($row['graduation_session']),
                    ]);
                } else {
                    $updates = [
                        'matric_number' => $cleanMatric,
                        'full_name' => trim($row['full_name']),
                        'cgpa' => round($row['cgpa'], 2),
                        'graduation_session' => trim($row['graduation_session']),
                    ];

                    if ($cleanExam !== null && $student->exam_number !== $cleanExam) {
                        $examTaken = Student::query()
                            ->where('normalized_exam_number', $normalizedExam)
                            ->where('id', '!=', $student->id)
                            ->exists();
                        if (! $examTaken) {
                            $updates['exam_number'] = $cleanExam;
                        }
                    }

                    $student->update($updates);
                }

                $importedCount++;
                if ($row['is_passed']) {
                    $passedCount++;
                } else {
                    $failedCount++;
                }
            }
        });

        Cache::forget($cacheKey);

        return [
            'imported_count' => $importedCount,
            'passed_count' => $passedCount,
            'failed_count' => $failedCount,
        ];
    }

    /**
     * @param  list<string>  $headers
     * @return array{
     *     matric_number: ?int,
     *     full_name: ?int,
     *     cgpa: ?int,
     *     graduation_session: ?int,
     *     exam_number: ?int
     * }
     */
    private function mapColumns(array $headers): array
    {
        $map = [
            'matric_number' => null,
            'full_name' => null,
            'cgpa' => null,
            'graduation_session' => null,
            'exam_number' => null,
        ];

        foreach ($headers as $idx => $header) {
            $normalized = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '_', $header), '_'));

            if ($map['matric_number'] === null && in_array($normalized, ['matric_number', 'matric_no', 'matric', 'registration_no', 'reg_no', 'reg_number'], true)) {
                $map['matric_number'] = $idx;
            } elseif ($map['full_name'] === null && in_array($normalized, ['full_name', 'name', 'candidate_name', 'candidates_name', 'student_name'], true)) {
                $map['full_name'] = $idx;
            } elseif ($map['cgpa'] === null && in_array($normalized, ['cgpa', 'cumulative_gpa', 'final_cgpa', 'gpa'], true)) {
                $map['cgpa'] = $idx;
            } elseif ($map['graduation_session'] === null && in_array($normalized, ['graduation_session', 'session', 'academic_session'], true)) {
                $map['graduation_session'] = $idx;
            } elseif ($map['exam_number'] === null && in_array($normalized, ['exam_number', 'exam_no', 'exam_number_optional', 'index_number'], true)) {
                $map['exam_number'] = $idx;
            }
        }

        return $map;
    }
}
