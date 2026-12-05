<?php

namespace Database\Factories;

use App\Enums\ComponentType;
use App\Models\AssessmentComponent;
use App\Models\Program;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentComponent>
 */
class AssessmentComponentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'program_id' => Program::factory(),
            'code' => strtoupper(fake()->unique()->lexify('C???')),
            'title' => fake()->words(3, true),
            'component_type' => ComponentType::Paper,
            'max_score' => 100.00,
            'weight_pct' => null,
            'pass_mark' => 50.00,
            'credit_unit' => null,
            'sort_order' => 1,
        ];
    }
}
