<?php

namespace App\Models;

use App\Enums\ComponentType;
use Database\Factories\AssessmentComponentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $program_id
 * @property string $code
 * @property string $title
 * @property ComponentType $component_type
 * @property string|null $max_score
 * @property string|null $weight_pct
 * @property string|null $pass_mark
 * @property int|null $credit_unit
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'program_id',
    'code',
    'title',
    'component_type',
    'max_score',
    'weight_pct',
    'pass_mark',
    'credit_unit',
    'sort_order',
])]
class AssessmentComponent extends Model
{
    /** @use HasFactory<AssessmentComponentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'component_type' => ComponentType::class,
            'max_score' => 'decimal:2',
            'weight_pct' => 'decimal:2',
            'pass_mark' => 'decimal:2',
            'credit_unit' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return HasMany<StudentComponentResult, $this>
     */
    public function componentResults(): HasMany
    {
        return $this->hasMany(StudentComponentResult::class, 'component_id');
    }
}
