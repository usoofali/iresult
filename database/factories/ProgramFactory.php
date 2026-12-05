<?php

namespace Database\Factories;

use App\Enums\GradingMode;
use App\Models\Program;
use App\Models\RegulatoryBody;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Program>
 */
class ProgramFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'regulatory_body_id' => RegulatoryBody::factory(),
            'name' => fake()->sentence(3),
            'department_name' => 'Department of '.fake()->word(),
            'cadre_code' => strtoupper(fake()->unique()->lexify('PRG???')),
            'grading_mode' => GradingMode::WeightedComponents,
            'pass_statuses_json' => ['PASS', 'CREDIT', 'DISTINCTION'],
            'statement_columns_config_json' => null,
            'is_active' => true,
        ];
    }
}
