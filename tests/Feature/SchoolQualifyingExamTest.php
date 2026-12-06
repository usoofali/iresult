<?php

use App\Enums\DocumentType;
use App\Models\GradingSystem;
use App\Models\IssuedDocument;
use App\Models\Program;
use App\Models\QualifyingResult;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('admin can create, update, validate, and assign grading systems to programmes', function (): void {
    $admin = User::factory()->admin()->create();
    $program = Program::factory()->create();

    // Overlapping bands rejected
    $this->actingAs($admin)
        ->post(route('admin.grading-systems.store'), [
            'name' => 'Broken Overlap Scale',
            'scale_max' => 4.00,
            'bands' => [
                ['min_cgpa' => 3.00, 'max_cgpa' => 4.00, 'classification' => 'Distinction', 'is_passing' => true],
                ['min_cgpa' => 2.50, 'max_cgpa' => 3.20, 'classification' => 'Credit', 'is_passing' => true],
            ],
        ])
        ->assertSessionHasErrors('bands');

    // Valid grading system created
    $this->actingAs($admin)
        ->post(route('admin.grading-systems.store'), [
            'name' => 'CHEW 4.00 Scale',
            'scale_max' => 4.00,
            'description' => 'College internal grading scale',
            'is_default' => true,
            'bands' => [
                ['min_cgpa' => 3.50, 'max_cgpa' => 4.00, 'classification' => 'Distinction', 'is_passing' => true],
                ['min_cgpa' => 2.50, 'max_cgpa' => 3.49, 'classification' => 'Credit', 'is_passing' => true],
                ['min_cgpa' => 2.00, 'max_cgpa' => 2.49, 'classification' => 'Pass', 'is_passing' => true],
                ['min_cgpa' => 0.00, 'max_cgpa' => 1.99, 'classification' => 'Fail', 'is_passing' => false],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $system = GradingSystem::query()->where('name', 'CHEW 4.00 Scale')->firstOrFail();
    expect($system->bands()->count())->toBe(4);
    expect($system->classifyCgpa(3.75)?->classification)->toBe('Distinction');
    expect($system->classifyCgpa(1.80)?->is_passing)->toBeFalse();

    // Assign to programme
    $this->actingAs($admin)
        ->patch(route('admin.programs.grading-system', $program), [
            'grading_system_id' => $system->id,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($program->fresh()?->grading_system_id)->toBe($system->id);
});

test('admin can import qualifying cgpa csv, classify candidates, and match passports by matric number', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $gradingSystem = GradingSystem::factory()->create(['name' => 'NBTE 4.00 Scale', 'scale_max' => 4.00]);
    $program = Program::factory()->create(['grading_system_id' => $gradingSystem->id]);

    $existingStudent = Student::factory()->create([
        'program_id' => $program->id,
        'exam_number' => 'B/130/074/24',
        'full_name' => 'RAHAMA MUSTAPHA',
        'passport_path' => 'passports/B13007424.jpg',
    ]);

    $csvContent = implode("\n", [
        'Matric Number,Full Name,CGPA,Graduation Session,Exam Number',
        'CSHT/CHEW/23/001,RAHAMA MUSTAPHA,3.72,2025/2026,B/130/074/24',
        'CSHT/CHEW/23/002,IBRAHIM SANI,3.20,2025/2026,',
        'CSHT/CHEW/23/003,MUSA DAUDA,1.50,2025/2026,',
    ]);

    $csvFile = UploadedFile::fake()->createWithContent('qualifying.csv', $csvContent);

    $this->actingAs($admin)
        ->post(route('admin.qualifying-results.preview'), [
            'program_id' => $program->id,
            'file' => $csvFile,
        ])
        ->assertRedirect(route('admin.qualifying-results.index'))
        ->assertSessionHas('qualifying_import_preview');

    $preview = session('qualifying_import_preview');
    expect($preview['total_rows'])->toBe(3);
    expect($preview['passed_count'])->toBe(2);
    expect($preview['failed_count'])->toBe(1);

    $this->actingAs($admin)
        ->post(route('admin.qualifying-results.commit'), [
            'token' => $preview['token'],
        ])
        ->assertRedirect(route('admin.qualifying-results.index'))
        ->assertSessionHas('success');

    $rahama = QualifyingResult::query()->where('matric_number', 'CSHT/CHEW/23/001')->firstOrFail();
    $ibrahim = QualifyingResult::query()->where('matric_number', 'CSHT/CHEW/23/002')->firstOrFail();
    $musa = QualifyingResult::query()->where('matric_number', 'CSHT/CHEW/23/003')->firstOrFail();

    expect($rahama->student_id)->toBe($existingStudent->id);
    expect($rahama->classification)->toBe('Distinction');
    expect($rahama->is_passed)->toBeTrue();
    expect($ibrahim->classification)->toBe('Upper Credit');
    expect($musa->classification)->toBe('Fail');
    expect($musa->is_passed)->toBeFalse();

    // Passport ZIP matches matric_number automatically
    $png = (function (): string {
        $img = imagecreatetruecolor(200, 200);
        ob_start();
        imagepng($img);
        $bin = (string) ob_get_clean();
        imagedestroy($img);

        return $bin;
    })();

    $zipPath = tempnam(sys_get_temp_dir(), 'matric_zip_');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $zip->addFromString('CSHT_CHEW_23_002.png', $png);
    $zip->close();

    $this->actingAs($admin)
        ->post(route('admin.passport-imports.store'), [
            'archive' => new UploadedFile($zipPath, 'passports.zip', 'application/zip', null, true),
        ])
        ->assertRedirect(route('admin.passport-imports.index'));

    @unlink($zipPath);
    expect($ibrahim->student->fresh()?->passport_path)->not->toBeNull();
});

test('qualifying statement printing enforces pass eligibility, supports prg batch print, and verifies via qr token', function (): void {
    $admin = User::factory()->admin()->create();
    $system = GradingSystem::factory()->create(['name' => 'College 4.00 Scale', 'scale_max' => 4.00]);
    $program = Program::factory()->create([
        'name' => 'Medical Laboratory Technician',
        'department_name' => 'Department of Medical Laboratory',
        'grading_system_id' => $system->id,
    ]);

    $passedOne = QualifyingResult::factory()->create([
        'program_id' => $program->id,
        'grading_system_id' => $system->id,
        'matric_number' => 'CSHT/MLT/23/010',
        'graduation_session' => '2025/2026',
        'cgpa' => 3.80,
        'classification' => 'Distinction',
        'is_passed' => true,
    ]);
    $passedTwo = QualifyingResult::factory()->create([
        'program_id' => $program->id,
        'grading_system_id' => $system->id,
        'matric_number' => 'CSHT/MLT/23/011',
        'graduation_session' => '2025/2026',
        'cgpa' => 3.15,
        'classification' => 'Upper Credit',
        'is_passed' => true,
    ]);
    $failed = QualifyingResult::factory()->failed()->create([
        'program_id' => $program->id,
        'grading_system_id' => $system->id,
        'matric_number' => 'CSHT/MLT/23/099',
        'graduation_session' => '2025/2026',
    ]);

    // Blocked for failed candidate
    $this->actingAs($admin)
        ->get(route('admin.documents.qualifying.preview', $failed))
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.documents.qualifying.print'), [
            'qualifying_result_ids' => [$passedOne->id, $failed->id],
        ])
        ->assertForbidden();

    expect(IssuedDocument::query()->count())->toBe(0);

    // Single preview works for passed candidate
    $single = $this->actingAs($admin)
        ->get(route('admin.documents.qualifying.preview', [
            'qualifyingResult' => $passedOne->id,
            'issued_date' => '2026-12-06',
        ]));

    $single->assertOk();
    $single->assertSee('School Qualifying Examination Statement of Result');
    $single->assertSee('CSHT/MLT/23/010');
    $single->assertSee('Distinction');

    // Batch PRG printing works and reuses print count safely on refresh
    $batchResponse = $this->actingAs($admin)
        ->followingRedirects()
        ->post(route('admin.documents.qualifying.print'), [
            'qualifying_result_ids' => [$passedOne->id, $passedTwo->id],
            'issued_date' => '2026-12-06',
        ]);

    $batchResponse->assertOk();
    $batchResponse->assertSee('CSHT/MLT/23/010');
    $batchResponse->assertSee('CSHT/MLT/23/011');

    $issuedOne = IssuedDocument::query()
        ->where('qualifying_result_id', $passedOne->id)
        ->where('document_type', DocumentType::SchoolQualifying->value)
        ->firstOrFail();

    expect($issuedOne->printed_count)->toBe(2);

    // Public QR verification works without login
    auth()->logout();
    $verify = $this->get(route('verify.show', $issuedOne->verification_token));
    $verify->assertOk();
    $verify->assertSee('School Qualifying Examination Statement of Result');
    $verify->assertSee('CSHT/MLT/23/010');
    $verify->assertSee('Distinction');
});
