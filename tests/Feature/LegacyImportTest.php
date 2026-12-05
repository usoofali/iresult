<?php

use App\Enums\PinStatus;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\ResultPin;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('legacy import command imports all 252 records and pins across all three regulatory bodies idempotently', function (): void {
    $this->artisan('iresult:import-legacy')
        ->assertSuccessful();

    expect(RegulatoryBody::query()->count())->toBe(3);
    expect(Program::query()->count())->toBe(3);
    expect(ExamDiet::query()->count())->toBe(3);
    expect(Student::query()->count())->toBe(252);
    expect(StudentExamAttempt::query()->count())->toBe(252);
    expect(ResultPin::query()->count())->toBe(252);

    // Running a second time must be idempotent without creating duplicate records
    $this->artisan('iresult:import-legacy')
        ->assertSuccessful();

    expect(Student::query()->count())->toBe(252);
    expect(StudentExamAttempt::query()->count())->toBe(252);
    expect(ResultPin::query()->count())->toBe(252);
});

test('legacy import accurately maps CHPRBN weighted scores, attempts, eligibility, and PINs', function (): void {
    $this->artisan('iresult:import-legacy')
        ->assertSuccessful();

    // Refer student (1st attempt)
    $referredStudent = Student::query()->where('exam_number', 'B/130/074/24')->firstOrFail();
    expect($referredStudent->full_name)->toBe('MUSTAPHA RAHAMA');
    expect($referredStudent->normalized_exam_number)->toBe('B13007424');

    $referredAttempt = $referredStudent->examAttempts()->with('componentResults.component')->firstOrFail();
    expect($referredAttempt->attempt_number)->toBe(1);
    expect($referredAttempt->overall_status)->toBe('REFER');
    expect($referredAttempt->is_passed)->toBeFalse();
    expect($referredAttempt->isEligibleForOfficialDocuments())->toBeFalse();
    expect($referredAttempt->referred_or_carryover_items)->toBe('P1');
    expect((float) $referredAttempt->total_pct)->toBe(68.55);

    $p1Result = $referredAttempt->componentResults->firstWhere('component.code', 'P1');
    $p2Result = $referredAttempt->componentResults->firstWhere('component.code', 'P2');
    expect($p1Result?->status)->toBe('REFER');
    expect($p2Result?->status)->toBe('PASS');

    // PIN verification & hidden serialization check
    $pin = $referredStudent->resultPins()->firstOrFail();
    expect($pin->status)->toBe(PinStatus::Active);
    expect($pin->matchesPlainPin('93810'))->toBeTrue();
    expect($pin->matchesPlainPin('00000'))->toBeFalse();
    expect($pin->toArray())->not->toHaveKeys(['pin_code_encrypted', 'pin_lookup_hash']);

    // Passed 2nd-attempt student with PA > 10 (16.00)
    $passedStudent = Student::query()->where('exam_number', 'B/130/114/22')->firstOrFail();
    $passedAttempt = $passedStudent->examAttempts()->firstOrFail();
    expect($passedAttempt->attempt_number)->toBe(2);
    expect($passedAttempt->overall_status)->toBe('PASS');
    expect($passedAttempt->is_passed)->toBeTrue();
    expect($passedAttempt->isEligibleForOfficialDocuments())->toBeTrue();
});

test('legacy import accurately maps HRORBN scored grades and carryover items', function (): void {
    $this->artisan('iresult:import-legacy')
        ->assertSuccessful();

    $passStudent = Student::query()->where('exam_number', 'PD/CSG/23/61908')->firstOrFail();
    $passAttempt = $passStudent->examAttempts()->with('componentResults.component')->firstOrFail();

    expect($passAttempt->overall_status)->toBe('PASS');
    expect($passAttempt->is_passed)->toBeTrue();

    $hrm = $passAttempt->componentResults->firstWhere('component.code', 'HRM 111');
    expect((float) $hrm?->raw_score)->toBe(43.0);
    expect($hrm?->grade)->toBe('E');
    expect($hrm?->status)->toBe('PASS');

    $pin = $passStudent->resultPins()->firstOrFail();
    expect($pin->matchesPlainPin('48291'))->toBeTrue();

    // Carry Over student
    $carryOverStudent = Student::query()
        ->whereHas('examAttempts', fn ($q) => $q->where('overall_status', 'CARRY OVER'))
        ->firstOrFail();
    $carryAttempt = $carryOverStudent->examAttempts()->firstOrFail();
    expect($carryAttempt->is_passed)->toBeFalse();
    expect($carryAttempt->referred_or_carryover_items)->toContain('CCD111(3)');
});

test('legacy import accurately maps PCN subject statuses and resit/repeat outcomes', function (): void {
    $this->artisan('iresult:import-legacy')
        ->assertSuccessful();

    // Resit student
    $resitStudent = Student::query()->where('exam_number', 'PCN/PT/025/COM/22')->firstOrFail();
    $resitAttempt = $resitStudent->examAttempts()->with('componentResults.component')->firstOrFail();

    expect($resitAttempt->overall_status)->toBe('RESIT');
    expect($resitAttempt->is_passed)->toBeFalse();
    expect($resitAttempt->referred_or_carryover_items)->toBe('AUM, ENG');

    $eng = $resitAttempt->componentResults->firstWhere('component.code', 'ENG');
    $ptp = $resitAttempt->componentResults->firstWhere('component.code', 'PTP');
    expect($eng?->status)->toBe('RESIT');
    expect($ptp?->status)->toBe('PASS');

    $pin = $resitStudent->resultPins()->firstOrFail();
    expect($pin->matchesPlainPin('86172'))->toBeTrue();

    // Passed student
    $passStudent = Student::query()->where('exam_number', 'PCN/PT/025/COM/23')->firstOrFail();
    $passAttempt = $passStudent->examAttempts()->firstOrFail();
    expect($passAttempt->overall_status)->toBe('PASS');
    expect($passAttempt->is_passed)->toBeTrue();
    expect($passAttempt->referred_or_carryover_items)->toBeNull();
});
