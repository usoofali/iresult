<?php

use App\Enums\DocumentType;
use App\Models\ExamDiet;
use App\Models\IssuedDocument;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use App\Models\User;
use App\Services\QrCodeSvgService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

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

    // Verify 4-module quiet zone & mirrored ISO 18004 format information strips
    preg_match('/viewBox="0 0 (\d+) \d+"/', $shortSvg, $viewBox);
    $total = (int) $viewBox[1];
    $size = $total - 8;
    $grid = array_fill(0, $size, array_fill(0, $size, 0));
    preg_match_all('/M(\d+) (\d+)h1v1h-1z/', $shortSvg, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        $grid[(int) $match[2] - 4][(int) $match[1] - 4] = 1;
    }

    // Format info copies (bits 0..14) around top-left and bottom-left/top-right must match bit-for-bit
    $copyOne = [
        [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
        [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
    ];
    $copyTwo = [
        [$size - 1, 8], [$size - 2, 8], [$size - 3, 8], [$size - 4, 8], [$size - 5, 8], [$size - 6, 8], [$size - 7, 8],
        [8, $size - 8], [8, $size - 7], [8, $size - 6], [8, $size - 5], [8, $size - 4], [8, $size - 3], [8, $size - 2], [8, $size - 1],
    ];
    for ($i = 0; $i < 15; $i++) {
        expect($grid[$copyOne[$i][0]][$copyOne[$i][1]])
            ->toBe($grid[$copyTwo[$i][0]][$copyTwo[$i][1]]);
    }
});

test('guests are blocked from admin official document routes', function (): void {
    $attempt = StudentExamAttempt::factory()->create();

    $this->get(route('admin.documents.index'))->assertRedirect(route('admin.login'));
    $this->get(route('admin.documents.preview', ['attempt' => $attempt->id, 'type' => 'statement']))
        ->assertRedirect(route('admin.login'));
    $this->post(route('admin.documents.print'), [])->assertRedirect(route('admin.login'));
});

test('official statement printing is strictly blocked for non-passed students while testimonials can be printed for all students', function (): void {
    $admin = User::factory()->admin()->create();
    $referred = StudentExamAttempt::factory()->referred()->create();

    $this->actingAs($admin)
        ->get(route('admin.documents.preview', ['attempt' => $referred->id, 'type' => 'statement']))
        ->assertForbidden();

    $passed = StudentExamAttempt::factory()->create(['is_passed' => true]);

    // Mixed Statement batch containing 1 referred candidate must also be blocked atomically
    $this->actingAs($admin)
        ->post(route('admin.documents.print'), [
            'attempt_ids' => [$passed->id, $referred->id],
            'document_type' => DocumentType::Statement->value,
        ])
        ->assertForbidden();

    expect(IssuedDocument::query()->count())->toBe(0);

    // Testimonial printing is allowed for non-passed candidates individually, in mixed batches, and via print-all
    $this->actingAs($admin)
        ->get(route('admin.documents.preview', ['attempt' => $referred->id, 'type' => 'testimonial']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/PrintTestimonials')
            ->has('documents', 1)
        );

    $this->actingAs($admin)
        ->followingRedirects()
        ->post(route('admin.documents.print'), [
            'attempt_ids' => [$passed->id, $referred->id],
            'document_type' => DocumentType::Testimonial->value,
        ])
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/PrintTestimonials')
            ->has('documents', 2)
        );

    $this->actingAs($admin)
        ->followingRedirects()
        ->post(route('admin.documents.testimonials.print-all'), [
            'eligibility' => 'all',
        ])
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/PrintTestimonials')
            ->has('documents', 2)
        );

    expect(IssuedDocument::query()->where('document_type', DocumentType::Testimonial->value)->count())->toBe(2);
    expect(IssuedDocument::query()->where('document_type', DocumentType::Statement->value)->count())->toBe(0);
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

    // Batch testimonial printing (PRG redirect to refresh-safe GET /admin/documents/print)
    $batchResponse = $this->actingAs($admin)
        ->followingRedirects()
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

    // Direct GET /admin/documents/print without a batch token redirects cleanly instead of 405
    $this->actingAs($admin)
        ->get(route('admin.documents.print.show'))
        ->assertRedirect(route('admin.documents.index'));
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

    // Public access without logging in (also falls back to student's passport if uploaded after issue)
    $student->update(['passport_path' => 'passports/MLSCN251234.jpg']);

    $verifyResponse = $this->get(route('verify.show', $doc->verification_token));
    $verifyResponse->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('public/VerifyDocument')
            ->where('verified', true)
            ->where('document.snapshot.student.full_name', 'HALIMATU NASIR SULAIMAN')
            ->where('document.snapshot.student.exam_number', 'MLSCN/25/1234')
            ->where('document.passport_url', '/storage/passports/MLSCN251234.jpg')
        );

    // Public /verify index & query lookup
    $this->get(route('verify.index'))->assertOk();
    $this->get(route('verify.index', ['token' => $doc->verification_token]))
        ->assertRedirect(route('verify.show', $doc->verification_token));

    // Unknown token
    $invalidResponse = $this->get(route('verify.show', 'NONEXISTENT-TOKEN-123'));
    $invalidResponse->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('public/VerifyDocument')
            ->where('verified', false)
            ->where('searched', true)
            ->where('document', null)
        );
});

test('official documents index filters candidates by selected exam diet and passes diet metadata', function (): void {
    $admin = User::factory()->admin()->create();
    $dietOne = ExamDiet::factory()->create([
        'title' => 'May/June 2026 Regular',
        'exam_year' => 2026,
    ]);
    $dietTwo = ExamDiet::factory()->create([
        'regulatory_body_id' => $dietOne->regulatory_body_id,
        'title' => 'October 2026 Resit',
        'exam_year' => 2026,
        'exam_type' => 'resit',
    ]);

    $attemptOne = StudentExamAttempt::factory()->create([
        'exam_diet_id' => $dietOne->id,
        'is_passed' => true,
        'overall_status' => 'PASS',
    ]);
    StudentExamAttempt::factory()->create([
        'exam_diet_id' => $dietTwo->id,
        'is_passed' => true,
        'overall_status' => 'PASS',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.documents.index', [
            'exam_diet_id' => $dietOne->id,
        ]));

    $response->assertOk();

    /** @var array<string, mixed> $pageProps */
    $pageProps = $response->inertiaProps();
    expect($pageProps['filters']['exam_diet_id'])->toBe($dietOne->id);
    expect($pageProps['attempts']['data'])->toHaveCount(1);
    expect($pageProps['attempts']['data'][0]['id'])->toBe($attemptOne->id);
    expect($pageProps['attempts']['data'][0]['exam_diet_title'])->toBe('May/June 2026 Regular');
    expect($pageProps['diets'])->toHaveCount(2);
    expect($pageProps['diets'][0])->toHaveKeys(['id', 'title', 'exam_year', 'exam_type', 'regulatory_body']);
});
