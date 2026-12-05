<?php

namespace Database\Factories;

use App\Enums\PinStatus;
use App\Models\ExamDiet;
use App\Models\ResultPin;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultPin>
 */
class ResultPinFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $pin = (string) fake()->numberBetween(10000, 99999);

        return [
            'student_id' => Student::factory(),
            'exam_diet_id' => ExamDiet::factory(),
            'pin_code_encrypted' => $pin,
            'pin_lookup_hash' => ResultPin::hashPin($pin),
            'batch_reference' => 'BATCH-TEST',
            'status' => PinStatus::Active,
            'usage_count' => 0,
            'max_uses' => null,
            'issued_by' => null,
            'payment_order_id' => null,
            'expires_at' => null,
        ];
    }
}
