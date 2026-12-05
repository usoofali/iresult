<?php

namespace App\Models;

use Database\Factories\StudentExamAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $exam_diet_id
 * @property int $attempt_number
 * @property string|null $sub_total
 * @property string|null $sub_total_pct
 * @property string|null $total_pct
 * @property string $overall_status
 * @property string|null $overall_remark
 * @property string|null $referred_or_carryover_items
 * @property bool $is_passed
 * @property array<string, mixed>|null $raw_import_row_json
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'student_id',
    'exam_diet_id',
    'attempt_number',
    'sub_total',
    'sub_total_pct',
    'total_pct',
    'overall_status',
    'overall_remark',
    'referred_or_carryover_items',
    'is_passed',
    'raw_import_row_json',
])]
class StudentExamAttempt extends Model
{
    /** @use HasFactory<StudentExamAttemptFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'sub_total' => 'decimal:2',
            'sub_total_pct' => 'decimal:2',
            'total_pct' => 'decimal:2',
            'is_passed' => 'boolean',
            'raw_import_row_json' => 'array',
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
     * @return HasMany<StudentComponentResult, $this>
     */
    public function componentResults(): HasMany
    {
        return $this->hasMany(StudentComponentResult::class, 'attempt_id');
    }

    /**
     * @return HasMany<IssuedDocument, $this>
     */
    public function issuedDocuments(): HasMany
    {
        return $this->hasMany(IssuedDocument::class, 'attempt_id');
    }

    public function isEligibleForOfficialDocuments(): bool
    {
        return $this->is_passed === true;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePassed(Builder $query): Builder
    {
        return $query->where('is_passed', true);
    }
}
