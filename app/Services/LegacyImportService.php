<?php

namespace App\Services;

use App\Enums\ExamType;
use App\Enums\PinStatus;
use App\Models\AssessmentComponent;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\ResultPin;
use App\Models\Student;
use App\Models\StudentComponentResult;
use App\Models\StudentExamAttempt;
use Database\Seeders\RegulatoryStructureSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LegacyImportService
{
    public const LEGACY_BATCH_REFERENCE = 'LEGACY-2026';

    /**
     * Import all three 2026 legacy CSV datasets inside a single database transaction.
     *
     * @return array<string, array{students: int, attempts: int, passed: int, non_passed: int, pins_synced: int, missing_pins: int}>
     */
    public function importAll(string $referenceBasePath, bool $refreshPins = false): array
    {
        $basePath = rtrim($referenceBasePath, DIRECTORY_SEPARATOR);

        if (! is_dir($basePath)) {
            throw new RuntimeException("Legacy reference directory not found at [{$basePath}].");
        }

        (new RegulatoryStructureSeeder)->run();

        return DB::transaction(function () use ($basePath, $refreshPins): array {
            return [
                'CHPRBN' => $this->importChprbn(
                    $basePath.'/chprbn.cshtgusau.com/public_html',
                    $refreshPins,
                ),
                'HRORBN' => $this->importHrorbn(
                    $basePath.'/healthrecords.cshtgusau.com/public_html',
                    $refreshPins,
                ),
                'PCN' => $this->importPcn(
                    $basePath.'/pharmacytech.cshtgusau.com/public_html',
                    $refreshPins,
                ),
            ];
        });
    }

    /**
     * @return array{students: int, attempts: int, passed: int, non_passed: int, pins_synced: int, missing_pins: int}
     */
    private function importChprbn(string $folderPath, bool $refreshPins): array
    {
        $body = RegulatoryBody::query()->where('code', 'CHPRBN')->firstOrFail();
        $program = Program::query()
            ->where('regulatory_body_id', $body->id)
            ->where('cadre_code', 'CHEW')
            ->firstOrFail();
        $examDiet = $this->resolve2026Diet($body->id, $program->id);
        $components = $this->componentsByCode($program);

        $passwords = $this->loadPasswordsMap($folderPath.'/passwords.csv');
        $rows = $this->readCsvRows($folderPath.'/Result.csv');

        $summary = $this->emptySummary();

        foreach ($rows as $row) {
            if (count($row) < 19) {
                continue;
            }

            $examNumber = Student::normalizeExamNumber($row[1] ?? '');
            if ($examNumber === '') {
                continue;
            }

            $fullName = trim((string) ($row[2] ?? ''));
            $gender = trim((string) ($row[3] ?? ''));
            $examYear = (int) ($row[5] ?? 2026);
            $attemptNumber = max(1, (int) ($row[18] ?? 1));

            $p1 = $this->toFloat($row[6] ?? null);
            $p2 = $this->toFloat($row[7] ?? null);
            $p3 = $this->toFloat($row[8] ?? null);
            $subTotal = $this->toFloat($row[9] ?? null);
            $subTotalPct = $this->toFloat($row[10] ?? null);
            $pe = $this->toFloat($row[11] ?? null);
            $pePct = $this->toFloat($row[12] ?? null);
            $pa = $this->toFloat($row[13] ?? null);
            $paPct = $this->toFloat($row[14] ?? null);
            $totalPct = $this->toFloat($row[15] ?? null);

            $referRaw = trim((string) ($row[16] ?? ''));
            $remarkRaw = trim((string) ($row[17] ?? ''));
            $overallStatus = strtoupper($remarkRaw);
            $isPassed = $program->isPassingStatus($overallStatus);

            $student = Student::query()->updateOrCreate(
                ['exam_number' => $examNumber],
                [
                    'program_id' => $program->id,
                    'full_name' => $fullName,
                    'gender' => $gender !== '' ? $gender : null,
                    'graduation_year' => $examYear,
                ],
            );

            $attempt = StudentExamAttempt::query()->updateOrCreate(
                [
                    'student_id' => $student->id,
                    'exam_diet_id' => $examDiet->id,
                    'attempt_number' => $attemptNumber,
                ],
                [
                    'sub_total' => $subTotal,
                    'sub_total_pct' => $subTotalPct,
                    'total_pct' => $totalPct,
                    'overall_status' => $overallStatus,
                    'overall_remark' => $remarkRaw,
                    'referred_or_carryover_items' => $referRaw !== '' ? $referRaw : null,
                    'is_passed' => $isPassed,
                    'raw_import_row_json' => [
                        'sn' => trim((string) ($row[0] ?? '')),
                        'exam_number' => $examNumber,
                        'name' => $fullName,
                        'gender' => $gender,
                        'cadre' => trim((string) ($row[4] ?? '')),
                        'year' => $examYear,
                        'p1' => $p1,
                        'p2' => $p2,
                        'p3' => $p3,
                        'sub_total' => $subTotal,
                        'sub_total_pct' => $subTotalPct,
                        'pe' => $pe,
                        'pe_pct' => $pePct,
                        'pa' => $pa,
                        'pa_pct' => $paPct,
                        'total_pct' => $totalPct,
                        'refer' => $referRaw,
                        'remark' => $remarkRaw,
                        'attempt' => $attemptNumber,
                    ],
                ],
            );

            $referredTokens = array_map(
                static fn (string $token): string => strtoupper(trim($token)),
                array_filter(explode(',', $referRaw), static fn (string $token): bool => trim($token) !== ''),
            );

            $componentPayloads = [
                'P1' => ['score' => $p1, 'weighted' => round($p1 * 0.15, 2)],
                'P2' => ['score' => $p2, 'weighted' => round($p2 * 0.15, 2)],
                'P3' => ['score' => $p3, 'weighted' => round($p3 * 0.15, 2)],
                'PE' => ['score' => $pe, 'weighted' => $pePct],
                'PA' => ['score' => $pa, 'weighted' => $paPct],
            ];

            foreach ($componentPayloads as $code => $values) {
                $component = $components[$code];
                $passMark = $component->pass_mark !== null ? (float) $component->pass_mark : 0.0;
                $explicitRefer = in_array($code, $referredTokens, true);
                $belowPassMark = $values['score'] < $passMark;

                if ($explicitRefer || $belowPassMark) {
                    $status = $overallStatus === 'FAIL' ? 'FAIL' : 'REFER';
                } else {
                    $status = 'PASS';
                }

                StudentComponentResult::query()->updateOrCreate(
                    [
                        'attempt_id' => $attempt->id,
                        'component_id' => $component->id,
                    ],
                    [
                        'raw_score' => $values['score'],
                        'weighted_pct' => $values['weighted'],
                        'grade' => null,
                        'status' => $status,
                        'custom_remark' => $status,
                    ],
                );
            }

            $this->recordSummaryAndSyncPin($summary, $student, $examDiet, $isPassed, $passwords, $refreshPins);
        }

        return $summary;
    }

    /**
     * @return array{students: int, attempts: int, passed: int, non_passed: int, pins_synced: int, missing_pins: int}
     */
    private function importHrorbn(string $folderPath, bool $refreshPins): array
    {
        $body = RegulatoryBody::query()->where('code', 'HRORBN')->firstOrFail();
        $program = Program::query()
            ->where('regulatory_body_id', $body->id)
            ->where('cadre_code', 'HIM')
            ->firstOrFail();
        $examDiet = $this->resolve2026Diet($body->id, $program->id);
        $components = $this->componentsByCode($program);

        $passwords = $this->loadPasswordsMap($folderPath.'/passwords.csv');
        $rows = $this->readCsvRows($folderPath.'/Result.csv');

        $summary = $this->emptySummary();

        $courseMap = [
            3 => 'HRM 111',
            4 => 'HPM 111',
            5 => 'CCD 111',
            6 => 'ANP 111',
            7 => 'CPS 111',
            8 => 'BSH 111',
        ];

        foreach ($rows as $row) {
            if (count($row) < 10) {
                continue;
            }

            $examNumber = Student::normalizeExamNumber($row[1] ?? '');
            if ($examNumber === '') {
                continue;
            }

            $fullName = trim((string) ($row[2] ?? ''));
            $remarkRaw = trim((string) ($row[9] ?? ''));

            if (strcasecmp($remarkRaw, 'Pass') === 0) {
                $overallStatus = 'PASS';
                $referredItems = null;
            } elseif (strcasecmp($remarkRaw, 'Repeat') === 0) {
                $overallStatus = 'REPEAT';
                $referredItems = 'Repeat All Courses';
            } else {
                $overallStatus = 'CARRY OVER';
                $referredItems = $remarkRaw !== '' ? $remarkRaw : null;
            }

            $isPassed = $program->isPassingStatus($overallStatus);

            $student = Student::query()->updateOrCreate(
                ['exam_number' => $examNumber],
                [
                    'program_id' => $program->id,
                    'full_name' => $fullName,
                    'graduation_year' => 2026,
                ],
            );

            $attempt = StudentExamAttempt::query()->updateOrCreate(
                [
                    'student_id' => $student->id,
                    'exam_diet_id' => $examDiet->id,
                    'attempt_number' => 1,
                ],
                [
                    'sub_total' => null,
                    'sub_total_pct' => null,
                    'total_pct' => null,
                    'overall_status' => $overallStatus,
                    'overall_remark' => $remarkRaw,
                    'referred_or_carryover_items' => $referredItems,
                    'is_passed' => $isPassed,
                    'raw_import_row_json' => [
                        'sn' => trim((string) ($row[0] ?? '')),
                        'index_number' => $examNumber,
                        'name' => $fullName,
                        'hrm_111' => trim((string) ($row[3] ?? '')),
                        'hpm_111' => trim((string) ($row[4] ?? '')),
                        'ccd_111' => trim((string) ($row[5] ?? '')),
                        'anp_111' => trim((string) ($row[6] ?? '')),
                        'cps_111' => trim((string) ($row[7] ?? '')),
                        'bsh_111' => trim((string) ($row[8] ?? '')),
                        'remarks' => $remarkRaw,
                    ],
                ],
            );

            foreach ($courseMap as $columnIndex => $code) {
                $parsed = $this->parseScoreAndGrade((string) ($row[$columnIndex] ?? ''));
                $grade = $parsed['grade'];

                if ($grade === 'F') {
                    $status = $overallStatus === 'REPEAT' ? 'FAIL' : 'CARRY OVER';
                } else {
                    $status = 'PASS';
                }

                StudentComponentResult::query()->updateOrCreate(
                    [
                        'attempt_id' => $attempt->id,
                        'component_id' => $components[$code]->id,
                    ],
                    [
                        'raw_score' => $parsed['score'],
                        'weighted_pct' => null,
                        'grade' => $grade !== '' ? $grade : null,
                        'status' => $status,
                        'custom_remark' => $status,
                    ],
                );
            }

            $this->recordSummaryAndSyncPin($summary, $student, $examDiet, $isPassed, $passwords, $refreshPins);
        }

        return $summary;
    }

    /**
     * @return array{students: int, attempts: int, passed: int, non_passed: int, pins_synced: int, missing_pins: int}
     */
    private function importPcn(string $folderPath, bool $refreshPins): array
    {
        $body = RegulatoryBody::query()->where('code', 'PCN')->firstOrFail();
        $program = Program::query()
            ->where('regulatory_body_id', $body->id)
            ->where('cadre_code', 'PT')
            ->firstOrFail();
        $examDiet = $this->resolve2026Diet($body->id, $program->id);
        $components = $this->componentsByCode($program);

        $passwords = $this->loadPasswordsMap($folderPath.'/passwords.csv');
        $rows = $this->readCsvRows($folderPath.'/Result.csv');

        $summary = $this->emptySummary();

        $subjectMap = [
            4 => 'ENG',
            5 => 'AUM',
            6 => 'PTP',
            7 => 'ANA',
            8 => 'BDT',
            9 => 'PHC',
        ];

        foreach ($rows as $row) {
            if (count($row) < 12) {
                continue;
            }

            $examNumber = Student::normalizeExamNumber($row[1] ?? '');
            if ($examNumber === '') {
                continue;
            }

            $fullName = trim((string) ($row[2] ?? ''));
            $remarkRaw = trim((string) ($row[10] ?? ''));
            $resitRaw = trim((string) ($row[11] ?? ''));
            $upperRemark = strtoupper($remarkRaw);

            if ($upperRemark === 'PASS') {
                $overallStatus = 'PASS';
                $referredItems = null;
            } elseif (str_contains($upperRemark, 'RESIT')) {
                $overallStatus = 'RESIT';
                $referredItems = $resitRaw !== '' && strcasecmp($resitRaw, 'None') !== 0 ? $resitRaw : null;
            } else {
                $overallStatus = 'REPEAT';
                $referredItems = $resitRaw !== '' && strcasecmp($resitRaw, 'None') !== 0 ? $resitRaw : 'ALL SUBJECTS (REPEAT)';
            }

            $isPassed = $program->isPassingStatus($overallStatus);

            $student = Student::query()->updateOrCreate(
                ['exam_number' => $examNumber],
                [
                    'program_id' => $program->id,
                    'full_name' => $fullName,
                    'graduation_year' => 2026,
                ],
            );

            $attempt = StudentExamAttempt::query()->updateOrCreate(
                [
                    'student_id' => $student->id,
                    'exam_diet_id' => $examDiet->id,
                    'attempt_number' => 1,
                ],
                [
                    'sub_total' => null,
                    'sub_total_pct' => null,
                    'total_pct' => null,
                    'overall_status' => $overallStatus,
                    'overall_remark' => $remarkRaw,
                    'referred_or_carryover_items' => $referredItems,
                    'is_passed' => $isPassed,
                    'raw_import_row_json' => [
                        'sn' => trim((string) ($row[0] ?? '')),
                        'index_number' => $examNumber,
                        'candidate_name' => $fullName,
                        'program' => trim((string) ($row[3] ?? '')),
                        'eng' => trim((string) ($row[4] ?? '')),
                        'aum' => trim((string) ($row[5] ?? '')),
                        'ptp' => trim((string) ($row[6] ?? '')),
                        'ana' => trim((string) ($row[7] ?? '')),
                        'bdt' => trim((string) ($row[8] ?? '')),
                        'phc' => trim((string) ($row[9] ?? '')),
                        'remark' => $remarkRaw,
                        'resit_subjects' => $resitRaw,
                    ],
                ],
            );

            foreach ($subjectMap as $columnIndex => $code) {
                $subjectStatus = strtoupper(trim((string) ($row[$columnIndex] ?? 'PASS')));

                StudentComponentResult::query()->updateOrCreate(
                    [
                        'attempt_id' => $attempt->id,
                        'component_id' => $components[$code]->id,
                    ],
                    [
                        'raw_score' => null,
                        'weighted_pct' => null,
                        'grade' => null,
                        'status' => $subjectStatus,
                        'custom_remark' => $subjectStatus,
                    ],
                );
            }

            $this->recordSummaryAndSyncPin($summary, $student, $examDiet, $isPassed, $passwords, $refreshPins);
        }

        return $summary;
    }

    private function resolve2026Diet(int $regulatoryBodyId, int $programId): ExamDiet
    {
        return ExamDiet::query()
            ->where('regulatory_body_id', $regulatoryBodyId)
            ->where('program_id', $programId)
            ->where('exam_year', 2026)
            ->where('exam_type', ExamType::Regular)
            ->firstOrFail();
    }

    /**
     * @return array<string, AssessmentComponent>
     */
    private function componentsByCode(Program $program): array
    {
        return $program->assessmentComponents()
            ->get()
            ->keyBy('code')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function loadPasswordsMap(string $filepath): array
    {
        $map = [];

        foreach ($this->readCsvRows($filepath) as $row) {
            if (count($row) < 4) {
                continue;
            }

            $index = Student::normalizeExamNumber((string) ($row[1] ?? ''));
            $pin = trim((string) ($row[3] ?? ''));

            if ($index !== '' && $pin !== '') {
                $map[$index] = $pin;
            }
        }

        return $map;
    }

    /**
     * @return list<list<string|null>>
     */
    private function readCsvRows(string $filepath): array
    {
        if (! is_file($filepath)) {
            throw new RuntimeException("Required CSV file not found at [{$filepath}].");
        }

        $handle = fopen($filepath, 'r');
        if ($handle === false) {
            throw new RuntimeException("Unable to open CSV file at [{$filepath}].");
        }

        $rows = [];
        try {
            // Skip header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle)) !== false) {
                if ($data === [null]) {
                    continue;
                }

                $rows[] = $data;
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    /**
     * @param  array{students: int, attempts: int, passed: int, non_passed: int, pins_synced: int, missing_pins: int}  $summary
     * @param  array<string, string>  $passwords
     */
    private function recordSummaryAndSyncPin(
        array &$summary,
        Student $student,
        ExamDiet $examDiet,
        bool $isPassed,
        array $passwords,
        bool $refreshPins,
    ): void {
        $summary['students']++;
        $summary['attempts']++;

        if ($isPassed) {
            $summary['passed']++;
        } else {
            $summary['non_passed']++;
        }

        $plainPin = $passwords[$student->exam_number] ?? null;
        if ($plainPin === null) {
            $summary['missing_pins']++;

            return;
        }

        $existingPin = ResultPin::query()
            ->where('student_id', $student->id)
            ->where('exam_diet_id', $examDiet->id)
            ->where('batch_reference', self::LEGACY_BATCH_REFERENCE)
            ->first();

        if ($existingPin === null) {
            ResultPin::query()->create([
                'student_id' => $student->id,
                'exam_diet_id' => $examDiet->id,
                'pin_code_encrypted' => $plainPin,
                'pin_lookup_hash' => ResultPin::hashPin($plainPin),
                'batch_reference' => self::LEGACY_BATCH_REFERENCE,
                'status' => PinStatus::Active,
                'usage_count' => 0,
                'max_uses' => null,
            ]);
            $summary['pins_synced']++;

            return;
        }

        if ($refreshPins || ! $existingPin->matchesPlainPin($plainPin)) {
            $existingPin->update([
                'pin_code_encrypted' => $plainPin,
                'pin_lookup_hash' => ResultPin::hashPin($plainPin),
                'status' => PinStatus::Active,
            ]);
        }

        $summary['pins_synced']++;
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

    private function toFloat(mixed $value): float
    {
        return (float) trim((string) ($value ?? '0'));
    }

    /**
     * @return array{students: int, attempts: int, passed: int, non_passed: int, pins_synced: int, missing_pins: int}
     */
    private function emptySummary(): array
    {
        return [
            'students' => 0,
            'attempts' => 0,
            'passed' => 0,
            'non_passed' => 0,
            'pins_synced' => 0,
            'missing_pins' => 0,
        ];
    }
}
