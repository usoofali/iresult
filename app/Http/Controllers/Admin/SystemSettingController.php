<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InstitutionSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('manage-system');

        $setting = InstitutionSetting::query()->first();

        return Inertia::render('admin/SystemSettings', [
            'settings' => ($setting ?? new InstitutionSetting(InstitutionSetting::defaults()))->toSharedArray(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-system');

        $validated = $request->validate([
            'institution_name' => ['required', 'string', 'max:255'],
            'institution_short_name' => ['required', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:500'],
            'primary_color' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'website' => ['nullable', 'string', 'max:255'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'reset_logo' => ['sometimes', 'boolean'],
        ]);

        $setting = InstitutionSetting::query()->first() ?? new InstitutionSetting(InstitutionSetting::defaults());
        $logoPath = $setting->logo_path ?: InstitutionSetting::defaults()['logo_path'];

        if ($request->boolean('reset_logo')) {
            $logoPath = InstitutionSetting::defaults()['logo_path'];
        }

        $uploadedLogo = $request->file('logo');
        if ($uploadedLogo !== null) {
            $stored = $uploadedLogo->store('institution', 'public');
            if (is_string($stored)) {
                $logoPath = Storage::url($stored);
            }
        }

        $setting->fill([
            'institution_name' => trim((string) $validated['institution_name']),
            'institution_short_name' => trim((string) $validated['institution_short_name']),
            'address' => trim((string) $validated['address']),
            'logo_path' => $logoPath,
            'primary_color' => trim((string) $validated['primary_color']),
            'email' => isset($validated['email']) && trim((string) $validated['email']) !== '' ? trim((string) $validated['email']) : null,
            'phone' => isset($validated['phone']) && trim((string) $validated['phone']) !== '' ? trim((string) $validated['phone']) : null,
            'website' => isset($validated['website']) && trim((string) $validated['website']) !== '' ? trim((string) $validated['website']) : null,
            'footer_text' => isset($validated['footer_text']) && trim((string) $validated['footer_text']) !== ''
                ? trim((string) $validated['footer_text'])
                : trim((string) $validated['institution_name']),
        ]);
        $setting->save();

        InstitutionSetting::clearCache();

        return back()->with('success', 'Institution & system settings updated successfully.');
    }
}
