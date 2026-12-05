<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Models\IssuedDocument;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<IssuedDocument>
 */
class IssuedDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'attempt_id' => StudentExamAttempt::factory(),
            'document_type' => DocumentType::Statement,
            'verification_token' => (string) Str::ulid(),
            'issued_date' => now()->toDateString(),
            'issued_by' => null,
            'snapshot_json' => ['verified' => true],
            'printed_count' => 1,
        ];
    }
}
