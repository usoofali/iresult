<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\Student;
use App\Services\StudentCgpaImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $programId = $request->integer('program_id');
        $search = $request->string('search')->trim()->toString();
        $missingPassport = $request->boolean('missing_passport');
        $missingCgpa = $request->boolean('missing_cgpa');

        $programs = Program::query()
            ->with([
                'regulatoryBody:id,code',
                'gradingSystem:id,name,scale_max',
                'gradingSystem.bands',
            ])
            ->orderBy('name')
            ->get(['id', 'regulatory_body_id', 'grading_system_id', 'name', 'cadre_code']);

        $students = Student::query()
            ->with([
                'program:id,regulatory_body_id,grading_system_id,name,cadre_code',
                'program.regulatoryBody:id,code',
                'program.gradingSystem:id,name,scale_max',
                'program.gradingSystem.bands',
                'examAttempts' => function ($query): void {
                    $query->orderByDesc('attempt_number')->orderByDesc('id');
                },
            ])
            ->when($programId > 0, fn (Builder $q): Builder => $q->where('program_id', $programId))
            ->when($missingPassport, fn (Builder $q): Builder => $q->whereNull('passport_path'))
            ->when($missingCgpa, fn (Builder $q): Builder => $q->whereNull('cgpa'))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $inner) use ($search): void {
                    $inner->where('exam_number', 'like', "%{$search}%")
                        ->orWhere('matric_number', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->orderBy('exam_number')
            ->paginate(30)
            ->withQueryString()
            ->through(function (Student $student): array {
                $latestAttempt = $student->examAttempts->first();
                $gradingSystem = $student->resolveGradingSystem();
                $band = $student->qualifyingBand();

                return [
                    'id' => $student->id,
                    'program_id' => $student->program_id,
                    'exam_number' => $student->exam_number,
                    'matric_number' => $student->matric_number,
                    'full_name' => $student->full_name,
                    'gender' => $student->gender,
                    'entry_year' => $student->entry_year,
                    'graduation_year' => $student->graduation_year,
                    'graduation_session' => $student->graduation_session,
                    'cgpa' => $student->cgpa !== null ? (float) $student->cgpa : null,
                    'scale_max' => $gradingSystem !== null ? (float) $gradingSystem->scale_max : null,
                    'grading_system_name' => $gradingSystem?->name,
                    'qualifying_classification' => $band?->classification,
                    'qualifying_is_passed' => $band !== null ? $band->is_passing : false,
                    'qualifying_ineligible_reason' => $student->qualifyingIneligibilityReason(),
                    'passport_path' => $student->passport_path,
                    'academic_record' => $student->academic_record,
                    'conduct' => $student->conduct,
                    'testimonial_comment' => $student->testimonial_comment,
                    'program_name' => $student->program?->name,
                    'cadre_code' => $student->program?->cadre_code,
                    'body_code' => $student->program?->regulatoryBody?->code,
                    'latest_status' => $latestAttempt?->overall_status,
                    'is_passed' => $latestAttempt !== null ? $latestAttempt->is_passed : false,
                ];
            });

        return Inertia::render('admin/Students', [
            'students' => $students,
            'programs' => $programs,
            'filters' => [
                'program_id' => $programId > 0 ? $programId : null,
                'search' => $search !== '' ? $search : null,
                'missing_passport' => $missingPassport,
                'missing_cgpa' => $missingCgpa,
            ],
            'cgpaImportPreview' => $request->session()->get('student_cgpa_import_preview'),
        ]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $student->loadMissing('program.gradingSystem.bands');
        $gradingSystem = $student->resolveGradingSystem();
        $maxCgpa = $gradingSystem !== null ? (float) $gradingSystem->scale_max : 10.0;

        $normalizedMatric = $request->filled('matric_number')
            ? Student::normalizeExamNumber($request->string('matric_number')->toString())
            : null;
        if ($normalizedMatric !== null) {
            $request->merge(['matric_number' => $normalizedMatric]);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'matric_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('students', 'matric_number')->ignore($student->id),
            ],
            'gender' => ['nullable', 'string', 'max:20'],
            'entry_year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'graduation_year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'graduation_session' => ['nullable', 'string', 'max:50'],
            'cgpa' => ['nullable', 'numeric', 'min:0', 'max:'.$maxCgpa],
            'academic_record' => ['required', 'string', 'max:100'],
            'conduct' => ['required', 'string', 'max:100'],
            'testimonial_comment' => ['required', 'string', 'max:150'],
        ]);

        if (isset($validated['cgpa']) && $validated['cgpa'] !== '' && $gradingSystem !== null) {
            $band = $gradingSystem->classifyCgpa((float) $validated['cgpa']);
            if ($band === null) {
                return back()->withErrors([
                    'cgpa' => "CGPA {$validated['cgpa']} does not fall into any configured band of [{$gradingSystem->name}].",
                ]);
            }
        }

        $student->update([
            'full_name' => trim((string) $validated['full_name']),
            'matric_number' => isset($validated['matric_number']) && trim((string) $validated['matric_number']) !== ''
                ? trim((string) $validated['matric_number'])
                : null,
            'gender' => $validated['gender'] ?? null,
            'entry_year' => $validated['entry_year'] ?? null,
            'graduation_year' => $validated['graduation_year'] ?? null,
            'graduation_session' => isset($validated['graduation_session']) && trim((string) $validated['graduation_session']) !== ''
                ? trim((string) $validated['graduation_session'])
                : null,
            'cgpa' => isset($validated['cgpa']) && $validated['cgpa'] !== ''
                ? round((float) $validated['cgpa'], 2)
                : null,
            'academic_record' => trim((string) $validated['academic_record']),
            'conduct' => trim((string) $validated['conduct']),
            'testimonial_comment' => trim((string) $validated['testimonial_comment']),
        ]);

        return back()->with('success', "Updated student profile for {$student->exam_number}.");
    }

    public function cgpaTemplate(Program $program, StudentCgpaImportService $importer): HttpResponse
    {
        $csv = $importer->buildTemplateCsv($program);
        $filename = strtolower($program->cadre_code).'-student-cgpa-template.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function previewCgpaImport(Request $request, StudentCgpaImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'default_session' => ['nullable', 'string', 'max:50'],
            'file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $program = Program::query()->with('gradingSystem.bands')->findOrFail((int) $validated['program_id']);

        try {
            $preview = $importer->preview(
                $program,
                $request->file('file'),
                $user->id,
                isset($validated['default_session']) ? (string) $validated['default_session'] : null,
            );
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'file' => $exception->getMessage(),
            ]);
        }

        return redirect()
            ->route('admin.students.index')
            ->with('student_cgpa_import_preview', $preview);
    }

    public function commitCgpaImport(Request $request, StudentCgpaImportService $importer): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'uuid'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        try {
            $summary = $importer->commit($request->string('token')->toString(), $user->id);
        } catch (RuntimeException $exception) {
            return redirect()
                ->route('admin.students.index')
                ->withErrors(['file' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.students.index')
            ->with('success', "Updated {$summary['imported_count']} student CGPA record(s) ({$summary['passed_count']} passed, {$summary['failed_count']} failed).");
    }
}
