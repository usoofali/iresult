<?php

use App\Enums\ExamType;
use App\Enums\PinStatus;
use App\Models\ExamDiet;
use App\Models\ResultPin;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('student portal home does not expose any PINs in DOM or props', function (): void {
    $diet = ExamDiet::factory()->create(['is_published' => true]);
    $student = Student::factory()->create(['exam_number' => 'B/130/888/26']);
    ResultPin::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $diet->id,
        'pin_code_encrypted' => '93810',
    ]);

    $response = $this->get(route('home'));
    $response->assertOk();
    $response->assertDontSee('93810');
    $response->assertDontSee('B/130/888/26');
});

test('student can authenticate with valid exam number and PIN across imported legacy datasets', function (): void {
    $this->artisan('iresult:import-legacy')->assertSuccessful();

    // Test CHPRBN student (case-insensitive exam number)
    $this->post(route('student.check'), [
        'exam_number' => 'b/130/074/24',
        'pin' => '93810',
    ])->assertRedirect(route('student.slip'));

    $slipResponse = $this->get(route('student.slip'));
    $slipResponse->assertOk();
    $slipResponse->assertSee('MUSTAPHA RAHAMA');
    $slipResponse->assertSee('CHPRBN');

    $pin = ResultPin::query()
        ->whereHas('student', fn ($q) => $q->where('exam_number', 'B/130/074/24'))
        ->firstOrFail();
    expect($pin->usage_count)->toBe(1);

    // Logout
    $this->post(route('student.logout'))->assertRedirect(route('home'));
    $this->get(route('student.slip'))->assertRedirect(route('home'));
});

test('student can check HRORBN and PCN results', function (): void {
    $this->artisan('iresult:import-legacy')->assertSuccessful();

    // HRORBN
    $this->post(route('student.check'), [
        'exam_number' => 'PD/CSG/23/61908',
        'pin' => '48291',
    ])->assertRedirect(route('student.slip'));

    $this->get(route('student.slip'))
        ->assertOk()
        ->assertSee('ABDULLAHI KHADIJA')
        ->assertSee('HRORBN');

    $this->post(route('student.logout'));

    // PCN
    $this->post(route('student.check'), [
        'exam_number' => 'PCN/PT/025/COM/22',
        'pin' => '86172',
    ])->assertRedirect(route('student.slip'));

    $this->get(route('student.slip'))
        ->assertOk()
        ->assertSee('Abdulbasid Muhammad Kabir')
        ->assertSee('AUM, ENG');
});

test('revoked, expired, maxed-out PINs and unpublished diets are blocked', function (): void {
    $student = Student::factory()->create(['exam_number' => 'PCN/PT/026/001']);

    // Unpublished diet
    $draftDiet = ExamDiet::factory()->create(['is_published' => false]);
    StudentExamAttempt::factory()->create(['student_id' => $student->id, 'exam_diet_id' => $draftDiet->id]);
    ResultPin::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $draftDiet->id,
        'pin_code_encrypted' => '58291',
    ]);

    $this->post(route('student.check'), [
        'exam_number' => 'PCN/PT/026/001',
        'pin' => '58291',
    ])->assertSessionHasErrors('exam_number');

    // Revoked PIN on published diet
    $publishedDiet = ExamDiet::factory()->create(['is_published' => true]);
    StudentExamAttempt::factory()->create(['student_id' => $student->id, 'exam_diet_id' => $publishedDiet->id]);
    $pin = ResultPin::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $publishedDiet->id,
        'pin_code_encrypted' => '74920',
        'status' => PinStatus::Revoked,
    ]);

    $this->post(route('student.check'), [
        'exam_number' => 'PCN/PT/026/001',
        'pin' => '74920',
    ])->assertSessionHasErrors('pin');

    // Active PIN with max_uses = 1 gets marked Used after 1st check and blocks 2nd check
    $pin->update(['status' => PinStatus::Active, 'max_uses' => 1, 'usage_count' => 0]);

    $this->post(route('student.check'), [
        'exam_number' => 'PCN/PT/026/001',
        'pin' => '74920',
    ])->assertRedirect(route('student.slip'));

    expect($pin->fresh()?->status)->toBe(PinStatus::Used);

    $this->post(route('student.logout'));

    $this->post(route('student.check'), [
        'exam_number' => 'PCN/PT/026/001',
        'pin' => '74920',
    ])->assertSessionHasErrors('pin');
});

test('student login endpoint is rate limited after ten attempts', function (): void {
    for ($i = 0; $i < 10; $i++) {
        $this->post(route('student.check'), [
            'exam_number' => 'B/130/999/26',
            'pin' => '99999',
        ])->assertSessionHasErrors('exam_number');
    }

    $this->post(route('student.check'), [
        'exam_number' => 'B/130/999/26',
        'pin' => '99999',
    ])->assertStatus(429);
});

test('auto-detect resolves regular vs resit exam unambiguously from the student PIN when exam diet is omitted', function (): void {
    $student = Student::factory()->create(['exam_number' => 'B/130/777/26']);

    $regularDiet = ExamDiet::factory()->create([
        'title' => '2026 Regular Exam',
        'exam_year' => 2026,
        'exam_type' => ExamType::Regular,
        'is_published' => true,
    ]);
    $resitDiet = ExamDiet::factory()->create([
        'title' => '2026 Resit Exam',
        'exam_year' => 2026,
        'exam_type' => ExamType::Resit,
        'is_published' => true,
    ]);

    StudentExamAttempt::factory()->referred()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $regularDiet->id,
        'overall_status' => 'REFER',
        'referred_or_carryover_items' => 'P1',
    ]);
    StudentExamAttempt::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $resitDiet->id,
        'attempt_number' => 2,
        'overall_status' => 'PASS',
        'is_passed' => true,
    ]);

    ResultPin::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $regularDiet->id,
        'pin_code_encrypted' => '19384',
    ]);
    ResultPin::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $resitDiet->id,
        'pin_code_encrypted' => '84729',
    ]);

    // Using Regular PIN without selecting Exam Diet shows the Regular (REFER) result
    $this->post(route('student.check'), [
        'exam_number' => 'B/130/777/26',
        'pin' => '19384',
    ])->assertRedirect(route('student.slip'));

    $this->get(route('student.slip'))
        ->assertOk()
        ->assertSee('2026 Regular Exam')
        ->assertSee('REFER');

    $this->post(route('student.logout'));

    // Using Resit PIN without selecting Exam Diet shows the Resit (PASS) result
    $this->post(route('student.check'), [
        'exam_number' => 'B/130/777/26',
        'pin' => '84729',
    ])->assertRedirect(route('student.slip'));

    $this->get(route('student.slip'))
        ->assertOk()
        ->assertSee('2026 Resit Exam')
        ->assertSee('PASS');

    $this->post(route('student.logout'));

    // Selecting Resit diet explicitly with Regular PIN must be rejected
    $this->post(route('student.check'), [
        'exam_number' => 'B/130/777/26',
        'pin' => '19384',
        'exam_diet_id' => $resitDiet->id,
    ])->assertSessionHasErrors('exam_number');
});
