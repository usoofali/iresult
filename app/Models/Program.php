<?php

namespace App\Models;

use App\Enums\GradingMode;
use Database\Factories\ProgramFactory;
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
 * @property string $name
 * @property string $department_name
 * @property string $cadre_code
 * @property GradingMode $grading_mode
 * @property int|null $grading_system_id
 * @property array<int, string> $pass_statuses_json
 * @property array<string, mixed>|null $statement_columns_config_json
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'regulatory_body_id',
    'name',
    'department_name',
    'cadre_code',
    'grading_mode',
    'grading_system_id',
    'pass_statuses_json',
    'statement_columns_config_json',
    'is_active',
])]
class Program extends Model
{
    /** @use HasFactory<ProgramFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grading_mode' => GradingMode::class,
            'pass_statuses_json' => 'array',
            'statement_columns_config_json' => 'array',
            'is_active' => 'boolean',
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
     * @return BelongsTo<GradingSystem, $this>
     */
    public function gradingSystem(): BelongsTo
    {
        return $this->belongsTo(GradingSystem::class);
    }

    /**
     * @return HasMany<AssessmentComponent, $this>
     */
    public function assessmentComponents(): HasMany
    {
        return $this->hasMany(AssessmentComponent::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<ExamDiet, $this>
     */
    public function examDiets(): HasMany
    {
        return $this->hasMany(ExamDiet::class);
    }

    /**
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function isPassingStatus(string $status): bool
    {
        $normalized = strtoupper(trim($status));
        $passStatuses = array_map(
            static fn (string $item): string => strtoupper(trim($item)),
            $this->pass_statuses_json ?? ['PASS', 'CREDIT', 'DISTINCTION'],
        );

        return in_array($normalized, $passStatuses, true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
