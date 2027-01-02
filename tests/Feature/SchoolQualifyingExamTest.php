<?php

use App\Enums\DocumentType;
use App\Models\GradingSystem;
use App\Models\IssuedDocument;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('admin can create, validate, assign, and guard deletion of grading systems on programmes', function (): void {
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

    // Cannot delete grading system while assigned to a programme
    $this->actingAs($admin)
        ->delete(route('admin.grading-systems.destroy', $system))
        ->assertSessionHasErrors('grading_system');
});

test('admin can edit student cgpa and bulk import student cgpa csv resolved via programme grading system', function (): void {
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

    // Manual update rejects CGPA exceeding programme grading system scale
    $this->actingAs($admin)
        ->put(route('admin.students.update', $existingStudent), [
            'full_name' => 'RAHAMA MUSTAPHA',
            'matric_number' => 'CSHT/CHEW/23/001',
            'graduation_session' => '2025/2026',
            'cgpa' => 4.75,
            'academic_record' => 'Good',
            'conduct' => 'Good',
            'testimonial_comment' => 'Satisfactory',
        ])
        ->assertSessionHasErrors('cgpa');

    // Manual update succeeds with valid CGPA
    $this->actingAs($admin)
        ->put(route('admin.students.update', $existingStudent), [
            'full_name' => 'RAHAMA MUSTAPHA',
            'matric_number' => 'CSHT/CHEW/23/001',
            'graduation_session' => '2025/2026',
            'cgpa' => 3.72,
            'academic_record' => 'Good',
            'conduct' => 'Good',
            'testimonial_comment' => 'Satisfactory',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $existingStudent->refresh();
    expect((float) $existingStudent->cgpa)->toBe(3.72);
    expect($existingStudent->matric_number)->toBe('CSHT/CHEW/23/001');
    expect($existingStudent->graduation_session)->toBe('2025/2026');
    expect($existingStudent->qualifyingBand()?->classification)->toBe('Distinction');

    // Bulk CSV import directly updates/creates students
    $csvContent = implode("\n", [
        'Matric Number,Full Name,CGPA,Graduation Session,Exam Number',
        'CSHT/CHEW/23/001,RAHAMA MUSTAPHA,3.80,2025/2026,B/130/074/24',
        'CSHT/CHEW/23/002,IBRAHIM SANI,3.20,2025/2026,',
        'CSHT/CHEW/23/003,MUSA DAUDA,1.50,2025/2026,',
    ]);

    $csvFile = UploadedFile::fake()->createWithContent('students-cgpa.csv', $csvContent);

    $this->actingAs($admin)
        ->post(route('admin.students.cgpa.preview'), [
            'program_id' => $program->id,
            'file' => $csvFile,
        ])
        ->assertRedirect(route('admin.students.index'))
        ->assertSessionHas('student_cgpa_import_preview');

    $preview = session('student_cgpa_import_preview');
    expect($preview['total_rows'])->toBe(3);
    expect($preview['passed_count'])->toBe(2);
    expect($preview['failed_count'])->toBe(1);

    $this->actingAs($admin)
        ->post(route('admin.students.cgpa.commit'), [
            'token' => $preview['token'],
        ])
        ->assertRedirect(route('admin.students.index'))
        ->assertSessionHas('success');

    $rahama = Student::query()->where('matric_number', 'CSHT/CHEW/23/001')->firstOrFail();
    $ibrahim = Student::query()->where('matric_number', 'CSHT/CHEW/23/002')->firstOrFail();
    $musa = Student::query()->where('matric_number', 'CSHT/CHEW/23/003')->firstOrFail();

    expect($rahama->id)->toBe($existingStudent->id);
    expect((float) $rahama->cgpa)->toBe(3.80);
    expect($rahama->qualifyingBand()?->classification)->toBe('Distinction');
    expect($rahama->isEligibleForSchoolQualifying())->toBeTrue();

    expect($ibrahim->qualifyingBand()?->classification)->toBe('Upper Credit');
    expect($ibrahim->isEligibleForSchoolQualifying())->toBeTrue();

    expect($musa->qualifyingBand()?->classification)->toBe('Fail');
    expect($musa->isEligibleForSchoolQualifying())->toBeFalse();

    // Passport ZIP still matches matric_number automatically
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
    expect($ibrahim->fresh()?->passport_path)->not->toBeNull();
});

test('qualifying statement printing requires matric number, graduation session, passing cgpa, and programme grading system', function (): void {
    $admin = User::factory()->admin()->create();
    $system = GradingSystem::factory()->create(['name' => 'College 4.00 Scale', 'scale_max' => 4.00]);
    $program = Program::factory()->create([
        'name' => 'Medical Laboratory Technician',
        'department_name' => 'Department of Medical Laboratory',
        'grading_system_id' => $system->id,
    ]);
    $ungradedProgram = Program::factory()->create([
        'grading_system_id' => null,
    ]);

    $passedOne = Student::factory()->create([
        'program_id' => $program->id,
        'matric_number' => 'CSHT/MLT/23/010',
        'graduation_session' => '2025/2026',
        'cgpa' => 3.80,
    ]);
    $passedTwo = Student::factory()->create([
        'program_id' => $program->id,
        'matric_number' => 'CSHT/MLT/23/011',
        'graduation_session' => '2025/2026',
        'cgpa' => 3.15,
    ]);
    $failed = Student::factory()->create([
        'program_id' => $program->id,
        'matric_number' => 'CSHT/MLT/23/099',
        'graduation_session' => '2025/2026',
        'cgpa' => 1.45,
    ]);
    $missingMatric = Student::factory()->create([
        'program_id' => $program->id,
        'matric_number' => null,
        'graduation_session' => '2025/2026',
        'cgpa' => 3.60,
    ]);
    $missingSession = Student::factory()->create([
        'program_id' => $program->id,
        'matric_number' => 'CSHT/MLT/23/012',
        'graduation_session' => null,
        'cgpa' => 3.60,
    ]);
    $noScaleStudent = Student::factory()->create([
        'program_id' => $ungradedProgram->id,
        'matric_number' => 'CSHT/UNSET/23/001',
        'graduation_session' => '2025/2026',
        'cgpa' => 3.60,
    ]);

    // Blocked for failed, missing matric, missing session, or unset programme grading system
    $this->actingAs($admin)
        ->get(route('admin.documents.qualifying.preview', $failed))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.documents.qualifying.preview', $missingMatric))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.documents.qualifying.preview', $missingSession))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.documents.qualifying.preview', $noScaleStudent))
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.documents.qualifying.print'), [
            'student_ids' => [$passedOne->id, $failed->id],
        ])
        ->assertForbidden();

    expect(IssuedDocument::query()->count())->toBe(0);

    // Index in qualifying mode returns passed candidate
    $this->actingAs($admin)
        ->get(route('admin.documents.index', [
            'mode' => 'qualifying',
            'eligibility' => 'passed',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/OfficialDocuments')
            ->where('mode', 'qualifying')
            ->where('filters.eligibility', 'passed')
            ->has('qualifyingResults.data', 2)
        );

    // Single preview works for eligible student
    $single = $this->actingAs($admin)
        ->get(route('admin.documents.qualifying.preview', [
            'student' => $passedOne->id,
            'issued_date' => '2026-12-08',
        ]));

    $single->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/PrintQualifyingStatements')
            ->has('documents', 1)
            ->where('documents.0.snapshot.student.matric_number', 'CSHT/MLT/23/010')
            ->where('documents.0.snapshot.qualifying.classification', 'Distinction')
        );
    $single->assertSee('School Qualifying Examinations Result');
    $single->assertSee('Distinction');

    // Batch PRG printing works and increments print count cleanly
    $batchResponse = $this->actingAs($admin)
        ->followingRedirects()
        ->post(route('admin.documents.qualifying.print'), [
            'student_ids' => [$passedOne->id, $passedTwo->id],
            'issued_date' => '2026-12-08',
        ]);

    $batchResponse->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/PrintQualifyingStatements')
            ->has('documents', 2)
            ->where('documents.0.snapshot.student.matric_number', 'CSHT/MLT/23/010')
            ->where('documents.1.snapshot.student.matric_number', 'CSHT/MLT/23/011')
        );

    $issuedOne = IssuedDocument::query()
        ->where('student_id', $passedOne->id)
        ->where('document_type', DocumentType::SchoolQualifying->value)
        ->firstOrFail();

    expect($issuedOne->attempt_id)->toBeNull();
    expect($issuedOne->printed_count)->toBe(2);

    // Public QR verification works without login
    auth()->logout();
    $verify = $this->get(route('verify.show', $issuedOne->verification_token));
    $verify->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('public/VerifyDocument')
            ->where('verified', true)
            ->where('document.snapshot.student.matric_number', 'CSHT/MLT/23/010')
        );
    $verify->assertSee('School Qualifying Examinations Result');
    $verify->assertSee('Distinction');
});

