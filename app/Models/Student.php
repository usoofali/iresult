<?php

namespace App\Models;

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
        'academic_record' => 'Good',
        'conduct' => 'Good',
        'testimonial_comment' => 'Satisfactory',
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
     * @return HasMany<QualifyingResult, $this>
     */
    public function qualifyingResults(): HasMany
    {
        return $this->hasMany(QualifyingResult::class);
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
