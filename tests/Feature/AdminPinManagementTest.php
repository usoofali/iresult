<?php

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Enums\PinStatus;
use App\Models\ExamDiet;
use App\Models\ResultPin;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use App\Models\User;
use App\Services\PinIssuanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('pin issuance service rejects weak sequential and repeated pins', function (): void {
    $service = app(PinIssuanceService::class);

    expect($service->isWeakPin('12345'))->toBeTrue();
    expect($service->isWeakPin('54321'))->toBeTrue();
    expect($service->isWeakPin('11111'))->toBeTrue();
    expect($service->isWeakPin('121212'))->toBeTrue();
    expect($service->isWeakPin('83914'))->toBeFalse();

    for ($i = 0; $i < 25; $i++) {
        $pin = $service->generateRandomPin(6);
        expect(strlen($pin))->toBe(6);
        expect($service->isWeakPin($pin))->toBeFalse();
    }
});

test('guests cannot access admin pin management or csv export', function (): void {
    $this->get(route('admin.pins.index'))->assertRedirect(route('admin.login'));
    $this->get(route('admin.pins.export'))->assertRedirect(route('admin.login'));
    $this->get(route('admin.pins.print'))->assertRedirect(route('admin.login'));
});

test('admin can bulk generate, reset, revoke, and export pins for an exam diet', function (): void {
    $admin = User::factory()->admin()->create();
    $diet = ExamDiet::factory()->create();
    $studentA = Student::factory()->create(['exam_number' => 'B/130/001/26']);
    $studentB = Student::factory()->create(['exam_number' => 'B/130/002/26']);

    StudentExamAttempt::factory()->create(['student_id' => $studentA->id, 'exam_diet_id' => $diet->id]);
    StudentExamAttempt::factory()->create(['student_id' => $studentB->id, 'exam_diet_id' => $diet->id]);

    $this->actingAs($admin)
        ->post(route('admin.pins.generate'), [
            'exam_diet_id' => $diet->id,
            'pin_length' => 6,
            'only_missing' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(ResultPin::query()->where('exam_diet_id', $diet->id)->count())->toBe(2);

    $pinA = ResultPin::query()->where('student_id', $studentA->id)->firstOrFail();
    $originalPlainPin = $pinA->pin_code_encrypted;
    expect(strlen($originalPlainPin))->toBe(6);

    // Resetting revokes the old PIN and creates a new active PIN
    $this->actingAs($admin)
        ->post(route('admin.pins.reset', $pinA), ['pin_length' => 5])
        ->assertRedirect()
        ->assertSessionHas('success');

    $pinA->refresh();
    expect($pinA->status)->toBe(PinStatus::Revoked);

    $newPinA = ResultPin::query()
        ->where('student_id', $studentA->id)
        ->where('status', PinStatus::Active->value)
        ->firstOrFail();
    expect(strlen($newPinA->pin_code_encrypted))->toBe(5);

    // Revoking student B's PIN
    $pinB = ResultPin::query()->where('student_id', $studentB->id)->firstOrFail();
    $this->actingAs($admin)
        ->post(route('admin.pins.revoke', $pinB))
        ->assertRedirect();
    expect($pinB->fresh()?->status)->toBe(PinStatus::Revoked);

    // CSV export streams decrypted PINs for authenticated admin
    $exportResponse = $this->actingAs($admin)
        ->get(route('admin.pins.export', ['exam_diet_id' => $diet->id]));

    $exportResponse->assertOk();
    $csvText = $exportResponse->streamedContent();
    expect($csvText)->toContain('B/130/001/26');
    expect($csvText)->toContain($newPinA->pin_code_encrypted);
});

test('payment gateway contract issues a pin upon verified paid order', function (): void {
    $gateway = app(PaymentGatewayInterface::class);
    $pinService = app(PinIssuanceService::class);
    $student = Student::factory()->create();
    $diet = ExamDiet::factory()->create();

    $initialized = $gateway->initializePayment($student, $diet, 150000);
    expect($initialized['order']->status)->toBe(PaymentStatus::Pending);

    $paidOrder = $gateway->verifyPayment($initialized['order']->reference);
    expect($paidOrder->status)->toBe(PaymentStatus::Paid);

    $issuedPin = $pinService->issueFromPaidOrder($paidOrder, 6);
    expect($issuedPin->payment_order_id)->toBe($paidOrder->id);
    expect($issuedPin->status)->toBe(PinStatus::Active);
    expect(strlen($issuedPin->pin_code_encrypted))->toBe(6);
});

test('admin can update student testimonial evaluation fields', function (): void {
    $admin = User::factory()->admin()->create();
    $student = Student::factory()->create([
        'full_name' => 'HALIMATU NASIR SULAIMAN',
        'academic_record' => 'Good',
        'conduct' => 'Good',
        'testimonial_comment' => 'Satisfactory',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.students.update', $student), [
            'full_name' => 'HALIMATU NASIR SULAIMAN',
            'gender' => 'Female',
            'entry_year' => 2022,
            'graduation_year' => 2025,
            'academic_record' => 'Very Good',
            'conduct' => 'Exemplary',
            'testimonial_comment' => 'Hardworking and disciplined',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $student->refresh();
    expect($student->entry_year)->toBe(2022);
    expect($student->graduation_year)->toBe(2025);
    expect($student->academic_record)->toBe('Very Good');
    expect($student->conduct)->toBe('Exemplary');
    expect($student->testimonial_comment)->toBe('Hardworking and disciplined');
});
