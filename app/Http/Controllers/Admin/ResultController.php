<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GradingMode;
use App\Http\Controllers\Controller;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\StudentComponentResult;
use App\Models\StudentExamAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResultController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $this->extractFilters($request);

        $bodies = RegulatoryBody::query()->orderBy('code')->get(['id', 'code', 'name']);
        $programs = Program::query()
            ->orderBy('name')
            ->get(['id', 'regulatory_body_id', 'name', 'cadre_code', 'grading_mode', 'pass_statuses_json']);
        $diets = ExamDiet::query()
            ->with('regulatoryBody:id,code')
            ->orderByDesc('exam_year')
            ->orderBy('title')
            ->get(['id', 'regulatory_body_id', 'program_id', 'title', 'exam_year', 'exam_type']);

        $attempts = $this->buildFilteredAttemptsQuery($filters)
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(function (StudentExamAttempt $attempt): array {
                $student = $attempt->student;
                $program = $student?->program;
                $body = $program?->regulatoryBody;
                $diet = $attempt->examDiet;

                $resultsByComponent = $attempt->componentResults->keyBy('component_id');
                $configuredComponents = $program->assessmentComponents ?? collect();

                $components = $configuredComponents->map(static function ($component) use ($resultsByComponent): array {
                    /** @var StudentComponentResult|null $res */
                    $res = $resultsByComponent->get($component->id);

                    return [
                        'component_id' => $component->id,
                        'result_id' => $res?->id,
                        'code' => $component->code,
                        'title' => $component->title,
                        'component_type' => $component->component_type->value,
                        'max_score' => $component->max_score !== null ? (float) $component->max_score : null,
                        'weight_pct' => $component->weight_pct !== null ? (float) $component->weight_pct : null,
                        'pass_mark' => $component->pass_mark !== null ? (float) $component->pass_mark : null,
                        'credit_unit' => $component->credit_unit,
                        'raw_score' => $res?->raw_score !== null ? (float) $res->raw_score : null,
                        'weighted_pct' => $res?->weighted_pct !== null ? (float) $res->weighted_pct : null,
                        'grade' => $res?->grade,
                        'status' => $res !== null ? $res->status : 'PASS',
                        'custom_remark' => $res->custom_remark ?? ($res !== null ? $res->status : 'PASS'),
                    ];
                })->values()->all();

                return [
                    'id' => $attempt->id,
                    'student_id' => $attempt->student_id,
                    'exam_diet_id' => $attempt->exam_diet_id,
                    'attempt_number' => $attempt->attempt_number,
                    'sub_total' => $attempt->sub_total !== null ? (float) $attempt->sub_total : null,
                    'sub_total_pct' => $attempt->sub_total_pct !== null ? (float) $attempt->sub_total_pct : null,
                    'total_pct' => $attempt->total_pct !== null ? (float) $attempt->total_pct : null,
                    'overall_status' => $attempt->overall_status,
                    'overall_remark' => $attempt->overall_remark,
                    'referred_or_carryover_items' => $attempt->referred_or_carryover_items,
                    'is_passed' => $attempt->is_passed,
                    'student' => [
                        'id' => $student?->id,
                        'exam_number' => $student->exam_number ?? '',
                        'matric_number' => $student?->matric_number,
                        'full_name' => $student->full_name ?? '',
                    ],
                    'program' => [
                        'id' => $program?->id,
                        'name' => $program->name ?? '',
                        'cadre_code' => $program->cadre_code ?? '',
                        'grading_mode' => $program?->grading_mode->value ?? 'weighted_components',
                        'pass_statuses' => $program->pass_statuses_json ?? ['PASS'],
                    ],
                    'regulatory_body' => [
                        'code' => $body->code ?? '',
                        'short_name' => $body->short_name ?? '',
                    ],
                    'exam_diet' => [
                        'id' => $diet?->id,
                        'title' => $diet->title ?? '',
                        'exam_year' => $diet?->exam_year,
                        'exam_type' => $diet?->exam_type->value ?? 'regular',
                    ],
                    'components' => $components,
                ];
            });

        return Inertia::render('admin/Results', [
            'attempts' => $attempts,
            'bodies' => $bodies,
            'programs' => $programs,
            'diets' => $diets,
            'filters' => $filters,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = $this->extractFilters($request);

        $attempts = $this->buildFilteredAttemptsQuery($filters)
            ->orderBy('id')
            ->get();

        /** @var list<string> $componentHeaders */
        $componentHeaders = [];
        foreach ($attempts as $attempt) {
            $configured = $attempt->student?->program->assessmentComponents ?? collect();
            foreach ($configured as $component) {
                $code = strtoupper(trim($component->code));
                if ($code !== '' && ! in_array($code, $componentHeaders, true)) {
                    $componentHeaders[] = $code;
                }
            }
        }

        $filename = 'results-export-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($attempts, $componentHeaders): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'S/N',
                'Exam Number',
                'Matric Number',
                'Candidate Name',
                'Regulatory Body',
                'Programme',
                'Exam Diet',
                'Exam Year',
                'Exam Type',
                'Attempt No.',
                ...$componentHeaders,
                'Sub Total',
                'Sub Total %',
                'Total %',
                'Overall Status',
                'Overall Remark',
                'Referred / Carryover Items',
                'Eligible for Official Print',
            ]);

            foreach ($attempts as $index => $attempt) {
                $student = $attempt->student;
                $program = $student?->program;
                $body = $program?->regulatoryBody;
                $diet = $attempt->examDiet;
                $gradingMode = $program->grading_mode ?? GradingMode::WeightedComponents;

                $resultsByCode = [];
                foreach ($attempt->componentResults as $res) {
                    $compCode = strtoupper(trim($res->component->code ?? ''));
                    if ($compCode !== '') {
                        $resultsByCode[$compCode] = $res;
                    }
                }

                $componentCells = [];
                foreach ($componentHeaders as $code) {
                    $res = $resultsByCode[$code] ?? null;
                    if ($res === null) {
                        $componentCells[] = '';

                        continue;
                    }

                    if ($gradingMode === GradingMode::ScoredGradedCourses) {
                        $score = $res->raw_score !== null ? (string) round((float) $res->raw_score) : '';
                        $componentCells[] = $res->grade !== null && $res->grade !== ''
                            ? trim("{$score} ({$res->grade})")
                            : ($score !== '' ? $score : $res->status);
                    } elseif ($res->raw_score !== null) {
                        $componentCells[] = rtrim(rtrim(number_format((float) $res->raw_score, 2, '.', ''), '0'), '.');
                    } else {
                        $componentCells[] = $res->status;
                    }
                }

                fputcsv($handle, [
                    $index + 1,
                    $student->exam_number ?? '',
                    $student->matric_number ?? '',
                    $student->full_name ?? '',
                    $body->code ?? '',
                    $program->name ?? '',
                    $diet->title ?? '',
                    $diet?->exam_year !== null ? (string) $diet->exam_year : '',
                    $diet?->exam_type->value ?? '',
                    $attempt->attempt_number,
                    ...$componentCells,
                    $attempt->sub_total !== null ? (string) $attempt->sub_total : '',
                    $attempt->sub_total_pct !== null ? (string) $attempt->sub_total_pct : '',
                    $attempt->total_pct !== null ? (string) $attempt->total_pct : '',
                    $attempt->overall_status,
                    $attempt->overall_remark ?? '',
                    $attempt->referred_or_carryover_items ?? '',
                    $attempt->is_passed ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function update(Request $request, StudentExamAttempt $attempt): RedirectResponse
    {
        $attempt->loadMissing(['student.program', 'examDiet']);
        $student = $attempt->student;
        $program = $student?->program;

        if ($student === null || $program === null) {
            abort(404);
        }

        $validated = $request->validate([
            'attempt_number' => [
                'required',
                'integer',
                'min:1',
                'max:20',
                Rule::unique('student_exam_attempts', 'attempt_number')
                    ->where(fn ($query) => $query
                        ->where('student_id', $attempt->student_id)
                        ->where('exam_diet_id', $attempt->exam_diet_id))
                    ->ignore($attempt->id),
            ],
            'overall_status' => ['required', 'string', 'max:40'],
            'overall_remark' => ['nullable', 'string', 'max:255'],
            'referred_or_carryover_items' => ['nullable', 'string', 'max:500'],
            'sub_total' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'sub_total_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'total_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.component_id' => [
                'required',
                'integer',
                Rule::exists('assessment_components', 'id')->where(
                    fn ($query) => $query->where('program_id', $program->id),
                ),
            ],
            'components.*.raw_score' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'components.*.weighted_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'components.*.grade' => ['nullable', 'string', 'max:10'],
            'components.*.status' => ['required', 'string', 'max:30'],
            'components.*.custom_remark' => ['nullable', 'string', 'max:100'],
        ]);

        $overallStatus = strtoupper(trim((string) $validated['overall_status']));
        $isPassed = $program->isPassingStatus($overallStatus);

        $overallRemark = isset($validated['overall_remark']) && trim((string) $validated['overall_remark']) !== ''
            ? trim((string) $validated['overall_remark'])
            : ucwords(strtolower($overallStatus));

        $referredItems = isset($validated['referred_or_carryover_items']) && trim((string) $validated['referred_or_carryover_items']) !== ''
            ? trim((string) $validated['referred_or_carryover_items'])
            : null;

        /** @var list<array<string, mixed>> $componentsPayload */
        $componentsPayload = $validated['components'];

        DB::transaction(function () use (
            $attempt,
            $validated,
            $overallStatus,
            $overallRemark,
            $referredItems,
            $isPassed,
            $componentsPayload,
        ): void {
            $attempt->update([
                'attempt_number' => (int) $validated['attempt_number'],
                'sub_total' => isset($validated['sub_total']) && $validated['sub_total'] !== ''
                    ? round((float) $validated['sub_total'], 2)
                    : null,
                'sub_total_pct' => isset($validated['sub_total_pct']) && $validated['sub_total_pct'] !== ''
                    ? round((float) $validated['sub_total_pct'], 2)
                    : null,
                'total_pct' => isset($validated['total_pct']) && $validated['total_pct'] !== ''
                    ? round((float) $validated['total_pct'], 2)
                    : null,
                'overall_status' => $overallStatus,
                'overall_remark' => $overallRemark,
                'referred_or_carryover_items' => $isPassed ? null : $referredItems,
                'is_passed' => $isPassed,
            ]);

            foreach ($componentsPayload as $comp) {
                $status = strtoupper(trim((string) $comp['status']));
                $customRemark = isset($comp['custom_remark']) && trim((string) $comp['custom_remark']) !== ''
                    ? trim((string) $comp['custom_remark'])
                    : $status;
                $grade = isset($comp['grade']) && trim((string) $comp['grade']) !== ''
                    ? strtoupper(trim((string) $comp['grade']))
                    : null;

                StudentComponentResult::query()->updateOrCreate(
                    [
                        'attempt_id' => $attempt->id,
                        'component_id' => (int) $comp['component_id'],
                    ],
                    [
                        'raw_score' => isset($comp['raw_score']) && $comp['raw_score'] !== ''
                            ? round((float) $comp['raw_score'], 2)
                            : null,
                        'weighted_pct' => isset($comp['weighted_pct']) && $comp['weighted_pct'] !== ''
                            ? round((float) $comp['weighted_pct'], 2)
                            : null,
                        'grade' => $grade,
                        'status' => $status,
                        'custom_remark' => $customRemark,
                    ],
                );
            }
        });

        $dietTitle = $attempt->examDiet->title ?? 'Exam Diet';

        return back()->with('success', "Updated result for {$student->exam_number} ({$dietTitle}).");
    }

    /**
     * @return array{
     *     regulatory_body_id: int|null,
     *     program_id: int|null,
     *     exam_diet_id: int|null,
     *     status: string,
     *     search: string|null
     * }
     */
    private function extractFilters(Request $request): array
    {
        $bodyId = $request->integer('regulatory_body_id');
        $programId = $request->integer('program_id');
        $dietId = $request->integer('exam_diet_id');
        $status = $request->string('status', 'all')->toString();
        if (! in_array($status, ['all', 'passed', 'non_passed'], true)) {
            $status = 'all';
        }
        $search = $request->string('search')->trim()->toString();

        return [
            'regulatory_body_id' => $bodyId > 0 ? $bodyId : null,
            'program_id' => $programId > 0 ? $programId : null,
            'exam_diet_id' => $dietId > 0 ? $dietId : null,
            'status' => $status,
            'search' => $search !== '' ? $search : null,
        ];
    }

    /**
     * @param  array{
     *     regulatory_body_id: int|null,
     *     program_id: int|null,
     *     exam_diet_id: int|null,
     *     status: string,
     *     search: string|null
     * }  $filters
     * @return Builder<StudentExamAttempt>
     */
    private function buildFilteredAttemptsQuery(array $filters): Builder
    {
        $bodyId = $filters['regulatory_body_id'];
        $programId = $filters['program_id'];
        $dietId = $filters['exam_diet_id'];
        $status = $filters['status'];
        $search = $filters['search'];

        return StudentExamAttempt::query()
            ->with([
                'student:id,program_id,exam_number,matric_number,full_name',
                'student.program:id,regulatory_body_id,name,cadre_code,grading_mode,pass_statuses_json',
                'student.program.regulatoryBody:id,code,short_name',
                'student.program.assessmentComponents:id,program_id,code,title,component_type,max_score,weight_pct,pass_mark,credit_unit,sort_order',
                'examDiet:id,regulatory_body_id,program_id,title,exam_year,exam_type',
                'componentResults.component:id,code,title,component_type,max_score,weight_pct,pass_mark,credit_unit,sort_order',
            ])
            ->when($bodyId !== null, function (Builder $q) use ($bodyId): void {
                $q->whereHas('examDiet', fn (Builder $dietQ): Builder => $dietQ->where('regulatory_body_id', $bodyId));
            })
            ->when($programId !== null, function (Builder $q) use ($programId): void {
                $q->whereHas('student', fn (Builder $studentQ): Builder => $studentQ->where('program_id', $programId));
            })
            ->when($dietId !== null, fn (Builder $q): Builder => $q->where('exam_diet_id', $dietId))
            ->when($status === 'passed', fn (Builder $q): Builder => $q->where('is_passed', true))
            ->when($status === 'non_passed', fn (Builder $q): Builder => $q->where('is_passed', false))
            ->when($search !== null, function (Builder $q) use ($search): void {
                $q->whereHas('student', function (Builder $studentQ) use ($search): void {
                    $studentQ->where('exam_number', 'like', "%{$search}%")
                        ->orWhere('matric_number', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            });
    }
}
