<?php

use App\Enums\ComponentType;
use App\Enums\ExamType;
use App\Enums\GradingMode;
use App\Models\AssessmentComponent;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

function buildSimpleXlsx(array $rows): string
{
    $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_test_');
    $zip = new ZipArchive;
    $zip->open($tempFile, ZipArchive::OVERWRITE);

    $rowsXml = '';
    foreach ($rows as $rowIndex => $cells) {
        $rowNum = $rowIndex + 1;
        $rowsXml .= "<row r=\"{$rowNum}\">";
        foreach ($cells as $colIndex => $val) {
            $colLetter = chr(ord('A') + $colIndex);
            $ref = $colLetter.$rowNum;
            $escaped = htmlspecialchars((string) $val, ENT_XML1);
            if (is_numeric($val)) {
                $rowsXml .= "<c r=\"{$ref}\"><v>{$escaped}</v></c>";
            } else {
                $rowsXml .= "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
            }
        }
        $rowsXml .= '</row>';
    }

    $sheetXml = '<?xml version="1.0" encoding="UTF-8"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<sheetData>'.$rowsXml.'</sheetData>'
        .'</worksheet>';

    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $zip->close();

    return $tempFile;
}

test('admin can download sample CSV template for a programme', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'MLSCN']);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'cadre_code' => 'MLT',
        'grading_mode' => GradingMode::StatusOnlyCourses,
    ]);
    AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'HEMA',
        'component_type' => ComponentType::Course,
        'sort_order' => 1,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.result-imports.template', $program));

    $response->assertOk();
    expect($response->getContent())->toContain('Index Number');
    expect($response->getContent())->toContain('HEMA');
});

test('admin can preview and commit a CSV result import inside a transaction', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'PCN']);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'cadre_code' => 'PT',
        'grading_mode' => GradingMode::StatusOnlyCourses,
        'pass_statuses_json' => ['PASS'],
    ]);
    AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'ENG',
        'component_type' => ComponentType::Course,
        'sort_order' => 1,
    ]);
    AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'PHC',
        'component_type' => ComponentType::Course,
        'sort_order' => 2,
    ]);
    $diet = ExamDiet::factory()->create([
        'regulatory_body_id' => $body->id,
        'program_id' => $program->id,
        'exam_year' => 2026,
        'exam_type' => ExamType::Resit,
    ]);

    $csvContent = implode("\n", [
        'S/N,Index Number,Candidate Name,Program,ENG,PHC,Remark,Resit Subjects',
        '1,PCN/PT/026/001,AMINU SANI,Pharmacy Technician,PASS,PASS,PASS,None',
        '2,PCN/PT/026/002,ZAINAB BELLO,Pharmacy Technician,RESIT,PASS,RESIT ENG,ENG',
    ]);

    $file = UploadedFile::fake()->createWithContent('resit.csv', $csvContent);

    $previewResponse = $this->actingAs($admin)
        ->post(route('admin.result-imports.preview'), [
            'program_id' => $program->id,
            'exam_diet_id' => $diet->id,
            'file' => $file,
        ]);

    $previewResponse->assertRedirect(route('admin.result-imports.index'));
    $preview = session('import_preview');

    expect($preview)->not->toBeNull();
    expect($preview['summary']['valid_rows'])->toBe(2);
    expect($preview['summary']['new_students'])->toBe(2);
    expect($preview['summary']['passed_count'])->toBe(1);
    expect($preview['summary']['non_passed_count'])->toBe(1);
    // Must not commit before confirmation
    expect(Student::query()->count())->toBe(0);

    $this->actingAs($admin)
        ->post(route('admin.result-imports.commit'), [
            'token' => $preview['token'],
        ])
        ->assertRedirect(route('admin.result-imports.index'))
        ->assertSessionHas('success');

    expect(Student::query()->count())->toBe(2);
    expect(StudentExamAttempt::query()->where('is_passed', true)->count())->toBe(1);
    expect(StudentExamAttempt::query()->where('is_passed', false)->count())->toBe(1);
});

