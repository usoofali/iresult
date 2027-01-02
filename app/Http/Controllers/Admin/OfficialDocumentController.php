<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\ExamDiet;
use App\Models\IssuedDocument;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use App\Models\User;
use App\Services\OfficialDocumentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OfficialDocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $mode = $request->string('mode', 'professional')->toString();
        if (! in_array($mode, ['professional', 'qualifying', 'attestation'], true)) {
            $mode = 'professional';
        }

        $bodyId = $request->integer('regulatory_body_id');
        $programId = $request->integer('program_id');
        $dietId = $request->integer('exam_diet_id');
        $year = $request->integer('exam_year');
        $qualifyingSession = $request->string('graduation_session')->trim()->toString();
        $eligibility = $request->string('eligibility', 'passed')->toString();
        $search = $request->string('search')->trim()->toString();

        $bodies = RegulatoryBody::query()->orderBy('code')->get(['id', 'code', 'name']);
        $programs = Program::query()->orderBy('name')->get(['id', 'regulatory_body_id', 'name', 'cadre_code']);
        $diets = ExamDiet::query()
            ->with('regulatoryBody:id,code')
            ->orderByDesc('exam_year')
            ->orderBy('title')
            ->get(['id', 'regulatory_body_id', 'program_id', 'title', 'exam_year', 'exam_type']);

        $attemptsQuery = $this->buildProfessionalAttemptsQuery(
            $bodyId,
            $programId,
            $dietId,
            $year,
            $eligibility,
            $search,
        )
            ->orderByDesc('is_passed')
            ->orderBy('id');

        $attempts = $attemptsQuery->paginate(30)->withQueryString()->through(
            function (StudentExamAttempt $attempt): array {
                $statement = $attempt->issuedDocuments->firstWhere('document_type', DocumentType::Statement);
                $testimonial = $attempt->issuedDocuments->firstWhere('document_type', DocumentType::Testimonial);

                return [
                    'id' => $attempt->id,
                    'exam_number' => $attempt->student?->exam_number,
                    'full_name' => $attempt->student?->full_name,
                    'has_passport' => $attempt->student?->passport_path !== null,
                    'body_code' => $attempt->student?->program?->regulatoryBody?->code,
                    'cadre_code' => $attempt->student?->program?->cadre_code,
                    'program_name' => $attempt->student?->program?->name,
                    'exam_diet_title' => $attempt->examDiet?->title,
                    'exam_year' => $attempt->examDiet?->exam_year,
                    'exam_type' => $attempt->examDiet?->exam_type->value,
                    'attempt_number' => $attempt->attempt_number,
                    'overall_status' => $attempt->overall_status,
                    'is_passed' => $attempt->is_passed,
                    'statement_printed_count' => $statement !== null ? $statement->printed_count : 0,
                    'testimonial_printed_count' => $testimonial !== null ? $testimonial->printed_count : 0,
                ];
            },
        );

        $qualifyingSessions = Student::query()
            ->whereNotNull('graduation_session')
            ->where('graduation_session', '!=', '')
            ->select('graduation_session')
            ->distinct()
            ->orderByDesc('graduation_session')
            ->pluck('graduation_session');

        $qualifyingResults = Student::query()
            ->with([
                'program:id,regulatory_body_id,grading_system_id,name,cadre_code',
                'program.regulatoryBody:id,code',
                'program.gradingSystem:id,name,scale_max',
                'program.gradingSystem.bands',
                'issuedDocuments' => function ($query): void {
                    $query->where('document_type', DocumentType::SchoolQualifying->value)
                        ->select(['id', 'student_id', 'document_type', 'printed_count']);
                },
            ])
            ->when($eligibility === 'passed', function (Builder $q): void {
                $q->whereNotNull('matric_number')
                    ->where('matric_number', '!=', '')
                    ->whereNotNull('graduation_session')
                    ->where('graduation_session', '!=', '')
                    ->whereNotNull('cgpa')
                    ->whereHas('program.gradingSystem.bands', function (Builder $bandQ): void {
                        $bandQ->where('is_passing', true)
                            ->whereRaw('students.cgpa >= grading_bands.min_cgpa AND students.cgpa <= grading_bands.max_cgpa');
                    });
            })
            ->when($eligibility === 'blocked', function (Builder $q): void {
                $q->where(function (Builder $inner): void {
                    $inner->whereNull('matric_number')
                        ->orWhere('matric_number', '')
                        ->orWhereNull('graduation_session')
                        ->orWhere('graduation_session', '')
                        ->orWhereNull('cgpa')
                        ->orWhereDoesntHave('program.gradingSystem.bands', function (Builder $bandQ): void {
                            $bandQ->where('is_passing', true)
                                ->whereRaw('students.cgpa >= grading_bands.min_cgpa AND students.cgpa <= grading_bands.max_cgpa');
                        });
                });
            })
            ->when($programId > 0, fn (Builder $q): Builder => $q->where('program_id', $programId))
            ->when($qualifyingSession !== '', fn (Builder $q): Builder => $q->where('graduation_session', $qualifyingSession))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $inner) use ($search): void {
                    $inner->where('matric_number', 'like', "%{$search}%")
                        ->orWhere('exam_number', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->orderByRaw('cgpa IS NULL')
            ->orderByDesc('graduation_session')
            ->orderBy('full_name')
            ->paginate(30, ['*'], 'qualifying_page')
            ->withQueryString()
            ->through(static function (Student $student): array {
                $issued = $student->issuedDocuments->firstWhere('document_type', DocumentType::SchoolQualifying);
                $gradingSystem = $student->resolveGradingSystem();
                $band = $student->qualifyingBand();
                $ineligibleReason = $student->qualifyingIneligibilityReason();

                return [
                    'id' => $student->id,
                    'matric_number' => $student->matric_number,
                    'exam_number' => $student->exam_number,
                    'full_name' => $student->full_name,
                    'has_passport' => $student->passport_path !== null,
                    'body_code' => $student->program?->regulatoryBody?->code,
                    'cadre_code' => $student->program?->cadre_code,
                    'program_name' => $student->program?->name,
                    'graduation_session' => $student->graduation_session,
                    'cgpa' => $student->cgpa !== null ? (float) $student->cgpa : null,
                    'scale_max' => $gradingSystem !== null ? (float) $gradingSystem->scale_max : null,
                    'classification' => $band?->classification,
                    'is_passed' => $ineligibleReason === null,
                    'ineligible_reason' => $ineligibleReason,
                    'printed_count' => $issued !== null ? $issued->printed_count : 0,
                ];
            });

        $attestationStudents = Student::query()
            ->with([
                'program:id,regulatory_body_id,name,department_name,cadre_code',
                'program.regulatoryBody:id,code,name',
                'issuedDocuments' => function ($query): void {
                    $query->where('document_type', DocumentType::Attestation->value)
                        ->select(['id', 'student_id', 'document_type', 'printed_count', 'issued_date']);
                },
            ])
            ->when($bodyId > 0, function (Builder $q) use ($bodyId): void {
                $q->whereHas('program', fn (Builder $progQ): Builder => $progQ->where('regulatory_body_id', $bodyId));
            })
            ->when($programId > 0, fn (Builder $q): Builder => $q->where('program_id', $programId))
            ->when($qualifyingSession !== '', fn (Builder $q): Builder => $q->where('graduation_session', $qualifyingSession))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $inner) use ($search): void {
                    $inner->where('matric_number', 'like', "%{$search}%")
                        ->orWhere('exam_number', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->orderBy('full_name')
            ->paginate(30, ['*'], 'attestation_page')
            ->withQueryString()
            ->through(static function (Student $student): array {
                $issued = $student->issuedDocuments->firstWhere('document_type', DocumentType::Attestation);

                return [
                    'id' => $student->id,
                    'matric_number' => $student->matric_number,
                    'exam_number' => $student->exam_number,
                    'full_name' => $student->full_name,
                    'body_code' => $student->program?->regulatoryBody?->code,
                    'body_name' => $student->program?->regulatoryBody?->name,
                    'cadre_code' => $student->program?->cadre_code,
                    'program_name' => $student->program?->name,
                    'graduation_session' => $student->graduation_session,
                    'graduation_year' => $student->graduation_year,
                    'printed_count' => $issued !== null ? $issued->printed_count : 0,
                    'last_issued_date' => $issued?->issued_date?->format('d/m/Y'),
                ];
            });

        return Inertia::render('admin/OfficialDocuments', [
            'mode' => $mode,
            'attempts' => $attempts,
            'qualifyingResults' => $qualifyingResults,
            'attestationStudents' => $attestationStudents,
            'qualifyingSessions' => $qualifyingSessions,
            'bodies' => $bodies,
            'programs' => $programs,
            'diets' => $diets,
            'filters' => [
                'mode' => $mode,
                'regulatory_body_id' => $bodyId > 0 ? $bodyId : null,
                'program_id' => $programId > 0 ? $programId : null,
                'exam_diet_id' => $dietId > 0 ? $dietId : null,
                'graduation_session' => $qualifyingSession !== '' ? $qualifyingSession : null,
                'exam_year' => $year > 0 ? $year : null,
                'eligibility' => $eligibility,
                'search' => $search !== '' ? $search : null,
            ],
        ]);
    }

    public function printSingle(
        Request $request,
        StudentExamAttempt $attempt,
        string $type,
        OfficialDocumentService $service,
    ): Response {
        $documentType = DocumentType::tryFrom($type);
        if (
            $documentType === null
            || $documentType === DocumentType::SchoolQualifying
            || $documentType === DocumentType::Attestation
        ) {
            abort(404);
        }

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        try {
            $documents = $service->issueBatch(
                [$attempt->id],
                $documentType,
                $user,
                $request->string('issued_date')->trim()->toString() ?: null,
            );
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        }

        $page = $documentType === DocumentType::Statement
            ? 'admin/PrintStatements'
            : 'admin/PrintTestimonials';

        return Inertia::render($page, [
            'documents' => $documents,
        ]);
    }

    public function printQualifyingSingle(
        Request $request,
        Student $student,
        OfficialDocumentService $service,
    ): Response {
        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        try {
            $documents = $service->issueQualifyingBatchForStudents(
                [$student->id],
                $user,
                $request->string('issued_date')->trim()->toString() ?: null,
            );
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        }

        return Inertia::render('admin/PrintQualifyingStatements', [
            'documents' => $documents,
        ]);
    }

    public function printBatch(Request $request, OfficialDocumentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'attempt_ids' => ['required', 'array', 'min:1', 'max:200'],
            'attempt_ids.*' => ['required', 'integer', 'exists:student_exam_attempts,id'],
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'issued_date' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $documentType = DocumentType::from((string) $validated['document_type']);
        if ($documentType === DocumentType::SchoolQualifying) {
            abort(422, 'Use the qualifying batch endpoint for School Qualifying Statements.');
        }
        if ($documentType === DocumentType::Attestation) {
            abort(422, 'Use the attestation batch endpoint for Letters of Attestation.');
        }

        /** @var list<int> $attemptIds */
        $attemptIds = array_values(array_map('intval', $validated['attempt_ids']));

        try {
            $documents = $service->issueBatch(
                $attemptIds,
                $documentType,
                $user,
                isset($validated['issued_date']) ? (string) $validated['issued_date'] : null,
            );
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        }

        return $this->redirectWithCachedBatch($user, $documentType, $documents);
    }

    public function printAllTestimonials(Request $request, OfficialDocumentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'regulatory_body_id' => ['nullable', 'integer'],
            'program_id' => ['nullable', 'integer'],
            'exam_diet_id' => ['nullable', 'integer'],
            'exam_year' => ['nullable', 'integer'],
            'eligibility' => ['nullable', 'string', Rule::in(['passed', 'blocked', 'all'])],
            'search' => ['nullable', 'string', 'max:255'],
            'issued_date' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        /** @var list<int> $attemptIds */
        $attemptIds = array_values(array_map(
            'intval',
            $this->buildProfessionalAttemptsQuery(
                (int) ($validated['regulatory_body_id'] ?? 0),
                (int) ($validated['program_id'] ?? 0),
                (int) ($validated['exam_diet_id'] ?? 0),
                (int) ($validated['exam_year'] ?? 0),
                (string) ($validated['eligibility'] ?? 'passed'),
                trim((string) ($validated['search'] ?? '')),
            )
                ->orderBy('id')
                ->limit(500)
                ->pluck('id')
                ->all(),
        ));

        if ($attemptIds === []) {
            return back()->with('error', 'No candidate attempts match the current filter for Testimonial printing.');
        }

        $documents = $service->issueBatch(
            $attemptIds,
            DocumentType::Testimonial,
            $user,
            isset($validated['issued_date']) ? (string) $validated['issued_date'] : null,
        );

        return $this->redirectWithCachedBatch($user, DocumentType::Testimonial, $documents);
    }

    public function printQualifyingBatch(Request $request, OfficialDocumentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:200'],
            'student_ids.*' => ['required', 'integer', 'exists:students,id'],
            'issued_date' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        /** @var list<int> $studentIds */
        $studentIds = array_values(array_map('intval', $validated['student_ids']));

        try {
            $documents = $service->issueQualifyingBatchForStudents(
                $studentIds,
                $user,
                isset($validated['issued_date']) ? (string) $validated['issued_date'] : null,
            );
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        }

        return $this->redirectWithCachedBatch($user, DocumentType::SchoolQualifying, $documents);
    }

    public function printAttestationSingle(
        Request $request,
        Student $student,
        OfficialDocumentService $service,
    ): Response {
        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $overrideBodyId = $request->integer('regulatory_body_id');
        $overrideBody = $overrideBodyId > 0
            ? RegulatoryBody::query()->find($overrideBodyId)
            : null;

        $documents = $service->issueAttestationBatchForStudents(
            [$student->id],
            $user,
            $request->string('issued_date')->trim()->toString() ?: null,
            $overrideBody,
            $request->string('exam_period')->trim()->toString() ?: null,
        );

        return Inertia::render('admin/PrintAttestationLetters', [
            'documents' => $documents,
        ]);
    }

    public function printAttestationBatch(Request $request, OfficialDocumentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:200'],
            'student_ids.*' => ['required', 'integer', 'exists:students,id'],
            'issued_date' => ['nullable', 'date'],
            'regulatory_body_id' => ['nullable', 'integer', 'exists:regulatory_bodies,id'],
            'exam_period' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        /** @var list<int> $studentIds */
        $studentIds = array_values(array_map('intval', $validated['student_ids']));
        $overrideBody = isset($validated['regulatory_body_id']) && (int) $validated['regulatory_body_id'] > 0
            ? RegulatoryBody::query()->find((int) $validated['regulatory_body_id'])
            : null;

        $documents = $service->issueAttestationBatchForStudents(
            $studentIds,
            $user,
            isset($validated['issued_date']) ? (string) $validated['issued_date'] : null,
            $overrideBody,
            isset($validated['exam_period']) ? (string) $validated['exam_period'] : null,
        );

        return $this->redirectWithCachedBatch($user, DocumentType::Attestation, $documents);
    }

    public function showBatch(Request $request, OfficialDocumentService $service): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $batchToken = $request->string('batch')->trim()->toString();
        if ($batchToken === '') {
            return redirect()->route('admin.documents.index');
        }

        /** @var array{document_type: string, document_ids: list<int>}|null $payload */
        $payload = Cache::get("official_print_batch:{$user->id}:{$batchToken}");
        if ($payload === null || $payload['document_ids'] === []) {
            return redirect()->route('admin.documents.index');
        }

        $documentType = DocumentType::from($payload['document_type']);
        $issuedDocs = IssuedDocument::query()
            ->whereIn('id', $payload['document_ids'])
            ->orderBy('id')
            ->get();

        if ($issuedDocs->isEmpty()) {
            return redirect()->route('admin.documents.index');
        }

        $documents = $issuedDocs
            ->map(static fn (IssuedDocument $doc): array => $service->formatPrintableDocument($doc))
            ->values()
            ->all();

        $page = match ($documentType) {
            DocumentType::Statement => 'admin/PrintStatements',
            DocumentType::Testimonial => 'admin/PrintTestimonials',
            DocumentType::SchoolQualifying => 'admin/PrintQualifyingStatements',
            DocumentType::Attestation => 'admin/PrintAttestationLetters',
        };

        return Inertia::render($page, [
            'documents' => $documents,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     */
    private function redirectWithCachedBatch(
        User $user,
        DocumentType $documentType,
        array $documents,
    ): RedirectResponse {
        $batchToken = (string) Str::uuid();
        $documentIds = array_map(
            static fn (array $doc): int => (int) $doc['id'],
            $documents,
        );

        Cache::put(
            "official_print_batch:{$user->id}:{$batchToken}",
            [
                'document_type' => $documentType->value,
                'document_ids' => $documentIds,
            ],
            now()->addHours(2),
        );

        return redirect()->route('admin.documents.print.show', ['batch' => $batchToken]);
    }

    /**
     * @return Builder<StudentExamAttempt>
     */
    private function buildProfessionalAttemptsQuery(
        int $bodyId,
        int $programId,
        int $dietId,
        int $year,
        string $eligibility,
        string $search,
    ): Builder {
        return StudentExamAttempt::query()
            ->with([
                'student:id,program_id,exam_number,full_name,passport_path,entry_year,graduation_year',
                'student.program:id,regulatory_body_id,name,cadre_code',
                'student.program.regulatoryBody:id,code',
                'examDiet:id,regulatory_body_id,title,exam_year,exam_type',
                'issuedDocuments:id,attempt_id,document_type,verification_token,issued_date,printed_count',
            ])
            ->when($eligibility === 'passed', fn (Builder $q): Builder => $q->where('is_passed', true))
            ->when($eligibility === 'blocked', fn (Builder $q): Builder => $q->where('is_passed', false))
            ->when($bodyId > 0, function (Builder $q) use ($bodyId): void {
                $q->whereHas('examDiet', fn (Builder $dietQ): Builder => $dietQ->where('regulatory_body_id', $bodyId));
            })
            ->when($programId > 0, function (Builder $q) use ($programId): void {
                $q->whereHas('student', fn (Builder $studentQ): Builder => $studentQ->where('program_id', $programId));
            })
            ->when($dietId > 0, fn (Builder $q): Builder => $q->where('exam_diet_id', $dietId))
            ->when($year > 0, function (Builder $q) use ($year): void {
                $q->whereHas('examDiet', fn (Builder $dietQ): Builder => $dietQ->where('exam_year', $year));
            })
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->whereHas('student', function (Builder $studentQ) use ($search): void {
                    $studentQ->where('exam_number', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            });
    }
}
