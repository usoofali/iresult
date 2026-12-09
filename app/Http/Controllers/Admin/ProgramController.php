<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GradingMode;
use App\Http\Controllers\Controller;
use App\Models\Program;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProgramController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'regulatory_body_id' => ['required', 'integer', 'exists:regulatory_bodies,id'],
            'name' => ['required', 'string', 'max:255'],
            'department_name' => ['required', 'string', 'max:255'],
            'cadre_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('programs', 'cadre_code')->where(
                    fn ($query) => $query->where('regulatory_body_id', $request->integer('regulatory_body_id')),
                ),
            ],
            'grading_mode' => ['required', Rule::enum(GradingMode::class)],
            'grading_system_id' => ['nullable', 'integer', 'exists:grading_systems,id'],
            'pass_statuses' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        Program::query()->create([
            'regulatory_body_id' => $validated['regulatory_body_id'],
            'name' => trim((string) $validated['name']),
            'department_name' => trim((string) $validated['department_name']),
            'cadre_code' => strtoupper(trim((string) $validated['cadre_code'])),
            'grading_mode' => $validated['grading_mode'],
            'grading_system_id' => $validated['grading_system_id'] ?? null,
            'pass_statuses_json' => $this->parsePassStatuses((string) $validated['pass_statuses']),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return back()->with('success', 'Programme created successfully.');
    }

    public function update(Request $request, Program $program): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'department_name' => ['required', 'string', 'max:255'],
            'cadre_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('programs', 'cadre_code')
                    ->where(fn ($query) => $query->where('regulatory_body_id', $program->regulatory_body_id))
                    ->ignore($program->id),
            ],
            'grading_mode' => ['required', Rule::enum(GradingMode::class)],
            'grading_system_id' => ['nullable', 'integer', 'exists:grading_systems,id'],
            'pass_statuses' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $program->update([
            'name' => trim((string) $validated['name']),
            'department_name' => trim((string) $validated['department_name']),
            'cadre_code' => strtoupper(trim((string) $validated['cadre_code'])),
            'grading_mode' => $validated['grading_mode'],
            'grading_system_id' => array_key_exists('grading_system_id', $validated)
                ? $validated['grading_system_id']
                : $program->grading_system_id,
            'pass_statuses_json' => $this->parsePassStatuses((string) $validated['pass_statuses']),
            'is_active' => (bool) ($validated['is_active'] ?? $program->is_active),
        ]);

        return back()->with('success', 'Programme updated successfully.');
    }

    public function assignGradingSystem(Request $request, Program $program): RedirectResponse
    {
        $validated = $request->validate([
            'grading_system_id' => ['nullable', 'integer', 'exists:grading_systems,id'],
        ]);

        $program->update([
            'grading_system_id' => $validated['grading_system_id'] ?? null,
        ]);

        return back()->with('success', "Updated grading system for {$program->cadre_code}.");
    }

    public function destroy(Program $program): RedirectResponse
    {
        if ($program->students()->exists()) {
            $message = 'Cannot delete a programme that has enrolled students.';

            return back()
                ->with('error', $message)
                ->withErrors(['program' => $message]);
        }

        $program->delete();

        return back()->with('success', 'Programme deleted.');
    }

    /**
     * @return list<string>
     */
    private function parsePassStatuses(string $raw): array
    {
        $items = array_values(array_unique(array_filter(array_map(
            static fn (string $token): string => strtoupper(trim($token)),
            explode(',', $raw),
        ), static fn (string $token): bool => $token !== '')));

        return $items !== [] ? $items : ['PASS'];
    }
}
