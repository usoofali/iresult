<?php

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function makePngBinary(int $width = 600, int $height = 600): string
{
    $image = imagecreatetruecolor($width, $height);
    $color = imagecolorallocate($image, 20, 120, 70);
    imagefill($image, 0, 0, $color);
    ob_start();
    imagepng($image);
    $binary = ob_get_clean();
    imagedestroy($image);

    return (string) $binary;
}

test('admin can bulk upload passport zip matching normalized filenames and manifest.csv', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $studentOne = Student::factory()->create(['exam_number' => 'B/130/074/24', 'full_name' => 'RAHAMA MUSTAPHA']);
    $studentTwo = Student::factory()->create(['exam_number' => 'PD/CSG/23/61908', 'full_name' => 'KHADIJA ABDULLAHI']);
    $studentMissing = Student::factory()->create(['exam_number' => 'PCN/PT/025/COM/99', 'full_name' => 'UNPHOTOGRAPHED']);

    $zipPath = tempnam(sys_get_temp_dir(), 'passports_');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $zip->addFromString('B_130_074_24.png', makePngBinary(600, 600));
    $zip->addFromString('photo_khadija.png', makePngBinary(300, 300));
    $zip->addFromString('manifest.csv', "filename,exam_number\nphoto_khadija.png,PD/CSG/23/61908\n");
    $zip->addFromString('UNKNOWN_999.png', makePngBinary(200, 200));
    $zip->addFromString('notes.txt', 'not an image');
    $zip->close();

    $uploaded = new UploadedFile($zipPath, 'passports.zip', 'application/zip', null, true);

    $this->actingAs($admin)
        ->post(route('admin.passport-imports.store'), [
            'archive' => $uploaded,
        ])
        ->assertRedirect(route('admin.passport-imports.index'))
        ->assertSessionHas('success');

    $report = session('passport_report');
    expect($report['processed_images'])->toBe(3);
    expect($report['matched_count'])->toBe(2);
    expect($report['unmatched_files'])->toBe(['UNKNOWN_999.png']);
    expect($report['invalid_files'])->toBe(['notes.txt']);
    expect($report['students_missing_passport_count'])->toBe(1);

    $studentOne->refresh();
    $studentTwo->refresh();
    $studentMissing->refresh();

    expect($studentOne->passport_path)->toBe('passports/B13007424.jpg');
    expect($studentTwo->passport_path)->toBe('passports/PDCSG2361908.jpg');
    expect($studentMissing->passport_path)->toBeNull();

    Storage::disk('public')->assertExists('passports/B13007424.jpg');
    Storage::disk('public')->assertExists('passports/PDCSG2361908.jpg');

    // Verify oversized image (600x600) was resized to <= 400px
    $savedBinary = Storage::disk('public')->get('passports/B13007424.jpg');
    $info = getimagesizefromstring((string) $savedBinary);
    expect($info[0])->toBeLessThanOrEqual(400);
    expect($info[1])->toBeLessThanOrEqual(400);

    @unlink($zipPath);
});

test('admin can upload passport zip in chunks and assemble before importing', function (): void {
    Storage::fake('public');
    Storage::fake('local');

    $admin = User::factory()->admin()->create();
    $student = Student::factory()->create([
        'exam_number' => 'B/130/074/24',
        'full_name' => 'RAHAMA MUSTAPHA',
    ]);

    $zipPath = tempnam(sys_get_temp_dir(), 'chunked_passports_');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $zip->addFromString('B_130_074_24.png', makePngBinary(500, 500));
    $zip->close();

    $binary = (string) file_get_contents($zipPath);
    @unlink($zipPath);

    $totalSize = strlen($binary);
    $midpoint = (int) floor($totalSize / 2);
    $parts = [
        substr($binary, 0, $midpoint),
        substr($binary, $midpoint),
    ];

    $uploadId = (string) Str::uuid();

    foreach ($parts as $index => $partBinary) {
        $chunkFile = UploadedFile::fake()->createWithContent("passports.zip.part{$index}", $partBinary);

        $this->actingAs($admin)
            ->postJson(route('admin.passport-imports.chunks'), [
                'upload_id' => $uploadId,
                'chunk_index' => $index,
                'total_chunks' => count($parts),
                'total_size' => $totalSize,
                'filename' => 'passports.zip',
                'chunk' => $chunkFile,
            ])
            ->assertOk()
            ->assertJson([
                'received_chunks' => $index + 1,
                'total_chunks' => count($parts),
            ]);
    }

    $this->actingAs($admin)
        ->post(route('admin.passport-imports.store'), [
            'upload_id' => $uploadId,
        ])
        ->assertRedirect(route('admin.passport-imports.index'))
        ->assertSessionHas('success');

    $student->refresh();
    expect($student->passport_path)->toBe('passports/B13007424.jpg');
    Storage::disk('public')->assertExists('passports/B13007424.jpg');
    expect(Storage::disk('local')->exists("passport-import-chunks/{$admin->id}/{$uploadId}"))->toBeFalse();
});

