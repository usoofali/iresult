<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Services\ResultImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class ResultImportController extends Controller
{
    public function index(Request $request): Response
    {
        $bodies = RegulatoryBody::query()
            ->with(['programs' => function ($query): void {
                $query->withCount('assessmentComponents')->orderBy('name');
            }])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'short_name']);

        $diets = ExamDiet::query()
            ->orderByDesc('exam_year')
            ->orderByDesc('id')
            ->get(['id', 'regulatory_body_id', 'program_id', 'title', 'exam_year', 'exam_type', 'is_published']);

        return Inertia::render('admin/ResultImports', [
            'bodies' => $bodies,
            'diets' => $diets,
            'preview' => $request->session()->get('import_preview'),
        ]);
    }

    public function template(Program $program, ResultImportService $importer): HttpResponse
    {
        $csv = $importer->buildTemplateCsv($program);
        $filename = strtolower($program->cadre_code).'-result-template.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function preview(Request $request, ResultImportService $importer): RedirectResponse
    {
        $request->validate([
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'exam_diet_id' => ['required', 'integer', 'exists:exam_diets,id'],
            'file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx'],
        ]);

        $program = Program::query()->findOrFail($request->integer('program_id'));
        $examDiet = ExamDiet::query()->findOrFail($request->integer('exam_diet_id'));

        if ($examDiet->regulatory_body_id !== $program->regulatory_body_id) {
            return back()->withErrors([
                'exam_diet_id' => 'Selected exam diet does not belong to the chosen programme regulatory body.',
            ]);
        }

        if ($examDiet->program_id !== null && $examDiet->program_id !== $program->id) {
            return back()->withErrors([
                'exam_diet_id' => 'Selected exam diet is scoped to a different programme.',
            ]);
        }

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        try {
            $preview = $importer->preview(
                $program,
                $examDiet,
                $request->file('file'),
                $user->id,
            );
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'file' => $exception->getMessage(),
            ]);
        }

        $preview['program_name'] = $program->name;
        $preview['exam_diet_title'] = $examDiet->title;

        return redirect()
            ->route('admin.result-imports.index')
            ->with('import_preview', $preview);
    }

    public function commit(Request $request, ResultImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'uuid'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        try {
            $result = $importer->commit((string) $validated['token'], $user->id);
        } catch (RuntimeException $exception) {
            return back()
                ->with('error', $exception->getMessage())
                ->withErrors(['token' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.result-imports.index')
            ->with(
                'success',
                "Imported {$result['imported_rows']} result rows ({$result['passed_count']} passed, {$result['non_passed_count']} refer/resit/repeat).",
            );
    }
}
