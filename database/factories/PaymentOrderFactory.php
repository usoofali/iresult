<?php

namespace Database\Factories;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\ExamDiet;
use App\Models\PaymentOrder;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentOrder>
 */
class PaymentOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'exam_diet_id' => ExamDiet::factory(),
            'gateway' => PaymentGateway::Manual,
            'reference' => 'PAY-'.Str::upper(Str::random(12)),
            'amount_kobo' => 100000,
            'currency' => 'NGN',
            'status' => PaymentStatus::Pending,
            'gateway_payload_json' => null,
            'paid_at' => null,
        ];
    }
}
