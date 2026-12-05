<?php

namespace App\Models;

use App\Enums\PinStatus;
use Database\Factories\ResultPinFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $exam_diet_id
 * @property string $pin_code_encrypted
 * @property string $pin_lookup_hash
 * @property string|null $batch_reference
 * @property PinStatus $status
 * @property int $usage_count
 * @property int|null $max_uses
 * @property int|null $issued_by
 * @property int|null $payment_order_id
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'student_id',
    'exam_diet_id',
    'pin_code_encrypted',
    'pin_lookup_hash',
    'batch_reference',
    'status',
    'usage_count',
    'max_uses',
    'issued_by',
    'payment_order_id',
    'expires_at',
])]
#[Hidden(['pin_code_encrypted', 'pin_lookup_hash'])]
class ResultPin extends Model
{
    /** @use HasFactory<ResultPinFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => PinStatus::Active->value,
        'usage_count' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $pin): void {
            if ($pin->isDirty('pin_code_encrypted')) {
                $pin->pin_lookup_hash = self::hashPin($pin->pin_code_encrypted);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pin_code_encrypted' => 'encrypted',
            'status' => PinStatus::class,
            'usage_count' => 'integer',
            'max_uses' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public static function hashPin(string $plainPin): string
    {
        $key = (string) config('app.key');

        return hash_hmac('sha256', trim($plainPin), $key);
    }

    public function matchesPlainPin(string $plainPin): bool
    {
        return hash_equals($this->pin_lookup_hash, self::hashPin($plainPin));
    }

    public function isValidForVerification(): bool
    {
        if ($this->status === PinStatus::Revoked) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        if ($this->max_uses !== null && $this->usage_count >= $this->max_uses) {
            return false;
        }

        return true;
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
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<PaymentOrder, $this>
     */
    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query
            ->where('status', '!=', PinStatus::Revoked->value)
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->where(function (Builder $q): void {
                $q->whereNull('max_uses')->orWhereColumn('usage_count', '<', 'max_uses');
            });
    }
}
