<?php

namespace Database\Factories;

use App\Models\Program;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $examNumber = strtoupper(fake()->unique()->bothify('B/130/###/24'));

        return [
            'program_id' => Program::factory(),
            'exam_number' => $examNumber,
            'normalized_exam_number' => Student::normalizeForMatching($examNumber),
            'full_name' => strtoupper(fake()->name()),
            'gender' => fake()->randomElement(['Male', 'Female']),
            'entry_year' => 2023,
            'graduation_year' => 2026,
            'passport_path' => null,
            'academic_record' => 'Good',
            'conduct' => 'Good',
            'testimonial_comment' => 'Satisfactory',
        ];
    }
}