test('chunked passport upload rejects mismatched sequence or incomplete finalization', function (): void {
    Storage::fake('local');

    $admin = User::factory()->admin()->create();
    $uploadId = (string) Str::uuid();
    $chunkFile = UploadedFile::fake()->createWithContent('chunk.part', 'PK-partial');

    $this->actingAs($admin)
        ->postJson(route('admin.passport-imports.chunks'), [
            'upload_id' => $uploadId,
            'chunk_index' => 1,
            'total_chunks' => 2,
            'total_size' => 20,
            'filename' => 'passports.zip',
            'chunk' => $chunkFile,
        ])
        ->assertStatus(422);

    $this->actingAs($admin)
        ->postJson(route('admin.passport-imports.chunks'), [
            'upload_id' => $uploadId,
            'chunk_index' => 0,
            'total_chunks' => 2,
            'total_size' => 1024,
            'filename' => 'passports.zip',
            'chunk' => $chunkFile,
        ])
        ->assertOk();

    $this->actingAs($admin)
        ->from(route('admin.passport-imports.index'))
        ->post(route('admin.passport-imports.store'), [
            'upload_id' => $uploadId,
        ])
        ->assertRedirect(route('admin.passport-imports.index'))
        ->assertSessionHasErrors('archive');
});

test('admin can search students by exam number, matric number, id, or name and upload a single passport photo', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $studentOne = Student::factory()->create([
        'exam_number' => 'B/130/074/24',
        'matric_number' => 'CSHT/CHEW/23/005',
        'full_name' => 'RAHAMA MUSTAPHA',
    ]);
    $studentTwo = Student::factory()->create([
        'exam_number' => 'PCN/PT/023/COM/01',
        'matric_number' => 'CSHT/PT/23/011',
        'full_name' => 'ABDULKARIM BELLO',
    ]);

    // Guest access blocked
    auth()->logout();
    $this->get(route('admin.passport-imports.students', ['search' => 'RAHAMA']))
        ->assertRedirect(route('admin.login'));
    $this->post(route('admin.passport-imports.single'), [])
        ->assertRedirect(route('admin.login'));

    // Search by normalized exam number, matric number, student ID, and name
    $this->actingAs($admin)
        ->getJson(route('admin.passport-imports.students', ['search' => 'B13007424']))
        ->assertOk()
        ->assertJsonCount(1, 'students')
        ->assertJsonPath('students.0.id', $studentOne->id);

    $this->actingAs($admin)
        ->getJson(route('admin.passport-imports.students', ['search' => 'CSHT/PT/23/011']))
        ->assertOk()
        ->assertJsonCount(1, 'students')
        ->assertJsonPath('students.0.id', $studentTwo->id);

    $this->actingAs($admin)
        ->getJson(route('admin.passport-imports.students', ['search' => (string) $studentOne->id]))
        ->assertOk()
        ->assertJsonPath('students.0.exam_number', 'B/130/074/24');

    $this->actingAs($admin)
        ->getJson(route('admin.passport-imports.students', ['search' => 'ABDULKARIM']))
        ->assertOk()
        ->assertJsonCount(1, 'students')
        ->assertJsonPath('students.0.id', $studentTwo->id);

    // Upload single passport image (resized and stored as JPEG)
    $photoPath = tempnam(sys_get_temp_dir(), 'single_passport_').'.png';
    file_put_contents($photoPath, makePngBinary(640, 640));
    $uploadedPhoto = new UploadedFile($photoPath, 'student-photo.png', 'image/png', null, true);

    $this->actingAs($admin)
        ->post(route('admin.passport-imports.single'), [
            'student_id' => $studentTwo->id,
            'photo' => $uploadedPhoto,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    @unlink($photoPath);

    $studentTwo->refresh();
    expect($studentTwo->passport_path)->toBe('passports/PCNPT023COM01.jpg');
    Storage::disk('public')->assertExists('passports/PCNPT023COM01.jpg');

    $savedBinary = Storage::disk('public')->get('passports/PCNPT023COM01.jpg');
    $info = getimagesizefromstring((string) $savedBinary);
    expect($info[0])->toBeLessThanOrEqual(400);
    expect($info[1])->toBeLessThanOrEqual(400);
});
