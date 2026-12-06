<?php

namespace App\Models;

use App\Enums\DocumentType;
use Database\Factories\IssuedDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int|null $attempt_id
 * @property int|null $qualifying_result_id
 * @property DocumentType $document_type
 * @property string $verification_token
 * @property Carbon $issued_date
 * @property int|null $issued_by
 * @property array<string, mixed> $snapshot_json
 * @property int $printed_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'student_id',
    'attempt_id',
    'qualifying_result_id',
    'document_type',
    'verification_token',
    'issued_date',
    'issued_by',
    'snapshot_json',
    'printed_count',
])]
class IssuedDocument extends Model
{
    /** @use HasFactory<IssuedDocumentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'issued_date' => 'date',
            'snapshot_json' => 'array',
            'printed_count' => 'integer',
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
     * @return BelongsTo<StudentExamAttempt, $this>
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(StudentExamAttempt::class, 'attempt_id');
    }

    /**
     * @return BelongsTo<QualifyingResult, $this>
     */
    public function qualifyingResult(): BelongsTo
    {
        return $this->belongsTo(QualifyingResult::class, 'qualifying_result_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
