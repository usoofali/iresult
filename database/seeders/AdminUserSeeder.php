<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@cshtgusau.edu.ng'],
            [
                'name' => 'Portal Administrator',
                'password' => 'Admin@2026!',
                'role' => UserRole::Admin,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'examofficer@cshtgusau.edu.ng'],
            [
                'name' => 'Examination Officer',
                'password' => 'ExamOfficer@2026!',
                'role' => UserRole::ExamOfficer,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
    }
}
