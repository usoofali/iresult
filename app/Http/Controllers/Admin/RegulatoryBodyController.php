<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RegulatoryBody;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class RegulatoryBodyController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('regulatory_bodies', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['required', 'string', 'max:50'],
            'default_exam_title' => ['nullable', 'string', 'max:255'],
            'primary_color' => ['required', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
            'seal_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $sealPath = null;
        $uploadedSeal = $request->file('seal_image');
        if ($uploadedSeal !== null) {
            $stored = $uploadedSeal->store('seals', 'public');
            if (is_string($stored)) {
                $sealPath = Storage::url($stored);
            }
        }

        RegulatoryBody::query()->create([
            'code' => strtoupper(trim((string) $validated['code'])),
            'name' => trim((string) $validated['name']),
            'short_name' => trim((string) $validated['short_name']),
            'default_exam_title' => $validated['default_exam_title'] ?? null,
            'primary_color' => $validated['primary_color'],
            'seal_image_path' => $sealPath,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return back()->with('success', 'Regulatory body created successfully.');
    }

    public function update(Request $request, RegulatoryBody $regulatoryBody): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('regulatory_bodies', 'code')->ignore($regulatoryBody->id)],
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['required', 'string', 'max:50'],
            'default_exam_title' => ['nullable', 'string', 'max:255'],
            'primary_color' => ['required', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
            'seal_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_seal_image' => ['sometimes', 'boolean'],
        ]);

        $sealPath = $regulatoryBody->seal_image_path;
        if ($request->boolean('remove_seal_image')) {
            $sealPath = null;
        }

        $uploadedSeal = $request->file('seal_image');
        if ($uploadedSeal !== null) {
            $stored = $uploadedSeal->store('seals', 'public');
            if (is_string($stored)) {
                $sealPath = Storage::url($stored);
            }
        }

        $regulatoryBody->update([
            'code' => strtoupper(trim((string) $validated['code'])),
            'name' => trim((string) $validated['name']),
            'short_name' => trim((string) $validated['short_name']),
            'default_exam_title' => $validated['default_exam_title'] ?? null,
            'primary_color' => $validated['primary_color'],
            'seal_image_path' => $sealPath,
            'is_active' => (bool) ($validated['is_active'] ?? $regulatoryBody->is_active),
        ]);

        return back()->with('success', 'Regulatory body updated successfully.');
    }

    public function destroy(RegulatoryBody $regulatoryBody): RedirectResponse
    {
        if ($regulatoryBody->programs()->exists()) {
            $message = 'Cannot delete a regulatory body that already has programmes.';

            return back()
                ->with('error', $message)
                ->withErrors(['regulatory_body' => $message]);
        }

        $regulatoryBody->delete();

        return back()->with('success', 'Regulatory body deleted.');
    }
}
