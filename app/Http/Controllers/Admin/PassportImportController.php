<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\PassportImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PassportImportController extends Controller
{
    public function index(Request $request): Response
    {
        $totalStudents = Student::query()->count();
        $withPassport = Student::query()->whereNotNull('passport_path')->count();

        return Inertia::render('admin/PassportImports', [
            'stats' => [
                'total_students' => $totalStudents,
                'with_passport' => $withPassport,
                'missing_passport' => $totalStudents - $withPassport,
            ],
            'report' => $request->session()->get('passport_report'),
        ]);
    }

    public function store(Request $request, PassportImportService $importer): RedirectResponse
    {
        $request->validate([
            'archive' => ['required', 'file', 'max:51200', 'mimes:zip'],
        ]);

        try {
            $report = $importer->importZip($request->file('archive'));
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'archive' => $exception->getMessage(),
            ]);
        }

        return redirect()
            ->route('admin.passport-imports.index')
            ->with('passport_report', $report)
            ->with('success', "Processed {$report['processed_images']} passport image(s); matched {$report['matched_count']} student(s).");
    }
}