test('admin can create a student record with passport and print qualifying statement immediately', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $gradingSystem = GradingSystem::factory()->create(['name' => 'NBTE 4.00 Scale', 'scale_max' => 4.00]);
    $program = Program::factory()->create([
        'name' => 'Community Health Extension Worker',
        'department_name' => 'Department of Community Health',
        'grading_system_id' => $gradingSystem->id,
    ]);

    // Missing both matric_number and exam_number is rejected
    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'program_id' => $program->id,
            'full_name' => 'AISHATU BELLO',
        ])
        ->assertSessionHasErrors(['matric_number', 'exam_number']);

    // CGPA exceeding programme grading system scale is rejected
    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'program_id' => $program->id,
            'full_name' => 'AISHATU BELLO',
            'matric_number' => 'CSHT/CHEW/24/101',
            'graduation_session' => '2025/2026',
            'cgpa' => 4.50,
        ])
        ->assertSessionHasErrors('cgpa');

    // Create a student with passport upload (exam_number defaults to matric_number)
    $passport = UploadedFile::fake()->image('passport.jpg', 300, 300);

    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'program_id' => $program->id,
            'full_name' => 'AISHATU BELLO',
            'matric_number' => 'csht/chew/24/101',
            'graduation_session' => '2025/2026',
            'cgpa' => 3.75,
            'gender' => 'Female',
            'entry_year' => 2023,
            'graduation_year' => 2026,
            'passport' => $passport,
        ])
        ->assertRedirect(route('admin.students.index'))
        ->assertSessionHas('success');

    $student = Student::query()->where('matric_number', 'CSHT/CHEW/24/101')->firstOrFail();
    expect($student->exam_number)->toBe('CSHT/CHEW/24/101');
    expect($student->full_name)->toBe('AISHATU BELLO');
    expect((float) $student->cgpa)->toBe(3.75);
    expect($student->qualifyingBand()?->classification)->toBe('Distinction');
    expect($student->isEligibleForSchoolQualifying())->toBeTrue();
    expect($student->passport_path)->toBe('passports/CSHTCHEW24101.jpg');
    Storage::disk('public')->assertExists('passports/CSHTCHEW24101.jpg');

    // Duplicate matric_number is rejected
    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'program_id' => $program->id,
            'full_name' => 'DUPLICATE CANDIDATE',
            'matric_number' => 'CSHT/CHEW/24/101',
        ])
        ->assertSessionHasErrors('matric_number');

    // Create & immediately redirect to print Qualifying Statement
    $passportTwo = UploadedFile::fake()->image('passport2.png', 240, 240);

    $response = $this->actingAs($admin)
        ->followingRedirects()
        ->post(route('admin.students.store'), [
            'program_id' => $program->id,
            'full_name' => 'SULEIMAN USMAN',
            'matric_number' => 'CSHT/CHEW/24/102',
            'graduation_session' => '2025/2026',
            'cgpa' => 3.25,
            'passport' => $passportTwo,
            'print_qualifying' => true,
        ]);

    $response->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/PrintQualifyingStatements')
            ->has('documents', 1)
            ->where('documents.0.snapshot.student.full_name', 'SULEIMAN USMAN')
            ->where('documents.0.snapshot.student.matric_number', 'CSHT/CHEW/24/102')
            ->where('documents.0.snapshot.student.passport_url', '/storage/passports/CSHTCHEW24102.jpg')
            ->where('documents.0.snapshot.program.name', 'Community Health Extension Worker')
            ->where('documents.0.snapshot.program.department_name', 'Department of Community Health')
            ->where('documents.0.snapshot.qualifying.classification', 'Upper Credit')
        );

    expect(IssuedDocument::query()
        ->where('document_type', DocumentType::SchoolQualifying->value)
        ->count())->toBe(1);
});

