<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GradingBand;
use App\Models\GradingSystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GradingSystemController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        if (($bandError = $this->validateBands($validated['bands'], (float) $validated['scale_max'])) !== null) {
            return back()->withErrors(['bands' => $bandError]);
        }

        DB::transaction(function () use ($validated): void {
            if ($validated['is_default']) {
                GradingSystem::query()->update(['is_default' => false]);
            }

            $system = GradingSystem::query()->create([
                'name' => trim($validated['name']),
                'scale_max' => round((float) $validated['scale_max'], 2),
                'description' => $validated['description'] !== null ? trim($validated['description']) : null,
                'is_default' => $validated['is_default'],
            ]);

            $this->createBands($system, $validated['bands']);
        });

        return back()->with('success', 'Grading system created successfully.');
    }

    public function update(Request $request, GradingSystem $gradingSystem): RedirectResponse
    {
        $validated = $this->validatePayload($request, $gradingSystem->id);

        if (($bandError = $this->validateBands($validated['bands'], (float) $validated['scale_max'])) !== null) {
            return back()->withErrors(['bands' => $bandError]);
        }

        DB::transaction(function () use ($gradingSystem, $validated): void {
            if ($validated['is_default']) {
                GradingSystem::query()
                    ->where('id', '!=', $gradingSystem->id)
                    ->update(['is_default' => false]);
            }

            $gradingSystem->update([
                'name' => trim($validated['name']),
                'scale_max' => round((float) $validated['scale_max'], 2),
                'description' => $validated['description'] !== null ? trim($validated['description']) : null,
                'is_default' => $validated['is_default'],
            ]);

            $gradingSystem->bands()->delete();
            $this->createBands($gradingSystem, $validated['bands']);
        });

        return back()->with('success', 'Grading system updated successfully.');
    }

    public function destroy(GradingSystem $gradingSystem): RedirectResponse
    {
        if ($gradingSystem->programs()->exists()) {
            $message = 'Cannot delete a grading system that is currently assigned to one or more programmes.';

            return back()
                ->with('error', $message)
                ->withErrors(['grading_system' => $message]);
        }

        $gradingSystem->delete();

        return back()->with('success', 'Grading system deleted.');
    }

    /**
     * @return array{
     *     name: string,
     *     scale_max: numeric-string|float|int,
     *     description: string|null,
     *     is_default: bool,
     *     bands: list<array{min_cgpa: numeric-string|float|int, max_cgpa: numeric-string|float|int, classification: string, is_passing: bool}>
     * }
     */
    private function validatePayload(Request $request, ?int $ignoreId = null): array
    {
        /** @var array{
         *     name: string,
         *     scale_max: numeric-string|float|int,
         *     description?: string|null,
         *     is_default?: bool,
         *     bands: list<array{min_cgpa: numeric-string|float|int, max_cgpa: numeric-string|float|int, classification: string, is_passing?: bool}>
         * } $validated */
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('grading_systems', 'name')->ignore($ignoreId),
            ],
            'scale_max' => ['required', 'numeric', 'min:1', 'max:10'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_default' => ['sometimes', 'boolean'],
            'bands' => ['required', 'array', 'min:1', 'max:20'],
            'bands.*.min_cgpa' => ['required', 'numeric', 'min:0', 'max:10'],
            'bands.*.max_cgpa' => ['required', 'numeric', 'min:0', 'max:10'],
            'bands.*.classification' => ['required', 'string', 'max:80'],
            'bands.*.is_passing' => ['sometimes', 'boolean'],
        ]);

        $bands = array_map(static fn (array $band): array => [
            'min_cgpa' => $band['min_cgpa'],
            'max_cgpa' => $band['max_cgpa'],
            'classification' => trim($band['classification']),
            'is_passing' => (bool) ($band['is_passing'] ?? true),
        ], $validated['bands']);

        return [
            'name' => $validated['name'],
            'scale_max' => $validated['scale_max'],
            'description' => $validated['description'] ?? null,
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'bands' => $bands,
        ];
    }

    /**
     * @param  list<array{min_cgpa: numeric-string|float|int, max_cgpa: numeric-string|float|int, classification: string, is_passing: bool}>  $bands
     */
    private function validateBands(array $bands, float $scaleMax): ?string
    {
        $parsed = [];
        foreach ($bands as $index => $band) {
            $min = round((float) $band['min_cgpa'], 2);
            $max = round((float) $band['max_cgpa'], 2);
            if ($min > $max) {
                return 'Band #'.($index + 1).' has Minimum CGPA greater than Maximum CGPA.';
            }
            if ($max > round($scaleMax, 2)) {
                return 'Band #'.($index + 1)." Maximum CGPA ({$max}) exceeds scale maximum ({$scaleMax}).";
            }
            $parsed[] = ['min' => $min, 'max' => $max, 'label' => $band['classification']];
        }

        usort($parsed, static fn (array $a, array $b): int => $a['min'] <=> $b['min']);
        for ($i = 1; $i < count($parsed); $i++) {
            if ($parsed[$i]['min'] <= $parsed[$i - 1]['max']) {
                return "CGPA bands [{$parsed[$i - 1]['label']}] and [{$parsed[$i]['label']}] overlap.";
            }
        }

        return null;
    }

    /**
     * @param  list<array{min_cgpa: numeric-string|float|int, max_cgpa: numeric-string|float|int, classification: string, is_passing: bool}>  $bands
     */
    private function createBands(GradingSystem $system, array $bands): void
    {
        usort($bands, static fn (array $a, array $b): int => (float) $b['min_cgpa'] <=> (float) $a['min_cgpa']);

        foreach ($bands as $index => $band) {
            GradingBand::query()->create([
                'grading_system_id' => $system->id,
                'min_cgpa' => round((float) $band['min_cgpa'], 2),
                'max_cgpa' => round((float) $band['max_cgpa'], 2),
                'classification' => trim($band['classification']),
                'is_passing' => $band['is_passing'],
                'sort_order' => $index + 1,
            ]);
        }
    }
}
