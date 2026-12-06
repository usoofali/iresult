<?php

namespace App\Services;

use App\Enums\PinStatus;
use App\Models\ExamDiet;
use App\Models\ResultPin;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentResultService
{
    /**
     * Verify a student's Exam/Index Number + PIN against published exam diets.
     *
     * @throws ValidationException
     */
    public function verifyCredentials(string $examNumber, string $plainPin, ?int $examDietId = null): StudentExamAttempt
    {
        $normalizedExamNumber = Student::normalizeExamNumber($examNumber);
        $cleanPin = trim($plainPin);

        $student = Student::query()
            ->where('exam_number', $normalizedExamNumber)
            ->orWhere('normalized_exam_number', Student::normalizeForMatching($normalizedExamNumber))
            ->first();

        if ($student === null) {
            throw ValidationException::withMessages([
                'exam_number' => 'Invalid Exam / Index Number or Result PIN.',
            ]);
        }

        $candidatePins = ResultPin::query()
            ->with('examDiet')
            ->where('student_id', $student->id)
            ->when($examDietId !== null, fn ($q) => $q->where('exam_diet_id', $examDietId))
            ->orderByDesc('id')
            ->get();

        $matchingPins = $candidatePins
            ->filter(static fn (ResultPin $pin): bool => $pin->matchesPlainPin($cleanPin))
            ->values();

        if ($matchingPins->isEmpty()) {
            throw ValidationException::withMessages([
                'exam_number' => 'Invalid Exam / Index Number or Result PIN.',
            ]);
        }

        /** @var ResultPin $matchedPin */
        $matchedPin = $matchingPins->first(
            static fn (ResultPin $pin): bool => $pin->isValidForVerification()
                && $pin->examDiet instanceof ExamDiet
                && $pin->examDiet->is_published,
        ) ?? $matchingPins->first();

        if (! $matchedPin->isValidForVerification()) {
            throw ValidationException::withMessages([
                'pin' => 'This Result PIN has expired, been revoked, or reached its maximum usage limit.',
            ]);
        }

        $examDiet = $matchedPin->examDiet;
        if (! $examDiet instanceof ExamDiet || ! $examDiet->is_published) {
            throw ValidationException::withMessages([
                'exam_number' => 'Results for this examination diet have not been published yet.',
            ]);
        }

        $attempt = StudentExamAttempt::query()
            ->where('student_id', $student->id)
            ->where('exam_diet_id', $examDiet->id)
            ->orderByDesc('attempt_number')
            ->orderByDesc('id')
            ->first();

        if ($attempt === null) {
            throw ValidationException::withMessages([
                'exam_number' => 'No examination result record was found for this candidate and diet.',
            ]);
        }

        DB::transaction(function () use ($matchedPin): void {
            $lockedPin = ResultPin::query()->whereKey($matchedPin->id)->lockForUpdate()->first();
            if ($lockedPin === null) {
                return;
            }

            $nextUsage = $lockedPin->usage_count + 1;
            $updates = ['usage_count' => $nextUsage];

            if ($lockedPin->max_uses !== null && $nextUsage >= $lockedPin->max_uses) {
                $updates['status'] = PinStatus::Used;
            }

            $lockedPin->update($updates);
        });

        return $attempt;
    }

    /**
     * Build the structured payload needed to render the Online Result Notification Slip.
     *
     * @return array<string, mixed>|null
     */
    public function buildSlipPayload(int $attemptId, int $studentId): ?array
    {
        $attempt = StudentExamAttempt::query()
            ->with([
                'student.program.regulatoryBody',
                'examDiet.regulatoryBody',
                'componentResults.component',
            ])
            ->where('id', $attemptId)
            ->where('student_id', $studentId)
            ->first();

        if ($attempt === null || $attempt->student === null || $attempt->examDiet === null) {
            return null;
        }

        if (! $attempt->examDiet->is_published) {
            return null;
        }

        $student = $attempt->student;
        $program = $student->program;
        $body = $attempt->examDiet->regulatoryBody ?? $program?->regulatoryBody;

        $components = $attempt->componentResults
            ->sortBy(fn ($res): int => $res->component !== null ? $res->component->sort_order : 0)
            ->values()
            ->map(static function ($res): array {
                $component = $res->component;

                return [
                    'id' => $res->id,
                    'code' => $component !== null ? $component->code : '',
                    'title' => $component !== null ? $component->title : '',
                    'component_type' => $component !== null ? $component->component_type->value : 'course',
                    'max_score' => $component?->max_score !== null ? (float) $component->max_score : null,
                    'weight_pct' => $component?->weight_pct !== null ? (float) $component->weight_pct : null,
                    'credit_unit' => $component?->credit_unit,
                    'raw_score' => $res->raw_score !== null ? (float) $res->raw_score : null,
                    'weighted_pct' => $res->weighted_pct !== null ? (float) $res->weighted_pct : null,
                    'grade' => $res->grade,
                    'status' => $res->status,
                    'custom_remark' => $res->custom_remark,
                ];
            })
            ->all();

        return [
            'student' => [
                'id' => $student->id,
                'exam_number' => $student->exam_number,
                'full_name' => $student->full_name,
                'gender' => $student->gender,
                'passport_url' => $student->passport_path !== null ? '/storage/'.$student->passport_path : null,
            ],
            'regulatory_body' => [
                'code' => $body !== null ? $body->code : '',
                'name' => $body !== null ? $body->name : '',
                'short_name' => $body !== null ? $body->short_name : '',
                'seal_image_path' => $body?->seal_image_path,
                'primary_color' => $body !== null ? $body->primary_color : '#0b5030',
            ],
            'program' => [
                'name' => $program !== null ? $program->name : '',
                'department_name' => $program !== null ? $program->department_name : '',
                'cadre_code' => $program !== null ? $program->cadre_code : '',
                'grading_mode' => $program !== null ? $program->grading_mode->value : 'weighted_components',
            ],
            'exam_diet' => [
                'id' => $attempt->examDiet->id,
                'title' => $attempt->examDiet->title,
                'exam_year' => $attempt->examDiet->exam_year,
                'exam_period' => $attempt->examDiet->exam_period,
                'exam_type' => $attempt->examDiet->exam_type->value,
            ],
            'attempt' => [
                'id' => $attempt->id,
                'attempt_number' => $attempt->attempt_number,
                'sub_total' => $attempt->sub_total !== null ? (float) $attempt->sub_total : null,
                'sub_total_pct' => $attempt->sub_total_pct !== null ? (float) $attempt->sub_total_pct : null,
                'total_pct' => $attempt->total_pct !== null ? (float) $attempt->total_pct : null,
                'overall_status' => $attempt->overall_status,
                'overall_remark' => $attempt->overall_remark,
                'referred_or_carryover_items' => $attempt->referred_or_carryover_items,
                'is_passed' => $attempt->is_passed,
            ],
            'components' => $components,
        ];
    }
}
