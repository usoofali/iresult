<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to admin login when accessing admin dashboard', function (): void {
    $this->get(route('admin.dashboard'))
        ->assertRedirect(route('admin.login'));
});

test('admin login page renders for guests', function (): void {
    $this->get(route('admin.login'))
        ->assertOk();
});

test('active admin can authenticate and view dashboard', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'admin@cshtgusau.edu.ng',
        'password' => 'SecretPass123!',
    ]);

    $response = $this->post(route('admin.login.store'), [
        'email' => 'admin@cshtgusau.edu.ng',
        'password' => 'SecretPass123!',
    ]);

    $response->assertRedirect(route('admin.dashboard'));
    $this->assertAuthenticatedAs($admin);

    $this->get(route('admin.dashboard'))
        ->assertOk();
});

test('active exam officer can authenticate and access dashboard', function (): void {
    $officer = User::factory()->examOfficer()->create([
        'email' => 'officer@cshtgusau.edu.ng',
        'password' => 'SecretPass123!',
    ]);

    $this->post(route('admin.login.store'), [
        'email' => 'officer@cshtgusau.edu.ng',
        'password' => 'SecretPass123!',
    ])->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($officer);
    expect($officer->role)->toBe(UserRole::ExamOfficer);
    expect($officer->canAccessAdminPortal())->toBeTrue();
});

test('inactive staff member cannot sign in', function (): void {
    User::factory()->admin()->inactive()->create([
        'email' => 'inactive@cshtgusau.edu.ng',
        'password' => 'SecretPass123!',
    ]);

    $response = $this->from(route('admin.login'))->post(route('admin.login.store'), [
        'email' => 'inactive@cshtgusau.edu.ng',
        'password' => 'SecretPass123!',
    ]);

    $response->assertRedirect(route('admin.login'));
    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('invalid credentials fail authentication', function (): void {
    User::factory()->admin()->create([
        'email' => 'admin@cshtgusau.edu.ng',
        'password' => 'SecretPass123!',
    ]);

    $this->from(route('admin.login'))
        ->post(route('admin.login.store'), [
            'email' => 'admin@cshtgusau.edu.ng',
            'password' => 'WrongPassword!',
        ])
        ->assertRedirect(route('admin.login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('authenticated staff member can sign out', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.logout'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest();
});

test('admin login is rate limited after five failed attempts', function (): void {
    User::factory()->admin()->create([
        'email' => 'ratelimit@cshtgusau.edu.ng',
        'password' => 'SecretPass123!',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('admin.login.store'), [
            'email' => 'ratelimit@cshtgusau.edu.ng',
            'password' => 'WrongPassword!',
        ])->assertSessionHasErrors('email');
    }

    $this->post(route('admin.login.store'), [
        'email' => 'ratelimit@cshtgusau.edu.ng',
        'password' => 'WrongPassword!',
    ])->assertStatus(429);
});
