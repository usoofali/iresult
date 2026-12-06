<?php

namespace App\Models;

use Database\Factories\GradingSystemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $scale_max
 * @property string|null $description
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'scale_max',
    'description',
    'is_default',
])]
class GradingSystem extends Model
{
    /** @use HasFactory<GradingSystemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scale_max' => 'decimal:2',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return HasMany<GradingBand, $this>
     */
    public function bands(): HasMany
    {
        return $this->hasMany(GradingBand::class)->orderBy('sort_order')->orderByDesc('min_cgpa');
    }

    /**
     * @return HasMany<Program, $this>
     */
    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }

    /**
     * @return HasMany<QualifyingResult, $this>
     */
    public function qualifyingResults(): HasMany
    {
        return $this->hasMany(QualifyingResult::class);
    }

    /**
     * Resolve the matching grading band for a given CGPA value.
     */
    public function classifyCgpa(float $cgpa): ?GradingBand
    {
        $rounded = round($cgpa, 2);

        $bands = $this->relationLoaded('bands')
            ? $this->bands
            : $this->bands()->get();

        $sorted = $bands->sortByDesc(static fn (GradingBand $band): float => (float) $band->min_cgpa);

        foreach ($sorted as $band) {
            if ($rounded >= (float) $band->min_cgpa && $rounded <= (float) $band->max_cgpa) {
                return $band;
            }
        }

        return null;
    }
}
