<?php

use App\Enums\DocumentType;
use App\Models\ExamDiet;
use App\Models\IssuedDocument;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use App\Models\User;
use App\Services\QrCodeSvgService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('qr code svg service generates valid vector svg for verification urls', function (): void {
    $qr = app(QrCodeSvgService::class);

    $shortSvg = $qr->generateSvg('http://localhost/verify/01JABCDEF1234567890');
    expect($shortSvg)->toStartWith('<svg ');
    expect($shortSvg)->toContain('viewBox="0 0 ');
    expect($shortSvg)->toContain('<path d="M');

    $longSvg = $qr->generateSvg('https://results.cshtgusau.edu.ng/verify/01JABCDEF1234567890ABCDEFGHJKLMNPQRST');
    expect($longSvg)->toStartWith('<svg ');
    expect($longSvg)->toContain('</svg>');
});

test('guests are blocked from admin official document routes', function (): void {
    $attempt = StudentExamAttempt::factory()->create();

    $this->get(route('admin.documents.index'))->assertRedirect(route('admin.login'));
    $this->get(route('admin.documents.preview', ['attempt' => $attempt->id, 'type' => 'statement']))
        ->assertRedirect(route('admin.login'));
    $this->post(route('admin.documents.print'), [])->assertRedirect(route('admin.login'));
});

test('official statement and testimonial printing is strictly blocked for non-passed students', function (): void {
    $admin = User::factory()->admin()->create();
    $referred = StudentExamAttempt::factory()->referred()->create();

    $this->actingAs($admin)
        ->get(route('admin.documents.preview', ['attempt' => $referred->id, 'type' => 'statement']))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.documents.preview', ['attempt' => $referred->id, 'type' => 'testimonial']))
        ->assertForbidden();

    $passed = StudentExamAttempt::factory()->create(['is_passed' => true]);

    // Mixed batch containing 1 referred candidate must also be blocked atomically
    $this->actingAs($admin)
        ->post(route('admin.documents.print'), [
            'attempt_ids' => [$passed->id, $referred->id],
            'document_type' => DocumentType::Statement->value,
        ])
        ->assertForbidden();

    expect(IssuedDocument::query()->count())->toBe(0);
});

test('admin can issue single and batch official statements and testimonials and track print counts', function (): void {
    $this->artisan('iresult:import-legacy')->assertSuccessful();

    $admin = User::factory()->admin()->create();

    $passedAttempts = StudentExamAttempt::query()
        ->where('is_passed', true)
        ->orderBy('id')
        ->limit(3)
        ->get();

    expect($passedAttempts)->toHaveCount(3);

    $first = $passedAttempts->firstOrFail();

    // Single statement preview/print
    $statementResponse = $this->actingAs($admin)
        ->get(route('admin.documents.preview', [
            'attempt' => $first->id,
            'type' => 'statement',
            'issued_date' => '2026-09-25',
        ]));

    $statementResponse->assertOk();
    $statementResponse->assertSee($first->student->full_name);
    $statementResponse->assertDontSee('provost-signature.png');
    $statementResponse->assertDontSee('Student Statement of Result');
    $statementResponse->assertDontSee('PROJECT DEFENCE');

    $issuedStatement = IssuedDocument::query()
        ->where('attempt_id', $first->id)
        ->where('document_type', DocumentType::Statement->value)
        ->firstOrFail();

    expect($issuedStatement->printed_count)->toBe(1);
    expect($issuedStatement->issued_date->toDateString())->toBe('2026-09-25');
    $originalToken = $issuedStatement->verification_token;

    // Re-printing increments printed_count while keeping verification_token stable
    $this->actingAs($admin)
        ->get(route('admin.documents.preview', [
            'attempt' => $first->id,
            'type' => 'statement',
        ]))
        ->assertOk();

    $issuedStatement->refresh();
    expect($issuedStatement->printed_count)->toBe(2);
    expect($issuedStatement->verification_token)->toBe($originalToken);

    // Batch testimonial printing
    $batchResponse = $this->actingAs($admin)
        ->post(route('admin.documents.print'), [
            'attempt_ids' => $passedAttempts->pluck('id')->all(),
            'document_type' => DocumentType::Testimonial->value,
            'issued_date' => '2026-10-01',
        ]);

    $batchResponse->assertOk();
    $batchResponse->assertDontSee('provost-signature.png');
    foreach ($passedAttempts as $attempt) {
        $batchResponse->assertSee($attempt->student->full_name);
    }

    expect(
        IssuedDocument::query()->where('document_type', DocumentType::Testimonial->value)->count(),
    )->toBe(3);
});

test('public qr verification endpoint verifies authentic documents without login and rejects unknown tokens', function (): void {
    $admin = User::factory()->admin()->create();
    $diet = ExamDiet::factory()->create(['exam_year' => 2026]);
    $student = Student::factory()->create([
        'exam_number' => 'MLSCN/25/1234',
        'full_name' => 'HALIMATU NASIR SULAIMAN',
        'entry_year' => 2022,
        'graduation_year' => 2025,
        'academic_record' => 'Good',
        'conduct' => 'Good',
        'testimonial_comment' => 'Satisfactory',
    ]);
    $attempt = StudentExamAttempt::factory()->create([
        'student_id' => $student->id,
        'exam_diet_id' => $diet->id,
        'overall_status' => 'PASS',
        'is_passed' => true,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.documents.preview', [
            'attempt' => $attempt->id,
            'type' => 'testimonial',
            'issued_date' => '2026-09-25',
        ]))
        ->assertOk();

    auth()->logout();

    $doc = IssuedDocument::query()->firstOrFail();

    // Public access without logging in
    $verifyResponse = $this->get(route('verify.show', $doc->verification_token));
    $verifyResponse->assertOk();
    $verifyResponse->assertSee('HALIMATU NASIR SULAIMAN');
    $verifyResponse->assertSee('MLSCN/25/1234');
    $verifyResponse->assertSee('Authentic Official Document Verified');

    // Unknown token
    $invalidResponse = $this->get(route('verify.show', 'NONEXISTENT-TOKEN-123'));
    $invalidResponse->assertOk();
    $invalidResponse->assertSee('Invalid or Unrecognized Verification Token');
});
