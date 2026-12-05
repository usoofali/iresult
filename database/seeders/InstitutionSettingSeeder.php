<?php

namespace Database\Seeders;

use App\Models\InstitutionSetting;
use Illuminate\Database\Seeder;

class InstitutionSettingSeeder extends Seeder
{
    public function run(): void
    {
        if (InstitutionSetting::query()->exists()) {
            return;
        }

        InstitutionSetting::query()->create(InstitutionSetting::defaults());
        InstitutionSetting::clearCache();
    }
}
