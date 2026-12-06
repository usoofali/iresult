<?php

namespace App\Services;

use App\Models\GradingSystem;
use App\Models\Program;
use App\Models\QualifyingResult;
use App\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class QualifyingImportService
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
            'Remarks (Optional)',
        ];

        $sample = [
            '1',
            'CSHT/'.$program->cadre_code.'/23/001',
            'SAMPLE CANDIDATE',
            '3.65',
            '2025/2026',
            '',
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
     *     grading_system_id: int,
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
        GradingSystem $gradingSystem,
        UploadedFile $file,
        int $userId,
        ?string $defaultSession = null,
    ): array {
        $gradingSystem->loadMissing('bands');
        if ($gradingSystem->bands->isEmpty()) {
            throw new RuntimeException("Grading system [{$gradingSystem->name}] has no CGPA bands configured.");
        }

        $parsed = $this->reader->read($file);
        $headers = $parsed['headers'];
        $rows = $parsed['rows'];

        if ($rows === []) {
            throw new RuntimeException('The uploaded spreadsheet contains no candidate rows.');
        }

        $colMap = $this->mapColumns($headers);
        if ($colMap['matric_number'] === null || $colMap['full_name'] === null || $colMap['cgpa'] === null) {
            throw new RuntimeException(
                'Spreadsheet must include columns for Matric Number, Full Name, and CGPA (plus Graduation Session or set default session below).',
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
            $remarks = $colMap['remarks'] !== null
                ? trim((string) ($row[$colMap['remarks']] ?? ''))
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
                $errors[] = "Row {$lineNo} ({$matricNumber}): CGPA {$cgpa} is outside scale 0.00 – {$scaleMax}.";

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
                'remarks' => $remarks !== '' ? $remarks : null,
            ];
        }

        if ($normalizedRows === [] && $errors !== []) {
            throw new RuntimeException($errors[0]);
        }

        $token = (string) Str::uuid();
        Cache::put("qualifying_import_preview:{$userId}:{$token}", [
            'program_id' => $program->id,
            'grading_system_id' => $gradingSystem->id,
            'rows' => $normalizedRows,
        ], now()->addMinutes(45));

        return [
            'token' => $token,
            'program_id' => $program->id,
            'program_name' => $program->name,
            'grading_system_id' => $gradingSystem->id,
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
        $cacheKey = "qualifying_import_preview:{$userId}:{$token}";

        /** @var array{program_id: int, grading_system_id: int, rows: list<array{matric_number: string, full_name: string, cgpa: float, graduation_session: string, exam_number: ?string, classification: string, is_passed: bool, remarks: ?string}>}|null $payload */
        $payload = Cache::get($cacheKey);
        if ($payload === null) {
            throw new RuntimeException('Import preview expired. Please re-upload the spreadsheet.');
        }

        $program = Program::query()->findOrFail($payload['program_id']);
        $gradingSystem = GradingSystem::query()->with('bands')->findOrFail($payload['grading_system_id']);

        $importedCount = 0;
        $passedCount = 0;
        $failedCount = 0;

        DB::transaction(function () use ($payload, $program, $gradingSystem, &$importedCount, &$passedCount, &$failedCount): void {
            foreach ($payload['rows'] as $row) {
                $result = $this->upsertSingle(
                    $program,
                    $gradingSystem,
                    $row['matric_number'],
                    $row['full_name'],
                    $row['cgpa'],
                    $row['graduation_session'],
                    $row['exam_number'],
                    $row['remarks'],
                );

                $importedCount++;
                if ($result->is_passed) {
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

    public function upsertSingle(
        Program $program,
        GradingSystem $gradingSystem,
        string $matricNumber,
        string $fullName,
        float $cgpa,
        string $graduationSession,
        ?string $examNumber = null,
        ?string $remarks = null,
    ): QualifyingResult {
        $gradingSystem->loadMissing('bands');
        $scaleMax = (float) $gradingSystem->scale_max;
        $roundedCgpa = round($cgpa, 2);

        if ($roundedCgpa < 0.0 || $roundedCgpa > $scaleMax) {
            throw new RuntimeException("CGPA {$roundedCgpa} must be between 0.00 and {$scaleMax} for [{$gradingSystem->name}].");
        }

        $band = $gradingSystem->classifyCgpa($roundedCgpa);
        if ($band === null) {
            throw new RuntimeException("No grading band in [{$gradingSystem->name}] matches CGPA {$roundedCgpa}.");
        }

        $cleanMatric = Student::normalizeExamNumber($matricNumber);
        $normalizedMatric = Student::normalizeForMatching($cleanMatric);
        $cleanExam = $examNumber !== null && trim($examNumber) !== ''
            ? Student::normalizeExamNumber($examNumber)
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
                'full_name' => trim($fullName),
            ]);
        } else {
            $updates = [
                'matric_number' => $cleanMatric,
                'full_name' => trim($fullName),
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

        return QualifyingResult::query()->updateOrCreate(
            [
                'student_id' => $student->id,
                'graduation_session' => trim($graduationSession),
            ],
            [
                'program_id' => $program->id,
                'grading_system_id' => $gradingSystem->id,
                'matric_number' => $cleanMatric,
                'cgpa' => $roundedCgpa,
                'classification' => $band->classification,
                'is_passed' => $band->is_passing,
                'remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            ],
        );
    }

    /**
     * @param  list<string>  $headers
     * @return array{
     *     matric_number: ?int,
     *     full_name: ?int,
     *     cgpa: ?int,
     *     graduation_session: ?int,
     *     exam_number: ?int,
     *     remarks: ?int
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
            'remarks' => null,
        ];

        foreach ($headers as $idx => $header) {
            $normalized = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '_', $header), '_'));

            if ($map['matric_number'] === null && in_array($normalized, ['matric_number', 'matric_no', 'matric', 'registration_no', 'reg_no', 'reg_number'], true)) {
                $map['matric_number'] = $idx;
            } elseif ($map['full_name'] === null && in_array($normalized, ['full_name', 'name', 'candidate_name', 'candidates_name', 'student_name'], true)) {
                $map['full_name'] = $idx;
            } elseif ($map['cgpa'] === null && in_array($normalized, ['cgpa', 'cumulative_gpa', 'final_cgpa', 'gpa'], true)) {
                $map['cgpa'] = $idx;
            } elseif ($map['graduation_session'] === null && in_array($normalized, ['graduation_session', 'session', 'academic_session', 'graduation_year'], true)) {
                $map['graduation_session'] = $idx;
            } elseif ($map['exam_number'] === null && in_array($normalized, ['exam_number', 'exam_no', 'exam_number_optional', 'index_number'], true)) {
                $map['exam_number'] = $idx;
            } elseif ($map['remarks'] === null && in_array($normalized, ['remarks', 'remark', 'remarks_optional', 'comment'], true)) {
                $map['remarks'] = $idx;
            }
        }

        return $map;
    }
}