test('admin can preview and commit an XLSX result spreadsheet for a weighted programme', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'MLSCN']);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'cadre_code' => 'MLT',
        'grading_mode' => GradingMode::WeightedComponents,
        'pass_statuses_json' => ['PASS', 'CREDIT', 'DISTINCTION'],
    ]);
    AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'P1',
        'component_type' => ComponentType::Paper,
        'max_score' => 100,
        'weight_pct' => 50,
        'pass_mark' => 50,
        'sort_order' => 1,
    ]);
    AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'PE',
        'component_type' => ComponentType::Practical,
        'max_score' => 100,
        'weight_pct' => 50,
        'pass_mark' => 50,
        'sort_order' => 2,
    ]);
    $diet = ExamDiet::factory()->create([
        'regulatory_body_id' => $body->id,
        'program_id' => $program->id,
        'exam_year' => 2026,
    ]);

    $xlsxPath = buildSimpleXlsx([
        ['S/N', 'Exam Number', 'Candidate Name', 'Gender', 'P1', 'PE', 'Remark'],
        ['1', 'MLSCN/26/1001', 'HALIMATU NASIR', 'Female', 72, 68, 'Credit'],
    ]);

    $uploaded = new UploadedFile($xlsxPath, 'mlt-results.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $this->actingAs($admin)
        ->post(route('admin.result-imports.preview'), [
            'program_id' => $program->id,
            'exam_diet_id' => $diet->id,
            'file' => $uploaded,
        ])
        ->assertRedirect(route('admin.result-imports.index'));

    $preview = session('import_preview');
    expect($preview['summary']['valid_rows'])->toBe(1);
    expect($preview['summary']['passed_count'])->toBe(1);

    $this->actingAs($admin)
        ->post(route('admin.result-imports.commit'), [
            'token' => $preview['token'],
        ])
        ->assertRedirect(route('admin.result-imports.index'));

    $student = Student::query()->where('exam_number', 'MLSCN/26/1001')->firstOrFail();
    $attempt = $student->examAttempts()->firstOrFail();
    expect($attempt->overall_status)->toBe('CREDIT');
    expect((float) $attempt->total_pct)->toBe(70.0);
    expect($attempt->is_passed)->toBeTrue();

    @unlink($xlsxPath);
});

test('preview rejects exam diet from a different regulatory body', function (): void {
    $admin = User::factory()->admin()->create();
    $bodyA = RegulatoryBody::factory()->create(['code' => 'CHPRBN']);
    $bodyB = RegulatoryBody::factory()->create(['code' => 'PCN']);
    $programA = Program::factory()->create(['regulatory_body_id' => $bodyA->id]);
    $dietB = ExamDiet::factory()->create(['regulatory_body_id' => $bodyB->id]);

    $file = UploadedFile::fake()->createWithContent('test.csv', "Exam Number,Candidate Name\nA/1,Test");

    $this->actingAs($admin)
        ->post(route('admin.result-imports.preview'), [
            'program_id' => $programA->id,
            'exam_diet_id' => $dietB->id,
            'file' => $file,
        ])
        ->assertSessionHasErrors('exam_diet_id');
});

