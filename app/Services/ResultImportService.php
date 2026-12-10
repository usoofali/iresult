<?php

namespace App\Services;

use App\Enums\GradingMode;
use App\Models\AssessmentComponent;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentComponentResult;
use App\Models\StudentExamAttempt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ResultImportService
{
    public function __construct(private SpreadsheetReader $reader) {}

    public function buildTemplateCsv(Program $program): string
    {
        $program->loadMissing(['regulatoryBody', 'assessmentComponents']);
        $components = $program->assessmentComponents;
        $bodyCode = strtoupper($program->regulatoryBody->code ?? '');

        if ($bodyCode === 'CHPRBN' && $program->grading_mode === GradingMode::WeightedComponents) {
            $headers = [
                'S/N',
                'Exam Number',
                'Candidates Name',
                'Gender',
                'Cadre',
                'Year',
                'P1',
                'P2',
                'P3',
                'Sub Total',
                'Sub Total %',
                'PE',
                'PE %',
                'PA',
                'PA %',
                'Total %',
                'Refer Paper(s)',
                'Remark',
                'No. of Attempt',
            ];
            $sample = ['1', 'B/130/001/26', 'SAMPLE CANDIDATE', 'Female', $program->cadre_code, (string) now()->year, '68.00', '72.00', '80.00', '220', '33.00', '74.00', '33.30', '8.00', '4.00', '70.30', '', 'Pass', '1'];

            return $this->formatCsv([$headers, $sample]);
        }

        if ($program->grading_mode === GradingMode::ScoredGradedCourses) {
            $headers = ['S/N', 'Index Number', 'Name'];
            $sample = ['1', $bodyCode.'/26/001', 'SAMPLE CANDIDATE'];
            foreach ($components as $component) {
                $unitSuffix = $component->credit_unit !== null ? " ({$component->credit_unit})" : '';
                $headers[] = $component->code.$unitSuffix;
                $sample[] = '65B';
            }
            $headers[] = 'Remarks';
            $sample[] = 'Pass';

            return $this->formatCsv([$headers, $sample]);
        }

        if ($program->grading_mode === GradingMode::StatusOnlyCourses) {
            $headers = ['S/N', 'Index Number', 'Candidate Name', 'Program'];
            $sample = ['1', $bodyCode.'/26/001', 'SAMPLE CANDIDATE', $program->name];
            foreach ($components as $component) {
                $headers[] = $component->code;
                $sample[] = 'PASS';
            }
            $headers[] = 'Remark';
            $headers[] = 'Resit Subjects';
            $sample[] = 'PASS';
            $sample[] = 'None';

            return $this->formatCsv([$headers, $sample]);
        }

        // Generic weighted_components template for newly configured regulatory bodies
        $headers = ['S/N', 'Exam Number', 'Candidate Name', 'Gender'];
        $sample = ['1', $bodyCode.'/26/001', 'SAMPLE CANDIDATE', 'Female'];
        foreach ($components as $component) {
            $headers[] = $component->code;
            $sample[] = '65';
        }
        $headers[] = 'Total %';
        $headers[] = 'Refer Paper(s)';
        $headers[] = 'Remark';
        $headers[] = 'No. of Attempt';
        $sample[] = '65.00';
        $sample[] = '';
        $sample[] = 'Pass';
        $sample[] = '1';

        return $this->formatCsv([$headers, $sample]);
    }

    /**
     * Parse, validate, and stage an uploaded result file for confirmation.
     *
     * @return array{
     *     token: string,
     *     summary: array{
     *         total_rows: int,
     *         valid_rows: int,
     *         new_students: int,
     *         existing_students: int,
     *         passed_count: int,
     *         non_passed_count: int,
     *         warning_count: int,
     *         error_count: int
     *     },
     *     warnings: list<string>,
     *     errors: list<string>,
     *     sample_rows: list<array<string, mixed>>
     * }
     */
    public function preview(Program $program, ExamDiet $examDiet, UploadedFile $file, int $userId): array
    {
        $program->loadMissing(['regulatoryBody', 'assessmentComponents']);
        $parsed = $this->reader->read($file);

        $components = $program->assessmentComponents;

        if ($components->isEmpty()) {
            throw new RuntimeException("Program [{$program->name}] has no assessment components configured yet.");
        }

        $examNumberCandidates = [
            'exam number',
            'index number',
            'index number (him/)',
            'exam/index',
            'exam / index',
            'exam/index number',
            'candidate number',
            'exam no',
            'index no',
        ];
        $nameCandidates = [
            'candidates name',
            'candidate name',
            'candidate names',
            'names of candidate',
            'name of candidate',
            'name',
            'student name',
            'full name',
        ];

        $resolvedHeader = $this->resolveHeadersAndRows(
            $parsed['headers'],
            $parsed['rows'],
            $examNumberCandidates,
            $nameCandidates,
        );
        $headerIndexMap = $resolvedHeader['header_map'];
        $dataRows = $resolvedHeader['rows'];
        $firstDataLineNumber = $resolvedHeader['first_data_line'];

        $examNumberCol = $this->findHeaderColumn($headerIndexMap, $examNumberCandidates);
        $nameCol = $this->findHeaderColumn($headerIndexMap, $nameCandidates);

        if ($examNumberCol === null || $nameCol === null) {
            throw new RuntimeException('Spreadsheet must contain Exam/Index Number and Candidate Name columns.');
        }

        $warnings = [];
        $errors = [];
        $stagedRows = [];

        $existingExamNumbers = Student::query()
            ->pluck('id', 'exam_number')
            ->all();

        $newStudents = 0;
        $existingStudents = 0;
        $passedCount = 0;
        $nonPassedCount = 0;

        foreach ($dataRows as $rowOffset => $row) {
            $lineNumber = $firstDataLineNumber + $rowOffset;
            $rawExamNumber = $row[$examNumberCol] ?? '';
            $examNumber = Student::normalizeExamNumber($rawExamNumber);
            $fullName = trim($row[$nameCol] ?? '');

            if ($examNumber === '' || $fullName === '') {
                $errors[] = "Row {$lineNumber}: Missing Exam/Index Number or Candidate Name.";

                continue;
            }

            try {
                $mappedRow = $this->mapRowForProgram(
                    $program,
                    $examDiet,
                    array_values($components->all()),
                    $headerIndexMap,
                    $row,
                    $examNumber,
                    $fullName,
                );
            } catch (RuntimeException $exception) {
                $errors[] = "Row {$lineNumber} ({$examNumber}): {$exception->getMessage()}";

                continue;
            }

            foreach ($mappedRow['warnings'] as $warning) {
                $warnings[] = "Row {$lineNumber} ({$examNumber}): {$warning}";
            }

            if (array_key_exists($examNumber, $existingExamNumbers)) {
                $existingStudents++;
            } else {
                $newStudents++;
            }

            if ($mappedRow['is_passed']) {
                $passedCount++;
            } else {
                $nonPassedCount++;
            }

            $stagedRows[] = $mappedRow;
        }

        $token = (string) Str::uuid();
        Cache::put(
            $this->cacheKey($token, $userId),
            [
                'program_id' => $program->id,
                'exam_diet_id' => $examDiet->id,
                'rows' => $stagedRows,
            ],
            now()->addMinutes(45),
        );

        return [
            'token' => $token,
            'summary' => [
                'total_rows' => count($dataRows),
                'valid_rows' => count($stagedRows),
                'new_students' => $newStudents,
                'existing_students' => $existingStudents,
                'passed_count' => $passedCount,
                'non_passed_count' => $nonPassedCount,
                'warning_count' => count($warnings),
                'error_count' => count($errors),
            ],
            'warnings' => array_slice($warnings, 0, 50),
            'errors' => array_slice($errors, 0, 50),
            'sample_rows' => array_map(
                static fn (array $item): array => [
                    'exam_number' => $item['exam_number'],
                    'full_name' => $item['full_name'],
                    'attempt_number' => $item['attempt_number'],
                    'overall_status' => $item['overall_status'],
                    'overall_remark' => $item['overall_remark'],
                    'is_passed' => $item['is_passed'],
                    'referred_or_carryover_items' => $item['referred_or_carryover_items'],
                ],
                array_slice($stagedRows, 0, 25),
            ),
        ];
    }

    /**
     * Commit a previously previewed result import inside a database transaction.
     *
     * @return array{imported_rows: int, passed_count: int, non_passed_count: int}
     */
    public function commit(string $token, int $userId): array
    {
        /** @var array{program_id: int, exam_diet_id: int, rows: list<array<string, mixed>>}|null $payload */
        $payload = Cache::pull($this->cacheKey($token, $userId));

        if ($payload === null) {
            throw new RuntimeException('Import preview session expired or was not found. Please upload the file again.');
        }

        $program = Program::query()->findOrFail($payload['program_id']);
        $examDiet = ExamDiet::query()->findOrFail($payload['exam_diet_id']);

        $importedRows = 0;
        $passedCount = 0;
        $nonPassedCount = 0;

        DB::transaction(function () use ($payload, $program, $examDiet, &$importedRows, &$passedCount, &$nonPassedCount): void {
            foreach ($payload['rows'] as $row) {
                $student = Student::query()->updateOrCreate(
                    ['exam_number' => $row['exam_number']],
                    [
                        'program_id' => $program->id,
                        'full_name' => $row['full_name'],
                        'gender' => $row['gender'] ?? null,
                        'graduation_year' => $examDiet->exam_year,
                    ],
                );

                $attempt = StudentExamAttempt::query()->updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'exam_diet_id' => $examDiet->id,
                        'attempt_number' => $row['attempt_number'],
                    ],
                    [
                        'sub_total' => $row['sub_total'],
                        'sub_total_pct' => $row['sub_total_pct'],
                        'total_pct' => $row['total_pct'],
                        'overall_status' => $row['overall_status'],
                        'overall_remark' => $row['overall_remark'],
                        'referred_or_carryover_items' => $row['referred_or_carryover_items'],
                        'is_passed' => $row['is_passed'],
                        'raw_import_row_json' => $row['raw_row'],
                    ],
                );

                foreach ($row['components'] as $componentResult) {
                    StudentComponentResult::query()->updateOrCreate(
                        [
                            'attempt_id' => $attempt->id,
                            'component_id' => $componentResult['component_id'],
                        ],
                        [
                            'raw_score' => $componentResult['raw_score'],
                            'weighted_pct' => $componentResult['weighted_pct'],
                            'grade' => $componentResult['grade'],
                            'status' => $componentResult['status'],
                            'custom_remark' => $componentResult['custom_remark'],
                        ],
                    );
                }

                $importedRows++;
                if ($row['is_passed']) {
                    $passedCount++;
                } else {
                    $nonPassedCount++;
                }
            }
        });

        return [
            'imported_rows' => $importedRows,
            'passed_count' => $passedCount,
            'non_passed_count' => $nonPassedCount,
        ];
    }

    /**
     * @param  list<AssessmentComponent>  $components
     * @param  array<string, int>  $headerIndexMap
     * @param  list<string>  $row
     * @return array<string, mixed>
     */
    private function mapRowForProgram(
        Program $program,
        ExamDiet $examDiet,
        array $components,
        array $headerIndexMap,
        array $row,
        string $examNumber,
        string $fullName,
    ): array {
        $genderCol = $this->findHeaderColumn($headerIndexMap, ['gender', 'sex']);
        $gender = $genderCol !== null && ($row[$genderCol] ?? '') !== '' ? trim($row[$genderCol]) : null;

        $attemptCol = $this->findHeaderColumn($headerIndexMap, ['no. of attempt', 'attempt', 'no of attempt']);
        $attemptNumber = $attemptCol !== null && is_numeric($row[$attemptCol] ?? null)
            ? max(1, (int) $row[$attemptCol])
            : 1;

        $remarkCol = $this->findHeaderColumn($headerIndexMap, [
            'remark',
            'remarks',
            'remarks / c. over',
            'overall remark',
            'overall status',
        ]);
        $referCol = $this->findHeaderColumn($headerIndexMap, [
            'refer paper(s)',
            'refer papers',
            'resit subjects',
            'carryover',
            'carry over',
        ]);

        $explicitRemark = $remarkCol !== null ? trim($row[$remarkCol] ?? '') : '';
        $explicitRefer = $referCol !== null ? trim($row[$referCol] ?? '') : '';

        $warnings = [];
        $componentResults = [];
        $failedCodes = [];
        $weightedSum = 0.0;

        foreach ($components as $component) {
            $col = $this->findComponentColumn($headerIndexMap, $component);
            if ($col === null) {
                throw new RuntimeException("Missing column for component [{$component->code}].");
            }

            $cellValue = trim($row[$col] ?? '');

            if ($program->grading_mode === GradingMode::WeightedComponents) {
                if (! is_numeric($cellValue)) {
                    throw new RuntimeException("Non-numeric score [{$cellValue}] for component [{$component->code}].");
                }
                $score = (float) $cellValue;
                $passMark = $component->pass_mark !== null ? (float) $component->pass_mark : 50.0;

                // Support CHPRBN's PA * 0.50 weight rule vs general (score / max) * weight_pct
                $weightedPct = null;
                $pctCol = $this->findHeaderColumn($headerIndexMap, [strtolower($component->code).' %']);
                if ($pctCol !== null && is_numeric($row[$pctCol] ?? null)) {
                    $weightedPct = (float) $row[$pctCol];
                } elseif ($component->weight_pct !== null && $component->max_score !== null && (float) $component->max_score > 0) {
                    $weightedPct = round(($score / (float) $component->max_score) * (float) $component->weight_pct, 2);
                }

                if ($weightedPct !== null) {
                    $weightedSum += $weightedPct;
                }

                $status = $score < $passMark ? 'REFER' : 'PASS';
                if ($status !== 'PASS') {
                    $failedCodes[] = $component->code;
                }

                $componentResults[] = [
                    'component_id' => $component->id,
                    'raw_score' => $score,
                    'weighted_pct' => $weightedPct,
                    'grade' => null,
                    'status' => $status,
                    'custom_remark' => $status,
                ];
            } elseif ($program->grading_mode === GradingMode::ScoredGradedCourses) {
                $parsed = $this->parseScoreAndGrade($cellValue);
                if ($parsed['score'] === null) {
                    throw new RuntimeException("Invalid score/grade [{$cellValue}] for course [{$component->code}].");
                }

                $passMark = $component->pass_mark !== null ? (float) $component->pass_mark : 40.0;
                $isFail = $parsed['grade'] === 'F' || ($parsed['grade'] === '' && $parsed['score'] < $passMark);
                $status = $isFail ? 'CARRY OVER' : 'PASS';
                if ($isFail) {
                    $unitText = $component->credit_unit !== null ? "({$component->credit_unit})" : '';
                    $failedCodes[] = str_replace(' ', '', $component->code).$unitText;
                }

                $componentResults[] = [
                    'component_id' => $component->id,
                    'raw_score' => $parsed['score'],
                    'weighted_pct' => null,
                    'grade' => $parsed['grade'] !== '' ? $parsed['grade'] : null,
                    'status' => $status,
                    'custom_remark' => $status,
                ];
            } else {
                // Status-only courses (accept numeric scores or status labels like PASS/RESIT)
                if (is_numeric($cellValue)) {
                    $score = (float) $cellValue;
                    $passMark = $component->pass_mark !== null ? (float) $component->pass_mark : 50.0;
                    $status = $score < $passMark ? 'RESIT' : 'PASS';
                    if ($status !== 'PASS') {
                        $failedCodes[] = $component->code;
                    }

                    $componentResults[] = [
                        'component_id' => $component->id,
                        'raw_score' => $score,
                        'weighted_pct' => null,
                        'grade' => null,
                        'status' => $status,
                        'custom_remark' => $status,
                    ];
                } else {
                    $upperCell = strtoupper($cellValue !== '' ? $cellValue : 'PASS');
                    $status = $upperCell;
                    if ($status !== 'PASS') {
                        $failedCodes[] = $component->code;
                    }

                    $componentResults[] = [
                        'component_id' => $component->id,
                        'raw_score' => null,
                        'weighted_pct' => null,
                        'grade' => null,
                        'status' => $status,
                        'custom_remark' => $status,
                    ];
                }
            }
        }

        // Compute or respect explicit overall remark & status
        $subTotalCol = $this->findHeaderColumn($headerIndexMap, ['sub total', 'subtotal']);
        $subTotalPctCol = $this->findHeaderColumn($headerIndexMap, ['sub total %', 'subtotal %']);
        $totalPctCol = $this->findHeaderColumn($headerIndexMap, ['total %', 'total percentage']);

        $subTotal = $subTotalCol !== null && is_numeric($row[$subTotalCol] ?? null) ? (float) $row[$subTotalCol] : null;
        $subTotalPct = $subTotalPctCol !== null && is_numeric($row[$subTotalPctCol] ?? null) ? (float) $row[$subTotalPctCol] : null;
        $totalPct = $totalPctCol !== null && is_numeric($row[$totalPctCol] ?? null)
            ? (float) $row[$totalPctCol]
            : ($program->grading_mode === GradingMode::WeightedComponents ? round($weightedSum, 2) : null);

        $resolved = $this->resolveOverallOutcome(
            $program,
            $explicitRemark,
            $explicitRefer,
            $failedCodes,
        );

        if ($explicitRemark !== '' && $resolved['is_passed'] && $failedCodes !== []) {
            $warnings[] = 'Row is marked as passing even though some components fell below the configured pass mark.';
        }

        // Refine component status when overall is FAIL or REPEAT
        if (in_array($resolved['overall_status'], ['FAIL', 'REPEAT'], true)) {
            foreach ($componentResults as &$compResult) {
                if ($compResult['status'] !== 'PASS') {
                    $compResult['status'] = $resolved['overall_status'];
                    $compResult['custom_remark'] = $resolved['overall_status'];
                }
            }
            unset($compResult);
        }

        return [
            'exam_number' => $examNumber,
            'full_name' => $fullName,
            'gender' => $gender,
            'attempt_number' => $attemptNumber,
            'sub_total' => $subTotal,
            'sub_total_pct' => $subTotalPct,
            'total_pct' => $totalPct,
            'overall_status' => $resolved['overall_status'],
            'overall_remark' => $resolved['overall_remark'],
            'referred_or_carryover_items' => $resolved['referred_items'],
            'is_passed' => $resolved['is_passed'],
            'components' => $componentResults,
            'raw_row' => [
                'exam_year' => $examDiet->exam_year,
                'values' => $row,
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  list<string>  $failedCodes
     * @return array{overall_status: string, overall_remark: string, referred_items: string|null, is_passed: bool}
     */
    private function resolveOverallOutcome(
        Program $program,
        string $explicitRemark,
        string $explicitRefer,
        array $failedCodes,
    ): array {
        $upperRemark = strtoupper($explicitRemark);

        if ($explicitRemark !== '') {
            if ($program->isPassingStatus($upperRemark)) {
                return [
                    'overall_status' => $upperRemark,
                    'overall_remark' => $explicitRemark,
                    'referred_items' => null,
                    'is_passed' => true,
                ];
            }

            if (str_contains($upperRemark, 'RESIT')) {
                $items = $explicitRefer !== '' && strcasecmp($explicitRefer, 'None') !== 0
                    ? $explicitRefer
                    : ($failedCodes !== [] ? implode(', ', $failedCodes) : null);

                return [
                    'overall_status' => 'RESIT',
                    'overall_remark' => $explicitRemark,
                    'referred_items' => $items,
                    'is_passed' => false,
                ];
            }

            if ($upperRemark === 'REFER') {
                return [
                    'overall_status' => 'REFER',
                    'overall_remark' => $explicitRemark,
                    'referred_items' => $explicitRefer !== '' ? $explicitRefer : ($failedCodes !== [] ? implode(', ', $failedCodes) : null),
                    'is_passed' => false,
                ];
            }

            if ($upperRemark === 'FAIL' || $upperRemark === 'REPEAT') {
                return [
                    'overall_status' => $upperRemark,
                    'overall_remark' => $explicitRemark,
                    'referred_items' => $explicitRefer !== '' && strcasecmp($explicitRefer, 'None') !== 0
                        ? $explicitRefer
                        : ($failedCodes !== [] ? implode(', ', $failedCodes) : null),
                    'is_passed' => false,
                ];
            }

            if ($program->grading_mode === GradingMode::ScoredGradedCourses) {
                return [
                    'overall_status' => 'CARRY OVER',
                    'overall_remark' => $explicitRemark,
                    'referred_items' => $explicitRemark,
                    'is_passed' => false,
                ];
            }
        }

        if ($failedCodes === []) {
            return [
                'overall_status' => 'PASS',
                'overall_remark' => 'Pass',
                'referred_items' => null,
                'is_passed' => true,
            ];
        }

        $defaultFailStatus = match ($program->grading_mode) {
            GradingMode::WeightedComponents => 'REFER',
            GradingMode::ScoredGradedCourses => 'CARRY OVER',
            GradingMode::StatusOnlyCourses => 'RESIT',
        };

        $itemsString = implode(', ', $failedCodes);

        return [
            'overall_status' => $defaultFailStatus,
            'overall_remark' => $program->grading_mode === GradingMode::StatusOnlyCourses
                ? "RESIT {$itemsString}"
                : ucwords(strtolower($defaultFailStatus)),
            'referred_items' => $itemsString,
            'is_passed' => false,
        ];
    }

    /**
     * Detect the effective header row across stacked/title rows and slice the following data rows.
     *
     * @param  list<string>  $initialHeaders
     * @param  list<list<string>>  $initialRows
     * @param  list<string>  $examNumberCandidates
     * @param  list<string>  $nameCandidates
     * @return array{header_map: array<string, int>, rows: list<list<string>>, first_data_line: int}
     */
    private function resolveHeadersAndRows(
        array $initialHeaders,
        array $initialRows,
        array $examNumberCandidates,
        array $nameCandidates,
    ): array {
        $candidateRows = [$initialHeaders, ...$initialRows];
        $selectedHeaderIndex = null;
        $selectedHeaderMap = [];
        $scanLimit = min(count($candidateRows), 6);

        for ($index = 0; $index < $scanLimit; $index++) {
            $map = $this->buildHeaderIndexMap($candidateRows[$index]);
            $hasExamCol = $this->findHeaderColumn($map, $examNumberCandidates) !== null;
            $hasNameCol = $this->findHeaderColumn($map, $nameCandidates) !== null;

            if ($hasExamCol && $hasNameCol) {
                $selectedHeaderIndex = $index;
                $selectedHeaderMap = $map;

                continue;
            }

            if ($selectedHeaderIndex !== null) {
                break;
            }
        }

        if ($selectedHeaderIndex === null) {
            return [
                'header_map' => $this->buildHeaderIndexMap($initialHeaders),
                'rows' => $initialRows,
                'first_data_line' => 2,
            ];
        }

        return [
            'header_map' => $selectedHeaderMap,
            'rows' => array_slice($candidateRows, $selectedHeaderIndex + 1),
            'first_data_line' => $selectedHeaderIndex + 2,
        ];
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function buildHeaderIndexMap(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $header) {
            $clean = (string) preg_replace('/^\xEF\xBB\xBF/', '', $header);
            $normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', $clean)));
            if ($normalized !== '') {
                $map[$normalized] = $index;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $headerMap
     * @param  list<string>  $candidates
     */
    private function findHeaderColumn(array $headerMap, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            if (array_key_exists($candidate, $headerMap)) {
                return $headerMap[$candidate];
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $headerMap
     */
    private function findComponentColumn(array $headerMap, AssessmentComponent $component): ?int
    {
        $codeLower = strtolower(trim($component->code));

        if (array_key_exists($codeLower, $headerMap)) {
            return $headerMap[$codeLower];
        }

        foreach ($headerMap as $header => $index) {
            // Match e.g. "HRM 111 (3)" against component code "HRM 111"
            if (str_starts_with($header, $codeLower.' (')) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return array{score: float|null, grade: string}
     */
    private function parseScoreAndGrade(string $raw): array
    {
        $trimmed = trim($raw);

        if (preg_match('/^(\d+(?:\.\d+)?)\s*\(?([A-Za-z]+)\)?$/', $trimmed, $matches) === 1) {
            return [
                'score' => (float) $matches[1],
                'grade' => strtoupper($matches[2]),
            ];
        }

        return [
            'score' => is_numeric($trimmed) ? (float) $trimmed : null,
            'grade' => '',
        ];
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function formatCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('Unable to open temporary stream for CSV template.');
        }

        try {
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            rewind($handle);
            $content = stream_get_contents($handle);

            return $content !== false ? $content : '';
        } finally {
            fclose($handle);
        }
    }

    private function cacheKey(string $token, int $userId): string
    {
        return "result_import_preview:{$userId}:{$token}";
    }
}
