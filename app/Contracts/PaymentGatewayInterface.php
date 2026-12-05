<?php

namespace App\Contracts;

use App\Models\ExamDiet;
use App\Models\PaymentOrder;
use App\Models\Student;

interface PaymentGatewayInterface
{
    /**
     * Initialize a payment order for a student's exam diet PIN purchase.
     *
     * @return array{order: PaymentOrder, checkout_url: string|null}
     */
    public function initializePayment(Student $student, ExamDiet $examDiet, int $amountKobo): array;

    /**
     * Verify a payment order against the gateway using its transaction reference.
     */
    public function verifyPayment(string $reference): PaymentOrder;

    /**
     * Verify authenticity of an incoming webhook signature/payload.
     *
     * @param  array<string, mixed>  $headers
     */
    public function verifyWebhookSignature(string $rawPayload, array $headers): bool;
}
