<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GradingSystem;
use App\Models\Program;
use App\Models\QualifyingResult;
use App\Services\QualifyingImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class QualifyingResultController extends Controller
{
    public function index(Request $request): Response
    {
        $programId = $request->integer('program_id');
        $sessionFilter = $request->string('graduation_session')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $programs = Program::query()
            ->with([
                'regulatoryBody:id,code',
                'gradingSystem:id,name,scale_max',
            ])
            ->orderBy('name')
            ->get(['id', 'regulatory_body_id', 'grading_system_id', 'name', 'department_name', 'cadre_code']);

        $gradingSystems = GradingSystem::query()
            ->with('bands')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $sessions = QualifyingResult::query()
            ->select('graduation_session')
            ->distinct()
            ->orderByDesc('graduation_session')
            ->pluck('graduation_session');

        $results = QualifyingResult::query()
            ->with([
                'student:id,exam_number,matric_number,full_name,passport_path',
                'program:id,regulatory_body_id,name,cadre_code',
                'program.regulatoryBody:id,code',
                'gradingSystem:id,name,scale_max',
            ])
            ->when($programId > 0, fn (Builder $q): Builder => $q->where('program_id', $programId))
            ->when($sessionFilter !== '', fn (Builder $q): Builder => $q->where('graduation_session', $sessionFilter))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $inner) use ($search): void {
                    $inner->where('matric_number', 'like', "%{$search}%")
                        ->orWhereHas('student', function (Builder $studentQ) use ($search): void {
                            $studentQ->where('full_name', 'like', "%{$search}%")
                                ->orWhere('exam_number', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('graduation_session')
            ->orderBy('matric_number')
            ->paginate(30)
            ->withQueryString()
            ->through(static fn (QualifyingResult $row): array => [
                'id' => $row->id,
                'matric_number' => $row->matric_number,
                'exam_number' => $row->student?->exam_number,
                'full_name' => $row->student?->full_name,
                'has_passport' => $row->student?->passport_path !== null,
                'program_name' => $row->program?->name,
                'cadre_code' => $row->program?->cadre_code,
                'body_code' => $row->program?->regulatoryBody?->code,
                'grading_system_name' => $row->gradingSystem?->name,
                'scale_max' => $row->gradingSystem !== null ? (float) $row->gradingSystem->scale_max : 4.0,
                'graduation_session' => $row->graduation_session,
                'cgpa' => (float) $row->cgpa,
                'classification' => $row->classification,
                'is_passed' => $row->is_passed,
                'remarks' => $row->remarks,
            ]);

        return Inertia::render('admin/QualifyingResults', [
            'programs' => $programs,
            'gradingSystems' => $gradingSystems,
            'sessions' => $sessions,
            'results' => $results,
            'filters' => [
                'program_id' => $programId > 0 ? $programId : null,
                'graduation_session' => $sessionFilter !== '' ? $sessionFilter : null,
                'search' => $search !== '' ? $search : null,
            ],
            'preview' => $request->session()->get('qualifying_import_preview'),
        ]);
    }

    public function template(Program $program, QualifyingImportService $importer): HttpResponse
    {
        $csv = $importer->buildTemplateCsv($program);
        $filename = strtolower($program->cadre_code).'-qualifying-template.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function storeSingle(Request $request, QualifyingImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'grading_system_id' => ['nullable', 'integer', 'exists:grading_systems,id'],
            'matric_number' => ['required', 'string', 'max:100'],
            'full_name' => ['required', 'string', 'max:255'],
            'cgpa' => ['required', 'numeric', 'min:0', 'max:10'],
            'graduation_session' => ['required', 'string', 'max:50'],
            'exam_number' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $program = Program::query()->with('gradingSystem')->findOrFail((int) $validated['program_id']);
        $gradingSystem = $this->resolveGradingSystem($program, $validated['grading_system_id'] ?? null);
        if ($gradingSystem === null) {
            return back()->withErrors([
                'grading_system_id' => 'Please select or assign a CGPA Grading System for this programme first.',
            ]);
        }

        try {
            $result = $importer->upsertSingle(
                $program,
                $gradingSystem,
                (string) $validated['matric_number'],
                (string) $validated['full_name'],
                (float) $validated['cgpa'],
                (string) $validated['graduation_session'],
                isset($validated['exam_number']) ? (string) $validated['exam_number'] : null,
                isset($validated['remarks']) ? (string) $validated['remarks'] : null,
            );
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'cgpa' => $exception->getMessage(),
            ]);
        }

        return redirect()
            ->route('admin.qualifying-results.index')
            ->with('success', "Saved qualifying result for {$result->matric_number} ({$result->classification}).");
    }

    public function preview(Request $request, QualifyingImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'grading_system_id' => ['nullable', 'integer', 'exists:grading_systems,id'],
            'default_session' => ['nullable', 'string', 'max:50'],
            'file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $program = Program::query()->with('gradingSystem')->findOrFail((int) $validated['program_id']);
        $gradingSystem = $this->resolveGradingSystem($program, $validated['grading_system_id'] ?? null);
        if ($gradingSystem === null) {
            return back()->withErrors([
                'grading_system_id' => 'Please assign or select a CGPA Grading System before importing.',
            ]);
        }

        try {
            $preview = $importer->preview(
                $program,
                $gradingSystem,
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
            ->route('admin.qualifying-results.index')
            ->with('qualifying_import_preview', $preview);
    }

    public function commit(Request $request, QualifyingImportService $importer): RedirectResponse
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
                ->route('admin.qualifying-results.index')
                ->withErrors(['file' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.qualifying-results.index')
            ->with('success', "Imported {$summary['imported_count']} qualifying record(s) ({$summary['passed_count']} passed, {$summary['failed_count']} failed).");
    }

    public function destroy(QualifyingResult $qualifyingResult): RedirectResponse
    {
        $qualifyingResult->delete();

        return back()->with('success', 'Qualifying result deleted.');
    }

    private function resolveGradingSystem(Program $program, mixed $overrideId): ?GradingSystem
    {
        if ($overrideId !== null && (int) $overrideId > 0) {
            return GradingSystem::query()->with('bands')->find((int) $overrideId);
        }

        if ($program->gradingSystem !== null) {
            return $program->gradingSystem->loadMissing('bands');
        }

        return GradingSystem::query()->with('bands')->where('is_default', true)->first();
    }
}
