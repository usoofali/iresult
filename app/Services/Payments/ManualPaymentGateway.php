<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\ExamDiet;
use App\Models\PaymentOrder;
use App\Models\Student;
use Illuminate\Support\Str;

class ManualPaymentGateway implements PaymentGatewayInterface
{
    public function initializePayment(Student $student, ExamDiet $examDiet, int $amountKobo): array
    {
        $order = PaymentOrder::query()->create([
            'student_id' => $student->id,
            'exam_diet_id' => $examDiet->id,
            'gateway' => PaymentGateway::Manual,
            'reference' => 'MAN-'.Str::upper(Str::random(12)),
            'amount_kobo' => $amountKobo,
            'currency' => 'NGN',
            'status' => PaymentStatus::Pending,
            'gateway_payload_json' => null,
            'paid_at' => null,
        ]);

        return [
            'order' => $order,
            'checkout_url' => null,
        ];
    }

    public function verifyPayment(string $reference): PaymentOrder
    {
        $order = PaymentOrder::query()->where('reference', $reference)->firstOrFail();

        if ($order->status !== PaymentStatus::Paid) {
            $order->update([
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
            ]);
        }

        return $order->fresh() ?? $order;
    }

    public function verifyWebhookSignature(string $rawPayload, array $headers): bool
    {
        return true;
    }
}
