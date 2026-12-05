<?php

use App\Models\InstitutionSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('guests and exam officers cannot access system settings', function (): void {
    $this->get(route('admin.settings.edit'))->assertRedirect(route('admin.login'));

    $officer = User::factory()->examOfficer()->create();

    $this->actingAs($officer)
        ->get(route('admin.settings.edit'))
        ->assertForbidden();

    $this->actingAs($officer)
        ->post(route('admin.settings.update'), [
            'institution_name' => 'Unauthorized College',
            'institution_short_name' => 'UC',
            'address' => 'Nowhere',
            'primary_color' => '#000000',
        ])
        ->assertForbidden();
});

test('admin can update institution name, address, and logo and changes propagate across portals', function (): void {
    Storage::fake('public');
    InstitutionSetting::clearCache();

    $admin = User::factory()->admin()->create();

    $logo = UploadedFile::fake()->image('college-crest.png', 200, 200);

    $this->actingAs($admin)
        ->post(route('admin.settings.update'), [
            'institution_name' => 'College of Health Sciences, Kano',
            'institution_short_name' => 'CHS Kano',
            'address' => 'Plot 12, Bayero Road, Kano',
            'primary_color' => '#1e3a8a',
            'email' => 'exams@chskano.edu.ng',
            'logo' => $logo,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $setting = InstitutionSetting::query()->firstOrFail();
    expect($setting->institution_name)->toBe('College of Health Sciences, Kano');
    expect($setting->institution_short_name)->toBe('CHS Kano');
    expect($setting->address)->toBe('Plot 12, Bayero Road, Kano');
    expect($setting->logo_path)->toStartWith('/storage/institution/');

    // Shared across public student portal and staff login (even when cached)
    InstitutionSetting::currentData();
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('College of Health Sciences, Kano')
        ->assertSee('Plot 12, Bayero Road, Kano');

    auth()->logout();

    $this->get(route('admin.login'))
        ->assertOk()
        ->assertSee('College of Health Sciences, Kano');
});
