<?php

namespace App\Models;

use App\Enums\ExamType;
use Database\Factories\ExamDietFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $regulatory_body_id
 * @property int|null $program_id
 * @property string $title
 * @property int $exam_year
 * @property string|null $exam_period
 * @property ExamType $exam_type
 * @property bool $is_published
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'regulatory_body_id',
    'program_id',
    'title',
    'exam_year',
    'exam_period',
    'exam_type',
    'is_published',
    'published_at',
])]
class ExamDiet extends Model
{
    /** @use HasFactory<ExamDietFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'exam_year' => 'integer',
            'exam_type' => ExamType::class,
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RegulatoryBody, $this>
     */
    public function regulatoryBody(): BelongsTo
    {
        return $this->belongsTo(RegulatoryBody::class);
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return HasMany<StudentExamAttempt, $this>
     */
    public function examAttempts(): HasMany
    {
        return $this->hasMany(StudentExamAttempt::class);
    }

    /**
     * @return HasMany<ResultPin, $this>
     */
    public function resultPins(): HasMany
    {
        return $this->hasMany(ResultPin::class);
    }

    /**
     * @return HasMany<PaymentOrder, $this>
     */
    public function paymentOrders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }
}
