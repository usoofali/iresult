<?php

namespace App\Models;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use Database\Factories\PaymentOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $exam_diet_id
 * @property PaymentGateway $gateway
 * @property string $reference
 * @property int $amount_kobo
 * @property string $currency
 * @property PaymentStatus $status
 * @property array<string, mixed>|null $gateway_payload_json
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'student_id',
    'exam_diet_id',
    'gateway',
    'reference',
    'amount_kobo',
    'currency',
    'status',
    'gateway_payload_json',
    'paid_at',
])]
class PaymentOrder extends Model
{
    /** @use HasFactory<PaymentOrderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'amount_kobo' => 'integer',
            'status' => PaymentStatus::class,
            'gateway_payload_json' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<ExamDiet, $this>
     */
    public function examDiet(): BelongsTo
    {
        return $this->belongsTo(ExamDiet::class);
    }

    /**
     * @return HasOne<ResultPin, $this>
     */
    public function resultPin(): HasOne
    {
        return $this->hasOne(ResultPin::class);
    }
}
