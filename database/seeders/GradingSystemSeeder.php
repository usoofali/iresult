<?php

namespace Database\Seeders;

use App\Models\GradingBand;
use App\Models\GradingSystem;
use App\Models\Program;
use Illuminate\Database\Seeder;

class GradingSystemSeeder extends Seeder
{
    public function run(): void
    {
        $fourPoint = GradingSystem::query()->updateOrCreate(
            ['name' => 'NBTE / College 4.00 Scale'],
            [
                'scale_max' => 4.00,
                'description' => 'Standard 4.00 CGPA classification (Distinction, Upper Credit, Lower Credit, Pass, Fail).',
                'is_default' => true,
            ],
        );

        $fourPointBands = [
            ['min_cgpa' => 3.50, 'max_cgpa' => 4.00, 'classification' => 'Distinction', 'is_passing' => true, 'sort_order' => 1],
            ['min_cgpa' => 3.00, 'max_cgpa' => 3.49, 'classification' => 'Upper Credit', 'is_passing' => true, 'sort_order' => 2],
            ['min_cgpa' => 2.50, 'max_cgpa' => 2.99, 'classification' => 'Lower Credit', 'is_passing' => true, 'sort_order' => 3],
            ['min_cgpa' => 2.00, 'max_cgpa' => 2.49, 'classification' => 'Pass', 'is_passing' => true, 'sort_order' => 4],
            ['min_cgpa' => 0.00, 'max_cgpa' => 1.99, 'classification' => 'Fail', 'is_passing' => false, 'sort_order' => 5],
        ];

        $this->syncBands($fourPoint, $fourPointBands);

        $fivePoint = GradingSystem::query()->updateOrCreate(
            ['name' => 'College 5.00 Point Scale'],
            [
                'scale_max' => 5.00,
                'description' => '5.00 CGPA scale for diploma and degree-affiliated programmes.',
                'is_default' => false,
            ],
        );

        $fivePointBands = [
            ['min_cgpa' => 4.50, 'max_cgpa' => 5.00, 'classification' => 'Distinction', 'is_passing' => true, 'sort_order' => 1],
            ['min_cgpa' => 3.50, 'max_cgpa' => 4.49, 'classification' => 'Upper Credit', 'is_passing' => true, 'sort_order' => 2],
            ['min_cgpa' => 2.40, 'max_cgpa' => 3.49, 'classification' => 'Lower Credit', 'is_passing' => true, 'sort_order' => 3],
            ['min_cgpa' => 1.50, 'max_cgpa' => 2.39, 'classification' => 'Pass', 'is_passing' => true, 'sort_order' => 4],
            ['min_cgpa' => 0.00, 'max_cgpa' => 1.49, 'classification' => 'Fail', 'is_passing' => false, 'sort_order' => 5],
        ];

        $this->syncBands($fivePoint, $fivePointBands);

        Program::query()
            ->whereNull('grading_system_id')
            ->update(['grading_system_id' => $fourPoint->id]);
    }

    /**
     * @param  list<array{min_cgpa: float, max_cgpa: float, classification: string, is_passing: bool, sort_order: int}>  $bands
     */
    private function syncBands(GradingSystem $system, array $bands): void
    {
        if ($system->bands()->exists()) {
            return;
        }

        foreach ($bands as $band) {
            GradingBand::query()->create([
                'grading_system_id' => $system->id,
                ...$band,
            ]);
        }
    }
}