test('admin can import status-only programme results with stacked headers, exam/index alias, and numeric scores', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'PCN']);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'name' => 'Pharmacy Technician',
        'cadre_code' => 'PT',
        'grading_mode' => GradingMode::StatusOnlyCourses,
        'pass_statuses_json' => ['PASS'],
    ]);

    foreach (['ENG', 'AUM', 'PTP', 'ANA', 'BDT', 'PHC'] as $idx => $code) {
        AssessmentComponent::factory()->create([
            'program_id' => $program->id,
            'code' => $code,
            'component_type' => ComponentType::Course,
            'sort_order' => $idx + 1,
        ]);
    }

    $diet = ExamDiet::factory()->create([
        'regulatory_body_id' => $body->id,
        'program_id' => $program->id,
        'exam_year' => 2023,
        'exam_type' => ExamType::Regular,
    ]);

    $csvContent = "\xEF\xBB\xBF".implode("\n", [
        'S/N,Exam/Index,Names of Candidate,,ENG,AUM,PTP,ANA,BDT,PHC,Remarks,',
        'S/N,Index Number,Candidate Name,Program,ENG,AUM,PTP,ANA,BDT,PHC,Remark,Resit Subjects',
        '1,PCN/PT/023/COM/01,ABDULKARIM BELLO,Pharmacy Technician,54,59,62,51,53,51,PASS,PASS',
        '7,PCN/PT/023/COM/07,AKIYESI MARY,Pharmacy Technician,59,52,55,42,51,53,RESIT ANA,RESIT ANA',
        '10,PCN/PT/023/COM/10,BASHIR ABDULLAHI,Pharmacy Technician,39,39,54,39,43,43,REPEAT,REPEAT',
    ]);

    $file = UploadedFile::fake()->createWithContent('pt-2023.csv', $csvContent);

    $this->actingAs($admin)
        ->post(route('admin.result-imports.preview'), [
            'program_id' => $program->id,
            'exam_diet_id' => $diet->id,
            'file' => $file,
        ])
        ->assertRedirect(route('admin.result-imports.index'));

    $preview = session('import_preview');
    expect($preview)->not->toBeNull();
    expect($preview['summary']['total_rows'])->toBe(3);
    expect($preview['summary']['valid_rows'])->toBe(3);
    expect($preview['summary']['error_count'])->toBe(0);
    expect($preview['summary']['passed_count'])->toBe(1);
    expect($preview['summary']['non_passed_count'])->toBe(2);

    $this->actingAs($admin)
        ->post(route('admin.result-imports.commit'), [
            'token' => $preview['token'],
        ])
        ->assertRedirect(route('admin.result-imports.index'))
        ->assertSessionHas('success');

    $passedAttempt = Student::query()->where('exam_number', 'PCN/PT/023/COM/01')->firstOrFail()->examAttempts()->firstOrFail();
    expect($passedAttempt->is_passed)->toBeTrue();
    expect($passedAttempt->overall_status)->toBe('PASS');

    $resitStudent = Student::query()->where('exam_number', 'PCN/PT/023/COM/07')->firstOrFail();
    $resitAttempt = $resitStudent->examAttempts()->with('componentResults.component')->firstOrFail();
    expect($resitAttempt->is_passed)->toBeFalse();
    expect($resitAttempt->overall_status)->toBe('RESIT');
    $anaResult = $resitAttempt->componentResults->firstWhere('component.code', 'ANA');
    expect((float) $anaResult?->raw_score)->toBe(42.0);
    expect($anaResult?->status)->toBe('RESIT');

    $repeatStudent = Student::query()->where('exam_number', 'PCN/PT/023/COM/10')->firstOrFail();
    $repeatAttempt = $repeatStudent->examAttempts()->with('componentResults.component')->firstOrFail();
    expect($repeatAttempt->overall_status)->toBe('REPEAT');
    $engResult = $repeatAttempt->componentResults->firstWhere('component.code', 'ENG');
    expect($engResult?->status)->toBe('REPEAT');
    $ptpResult = $repeatAttempt->componentResults->firstWhere('component.code', 'PTP');
    expect($ptpResult?->status)->toBe('PASS');
});

test('admin can preview CSV using Exam/Index and Names of Candidate as the sole header row', function (): void {
    $admin = User::factory()->admin()->create();
    $body = RegulatoryBody::factory()->create(['code' => 'PCN']);
    $program = Program::factory()->create([
        'regulatory_body_id' => $body->id,
        'cadre_code' => 'PT',
        'grading_mode' => GradingMode::StatusOnlyCourses,
        'pass_statuses_json' => ['PASS'],
    ]);
    AssessmentComponent::factory()->create([
        'program_id' => $program->id,
        'code' => 'ENG',
        'component_type' => ComponentType::Course,
        'sort_order' => 1,
    ]);
    $diet = ExamDiet::factory()->create([
        'regulatory_body_id' => $body->id,
        'program_id' => $program->id,
        'exam_year' => 2023,
    ]);

    $csvContent = implode("\n", [
        'S/N,Exam/Index,Names of Candidate,ENG,Remarks',
        '1,PCN/PT/023/COM/99,TEST CANDIDATE,55,PASS',
    ]);

    $file = UploadedFile::fake()->createWithContent('single-header.csv', $csvContent);

    $this->actingAs($admin)
        ->post(route('admin.result-imports.preview'), [
            'program_id' => $program->id,
            'exam_diet_id' => $diet->id,
            'file' => $file,
        ])
        ->assertRedirect(route('admin.result-imports.index'));

    $preview = session('import_preview');
    expect($preview['summary']['valid_rows'])->toBe(1);
    expect($preview['summary']['passed_count'])->toBe(1);
});
