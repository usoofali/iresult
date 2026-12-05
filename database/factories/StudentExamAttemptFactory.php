<?php

namespace Database\Factories;

use App\Models\ExamDiet;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentExamAttempt>
 */
class StudentExamAttemptFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'exam_diet_id' => ExamDiet::factory(),
            'attempt_number' => 1,
            'sub_total' => null,
            'sub_total_pct' => null,
            'total_pct' => 65.00,
            'overall_status' => 'PASS',
            'overall_remark' => 'Pass',
            'referred_or_carryover_items' => null,
            'is_passed' => true,
            'raw_import_row_json' => null,
        ];
    }

    public function referred(): static
    {
        return $this->state(fn (array $attributes): array => [
            'overall_status' => 'REFER',
            'overall_remark' => 'Refer',
            'referred_or_carryover_items' => 'P1',
            'is_passed' => false,
        ]);
    }
}
