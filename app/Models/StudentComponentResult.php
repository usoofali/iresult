<?php

namespace App\Models;

use Database\Factories\StudentComponentResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $attempt_id
 * @property int $component_id
 * @property string|null $raw_score
 * @property string|null $weighted_pct
 * @property string|null $grade
 * @property string $status
 * @property string|null $custom_remark
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'attempt_id',
    'component_id',
    'raw_score',
    'weighted_pct',
    'grade',
    'status',
    'custom_remark',
])]
class StudentComponentResult extends Model
{
    /** @use HasFactory<StudentComponentResultFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'raw_score' => 'decimal:2',
            'weighted_pct' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<StudentExamAttempt, $this>
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(StudentExamAttempt::class, 'attempt_id');
    }

    /**
     * @return BelongsTo<AssessmentComponent, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(AssessmentComponent::class, 'component_id');
    }
}
