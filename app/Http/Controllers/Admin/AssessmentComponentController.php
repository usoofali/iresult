<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ComponentType;
use App\Http\Controllers\Controller;
use App\Models\AssessmentComponent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssessmentComponentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('assessment_components', 'code')->where(
                    fn ($query) => $query->where('program_id', $request->integer('program_id')),
                ),
            ],
            'title' => ['required', 'string', 'max:255'],
            'component_type' => ['required', Rule::enum(ComponentType::class)],
            'max_score' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'weight_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pass_mark' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'credit_unit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        AssessmentComponent::query()->create([
            'program_id' => $validated['program_id'],
            'code' => strtoupper(trim((string) $validated['code'])),
            'title' => trim((string) $validated['title']),
            'component_type' => $validated['component_type'],
            'max_score' => $validated['max_score'] ?? null,
            'weight_pct' => $validated['weight_pct'] ?? null,
            'pass_mark' => $validated['pass_mark'] ?? null,
            'credit_unit' => $validated['credit_unit'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return back()->with('success', 'Assessment component added.');
    }

    public function update(Request $request, AssessmentComponent $assessmentComponent): RedirectResponse
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('assessment_components', 'code')
                    ->where(fn ($query) => $query->where('program_id', $assessmentComponent->program_id))
                    ->ignore($assessmentComponent->id),
            ],
            'title' => ['required', 'string', 'max:255'],
            'component_type' => ['required', Rule::enum(ComponentType::class)],
            'max_score' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'weight_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pass_mark' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'credit_unit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $assessmentComponent->update([
            'code' => strtoupper(trim((string) $validated['code'])),
            'title' => trim((string) $validated['title']),
            'component_type' => $validated['component_type'],
            'max_score' => $validated['max_score'] ?? null,
            'weight_pct' => $validated['weight_pct'] ?? null,
            'pass_mark' => $validated['pass_mark'] ?? null,
            'credit_unit' => $validated['credit_unit'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? $assessmentComponent->sort_order),
        ]);

        return back()->with('success', 'Assessment component updated.');
    }

    public function destroy(AssessmentComponent $assessmentComponent): RedirectResponse
    {
        if ($assessmentComponent->componentResults()->exists()) {
            $message = 'Cannot delete a component that already has recorded student results.';

            return back()
                ->with('error', $message)
                ->withErrors(['component' => $message]);
        }

        $assessmentComponent->delete();

        return back()->with('success', 'Assessment component deleted.');
    }
}
