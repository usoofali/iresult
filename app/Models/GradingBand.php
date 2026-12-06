<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $grading_system_id
 * @property string $min_cgpa
 * @property string $max_cgpa
 * @property string $classification
 * @property bool $is_passing
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'grading_system_id',
    'min_cgpa',
    'max_cgpa',
    'classification',
    'is_passing',
    'sort_order',
])]
class GradingBand extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_cgpa' => 'decimal:2',
            'max_cgpa' => 'decimal:2',
            'is_passing' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<GradingSystem, $this>
     */
    public function gradingSystem(): BelongsTo
    {
        return $this->belongsTo(GradingSystem::class);
    }
}
