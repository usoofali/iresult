<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\ResultPin;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $bodies = RegulatoryBody::query()
            ->withCount(['programs', 'examDiets'])
            ->with(['programs' => function ($query): void {
                $query->withCount('students');
            }])
            ->orderBy('code')
            ->get()
            ->map(function (RegulatoryBody $body): array {
                $passedCount = StudentExamAttempt::query()
                    ->whereHas('examDiet', fn (Builder $q): Builder => $q->where('regulatory_body_id', $body->id))
                    ->where('is_passed', true)
                    ->count();

                $totalAttempts = StudentExamAttempt::query()
                    ->whereHas('examDiet', fn (Builder $q): Builder => $q->where('regulatory_body_id', $body->id))
                    ->count();

                return [
                    'id' => $body->id,
                    'code' => $body->code,
                    'name' => $body->name,
                    'short_name' => $body->short_name,
                    'seal_image_path' => $body->seal_image_path,
                    'primary_color' => $body->primary_color,
                    'programs_count' => $body->programs_count,
                    'exam_diets_count' => $body->exam_diets_count,
                    'students_count' => $body->programs->sum('students_count'),
                    'attempts_count' => $totalAttempts,
                    'passed_count' => $passedCount,
                ];
            });

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'regulatory_bodies' => RegulatoryBody::query()->count(),
                'programs' => Program::query()->count(),
                'exam_diets' => ExamDiet::query()->count(),
                'students' => Student::query()->count(),
                'passed_attempts' => StudentExamAttempt::query()->where('is_passed', true)->count(),
                'non_passed_attempts' => StudentExamAttempt::query()->where('is_passed', false)->count(),
                'active_pins' => ResultPin::query()->usable()->count(),
            ],
            'bodies' => $bodies,
        ]);
    }
}
