<?php

namespace Database\Factories;

use App\Models\AssessmentComponent;
use App\Models\StudentComponentResult;
use App\Models\StudentExamAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentComponentResult>
 */
class StudentComponentResultFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attempt_id' => StudentExamAttempt::factory(),
            'component_id' => AssessmentComponent::factory(),
            'raw_score' => 65.00,
            'weighted_pct' => null,
            'grade' => null,
            'status' => 'PASS',
            'custom_remark' => 'PASS',
        ];
    }
}
