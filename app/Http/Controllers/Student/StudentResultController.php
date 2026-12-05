<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\CheckResultRequest;
use App\Models\ExamDiet;
use App\Services\StudentResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentResultController extends Controller
{
    private const SESSION_KEY = 'student_result_portal';

    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->session()->has(self::SESSION_KEY)) {
            return redirect()->route('student.slip');
        }

        $publishedDiets = ExamDiet::query()
            ->published()
            ->with('regulatoryBody:id,code,short_name')
            ->orderByDesc('exam_year')
            ->orderBy('title')
            ->get(['id', 'regulatory_body_id', 'title', 'exam_year', 'exam_type']);

        return Inertia::render('student/Portal', [
            'publishedDiets' => $publishedDiets,
        ]);
    }

    public function authenticate(CheckResultRequest $request, StudentResultService $service): RedirectResponse
    {
        $dietId = $request->filled('exam_diet_id')
            ? $request->integer('exam_diet_id')
            : null;

        $attempt = $service->verifyCredentials(
            examNumber: $request->string('exam_number')->toString(),
            plainPin: $request->string('pin')->toString(),
            examDietId: $dietId,
        );

        $request->session()->put(self::SESSION_KEY, [
            'student_id' => $attempt->student_id,
            'attempt_id' => $attempt->id,
        ]);

        return redirect()->route('student.slip');
    }

    public function show(Request $request, StudentResultService $service): Response|RedirectResponse
    {
        /** @var array{student_id: int, attempt_id: int}|null $sessionData */
        $sessionData = $request->session()->get(self::SESSION_KEY);

        if ($sessionData === null) {
            return redirect()->route('home');
        }

        $payload = $service->buildSlipPayload(
            attemptId: (int) $sessionData['attempt_id'],
            studentId: (int) $sessionData['student_id'],
        );

        if ($payload === null) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('home')->withErrors([
                'exam_number' => 'Your result slip is currently unavailable.',
            ]);
        }

        return Inertia::render('student/ResultSlip', [
            'slip' => $payload,
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('home');
    }
}
