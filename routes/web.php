<?php

use App\Http\Controllers\Admin\AcademicSetupController;
use App\Http\Controllers\Admin\AssessmentComponentController;
use App\Http\Controllers\Admin\AuthenticatedSessionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExamDietController;
use App\Http\Controllers\Admin\GradingSystemController;
use App\Http\Controllers\Admin\OfficialDocumentController;
use App\Http\Controllers\Admin\PassportImportController;
use App\Http\Controllers\Admin\ProgramController;
use App\Http\Controllers\Admin\RegulatoryBodyController;
use App\Http\Controllers\Admin\ResultController;
use App\Http\Controllers\Admin\ResultImportController;
use App\Http\Controllers\Admin\ResultPinController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\SystemSettingController;
use App\Http\Controllers\Public\DocumentVerificationController;
use App\Http\Controllers\Student\StudentResultController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StudentResultController::class, 'index'])->name('home');
Route::post('/result-check', [StudentResultController::class, 'authenticate'])
    ->middleware('throttle:student-login')
    ->name('student.check');
Route::get('/result-slip', [StudentResultController::class, 'show'])->name('student.slip');
Route::post('/result-logout', [StudentResultController::class, 'logout'])->name('student.logout');

// Public QR Document Verification (no authentication required)
Route::get('/verify', [DocumentVerificationController::class, 'index'])->name('verify.index');
Route::get('/verify/{token}', [DocumentVerificationController::class, 'show'])->name('verify.show');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])
            ->middleware('throttle:admin-login')
            ->name('login.store');
    });

    Route::middleware(['auth', 'staff'])->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

        // Academic Setup: Regulatory Bodies, Programmes & Assessment Components
        Route::get('/academic-setup', AcademicSetupController::class)->name('academic-setup');
        Route::post('/regulatory-bodies', [RegulatoryBodyController::class, 'store'])->name('regulatory-bodies.store');
        Route::put('/regulatory-bodies/{regulatoryBody}', [RegulatoryBodyController::class, 'update'])->name('regulatory-bodies.update');
        Route::delete('/regulatory-bodies/{regulatoryBody}', [RegulatoryBodyController::class, 'destroy'])->name('regulatory-bodies.destroy');

        Route::post('/programs', [ProgramController::class, 'store'])->name('programs.store');
        Route::put('/programs/{program}', [ProgramController::class, 'update'])->name('programs.update');
        Route::patch('/programs/{program}/grading-system', [ProgramController::class, 'assignGradingSystem'])->name('programs.grading-system');
        Route::delete('/programs/{program}', [ProgramController::class, 'destroy'])->name('programs.destroy');

        Route::post('/grading-systems', [GradingSystemController::class, 'store'])->name('grading-systems.store');
        Route::put('/grading-systems/{gradingSystem}', [GradingSystemController::class, 'update'])->name('grading-systems.update');
        Route::delete('/grading-systems/{gradingSystem}', [GradingSystemController::class, 'destroy'])->name('grading-systems.destroy');

        Route::post('/assessment-components', [AssessmentComponentController::class, 'store'])->name('assessment-components.store');
        Route::put('/assessment-components/{assessmentComponent}', [AssessmentComponentController::class, 'update'])->name('assessment-components.update');
        Route::delete('/assessment-components/{assessmentComponent}', [AssessmentComponentController::class, 'destroy'])->name('assessment-components.destroy');

        // Exam Diets
        Route::get('/exam-diets', [ExamDietController::class, 'index'])->name('exam-diets.index');
        Route::post('/exam-diets', [ExamDietController::class, 'store'])->name('exam-diets.store');
        Route::put('/exam-diets/{examDiet}', [ExamDietController::class, 'update'])->name('exam-diets.update');
        Route::post('/exam-diets/{examDiet}/toggle-publish', [ExamDietController::class, 'togglePublish'])->name('exam-diets.toggle-publish');
        Route::delete('/exam-diets/{examDiet}', [ExamDietController::class, 'destroy'])->name('exam-diets.destroy');

        // Bulk Result Imports (CSV / XLSX)
        Route::get('/result-imports', [ResultImportController::class, 'index'])->name('result-imports.index');
        Route::get('/result-imports/template/{program}', [ResultImportController::class, 'template'])->name('result-imports.template');
        Route::post('/result-imports/preview', [ResultImportController::class, 'preview'])->name('result-imports.preview');
        Route::post('/result-imports/commit', [ResultImportController::class, 'commit'])->name('result-imports.commit');

        // Results Explorer & Editor
        Route::get('/results', [ResultController::class, 'index'])->name('results.index');
        Route::get('/results/export', [ResultController::class, 'exportCsv'])->name('results.export');
        Route::put('/results/{attempt}', [ResultController::class, 'update'])->name('results.update');

        // Bulk & Single Passport Photo Upload
        Route::get('/passport-imports', [PassportImportController::class, 'index'])->name('passport-imports.index');
        Route::get('/passport-imports/students', [PassportImportController::class, 'searchStudents'])->name('passport-imports.students');
        Route::post('/passport-imports', [PassportImportController::class, 'store'])->name('passport-imports.store');
        Route::post('/passport-imports/single', [PassportImportController::class, 'storeSingle'])->name('passport-imports.single');
        Route::post('/passport-imports/chunks', [PassportImportController::class, 'uploadChunk'])->name('passport-imports.chunks');

        // PIN Management
        Route::get('/pins', [ResultPinController::class, 'index'])->name('pins.index');
        Route::post('/pins/generate', [ResultPinController::class, 'generate'])->name('pins.generate');
        Route::post('/pins/{resultPin}/reset', [ResultPinController::class, 'reset'])->name('pins.reset');
        Route::post('/pins/{resultPin}/revoke', [ResultPinController::class, 'revoke'])->name('pins.revoke');
        Route::get('/pins/export', [ResultPinController::class, 'exportCsv'])->name('pins.export');
        Route::get('/pins/print', [ResultPinController::class, 'printSheet'])->name('pins.print');

        // Student Directory, CGPA & Testimonial Evaluations
        Route::get('/students', [StudentController::class, 'index'])->name('students.index');
        Route::post('/students', [StudentController::class, 'store'])->name('students.store');
        Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
        Route::get('/students/cgpa-template/{program}', [StudentController::class, 'cgpaTemplate'])->name('students.cgpa.template');
        Route::post('/students/cgpa-import/preview', [StudentController::class, 'previewCgpaImport'])->name('students.cgpa.preview');
        Route::post('/students/cgpa-import/commit', [StudentController::class, 'commitCgpaImport'])->name('students.cgpa.commit');

        // Official Statements of Result & Testimonials (Eligibility-gated)
        Route::get('/documents', [OfficialDocumentController::class, 'index'])->name('documents.index');
        Route::get('/documents/preview/{attempt}/{type}', [OfficialDocumentController::class, 'printSingle'])->name('documents.preview');
        Route::get('/documents/qualifying/preview/{student}', [OfficialDocumentController::class, 'printQualifyingSingle'])->name('documents.qualifying.preview');
        Route::post('/documents/qualifying/print', [OfficialDocumentController::class, 'printQualifyingBatch'])->name('documents.qualifying.print');
        Route::get('/documents/attestation/preview/{student}', [OfficialDocumentController::class, 'printAttestationSingle'])->name('documents.attestation.preview');
        Route::post('/documents/attestation/print', [OfficialDocumentController::class, 'printAttestationBatch'])->name('documents.attestation.print');
        Route::get('/documents/print', [OfficialDocumentController::class, 'showBatch'])->name('documents.print.show');
        Route::post('/documents/print', [OfficialDocumentController::class, 'printBatch'])->name('documents.print');
        Route::post('/documents/testimonials/print-all', [OfficialDocumentController::class, 'printAllTestimonials'])->name('documents.testimonials.print-all');

        // System / Institution Settings (Admin only)
        Route::middleware('staff:admin')->group(function (): void {
            Route::get('/settings', [SystemSettingController::class, 'edit'])->name('settings.edit');
            Route::post('/settings', [SystemSettingController::class, 'update'])->name('settings.update');
        });
    });
});
