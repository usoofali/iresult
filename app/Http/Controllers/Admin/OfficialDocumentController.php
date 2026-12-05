<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\StudentExamAttempt;
use App\Services\OfficialDocumentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OfficialDocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $bodyId = $request->integer('regulatory_body_id');
        $programId = $request->integer('program_id');
        $dietId = $request->integer('exam_diet_id');
        $year = $request->integer('exam_year');
        $eligibility = $request->string('eligibility', 'passed')->toString();
        $search = $request->string('search')->trim()->toString();

        $bodies = RegulatoryBody::query()->orderBy('code')->get(['id', 'code', 'name']);
        $programs = Program::query()->orderBy('name')->get(['id', 'regulatory_body_id', 'name', 'cadre_code']);
        $diets = ExamDiet::query()->orderByDesc('exam_year')->orderBy('title')->get(['id', 'regulatory_body_id', 'program_id', 'title', 'exam_year', 'exam_type']);

        $attemptsQuery = StudentExamAttempt::query()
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
            })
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
                    'attempt_number' => $attempt->attempt_number,
                    'overall_status' => $attempt->overall_status,
                    'is_passed' => $attempt->is_passed,
                    'statement_printed_count' => $statement !== null ? $statement->printed_count : 0,
                    'testimonial_printed_count' => $testimonial !== null ? $testimonial->printed_count : 0,
                ];
            },
        );

        return Inertia::render('admin/OfficialDocuments', [
            'attempts' => $attempts,
            'bodies' => $bodies,
            'programs' => $programs,
            'diets' => $diets,
            'filters' => [
                'regulatory_body_id' => $bodyId > 0 ? $bodyId : null,
                'program_id' => $programId > 0 ? $programId : null,
                'exam_diet_id' => $dietId > 0 ? $dietId : null,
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
        if ($documentType === null) {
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

    public function printBatch(Request $request, OfficialDocumentService $service): Response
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

        $page = $documentType === DocumentType::Statement
            ? 'admin/PrintStatements'
            : 'admin/PrintTestimonials';

        return Inertia::render($page, [
            'documents' => $documents,
        ]);
    }
}
