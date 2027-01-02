<?php

use App\Enums\DocumentType;
use App\Models\IssuedDocument;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('admin can list any student in attestation mode and print single or batch letters with optional body override', function (): void {
    $admin = User::factory()->admin()->create();

    $chprbn = RegulatoryBody::factory()->create([
        'code' => 'CHPRBN',
        'name' => 'Community Health Practitioners Registration Board of Nigeria',
        'short_name' => 'CHPRBN',
    ]);
    $pcn = RegulatoryBody::factory()->create([
        'code' => 'PCN',
        'name' => 'Pharmacy Council of Nigeria',
        'short_name' => 'PCN',
    ]);

    $program = Program::factory()->create([
        'regulatory_body_id' => $chprbn->id,
        'name' => 'Community Health Extension Worker',
        'department_name' => 'Department of Community Health',
    ]);

    // Student with no exam attempts and no CGPA is still eligible for an attestation letter
    $studentOne = Student::factory()->create([
        'program_id' => $program->id,
        'exam_number' => 'CSHT/CHEW/24/201',
        'matric_number' => 'CSHT/CHEW/24/201',
        'full_name' => 'ZAINAB IBRAHIM',
        'graduation_session' => '2025/2026',
        'cgpa' => null,
    ]);

    $studentTwo = Student::factory()->create([
        'program_id' => $program->id,
        'exam_number' => 'CSHT/CHEW/24/202',
        'matric_number' => 'CSHT/CHEW/24/202',
        'full_name' => 'YUSUF MUSA',
        'graduation_session' => '2025/2026',
        'cgpa' => null,
    ]);

    // Index in attestation mode lists both students
    $this->actingAs($admin)
        ->get(route('admin.documents.index', ['mode' => 'attestation']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/OfficialDocuments')
            ->where('mode', 'attestation')
            ->has('attestationStudents.data', 2)
        );

    // Single preview with default programme body and 6-month validity window
    $single = $this->actingAs($admin)
        ->get(route('admin.documents.attestation.preview', [
            'student' => $studentOne->id,
            'issued_date' => '2027-01-02',
            'exam_period' => 'November 2026',
        ]));

    $single->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/PrintAttestationLetters')
            ->has('documents', 1)
            ->where('documents.0.snapshot.student.full_name', 'ZAINAB IBRAHIM')
            ->where('documents.0.snapshot.regulatory_body.code', 'CHPRBN')
            ->where('documents.0.snapshot.attestation.exam_period', 'November 2026')
            ->where('documents.0.snapshot.attestation.signatory_title', 'Provost')
            ->where('documents.0.snapshot.attestation.validity_months', 6)
            ->where('documents.0.snapshot.attestation.valid_until_date', '2027-07-02')
            ->where('documents.0.snapshot.attestation.valid_until_display', '2nd July 2027')
        );

    $issuedOne = IssuedDocument::query()
        ->where('student_id', $studentOne->id)
        ->where('document_type', DocumentType::Attestation->value)
        ->firstOrFail();

    $originalToken = $issuedOne->verification_token;
    $originalRef = $issuedOne->snapshot_json['reference_number'] ?? null;
    expect($originalRef)->toBeString()->toContain('/ATT/2027/');
    expect($issuedOne->printed_count)->toBe(1);

    // Batch PRG printing with Regulatory Body override preserves token & reference on reprint
    $batch = $this->actingAs($admin)
        ->followingRedirects()
        ->post(route('admin.documents.attestation.print'), [
            'student_ids' => [$studentOne->id, $studentTwo->id],
            'issued_date' => '2027-01-02',
            'regulatory_body_id' => $pcn->id,
            'exam_period' => 'December 2026',
        ]);

    $batch->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/PrintAttestationLetters')
            ->has('documents', 2)
            ->where('documents.0.snapshot.regulatory_body.code', 'PCN')
            ->where('documents.1.snapshot.regulatory_body.code', 'PCN')
            ->where('documents.0.snapshot.attestation.exam_period', 'December 2026')
        );

    $issuedOne->refresh();
    expect($issuedOne->printed_count)->toBe(2);
    expect($issuedOne->verification_token)->toBe($originalToken);
    expect($issuedOne->snapshot_json['reference_number'] ?? null)->toBe($originalRef);
});

test('public QR verification reveals attestation reference number and evaluates 6-month expiry accurately', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create([
        'code' => 'MLSCN',
        'name' => 'Medical Laboratory Science Council of Nigeria',
        'short_name' => 'MLSCN',
    ]);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'name' => 'Medical Laboratory Technician',
        'department_name' => 'Department of Medical Laboratory',
    ]);

    $freshStudent = Student::factory()->create([
        'program_id' => $program->id,
        'full_name' => 'HALIMA SADIYA',
        'matric_number' => 'CSHT/MLT/25/010',
    ]);

    $expiredStudent = Student::factory()->create([
        'program_id' => $program->id,
        'full_name' => 'KABIRU AHMED',
        'matric_number' => 'CSHT/MLT/24/011',
    ]);

    $today = CarbonImmutable::today();
    $sevenMonthsAgo = $today->subMonths(7);

    // Issue fresh attestation (valid)
    $this->actingAs($admin)
        ->get(route('admin.documents.attestation.preview', [
            'student' => $freshStudent->id,
            'issued_date' => $today->toDateString(),
        ]))
        ->assertOk();

    // Issue older attestation (expired > 6 months ago)
    $this->actingAs($admin)
        ->get(route('admin.documents.attestation.preview', [
            'student' => $expiredStudent->id,
            'issued_date' => $sevenMonthsAgo->toDateString(),
        ]))
        ->assertOk();

    $freshDoc = IssuedDocument::query()
        ->where('student_id', $freshStudent->id)
        ->where('document_type', DocumentType::Attestation->value)
        ->firstOrFail();

    $expiredDoc = IssuedDocument::query()
        ->where('student_id', $expiredStudent->id)
        ->where('document_type', DocumentType::Attestation->value)
        ->firstOrFail();

    auth()->logout();

    // Fresh attestation verifies as valid with official reference number
    $this->get(route('verify.show', $freshDoc->verification_token))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('public/VerifyDocument')
            ->where('verified', true)
            ->where('document.document_type', 'attestation')
            ->where('document.is_expired', false)
            ->where('document.snapshot.reference_number', $freshDoc->snapshot_json['reference_number'])
            ->where('document.snapshot.regulatory_body.code', 'MLSCN')
        );

    // Older attestation verifies as authentic but expired
    $this->get(route('verify.show', $expiredDoc->verification_token))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('public/VerifyDocument')
            ->where('verified', true)
            ->where('document.document_type', 'attestation')
            ->where('document.is_expired', true)
            ->where('document.snapshot.reference_number', $expiredDoc->snapshot_json['reference_number'])
        );
});
