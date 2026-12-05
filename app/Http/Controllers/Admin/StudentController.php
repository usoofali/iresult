<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $programId = $request->integer('program_id');
        $search = $request->string('search')->trim()->toString();
        $missingPassport = $request->boolean('missing_passport');

        $programs = Program::query()
            ->with('regulatoryBody:id,code')
            ->orderBy('name')
            ->get(['id', 'regulatory_body_id', 'name', 'cadre_code']);

        $students = Student::query()
            ->with([
                'program:id,regulatory_body_id,name,cadre_code',
                'program.regulatoryBody:id,code',
                'examAttempts' => function ($query): void {
                    $query->orderByDesc('attempt_number')->orderByDesc('id');
                },
            ])
            ->when($programId > 0, fn (Builder $q): Builder => $q->where('program_id', $programId))
            ->when($missingPassport, fn (Builder $q): Builder => $q->whereNull('passport_path'))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $inner) use ($search): void {
                    $inner->where('exam_number', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->orderBy('exam_number')
            ->paginate(30)
            ->withQueryString()
            ->through(function (Student $student): array {
                $latestAttempt = $student->examAttempts->first();

                return [
                    'id' => $student->id,
                    'exam_number' => $student->exam_number,
                    'full_name' => $student->full_name,
                    'gender' => $student->gender,
                    'entry_year' => $student->entry_year,
                    'graduation_year' => $student->graduation_year,
                    'passport_path' => $student->passport_path,
                    'academic_record' => $student->academic_record,
                    'conduct' => $student->conduct,
                    'testimonial_comment' => $student->testimonial_comment,
                    'program_name' => $student->program?->name,
                    'cadre_code' => $student->program?->cadre_code,
                    'body_code' => $student->program?->regulatoryBody?->code,
                    'latest_status' => $latestAttempt?->overall_status,
                    'is_passed' => $latestAttempt !== null ? $latestAttempt->is_passed : false,
                ];
            });

        return Inertia::render('admin/Students', [
            'students' => $students,
            'programs' => $programs,
            'filters' => [
                'program_id' => $programId > 0 ? $programId : null,
                'search' => $search !== '' ? $search : null,
                'missing_passport' => $missingPassport,
            ],
        ]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', 'string', 'max:20'],
            'entry_year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'graduation_year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'academic_record' => ['required', 'string', 'max:100'],
            'conduct' => ['required', 'string', 'max:100'],
            'testimonial_comment' => ['required', 'string', 'max:150'],
        ]);

        $student->update([
            'full_name' => trim((string) $validated['full_name']),
            'gender' => $validated['gender'] ?? null,
            'entry_year' => $validated['entry_year'] ?? null,
            'graduation_year' => $validated['graduation_year'] ?? null,
            'academic_record' => trim((string) $validated['academic_record']),
            'conduct' => trim((string) $validated['conduct']),
            'testimonial_comment' => trim((string) $validated['testimonial_comment']),
        ]);

        return back()->with('success', "Updated student profile for {$student->exam_number}.");
    }
}
