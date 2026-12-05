<?php

namespace Database\Factories;

use App\Enums\ExamType;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamDiet>
 */
class ExamDietFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'regulatory_body_id' => RegulatoryBody::factory(),
            'program_id' => Program::factory(),
            'title' => '2026 Board Examination',
            'exam_year' => 2026,
            'exam_period' => 'July 2026',
            'exam_type' => ExamType::Regular,
            'is_published' => true,
            'published_at' => now(),
        ];
    }
}
