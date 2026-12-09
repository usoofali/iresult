<?php

use App\Enums\ComponentType;
use App\Enums\ExamType;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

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

test('admin can update regulatory bodies, programmes, and assessment components', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'MLSCN']);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'name' => 'Original Programme',
        'cadre_code' => 'ORIG',
    ]);
    $component = AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'P1',
        'title' => 'Original Paper',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.regulatory-bodies.update', $body), [
            'code' => 'nmcn',
            'name' => 'Nursing and Midwifery Council of Nigeria',
            'short_name' => 'NMCN',
            'default_exam_title' => 'Final Qualifying Examination',
            'primary_color' => '#14532d',
        ])
        ->assertRedirect();

    $body->refresh();
    expect($body->code)->toBe('NMCN');
    expect($body->name)->toBe('Nursing and Midwifery Council of Nigeria');

    $this->actingAs($admin)
        ->put(route('admin.programs.update', $program), [
            'name' => 'Updated Pharmacy Tech',
            'department_name' => 'Department of Pharmacy Technician Studies',
            'cadre_code' => 'pht',
            'grading_mode' => GradingMode::WeightedComponents->value,
            'pass_statuses' => 'PASS, CREDIT',
        ])
        ->assertRedirect();

    $program->refresh();
    expect($program->name)->toBe('Updated Pharmacy Tech');
    expect($program->department_name)->toBe('Department of Pharmacy Technician Studies');
    expect($program->cadre_code)->toBe('PHT');
    expect($program->pass_statuses_json)->toBe(['PASS', 'CREDIT']);

    $this->actingAs($admin)
        ->put(route('admin.assessment-components.update', $component), [
            'code' => 'P101',
            'title' => 'Updated Paper Title',
            'component_type' => ComponentType::Practical->value,
            'max_score' => 50,
            'weight_pct' => 25,
            'pass_mark' => 25,
            'sort_order' => 3,
        ])
        ->assertRedirect();

    $component->refresh();
    expect($component->code)->toBe('P101');
    expect($component->title)->toBe('Updated Paper Title');
    expect($component->component_type)->toBe(ComponentType::Practical);
    expect($component->sort_order)->toBe(3);
});

test('admin can delete unused setup records and receives flash plus validation errors when deletion is guarded', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create();
    $program = Program::factory()->create(['regulatory_body_id' => $body->id]);
    $usedComponent = AssessmentComponent::factory()->create(['program_id' => $program->id]);
    $unusedComponent = AssessmentComponent::factory()->create(['program_id' => $program->id]);
    $student = Student::factory()->create(['program_id' => $program->id]);
    $diet = ExamDiet::factory()->create([
        'regulatory_body_id' => $body->id,
        'program_id' => $program->id,
    ]);
    $attempt = StudentExamAttempt::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $diet->id,
    ]);
    StudentComponentResult::factory()->create([
        'attempt_id' => $attempt->id,
        'component_id' => $usedComponent->id,
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.assessment-components.destroy', $unusedComponent))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(AssessmentComponent::query()->whereKey($unusedComponent->id)->exists())->toBeFalse();

    $this->actingAs($admin)
        ->delete(route('admin.assessment-components.destroy', $usedComponent))
        ->assertRedirect()
        ->assertSessionHas('error')
        ->assertSessionHasErrors('component');

    expect(AssessmentComponent::query()->whereKey($usedComponent->id)->exists())->toBeTrue();

    $this->actingAs($admin)
        ->delete(route('admin.programs.destroy', $program))
        ->assertRedirect()
        ->assertSessionHas('error')
        ->assertSessionHasErrors('program');

    $this->actingAs($admin)
        ->delete(route('admin.regulatory-bodies.destroy', $body))
        ->assertRedirect()
        ->assertSessionHas('error')
        ->assertSessionHasErrors('regulatory_body');

    $unusedBody = RegulatoryBody::factory()->create();
    $unusedProgram = Program::factory()->create(['regulatory_body_id' => $unusedBody->id]);

    $this->actingAs($admin)
        ->delete(route('admin.programs.destroy', $unusedProgram))
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->actingAs($admin)
        ->delete(route('admin.regulatory-bodies.destroy', $unusedBody))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(Program::query()->whereKey($unusedProgram->id)->exists())->toBeFalse();
    expect(RegulatoryBody::query()->whereKey($unusedBody->id)->exists())->toBeFalse();
});

test('admin can upload, update, and remove a regulatory body logo', function (): void {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.regulatory-bodies.store'), [
            'code' => 'MLSCN',
            'name' => 'Medical Laboratory Science Council of Nigeria',
            'short_name' => 'MLSCN',
            'default_exam_title' => 'National Technician Exam',
            'primary_color' => '#0b5030',
            'seal_image' => UploadedFile::fake()->image('mlscn-seal.png', 160, 160),
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $body = RegulatoryBody::query()->where('code', 'MLSCN')->firstOrFail();
    $initialPath = $body->seal_image_path;
    expect($initialPath)->toStartWith('/storage/seals/');
    Storage::disk('public')->assertExists(str_replace('/storage/', '', (string) $initialPath));

    $this->actingAs($admin)
        ->post(route('admin.regulatory-bodies.update', $body), [
            '_method' => 'put',
            'code' => 'MLSCN',
            'name' => 'Medical Laboratory Science Council of Nigeria',
            'short_name' => 'MLSCN',
            'default_exam_title' => 'National Technician Exam',
            'primary_color' => '#0b5030',
            'seal_image' => UploadedFile::fake()->image('mlscn-seal-v2.png', 200, 200),
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $body->refresh();
    expect($body->seal_image_path)->toStartWith('/storage/seals/');
    expect($body->seal_image_path)->not->toBe($initialPath);
    Storage::disk('public')->assertExists(str_replace('/storage/', '', (string) $body->seal_image_path));

    $this->actingAs($admin)
        ->post(route('admin.regulatory-bodies.update', $body), [
            '_method' => 'put',
            'code' => 'MLSCN',
            'name' => 'Medical Laboratory Science Council of Nigeria',
            'short_name' => 'MLSCN',
            'default_exam_title' => 'National Technician Exam',
            'primary_color' => '#0b5030',
            'remove_seal_image' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($body->refresh()->seal_image_path)->toBeNull();
});