test('student create and edit strictly validate graduation session, cgpa precision, gender, entry year, and evaluation selects', function (): void {
    $admin = User::factory()->admin()->create();
    $gradingSystem = GradingSystem::factory()->create(['name' => 'NBTE 4.00 Scale', 'scale_max' => 4.00]);
    $program = Program::factory()->create(['grading_system_id' => $gradingSystem->id]);

    // Invalid graduation session formats rejected on create
    foreach (['2025', '2025-2026', '2025/2027', '2026/2025', '2025/2025'] as $badSession) {
        $this->actingAs($admin)
            ->post(route('admin.students.store'), [
                'program_id' => $program->id,
                'full_name' => 'TEST STUDENT',
                'matric_number' => 'CSHT/VAL/24/001',
                'graduation_session' => $badSession,
            ])
            ->assertSessionHasErrors('graduation_session');
    }

    // Invalid CGPA (>2 decimal places), invalid gender, 2-digit entry year, graduation < entry year, and arbitrary evaluation values rejected
    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'program_id' => $program->id,
            'full_name' => 'TEST STUDENT',
            'matric_number' => 'CSHT/VAL/24/001',
            'graduation_session' => '2025/2026',
            'cgpa' => '3.654',
            'gender' => 'Other',
            'entry_year' => 23,
            'graduation_year' => 2022,
            'academic_record' => 'Random Text',
            'conduct' => 'Random Conduct',
            'testimonial_comment' => 'Random Comment',
        ])
        ->assertSessionHasErrors([
            'cgpa',
            'gender',
            'entry_year',
            'academic_record',
            'conduct',
            'testimonial_comment',
        ]);

    // Graduation year earlier than valid 4-digit entry year is rejected
    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'program_id' => $program->id,
            'full_name' => 'TEST STUDENT',
            'matric_number' => 'CSHT/VAL/24/001',
            'entry_year' => 2025,
            'graduation_year' => 2024,
        ])
        ->assertSessionHasErrors('graduation_year');

    // Valid student creation defaults evaluation fields to average options
    $this->actingAs($admin)
        ->post(route('admin.students.store'), [
            'program_id' => $program->id,
            'full_name' => 'FATIMA GARBA',
            'matric_number' => 'CSHT/VAL/24/001',
            'graduation_session' => '2025/2026',
            'cgpa' => '3.65',
            'gender' => 'Female',
            'entry_year' => 2023,
            'graduation_year' => 2026,
        ])
        ->assertRedirect(route('admin.students.index'))
        ->assertSessionHas('success');

    $student = Student::query()->where('matric_number', 'CSHT/VAL/24/001')->firstOrFail();
    expect($student->academic_record)->toBe('Good');
    expect($student->conduct)->toBe('Good');
    expect($student->testimonial_comment)->toBe('Satisfactory performance; recommended.');

    // Edit rejects invalid session, >2 decimal cgpa, and invalid comment
    $this->actingAs($admin)
        ->put(route('admin.students.update', $student), [
            'full_name' => 'FATIMA GARBA',
            'matric_number' => 'CSHT/VAL/24/001',
            'graduation_session' => '2025/2028',
            'cgpa' => '3.755',
            'gender' => 'Invalid',
            'entry_year' => 2025,
            'graduation_year' => 2023,
            'academic_record' => 'Not Allowed',
            'conduct' => 'Not Allowed',
            'testimonial_comment' => 'Not Allowed',
        ])
        ->assertSessionHasErrors([
            'graduation_session',
            'cgpa',
            'gender',
            'graduation_year',
            'academic_record',
            'conduct',
            'testimonial_comment',
        ]);

    // Edit succeeds with curated select values and valid consecutive session
    $this->actingAs($admin)
        ->put(route('admin.students.update', $student), [
            'full_name' => 'FATIMA GARBA',
            'matric_number' => 'CSHT/VAL/24/001',
            'graduation_session' => '2026/2027',
            'cgpa' => '3.80',
            'gender' => 'Female',
            'entry_year' => 2024,
            'graduation_year' => 2027,
            'academic_record' => 'Very Good',
            'conduct' => 'Exemplary',
            'testimonial_comment' => 'Outstanding performance; highly recommended.',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $student->refresh();
    expect($student->graduation_session)->toBe('2026/2027');
    expect($student->academic_record)->toBe('Very Good');
    expect($student->conduct)->toBe('Exemplary');
    expect($student->testimonial_comment)->toBe('Outstanding performance; highly recommended.');
});
