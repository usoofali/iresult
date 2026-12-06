<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\PinStatus;
use App\Models\ExamDiet;
use App\Models\PaymentOrder;
use App\Models\ResultPin;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class PinIssuanceService
{
    public function generateRandomPin(int $length = 5): string
    {
        if ($length < 5 || $length > 8) {
            throw new InvalidArgumentException('PIN length must be between 5 and 8 digits.');
        }

        $min = (int) ('1'.str_repeat('0', $length - 1));
        $max = (int) str_repeat('9', $length);

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $candidate = (string) random_int($min, $max);
            if (! $this->isWeakPin($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to generate a non-weak random PIN.');
    }

    private function generateUniquePinForStudent(int $studentId, int $length): string
    {
        $existingPins = ResultPin::query()
            ->where('student_id', $studentId)
            ->where('status', '!=', PinStatus::Revoked->value)
            ->get();

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $candidate = $this->generateRandomPin($length);
            $collides = $existingPins->contains(
                static fn (ResultPin $pin): bool => $pin->matchesPlainPin($candidate),
            );

            if (! $collides) {
                return $candidate;
            }
        }

        return $this->generateRandomPin($length);
    }

    public function isWeakPin(string $pin): bool
    {
        if (preg_match('/^(\d)\1+$/', $pin) === 1) {
            return true;
        }

        if (str_contains('01234567890', $pin) || str_contains('98765432109', $pin)) {
            return true;
        }

        if (strlen($pin) >= 4 && preg_match('/^(\d{2})\1+$/', $pin) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Bulk-generate PINs for all students with an attempt in the given exam diet.
     *
     * @return array{generated: int, skipped_existing: int, batch_reference: string}
     */
    public function issueBulkForExamDiet(
        ExamDiet $examDiet,
        ?User $issuer = null,
        int $length = 5,
        bool $onlyMissing = true,
        ?int $maxUses = null,
    ): array {
        $batchReference = sprintf(
            'BATCH-%d-%s-%s',
            $examDiet->exam_year,
            now()->format('YmdHis'),
            Str::upper(Str::random(4)),
        );

        $studentIds = $examDiet->examAttempts()
            ->pluck('student_id')
            ->unique()
            ->values();

        $generated = 0;
        $skippedExisting = 0;

        DB::transaction(function () use (
            $studentIds,
            $examDiet,
            $issuer,
            $length,
            $onlyMissing,
            $maxUses,
            $batchReference,
            &$generated,
            &$skippedExisting,
        ): void {
            foreach ($studentIds as $studentId) {
                $existingActive = ResultPin::query()
                    ->where('student_id', $studentId)
                    ->where('exam_diet_id', $examDiet->id)
                    ->where('status', '!=', PinStatus::Revoked->value)
                    ->exists();

                if ($existingActive && $onlyMissing) {
                    $skippedExisting++;

                    continue;
                }

                if ($existingActive) {
                    ResultPin::query()
                        ->where('student_id', $studentId)
                        ->where('exam_diet_id', $examDiet->id)
                        ->where('status', '!=', PinStatus::Revoked->value)
                        ->update(['status' => PinStatus::Revoked->value]);
                }

                $plainPin = $this->generateUniquePinForStudent((int) $studentId, $length);

                ResultPin::query()->create([
                    'student_id' => $studentId,
                    'exam_diet_id' => $examDiet->id,
                    'pin_code_encrypted' => $plainPin,
                    'pin_lookup_hash' => ResultPin::hashPin($plainPin),
                    'batch_reference' => $batchReference,
                    'status' => PinStatus::Active,
                    'usage_count' => 0,
                    'max_uses' => $maxUses,
                    'issued_by' => $issuer?->id,
                ]);

                $generated++;
            }
        });

        return [
            'generated' => $generated,
            'skipped_existing' => $skippedExisting,
            'batch_reference' => $batchReference,
        ];
    }

    public function resetStudentPin(
        Student $student,
        ExamDiet $examDiet,
        ?User $issuer = null,
        int $length = 5,
        ?int $maxUses = null,
    ): ResultPin {
        return DB::transaction(function () use ($student, $examDiet, $issuer, $length, $maxUses): ResultPin {
            ResultPin::query()
                ->where('student_id', $student->id)
                ->where('exam_diet_id', $examDiet->id)
                ->where('status', '!=', PinStatus::Revoked->value)
                ->update(['status' => PinStatus::Revoked->value]);

            $plainPin = $this->generateUniquePinForStudent($student->id, $length);

            return ResultPin::query()->create([
                'student_id' => $student->id,
                'exam_diet_id' => $examDiet->id,
                'pin_code_encrypted' => $plainPin,
                'pin_lookup_hash' => ResultPin::hashPin($plainPin),
                'batch_reference' => 'RESET-'.now()->format('YmdHis'),
                'status' => PinStatus::Active,
                'usage_count' => 0,
                'max_uses' => $maxUses,
                'issued_by' => $issuer?->id,
            ]);
        });
    }

    public function revokePin(ResultPin $pin): void
    {
        $pin->update(['status' => PinStatus::Revoked]);
    }

    public function issueFromPaidOrder(PaymentOrder $order, int $length = 6, ?int $maxUses = null): ResultPin
    {
        if ($order->status !== PaymentStatus::Paid) {
            throw new RuntimeException('Cannot issue a PIN for an unpaid payment order.');
        }

        $existing = ResultPin::query()
            ->where('payment_order_id', $order->id)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $plainPin = $this->generateUniquePinForStudent($order->student_id, $length);

        return ResultPin::query()->create([
            'student_id' => $order->student_id,
            'exam_diet_id' => $order->exam_diet_id,
            'pin_code_encrypted' => $plainPin,
            'pin_lookup_hash' => ResultPin::hashPin($plainPin),
            'batch_reference' => 'ONLINE-'.$order->reference,
            'status' => PinStatus::Active,
            'usage_count' => 0,
            'max_uses' => $maxUses,
            'payment_order_id' => $order->id,
        ]);
    }
}
