<?php

namespace App\Models;

use Database\Factories\QualifyingResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $program_id
 * @property int $grading_system_id
 * @property string $matric_number
 * @property string $graduation_session
 * @property string $cgpa
 * @property string $classification
 * @property bool $is_passed
 * @property string|null $remarks
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'student_id',
    'program_id',
    'grading_system_id',
    'matric_number',
    'graduation_session',
    'cgpa',
    'classification',
    'is_passed',
    'remarks',
])]
class QualifyingResult extends Model
{
    /** @use HasFactory<QualifyingResultFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cgpa' => 'decimal:2',
            'is_passed' => 'boolean',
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
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return BelongsTo<GradingSystem, $this>
     */
    public function gradingSystem(): BelongsTo
    {
        return $this->belongsTo(GradingSystem::class);
    }

    /**
     * @return HasMany<IssuedDocument, $this>
     */
    public function issuedDocuments(): HasMany
    {
        return $this->hasMany(IssuedDocument::class, 'qualifying_result_id');
    }

    public function isEligibleForOfficialDocuments(): bool
    {
        return $this->is_passed;
    }
}
