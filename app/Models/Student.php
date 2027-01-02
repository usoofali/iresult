<?php

namespace App\Models;

use App\Support\StudentEvaluationOptions;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $program_id
 * @property string $exam_number
 * @property string $normalized_exam_number
 * @property string|null $matric_number
 * @property string|null $normalized_matric_number
 * @property string $full_name
 * @property string|null $gender
 * @property int|null $entry_year
 * @property int|null $graduation_year
 * @property string|null $cgpa
 * @property string|null $graduation_session
 * @property string|null $passport_path
 * @property string $academic_record
 * @property string $conduct
 * @property string $testimonial_comment
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'program_id',
    'exam_number',
    'normalized_exam_number',
    'matric_number',
    'normalized_matric_number',
    'full_name',
    'gender',
    'entry_year',
    'graduation_year',
    'cgpa',
    'graduation_session',
    'passport_path',
    'academic_record',
    'conduct',
    'testimonial_comment',
])]
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'academic_record' => StudentEvaluationOptions::DEFAULT_ACADEMIC_RECORD,
        'conduct' => StudentEvaluationOptions::DEFAULT_CONDUCT,
        'testimonial_comment' => StudentEvaluationOptions::DEFAULT_COMMENT,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $student): void {
            $student->exam_number = self::normalizeExamNumber($student->exam_number);
            $student->normalized_exam_number = self::normalizeForMatching($student->exam_number);

            if ($student->matric_number !== null && trim($student->matric_number) !== '') {
                $student->matric_number = self::normalizeExamNumber($student->matric_number);
                $student->normalized_matric_number = self::normalizeForMatching($student->matric_number);
            } else {
                $student->matric_number = null;
                $student->normalized_matric_number = null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_year' => 'integer',
            'graduation_year' => 'integer',
            'cgpa' => 'decimal:2',
        ];
    }

    public static function normalizeExamNumber(string $examNumber): string
    {
        return strtoupper(trim($examNumber));
    }

    /**
     * Strips separators and whitespace for matching passport filenames against exam numbers.
     */
    public static function normalizeForMatching(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($value)));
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
     * Resolve the Grading System configured on this student's programme.
     */
    public function resolveGradingSystem(): ?GradingSystem
    {
        $program = $this->relationLoaded('program')
            ? $this->program
            : $this->program()->with('gradingSystem.bands')->first();

        if ($program === null) {
            return null;
        }

        return $program->relationLoaded('gradingSystem')
            ? $program->gradingSystem
            : $program->gradingSystem()->with('bands')->first();
    }

    /**
     * Resolve the matching CGPA grading band using the programme's grading system.
     */
    public function qualifyingBand(): ?GradingBand
    {
        if ($this->cgpa === null) {
            return null;
        }

        $system = $this->resolveGradingSystem();
        if ($system === null) {
            return null;
        }

        return $system->classifyCgpa((float) $this->cgpa);
    }

    /**
     * Human-readable reason if this student cannot yet print a School Qualifying Statement,
     * or null when fully eligible.
     */
    public function qualifyingIneligibilityReason(): ?string
    {
        if ($this->matric_number === null || trim($this->matric_number) === '') {
            return 'Missing Matric Number';
        }

        if ($this->graduation_session === null || trim($this->graduation_session) === '') {
            return 'Missing Graduation Session';
        }

        if ($this->cgpa === null) {
            return 'Missing CGPA';
        }

        $system = $this->resolveGradingSystem();
        if ($system === null) {
            return 'Programme Grading System Not Set';
        }

        $band = $system->classifyCgpa((float) $this->cgpa);
        if ($band === null) {
            return 'CGPA Outside Grading Scale';
        }

        if (! $band->is_passing) {
            return $band->classification;
        }

        return null;
    }

    public function isEligibleForSchoolQualifying(): bool
    {
        return $this->qualifyingIneligibilityReason() === null;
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
     * @return HasMany<IssuedDocument, $this>
     */
    public function issuedDocuments(): HasMany
    {
        return $this->hasMany(IssuedDocument::class);
    }
}
