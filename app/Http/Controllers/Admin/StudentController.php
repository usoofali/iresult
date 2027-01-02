<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\Student;
use App\Rules\AcademicSessionRule;
use App\Services\PassportImportService;
use App\Services\StudentCgpaImportService;
use App\Support\StudentEvaluationOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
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
            ->get(['id', 'regulatory_body_id', 'grading_system_id', 'name', 'department_name', 'cadre_code']);

        $qualifyingSessions = Student::query()
            ->whereNotNull('graduation_session')
            ->where('graduation_session', '!=', '')
            ->select('graduation_session')
            ->distinct()
            ->orderByDesc('graduation_session')
            ->pluck('graduation_session');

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
            'qualifyingSessions' => $qualifyingSessions,
            'evaluationOptions' => StudentEvaluationOptions::toFrontendArray(),
            'filters' => [
                'program_id' => $programId > 0 ? $programId : null,
                'search' => $search !== '' ? $search : null,
                'missing_passport' => $missingPassport,
                'missing_cgpa' => $missingCgpa,
            ],
            'cgpaImportPreview' => $request->session()->get('student_cgpa_import_preview'),
        ]);
    }

    public function store(Request $request, PassportImportService $passportImporter): RedirectResponse
    {
        $normalizedMatric = $request->filled('matric_number')
            ? Student::normalizeExamNumber($request->string('matric_number')->toString())
            : null;
        $normalizedExam = $request->filled('exam_number')
            ? Student::normalizeExamNumber($request->string('exam_number')->toString())
            : $normalizedMatric;

        $request->merge([
            'matric_number' => $normalizedMatric,
            'exam_number' => $normalizedExam,
        ]);

        $program = $request->integer('program_id') > 0
            ? Program::query()->with('gradingSystem.bands')->find($request->integer('program_id'))
            : null;
        $gradingSystem = $program?->gradingSystem;
        $maxCgpa = $gradingSystem !== null ? (float) $gradingSystem->scale_max : 10.0;

        $graduationYearRules = ['nullable', 'integer', 'digits:4', 'min:1990', 'max:2100'];
        if ($request->filled('entry_year')) {
            $graduationYearRules[] = 'gte:entry_year';
        }

        $validated = $request->validate([
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'full_name' => ['required', 'string', 'max:255'],
            'matric_number' => [
                'nullable',
                'required_without:exam_number',
                'string',
                'max:100',
                Rule::unique('students', 'matric_number'),
            ],
            'exam_number' => [
                'nullable',
                'required_without:matric_number',
                'string',
                'max:100',
                Rule::unique('students', 'exam_number'),
            ],
            'gender' => ['nullable', 'string', Rule::in(StudentEvaluationOptions::GENDERS)],
            'entry_year' => ['nullable', 'integer', 'digits:4', 'min:1990', 'max:2100'],
            'graduation_year' => $graduationYearRules,
            'graduation_session' => ['nullable', 'string', 'max:9', new AcademicSessionRule],
            'cgpa' => ['nullable', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/', 'min:0', 'max:'.$maxCgpa],
            'passport' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'academic_record' => ['nullable', 'string', Rule::in(StudentEvaluationOptions::allowedAcademicRecords())],
            'conduct' => ['nullable', 'string', Rule::in(StudentEvaluationOptions::allowedConducts())],
            'testimonial_comment' => ['nullable', 'string', Rule::in(StudentEvaluationOptions::allowedComments())],
            'print_qualifying' => ['nullable', 'boolean'],
        ]);

        if (isset($validated['cgpa']) && $validated['cgpa'] !== '' && $gradingSystem !== null) {
            $band = $gradingSystem->classifyCgpa((float) $validated['cgpa']);
            if ($band === null) {
                return back()->withErrors([
                    'cgpa' => "CGPA {$validated['cgpa']} does not fall into any configured band of [{$gradingSystem->name}].",
                ]);
            }
        }

        $academicRecord = isset($validated['academic_record']) && trim((string) $validated['academic_record']) !== ''
            ? trim((string) $validated['academic_record'])
            : StudentEvaluationOptions::DEFAULT_ACADEMIC_RECORD;
        $conduct = isset($validated['conduct']) && trim((string) $validated['conduct']) !== ''
            ? trim((string) $validated['conduct'])
            : StudentEvaluationOptions::DEFAULT_CONDUCT;
        $testimonialComment = isset($validated['testimonial_comment']) && trim((string) $validated['testimonial_comment']) !== ''
            ? trim((string) $validated['testimonial_comment'])
            : StudentEvaluationOptions::DEFAULT_COMMENT;

        try {
            $student = DB::transaction(function () use (
                $request,
                $validated,
                $academicRecord,
                $conduct,
                $testimonialComment,
                $passportImporter,
            ): Student {
                $student = Student::query()->create([
                    'program_id' => (int) $validated['program_id'],
                    'exam_number' => (string) ($validated['exam_number'] ?? $validated['matric_number']),
                    'matric_number' => isset($validated['matric_number']) && trim((string) $validated['matric_number']) !== ''
                        ? trim((string) $validated['matric_number'])
                        : null,
                    'full_name' => trim((string) $validated['full_name']),
                    'gender' => isset($validated['gender']) && trim((string) $validated['gender']) !== ''
                        ? trim((string) $validated['gender'])
                        : null,
                    'entry_year' => $validated['entry_year'] ?? null,
                    'graduation_year' => $validated['graduation_year'] ?? null,
                    'graduation_session' => isset($validated['graduation_session']) && trim((string) $validated['graduation_session']) !== ''
                        ? trim((string) $validated['graduation_session'])
                        : null,
                    'cgpa' => isset($validated['cgpa']) && $validated['cgpa'] !== ''
                        ? round((float) $validated['cgpa'], 2)
                        : null,
                    'academic_record' => $academicRecord,
                    'conduct' => $conduct,
                    'testimonial_comment' => $testimonialComment,
                ]);

                if ($request->hasFile('passport')) {
                    $passportImporter->importSingleForStudent($student, $request->file('passport'));
                }

                return $student;
            });
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'passport' => $exception->getMessage(),
            ]);
        }

        if ($request->boolean('print_qualifying') && $student->isEligibleForSchoolQualifying()) {
            return redirect()->route('admin.documents.qualifying.preview', $student);
        }

        return redirect()
            ->route('admin.students.index')
            ->with('success', "Created student record for {$student->full_name} ({$student->exam_number}).");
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

        $graduationYearRules = ['nullable', 'integer', 'digits:4', 'min:1990', 'max:2100'];
        if ($request->filled('entry_year')) {
            $graduationYearRules[] = 'gte:entry_year';
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'matric_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('students', 'matric_number')->ignore($student->id),
            ],
            'gender' => ['nullable', 'string', Rule::in(StudentEvaluationOptions::GENDERS)],
            'entry_year' => ['nullable', 'integer', 'digits:4', 'min:1990', 'max:2100'],
            'graduation_year' => $graduationYearRules,
            'graduation_session' => ['nullable', 'string', 'max:9', new AcademicSessionRule],
            'cgpa' => ['nullable', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/', 'min:0', 'max:'.$maxCgpa],
            'academic_record' => ['required', 'string', Rule::in(StudentEvaluationOptions::allowedAcademicRecords($student->academic_record))],
            'conduct' => ['required', 'string', Rule::in(StudentEvaluationOptions::allowedConducts($student->conduct))],
            'testimonial_comment' => ['required', 'string', Rule::in(StudentEvaluationOptions::allowedComments($student->testimonial_comment))],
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
