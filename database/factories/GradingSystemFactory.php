<?php

namespace Database\Factories;

use App\Models\GradingSystem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradingSystem>
 */
class GradingSystemFactory extends Factory
{
    protected $model = GradingSystem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Scale '.$this->faker->unique()->numerify('###'),
            'scale_max' => 4.00,
            'description' => 'Standard 4.00 CGPA grading scale',
            'is_default' => false,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (GradingSystem $system): void {
            if ($system->bands()->exists()) {
                return;
            }

            $bands = [
                ['min_cgpa' => 3.50, 'max_cgpa' => 4.00, 'classification' => 'Distinction', 'is_passing' => true, 'sort_order' => 1],
                ['min_cgpa' => 3.00, 'max_cgpa' => 3.49, 'classification' => 'Upper Credit', 'is_passing' => true, 'sort_order' => 2],
                ['min_cgpa' => 2.50, 'max_cgpa' => 2.99, 'classification' => 'Lower Credit', 'is_passing' => true, 'sort_order' => 3],
                ['min_cgpa' => 2.00, 'max_cgpa' => 2.49, 'classification' => 'Pass', 'is_passing' => true, 'sort_order' => 4],
                ['min_cgpa' => 0.00, 'max_cgpa' => 1.99, 'classification' => 'Fail', 'is_passing' => false, 'sort_order' => 5],
            ];

            $system->bands()->createMany($bands);
        });
    }
}
