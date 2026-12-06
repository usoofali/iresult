<?php

namespace Database\Factories;

use App\Models\GradingSystem;
use App\Models\Program;
use App\Models\QualifyingResult;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QualifyingResult>
 */
class QualifyingResultFactory extends Factory
{
    protected $model = QualifyingResult::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'program_id' => Program::factory(),
            'grading_system_id' => GradingSystem::factory(),
            'matric_number' => strtoupper($this->faker->unique()->bothify('CSHT/##/###')),
            'graduation_session' => '2025/2026',
            'cgpa' => 3.65,
            'classification' => 'Distinction',
            'is_passed' => true,
            'remarks' => null,
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'cgpa' => 1.45,
            'classification' => 'Fail',
            'is_passed' => false,
        ]);
    }
}
