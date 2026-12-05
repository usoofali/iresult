<?php

use App\Enums\ComponentType;
use App\Enums\ExamType;
use App\Enums\GradingMode;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are blocked from academic setup and exam diet routes', function (): void {
    $this->get(route('admin.academic-setup'))->assertRedirect(route('admin.login'));
    $this->get(route('admin.exam-diets.index'))->assertRedirect(route('admin.login'));
    $this->post(route('admin.regulatory-bodies.store'), [])->assertRedirect(route('admin.login'));
});

test('admin can create a new regulatory body, programme, and assessment components', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.regulatory-bodies.store'), [
            'code' => 'mlscn',
            'name' => 'Medical Laboratory Science Council of Nigeria',
            'short_name' => 'MLSCN',
            'default_exam_title' => 'Medical Laboratory Technician Examination',
            'primary_color' => '#0b5030',
        ])
        ->assertRedirect();

    $body = RegulatoryBody::query()->where('code', 'MLSCN')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.programs.store'), [
            'regulatory_body_id' => $body->id,
            'name' => 'Medical Laboratory Technician',
            'department_name' => 'Department of Medical Laboratory Science',
            'cadre_code' => 'mlt',
            'grading_mode' => GradingMode::WeightedComponents->value,
            'pass_statuses' => 'PASS, CREDIT, DISTINCTION',
        ])
        ->assertRedirect();

    $program = Program::query()
        ->where('regulatory_body_id', $body->id)
        ->where('cadre_code', 'MLT')
        ->firstOrFail();

    expect($program->pass_statuses_json)->toBe(['PASS', 'CREDIT', 'DISTINCTION']);

    $this->actingAs($admin)
        ->post(route('admin.assessment-components.store'), [
            'program_id' => $program->id,
            'code' => 'MLT 101',
            'title' => 'Haematology & Blood Transfusion',
            'component_type' => ComponentType::Paper->value,
            'max_score' => 100,
            'weight_pct' => 50,
            'pass_mark' => 50,
            'sort_order' => 1,
        ])
        ->assertRedirect();

    expect($program->assessmentComponents()->count())->toBe(1);
    expect($program->assessmentComponents()->firstOrFail()->code)->toBe('MLT 101');
});

test('admin can create an exam diet and toggle its published status', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'PCN']);
    $program = Program::factory()->create(['regulatory_body_id' => $body->id]);

    $this->actingAs($admin)
        ->post(route('admin.exam-diets.store'), [
            'regulatory_body_id' => $body->id,
            'program_id' => $program->id,
            'title' => '2026 Resit NPCE Examination',
            'exam_year' => 2026,
            'exam_period' => 'November 2026',
            'exam_type' => ExamType::Resit->value,
            'is_published' => false,
        ])
        ->assertRedirect();

    $diet = ExamDiet::query()->firstOrFail();
    expect($diet->is_published)->toBeFalse();
    expect($diet->published_at)->toBeNull();

    $this->actingAs($admin)
        ->post(route('admin.exam-diets.toggle-publish', $diet))
        ->assertRedirect();

    $diet->refresh();
    expect($diet->is_published)->toBeTrue();
    expect($diet->published_at)->not->toBeNull();
});
