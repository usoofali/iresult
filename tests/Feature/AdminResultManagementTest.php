<?php

use App\Enums\ComponentType;
use App\Enums\GradingMode;
use App\Models\AssessmentComponent;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\Student;
use App\Models\StudentComponentResult;
use App\Models\StudentExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are blocked from admin results management routes', function (): void {
    $attempt = StudentExamAttempt::factory()->create();

    $this->get(route('admin.results.index'))->assertRedirect(route('admin.login'));
    $this->get(route('admin.results.export'))->assertRedirect(route('admin.login'));
    $this->put(route('admin.results.update', $attempt), [])->assertRedirect(route('admin.login'));
});

test('admin can view and filter all examination results', function (): void {
    $admin = User::factory()->admin()->create();
    $bodyA = RegulatoryBody::factory()->create(['code' => 'CHPRBN']);
    $bodyB = RegulatoryBody::factory()->create(['code' => 'PCN']);

    $programA = Program::factory()->create([
        'regulatory_body_id' => $bodyA->id,
        'cadre_code' => 'CHEW',
        'grading_mode' => GradingMode::WeightedComponents,
        'pass_statuses_json' => ['PASS', 'CREDIT'],
    ]);
    $programB = Program::factory()->create([
        'regulatory_body_id' => $bodyB->id,
        'cadre_code' => 'PT',
        'grading_mode' => GradingMode::StatusOnlyCourses,
        'pass_statuses_json' => ['PASS'],
    ]);

    $compA = AssessmentComponent::factory()->create([
        'program_id' => $programA->id,
        'code' => 'P1',
        'component_type' => ComponentType::Paper,
    ]);
    $compB = AssessmentComponent::factory()->create([
        'program_id' => $programB->id,
        'code' => 'ENG',
        'component_type' => ComponentType::Course,
    ]);

    $dietA = ExamDiet::factory()->create([
        'regulatory_body_id' => $bodyA->id,
        'program_id' => $programA->id,
    ]);
    $dietB = ExamDiet::factory()->create([
        'regulatory_body_id' => $bodyB->id,
        'program_id' => $programB->id,
    ]);

    $studentA = Student::factory()->create([
        'program_id' => $programA->id,
        'exam_number' => 'B/130/001/26',
        'full_name' => 'Amina Bello',
    ]);
    $studentB = Student::factory()->create([
        'program_id' => $programB->id,
        'exam_number' => 'PCN/PT/026/009',
        'full_name' => 'Sadiq Lawal',
    ]);

    $attemptA = StudentExamAttempt::factory()->create([
        'student_id' => $studentA->id,
        'exam_diet_id' => $dietA->id,
        'overall_status' => 'PASS',
        'is_passed' => true,
    ]);
    $attemptB = StudentExamAttempt::factory()->referred()->create([
        'student_id' => $studentB->id,
        'exam_diet_id' => $dietB->id,
        'overall_status' => 'RESIT',
        'referred_or_carryover_items' => 'ENG',
        'is_passed' => false,
    ]);

    StudentComponentResult::factory()->create([
        'attempt_id' => $attemptA->id,
        'component_id' => $compA->id,
        'raw_score' => 72.00,
        'status' => 'PASS',
    ]);
    StudentComponentResult::factory()->create([
        'attempt_id' => $attemptB->id,
        'component_id' => $compB->id,
        'raw_score' => 42.00,
        'status' => 'RESIT',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.results.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Results')
            ->has('attempts.data', 2)
        );

    $this->actingAs($admin)
        ->get(route('admin.results.index', [
            'regulatory_body_id' => $bodyB->id,
            'program_id' => $programB->id,
            'exam_diet_id' => $dietB->id,
            'status' => 'non_passed',
            'search' => 'Sadiq',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Results')
            ->has('attempts.data', 1)
            ->where('attempts.data.0.student.exam_number', 'PCN/PT/026/009')
            ->where('attempts.data.0.components.0.code', 'ENG')
        );
});

test('admin can edit and update candidate component scores and overall result outcome', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'CHPRBN']);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'cadre_code' => 'CHEW',
        'grading_mode' => GradingMode::WeightedComponents,
        'pass_statuses_json' => ['PASS', 'CREDIT', 'DISTINCTION'],
    ]);
    $otherProgram = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'cadre_code' => 'JCHEW',
    ]);

    $p1 = AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'P1',
        'max_score' => 100,
        'weight_pct' => 50,
        'pass_mark' => 50,
        'sort_order' => 1,
    ]);
    $pe = AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'PE',
        'max_score' => 100,
        'weight_pct' => 50,
        'pass_mark' => 50,
        'sort_order' => 2,
    ]);
    $foreignComponent = AssessmentComponent::factory()->create([
        'program_id' => $otherProgram->id,
        'code' => 'FOREIGN',
    ]);

    $diet = ExamDiet::factory()->create([
        'regulatory_body_id' => $body->id,
        'program_id' => $program->id,
    ]);
    $student = Student::factory()->create([
        'program_id' => $program->id,
        'exam_number' => 'B/130/055/26',
    ]);

    $attempt = StudentExamAttempt::factory()->referred()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $diet->id,
        'attempt_number' => 1,
        'total_pct' => 45.00,
        'overall_status' => 'REFER',
        'overall_remark' => 'Refer',
        'referred_or_carryover_items' => 'P1',
        'is_passed' => false,
    ]);
    $existingAttemptTwo = StudentExamAttempt::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $diet->id,
        'attempt_number' => 2,
    ]);

    StudentComponentResult::factory()->create([
        'attempt_id' => $attempt->id,
        'component_id' => $p1->id,
        'raw_score' => 38.00,
        'weighted_pct' => 19.00,
        'status' => 'REFER',
        'custom_remark' => 'REFER',
    ]);

    // Reject foreign component ID
    $this->actingAs($admin)
        ->put(route('admin.results.update', $attempt), [
            'attempt_number' => 1,
            'overall_status' => 'PASS',
            'components' => [
                [
                    'component_id' => $foreignComponent->id,
                    'raw_score' => 70,
                    'status' => 'PASS',
                ],
            ],
        ])
        ->assertSessionHasErrors('components.0.component_id');

    // Reject duplicate attempt_number on same student + exam diet
    $this->actingAs($admin)
        ->put(route('admin.results.update', $attempt), [
            'attempt_number' => $existingAttemptTwo->attempt_number,
            'overall_status' => 'PASS',
            'components' => [
                [
                    'component_id' => $p1->id,
                    'raw_score' => 70,
                    'status' => 'PASS',
                ],
            ],
        ])
        ->assertSessionHasErrors('attempt_number');

    // Valid update flips to passing, clears referred_or_carryover_items, updates P1 and creates missing PE
    $this->actingAs($admin)
        ->put(route('admin.results.update', $attempt), [
            'attempt_number' => 1,
            'overall_status' => 'credit',
            'overall_remark' => 'Credit Standing',
            'referred_or_carryover_items' => 'P1',
            'sub_total' => 140,
            'sub_total_pct' => 70,
            'total_pct' => 70,
            'components' => [
                [
                    'component_id' => $p1->id,
                    'raw_score' => 68,
                    'weighted_pct' => 34,
                    'grade' => null,
                    'status' => 'pass',
                    'custom_remark' => 'PASS',
                ],
                [
                    'component_id' => $pe->id,
                    'raw_score' => 72,
                    'weighted_pct' => 36,
                    'grade' => null,
                    'status' => 'pass',
                    'custom_remark' => 'PASS',
                ],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $attempt->refresh();
    expect($attempt->overall_status)->toBe('CREDIT');
    expect($attempt->overall_remark)->toBe('Credit Standing');
    expect($attempt->is_passed)->toBeTrue();
    expect($attempt->referred_or_carryover_items)->toBeNull();
    expect((float) $attempt->total_pct)->toBe(70.0);

    $p1Result = StudentComponentResult::query()
        ->where('attempt_id', $attempt->id)
        ->where('component_id', $p1->id)
        ->firstOrFail();
    expect((float) $p1Result->raw_score)->toBe(68.0);
    expect($p1Result->status)->toBe('PASS');

    $peResult = StudentComponentResult::query()
        ->where('attempt_id', $attempt->id)
        ->where('component_id', $pe->id)
        ->firstOrFail();
    expect((float) $peResult->raw_score)->toBe(72.0);
    expect($peResult->status)->toBe('PASS');
});

test('admin can export filtered examination results as csv with dynamic component columns', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'PCN']);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'name' => 'Pharmacy Technician',
        'cadre_code' => 'PT',
        'grading_mode' => GradingMode::StatusOnlyCourses,
        'pass_statuses_json' => ['PASS'],
    ]);
    $eng = AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'ENG',
        'sort_order' => 1,
    ]);
    $phc = AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'PHC',
        'sort_order' => 2,
    ]);
    $diet = ExamDiet::factory()->create([
        'regulatory_body_id' => $body->id,
        'program_id' => $program->id,
        'title' => '2023 Pharmacy Tech Diet',
        'exam_year' => 2023,
    ]);

    $passedStudent = Student::factory()->create([
        'program_id' => $program->id,
        'exam_number' => 'PCN/PT/023/001',
        'full_name' => 'ABDULKARIM BELLO',
    ]);
    $resitStudent = Student::factory()->create([
        'program_id' => $program->id,
        'exam_number' => 'PCN/PT/023/002',
        'full_name' => 'AKIYESI MARY',
    ]);

    $passedAttempt = StudentExamAttempt::factory()->create([
        'student_id' => $passedStudent->id,
        'exam_diet_id' => $diet->id,
        'overall_status' => 'PASS',
        'overall_remark' => 'Pass',
        'is_passed' => true,
    ]);
    $resitAttempt = StudentExamAttempt::factory()->referred()->create([
        'student_id' => $resitStudent->id,
        'exam_diet_id' => $diet->id,
        'overall_status' => 'RESIT',
        'overall_remark' => 'RESIT PHC',
        'referred_or_carryover_items' => 'PHC',
        'is_passed' => false,
    ]);

    StudentComponentResult::factory()->create([
        'attempt_id' => $passedAttempt->id,
        'component_id' => $eng->id,
        'raw_score' => 54,
        'status' => 'PASS',
    ]);
    StudentComponentResult::factory()->create([
        'attempt_id' => $passedAttempt->id,
        'component_id' => $phc->id,
        'raw_score' => 51,
        'status' => 'PASS',
    ]);
    StudentComponentResult::factory()->create([
        'attempt_id' => $resitAttempt->id,
        'component_id' => $eng->id,
        'raw_score' => 59,
        'status' => 'PASS',
    ]);
    StudentComponentResult::factory()->create([
        'attempt_id' => $resitAttempt->id,
        'component_id' => $phc->id,
        'raw_score' => 42,
        'status' => 'RESIT',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.results.export', [
            'regulatory_body_id' => $body->id,
            'program_id' => $program->id,
            'exam_diet_id' => $diet->id,
            'status' => 'non_passed',
        ]));

    $response->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain('Exam Number');
    expect($csv)->toContain('ENG,PHC');
    expect($csv)->toContain('PCN/PT/023/002');
    expect($csv)->toContain('AKIYESI MARY');
    expect($csv)->toContain('59,42');
    expect($csv)->not->toContain('PCN/PT/023/001');
});
