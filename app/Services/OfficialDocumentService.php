<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Models\InstitutionSetting;
use App\Models\IssuedDocument;
use App\Models\RegulatoryBody;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OfficialDocumentService
{
    public function __construct(private QrCodeSvgService $qrService) {}

    /**
     * Issue or increment an official document for a single passed exam attempt.
     *
     * @throws AuthorizationException
     */
    public function issueForAttempt(
        StudentExamAttempt $attempt,
        DocumentType $documentType,
        User $issuer,
        ?string $issuedDate = null,
    ): IssuedDocument {
        if ($documentType === DocumentType::Statement && ! $attempt->isEligibleForOfficialDocuments()) {
            throw new AuthorizationException(
                "Candidate [{$attempt->student?->exam_number}] is not eligible for official documents (status: {$attempt->overall_status}).",
            );
        }

        $attempt->loadMissing([
            'student.program.regulatoryBody',
            'examDiet.regulatoryBody',
            'componentResults.component',
        ]);

        $effectiveDate = $issuedDate !== null && $issuedDate !== ''
            ? CarbonImmutable::parse($issuedDate)
            : CarbonImmutable::today();

        return DB::transaction(function () use ($attempt, $documentType, $issuer, $effectiveDate): IssuedDocument {
            $existing = IssuedDocument::query()
                ->where('attempt_id', $attempt->id)
                ->where('document_type', $documentType->value)
                ->lockForUpdate()
                ->first();

            $snapshot = $this->buildSnapshot($attempt, $documentType, $effectiveDate);

            if ($existing !== null) {
                $existing->update([
                    'issued_date' => $effectiveDate->toDateString(),
                    'issued_by' => $issuer->id,
                    'snapshot_json' => $snapshot,
                    'printed_count' => $existing->printed_count + 1,
                ]);

                return $existing->fresh() ?? $existing;
            }

            return IssuedDocument::query()->create([
                'student_id' => $attempt->student_id,
                'attempt_id' => $attempt->id,
                'document_type' => $documentType,
                'verification_token' => (string) Str::ulid(),
                'issued_date' => $effectiveDate->toDateString(),
                'issued_by' => $issuer->id,
                'snapshot_json' => $snapshot,
                'printed_count' => 1,
            ]);
        });
    }

    /**
     * Issue official documents for multiple eligible attempts and return printable payloads.
     *
     * @param  list<int>  $attemptIds
     * @return list<array<string, mixed>>
     *
     * @throws AuthorizationException
     */
    public function issueBatch(
        array $attemptIds,
        DocumentType $documentType,
        User $issuer,
        ?string $issuedDate = null,
    ): array {
        $attempts = StudentExamAttempt::query()
            ->with([
                'student.program.regulatoryBody',
                'examDiet.regulatoryBody',
                'componentResults.component',
            ])
            ->whereIn('id', $attemptIds)
            ->orderBy('id')
            ->get();

        if ($documentType === DocumentType::Statement) {
            foreach ($attempts as $attempt) {
                if (! $attempt->isEligibleForOfficialDocuments()) {
                    $examNo = $attempt->student !== null ? $attempt->student->exam_number : (string) $attempt->id;

                    throw new AuthorizationException(
                        "Official document printing blocked: Candidate {$examNo} has status {$attempt->overall_status} and has not passed.",
                    );
                }
            }
        }

        $payloads = [];
        foreach ($attempts as $attempt) {
            $document = $this->issueForAttempt($attempt, $documentType, $issuer, $issuedDate);
            $payloads[] = $this->formatPrintableDocument($document);
        }

        return $payloads;
    }

    /**
     * Issue or increment a School Qualifying Examination Statement directly from a Student record.
     *
     * @throws AuthorizationException
     */
    public function issueForStudentQualifying(
        Student $student,
        User $issuer,
        ?string $issuedDate = null,
    ): IssuedDocument {
        $student->loadMissing([
            'program.regulatoryBody',
            'program.gradingSystem.bands',
        ]);

        $ineligibleReason = $student->qualifyingIneligibilityReason();
        if ($ineligibleReason !== null) {
            $identifier = $student->matric_number ?? $student->exam_number;

            throw new AuthorizationException(
                "Candidate [{$identifier}] is not eligible for a Qualifying Statement ({$ineligibleReason}).",
            );
        }

        $effectiveDate = $issuedDate !== null && $issuedDate !== ''
            ? CarbonImmutable::parse($issuedDate)
            : CarbonImmutable::today();

        return DB::transaction(function () use ($student, $issuer, $effectiveDate): IssuedDocument {
            $existing = IssuedDocument::query()
                ->where('student_id', $student->id)
                ->where('document_type', DocumentType::SchoolQualifying->value)
                ->lockForUpdate()
                ->first();

            $snapshot = $this->buildQualifyingSnapshot($student, $effectiveDate);

            if ($existing !== null) {
                $existing->update([
                    'issued_date' => $effectiveDate->toDateString(),
                    'issued_by' => $issuer->id,
                    'snapshot_json' => $snapshot,
                    'printed_count' => $existing->printed_count + 1,
                ]);

                return $existing->fresh() ?? $existing;
            }

            return IssuedDocument::query()->create([
                'student_id' => $student->id,
                'attempt_id' => null,
                'document_type' => DocumentType::SchoolQualifying,
                'verification_token' => (string) Str::ulid(),
                'issued_date' => $effectiveDate->toDateString(),
                'issued_by' => $issuer->id,
                'snapshot_json' => $snapshot,
                'printed_count' => 1,
            ]);
        });
    }

    /**
     * Issue School Qualifying Statements for multiple eligible students atomically.
     *
     * @param  list<int>  $studentIds
     * @return list<array<string, mixed>>
     *
     * @throws AuthorizationException
     */
    public function issueQualifyingBatchForStudents(
        array $studentIds,
        User $issuer,
        ?string $issuedDate = null,
    ): array {
        $students = Student::query()
            ->with([
                'program.regulatoryBody',
                'program.gradingSystem.bands',
            ])
            ->whereIn('id', $studentIds)
            ->orderBy('id')
            ->get();

        foreach ($students as $student) {
            $reason = $student->qualifyingIneligibilityReason();
            if ($reason !== null) {
                $identifier = $student->matric_number ?? $student->exam_number;

                throw new AuthorizationException(
                    "Official document printing blocked: Candidate {$identifier} is not eligible ({$reason}).",
                );
            }
        }

        $payloads = [];
        foreach ($students as $student) {
            $document = $this->issueForStudentQualifying($student, $issuer, $issuedDate);
            $payloads[] = $this->formatPrintableDocument($document);
        }

        return $payloads;
    }

    /**
     * Issue or reprint a "To Whom It May Concern" Letter of Attestation for a student.
     */
    public function issueForStudentAttestation(
        Student $student,
        User $issuer,
        ?string $issuedDate = null,
        ?RegulatoryBody $overrideBody = null,
        ?string $examPeriod = null,
    ): IssuedDocument {
        $student->loadMissing([
            'program.regulatoryBody',
            'examAttempts' => function ($query): void {
                $query->with('examDiet:id,title,exam_year,exam_period')
                    ->orderByDesc('attempt_number')
                    ->orderByDesc('id');
            },
        ]);

        $effectiveDate = $issuedDate !== null && $issuedDate !== ''
            ? CarbonImmutable::parse($issuedDate)
            : CarbonImmutable::today();

        return DB::transaction(function () use ($student, $issuer, $effectiveDate, $overrideBody, $examPeriod): IssuedDocument {
            $existing = IssuedDocument::query()
                ->where('student_id', $student->id)
                ->where('document_type', DocumentType::Attestation->value)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existingRef = $existing->snapshot_json['reference_number'] ?? null;
                $referenceNumber = is_string($existingRef) && $existingRef !== ''
                    ? $existingRef
                    : $this->generateAttestationReference($effectiveDate, $existing->id);

                $snapshot = $this->buildAttestationSnapshot(
                    $student,
                    $effectiveDate,
                    $referenceNumber,
                    $overrideBody,
                    $examPeriod,
                );

                $existing->update([
                    'issued_date' => $effectiveDate->toDateString(),
                    'issued_by' => $issuer->id,
                    'snapshot_json' => $snapshot,
                    'printed_count' => $existing->printed_count + 1,
                ]);

                return $existing->fresh() ?? $existing;
            }

            $created = IssuedDocument::query()->create([
                'student_id' => $student->id,
                'attempt_id' => null,
                'document_type' => DocumentType::Attestation,
                'verification_token' => (string) Str::ulid(),
                'issued_date' => $effectiveDate->toDateString(),
                'issued_by' => $issuer->id,
                'snapshot_json' => [],
                'printed_count' => 1,
            ]);

            $referenceNumber = $this->generateAttestationReference($effectiveDate, $created->id);
            $snapshot = $this->buildAttestationSnapshot(
                $student,
                $effectiveDate,
                $referenceNumber,
                $overrideBody,
                $examPeriod,
            );

            $created->update([
                'snapshot_json' => $snapshot,
            ]);

            return $created->fresh() ?? $created;
        });
    }

    /**
     * Issue Letters of Attestation for multiple students.
     *
     * @param  list<int>  $studentIds
     * @return list<array<string, mixed>>
     */
    public function issueAttestationBatchForStudents(
        array $studentIds,
        User $issuer,
        ?string $issuedDate = null,
        ?RegulatoryBody $overrideBody = null,
        ?string $examPeriod = null,
    ): array {
        $students = Student::query()
            ->with([
                'program.regulatoryBody',
                'examAttempts' => function ($query): void {
                    $query->with('examDiet:id,title,exam_year,exam_period')
                        ->orderByDesc('attempt_number')
                        ->orderByDesc('id');
                },
            ])
            ->whereIn('id', $studentIds)
            ->orderBy('id')
            ->get();

        $payloads = [];
        foreach ($students as $student) {
            $document = $this->issueForStudentAttestation(
                $student,
                $issuer,
                $issuedDate,
                $overrideBody,
                $examPeriod,
            );
            $payloads[] = $this->formatPrintableDocument($document);
        }

        return $payloads;
    }

    /**
     * @return array<string, mixed>
     */
    public function formatPrintableDocument(IssuedDocument $document): array
    {
        $verificationUrl = route('verify.show', ['token' => $document->verification_token]);
        $qrSvg = $this->qrService->generateSvg($verificationUrl);

        return [
            'id' => $document->id,
            'document_type' => $document->document_type->value,
            'verification_token' => $document->verification_token,
            'verification_url' => $verificationUrl,
            'qr_svg' => $qrSvg,
            'issued_date' => $document->issued_date->format('d/m/Y'),
            'issued_date_ordinal' => $this->formatOrdinalDate($document->issued_date->toImmutable()),
            'printed_count' => $document->printed_count,
            'snapshot' => $document->snapshot_json,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapshot(
        StudentExamAttempt $attempt,
        DocumentType $documentType,
        CarbonImmutable $effectiveDate,
    ): array {
        $student = $attempt->student;
        $program = $student?->program;
        $examDiet = $attempt->examDiet;
        $body = ($examDiet !== null ? $examDiet->regulatoryBody : null) ?? $program?->regulatoryBody;

        $components = $attempt->componentResults
            ->sortBy(fn ($res): int => $res->component !== null ? $res->component->sort_order : 0)
            ->values()
            ->map(static function ($res): array {
                $comp = $res->component;

                return [
                    'code' => $comp !== null ? $comp->code : '',
                    'title' => $comp !== null ? $comp->title : '',
                    'component_type' => $comp !== null ? $comp->component_type->value : 'course',
                    'credit_unit' => $comp?->credit_unit,
                    'raw_score' => $res->raw_score !== null ? (float) $res->raw_score : null,
                    'weighted_pct' => $res->weighted_pct !== null ? (float) $res->weighted_pct : null,
                    'grade' => $res->grade,
                    'status' => $res->status,
                    'custom_remark' => $res->custom_remark ?? $res->status,
                ];
            })
            ->all();

        $entryYear = $student?->entry_year;
        $graduationYear = ($student !== null ? $student->graduation_year : null) ?? $examDiet?->exam_year;

        return [
            'document_type' => $documentType->value,
            'issued_date_display' => $this->formatOrdinalDate($effectiveDate),
            'issued_date_slash' => $effectiveDate->format('d/m/Y'),
            'institution' => InstitutionSetting::currentData(),
            'student' => [
                'exam_number' => $student !== null ? $student->exam_number : '',
                'full_name' => $student !== null ? $student->full_name : '',
                'gender' => $student?->gender,
                'passport_url' => $student?->passport_path !== null ? '/storage/'.$student->passport_path : null,
                'entry_year' => $entryYear,
                'graduation_year' => $graduationYear,
                'academic_record' => $student !== null ? $student->academic_record : 'Good',
                'conduct' => $student !== null ? $student->conduct : 'Good',
                'testimonial_comment' => $student !== null ? $student->testimonial_comment : 'Satisfactory',
            ],
            'regulatory_body' => [
                'code' => $body !== null ? $body->code : '',
                'name' => $body !== null ? $body->name : '',
                'short_name' => $body !== null ? $body->short_name : '',
                'default_exam_title' => $body?->default_exam_title,
                'seal_image_path' => $body?->seal_image_path,
                'primary_color' => $body !== null ? $body->primary_color : '#0b5030',
            ],
            'program' => [
                'name' => $program !== null ? $program->name : '',
                'department_name' => $program !== null ? $program->department_name : '',
                'cadre_code' => $program !== null ? $program->cadre_code : '',
                'grading_mode' => $program !== null ? $program->grading_mode->value : 'weighted_components',
                'statement_columns_config' => $program?->statement_columns_config_json,
            ],
            'exam_diet' => [
                'title' => $examDiet !== null ? $examDiet->title : '',
                'exam_year' => $examDiet !== null ? $examDiet->exam_year : (int) now()->year,
                'exam_period' => $examDiet?->exam_period,
                'exam_type' => $examDiet !== null ? $examDiet->exam_type->value : 'regular',
            ],
            'attempt' => [
                'attempt_number' => $attempt->attempt_number,
                'attempt_ordinal' => $this->formatAttemptOrdinal($attempt->attempt_number),
                'sub_total' => $attempt->sub_total !== null ? (float) $attempt->sub_total : null,
                'sub_total_pct' => $attempt->sub_total_pct !== null ? (float) $attempt->sub_total_pct : null,
                'total_pct' => $attempt->total_pct !== null ? (float) $attempt->total_pct : null,
                'overall_status' => $attempt->overall_status,
                'overall_remark' => $attempt->overall_remark,
            ],
            'components' => $components,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQualifyingSnapshot(
        Student $student,
        CarbonImmutable $effectiveDate,
    ): array {
        $program = $student->program;
        $body = $program?->regulatoryBody;
        $gradingSystem = $student->resolveGradingSystem();
        $band = $student->qualifyingBand();

        $bands = $gradingSystem !== null
            ? $gradingSystem->bands
                ->sortBy('sort_order')
                ->values()
                ->map(static fn ($item): array => [
                    'min_cgpa' => number_format((float) $item->min_cgpa, 2),
                    'max_cgpa' => number_format((float) $item->max_cgpa, 2),
                    'classification' => $item->classification,
                    'is_passing' => $item->is_passing,
                ])
                ->all()
            : [];

        $isPassed = $band !== null ? $band->is_passing : false;

        return [
            'document_type' => DocumentType::SchoolQualifying->value,
            'issued_date_display' => $this->formatOrdinalDate($effectiveDate),
            'issued_date_slash' => $effectiveDate->format('d/m/Y'),
            'institution' => InstitutionSetting::currentData(),
            'student' => [
                'matric_number' => (string) $student->matric_number,
                'exam_number' => $student->exam_number,
                'full_name' => $student->full_name,
                'gender' => $student->gender,
                'passport_url' => $student->passport_path !== null ? '/storage/'.$student->passport_path : null,
            ],
            'regulatory_body' => [
                'code' => $body !== null ? $body->code : '',
                'name' => $body !== null ? $body->name : '',
                'short_name' => $body !== null ? $body->short_name : '',
                'seal_image_path' => $body?->seal_image_path,
            ],
            'program' => [
                'name' => $program !== null ? $program->name : '',
                'department_name' => $program !== null ? $program->department_name : '',
                'cadre_code' => $program !== null ? $program->cadre_code : '',
            ],
            'qualifying' => [
                'exam_title' => 'School Qualifying Examinations Result',
                'graduation_session' => (string) $student->graduation_session,
                'cgpa' => number_format((float) $student->cgpa, 2),
                'scale_max' => $gradingSystem !== null ? number_format((float) $gradingSystem->scale_max, 2) : '4.00',
                'classification' => $band !== null ? $band->classification : '',
                'is_passed' => $isPassed,
                'overall_status' => $isPassed ? 'PASS' : 'FAIL',
                'remarks' => null,
                'grading_system_name' => $gradingSystem !== null ? $gradingSystem->name : '',
                'bands' => $bands,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAttestationSnapshot(
        Student $student,
        CarbonImmutable $effectiveDate,
        string $referenceNumber,
        ?RegulatoryBody $overrideBody = null,
        ?string $examPeriod = null,
    ): array {
        $program = $student->program;
        $body = $overrideBody ?? $program?->regulatoryBody;
        $latestAttempt = $student->examAttempts->first();
        $latestDiet = $latestAttempt?->examDiet;

        $trimmedExamPeriod = $examPeriod !== null ? trim($examPeriod) : '';
        $resolvedExamPeriod = $trimmedExamPeriod !== ''
            ? $trimmedExamPeriod
            : ($latestDiet !== null
                ? trim(($latestDiet->exam_period ?? $latestDiet->title).' '.$latestDiet->exam_year)
                : ($student->graduation_session
                    ?? ($student->graduation_year !== null ? (string) $student->graduation_year : null)));

        $validUntil = $effectiveDate->addMonthsNoOverflow(6);

        return [
            'document_type' => DocumentType::Attestation->value,
            'reference_number' => $referenceNumber,
            'issued_date_display' => $this->formatOrdinalDate($effectiveDate),
            'issued_date_slash' => $effectiveDate->format('d/m/Y'),
            'institution' => InstitutionSetting::currentData(),
            'student' => [
                'matric_number' => $student->matric_number,
                'exam_number' => $student->exam_number,
                'full_name' => $student->full_name,
                'gender' => $student->gender,
                'passport_url' => $student->passport_path !== null ? '/storage/'.$student->passport_path : null,
                'entry_year' => $student->entry_year,
                'graduation_year' => $student->graduation_year,
                'graduation_session' => $student->graduation_session,
                'academic_record' => $student->academic_record,
                'conduct' => $student->conduct,
            ],
            'regulatory_body' => [
                'code' => $body !== null ? $body->code : '',
                'name' => $body !== null ? $body->name : '',
                'short_name' => $body !== null ? $body->short_name : '',
                'seal_image_path' => $body?->seal_image_path,
            ],
            'program' => [
                'name' => $program !== null ? $program->name : '',
                'department_name' => $program !== null ? $program->department_name : '',
                'cadre_code' => $program !== null ? $program->cadre_code : '',
            ],
            'attestation' => [
                'exam_period' => $resolvedExamPeriod,
                'status_label' => 'Completed Programme — Awaiting National Board Result / Certificate',
                'signatory_title' => 'Provost',
                'validity_months' => 6,
                'valid_until_date' => $validUntil->toDateString(),
                'valid_until_display' => $this->formatOrdinalDate($validUntil),
            ],
        ];
    }

    private function generateAttestationReference(CarbonImmutable $effectiveDate, int $documentId): string
    {
        $shortName = InstitutionSetting::currentData()['institution_short_name'];
        $firstToken = strtok($shortName, ' ');
        $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $firstToken !== false ? $firstToken : $shortName));
        if ($prefix === '') {
            $prefix = 'INST';
        }

        return sprintf('%s/ATT/%s/%04d', $prefix, $effectiveDate->format('Y'), $documentId);
    }

    private function formatOrdinalDate(CarbonImmutable $date): string
    {
        return $date->format('jS F Y');
    }

    private function formatAttemptOrdinal(int $attempt): string
    {
        $suffix = match ($attempt % 100) {
            11, 12, 13 => 'th',
            default => match ($attempt % 10) {
                1 => 'st',
                2 => 'nd',
                3 => 'rd',
                default => 'th',
            },
        };

        return "{$attempt}{$suffix} Attempt";
    }
}
