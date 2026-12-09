<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExamType;
use App\Http\Controllers\Controller;
use App\Models\ExamDiet;
use App\Models\RegulatoryBody;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExamDietController extends Controller
{
    public function index(): Response
    {
        $diets = ExamDiet::query()
            ->with(['regulatoryBody:id,code,name,short_name', 'program:id,name,cadre_code'])
            ->withCount(['examAttempts', 'resultPins'])
            ->orderByDesc('exam_year')
            ->orderByDesc('id')
            ->get();

        $bodies = RegulatoryBody::query()
            ->with(['programs:id,regulatory_body_id,name,cadre_code'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'short_name']);

        return Inertia::render('admin/ExamDiets', [
            'diets' => $diets,
            'bodies' => $bodies,
            'examTypes' => array_map(
                static fn (ExamType $type): array => [
                    'value' => $type->value,
                    'label' => ucfirst($type->value),
                ],
                ExamType::cases(),
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'regulatory_body_id' => ['required', 'integer', 'exists:regulatory_bodies,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'title' => ['required', 'string', 'max:255'],
            'exam_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'exam_period' => ['nullable', 'string', 'max:80'],
            'exam_type' => ['required', Rule::enum(ExamType::class)],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $isPublished = (bool) ($validated['is_published'] ?? false);

        ExamDiet::query()->create([
            'regulatory_body_id' => $validated['regulatory_body_id'],
            'program_id' => $validated['program_id'] ?? null,
            'title' => trim((string) $validated['title']),
            'exam_year' => (int) $validated['exam_year'],
            'exam_period' => $validated['exam_period'] ?? null,
            'exam_type' => $validated['exam_type'],
            'is_published' => $isPublished,
            'published_at' => $isPublished ? now() : null,
        ]);

        return back()->with('success', 'Exam diet created successfully.');
    }

    public function update(Request $request, ExamDiet $examDiet): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'exam_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'exam_period' => ['nullable', 'string', 'max:80'],
            'exam_type' => ['required', Rule::enum(ExamType::class)],
        ]);

        $examDiet->update([
            'title' => trim((string) $validated['title']),
            'exam_year' => (int) $validated['exam_year'],
            'exam_period' => $validated['exam_period'] ?? null,
            'exam_type' => $validated['exam_type'],
        ]);

        return back()->with('success', 'Exam diet updated successfully.');
    }

    public function togglePublish(ExamDiet $examDiet): RedirectResponse
    {
        $nextState = ! $examDiet->is_published;

        $examDiet->update([
            'is_published' => $nextState,
            'published_at' => $nextState ? ($examDiet->published_at ?? now()) : null,
        ]);

        return back()->with('success', $nextState ? 'Exam diet published.' : 'Exam diet unpublished.');
    }

    public function destroy(ExamDiet $examDiet): RedirectResponse
    {
        if ($examDiet->examAttempts()->exists()) {
            $message = 'Cannot delete an exam diet that already has imported student attempts.';

            return back()
                ->with('error', $message)
                ->withErrors(['exam_diet' => $message]);
        }

        $examDiet->delete();

        return back()->with('success', 'Exam diet deleted.');
    }
}
