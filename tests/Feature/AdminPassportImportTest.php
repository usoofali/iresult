<?php

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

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
