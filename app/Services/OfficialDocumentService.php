<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Models\InstitutionSetting;
use App\Models\IssuedDocument;
use App\Models\QualifyingResult;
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
        if (! $attempt->isEligibleForOfficialDocuments()) {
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

        foreach ($attempts as $attempt) {
            if (! $attempt->isEligibleForOfficialDocuments()) {
                $examNo = $attempt->student !== null ? $attempt->student->exam_number : (string) $attempt->id;

                throw new AuthorizationException(
                    "Official document printing blocked: Candidate {$examNo} has status {$attempt->overall_status} and has not passed.",
                );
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
     * Issue or increment a School Qualifying Examination Statement of Result.
     *
     * @throws AuthorizationException
     */
    public function issueForQualifyingResult(
        QualifyingResult $qualifyingResult,
        User $issuer,
        ?string $issuedDate = null,
    ): IssuedDocument {
        $qualifyingResult->loadMissing([
            'student',
            'program.regulatoryBody',
            'gradingSystem.bands',
        ]);

        if (! $qualifyingResult->isEligibleForOfficialDocuments()) {
            throw new AuthorizationException(
                "Candidate [{$qualifyingResult->matric_number}] is not eligible for a Qualifying Statement (classification: {$qualifyingResult->classification}).",
            );
        }

        $effectiveDate = $issuedDate !== null && $issuedDate !== ''
            ? CarbonImmutable::parse($issuedDate)
            : CarbonImmutable::today();

        return DB::transaction(function () use ($qualifyingResult, $issuer, $effectiveDate): IssuedDocument {
            $existing = IssuedDocument::query()
                ->where('qualifying_result_id', $qualifyingResult->id)
                ->where('document_type', DocumentType::SchoolQualifying->value)
                ->lockForUpdate()
                ->first();

            $snapshot = $this->buildQualifyingSnapshot($qualifyingResult, $effectiveDate);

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
                'student_id' => $qualifyingResult->student_id,
                'attempt_id' => null,
                'qualifying_result_id' => $qualifyingResult->id,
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
     * Issue School Qualifying Statements for multiple eligible candidates atomically.
     *
     * @param  list<int>  $qualifyingResultIds
     * @return list<array<string, mixed>>
     *
     * @throws AuthorizationException
     */
    public function issueQualifyingBatch(
        array $qualifyingResultIds,
        User $issuer,
        ?string $issuedDate = null,
    ): array {
        $results = QualifyingResult::query()
            ->with([
                'student',
                'program.regulatoryBody',
                'gradingSystem.bands',
            ])
            ->whereIn('id', $qualifyingResultIds)
            ->orderBy('id')
            ->get();

        foreach ($results as $result) {
            if (! $result->isEligibleForOfficialDocuments()) {
                throw new AuthorizationException(
                    "Official document printing blocked: Candidate {$result->matric_number} has classification {$result->classification} and has not passed.",
                );
            }
        }

        $payloads = [];
        foreach ($results as $result) {
            $document = $this->issueForQualifyingResult($result, $issuer, $issuedDate);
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
        QualifyingResult $qualifyingResult,
        CarbonImmutable $effectiveDate,
    ): array {
        $student = $qualifyingResult->student;
        $program = $qualifyingResult->program;
        $body = $program?->regulatoryBody;
        $gradingSystem = $qualifyingResult->gradingSystem;

        $bands = $gradingSystem !== null
            ? $gradingSystem->bands
                ->sortBy('sort_order')
                ->values()
                ->map(static fn ($band): array => [
                    'min_cgpa' => number_format((float) $band->min_cgpa, 2),
                    'max_cgpa' => number_format((float) $band->max_cgpa, 2),
                    'classification' => $band->classification,
                    'is_passing' => $band->is_passing,
                ])
                ->all()
            : [];

        return [
            'document_type' => DocumentType::SchoolQualifying->value,
            'issued_date_display' => $this->formatOrdinalDate($effectiveDate),
            'issued_date_slash' => $effectiveDate->format('d/m/Y'),
            'institution' => InstitutionSetting::currentData(),
            'student' => [
                'matric_number' => $qualifyingResult->matric_number,
                'exam_number' => $student !== null ? $student->exam_number : $qualifyingResult->matric_number,
                'full_name' => $student !== null ? $student->full_name : '',
                'gender' => $student?->gender,
                'passport_url' => $student?->passport_path !== null ? '/storage/'.$student->passport_path : null,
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
                'exam_title' => 'School Qualifying Examination Statement of Result',
                'graduation_session' => $qualifyingResult->graduation_session,
                'cgpa' => number_format((float) $qualifyingResult->cgpa, 2),
                'scale_max' => $gradingSystem !== null ? number_format((float) $gradingSystem->scale_max, 2) : '4.00',
                'classification' => $qualifyingResult->classification,
                'is_passed' => $qualifyingResult->is_passed,
                'overall_status' => $qualifyingResult->is_passed ? 'PASS' : 'FAIL',
                'remarks' => $qualifyingResult->remarks,
                'grading_system_name' => $gradingSystem !== null ? $gradingSystem->name : '',
                'bands' => $bands,
            ],
        ];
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
