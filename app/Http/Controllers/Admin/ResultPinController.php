<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PinStatus;
use App\Http\Controllers\Controller;
use App\Models\ExamDiet;
use App\Models\ResultPin;
use App\Services\PinIssuanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResultPinController extends Controller
{
    public function index(Request $request): Response
    {
        $dietId = $request->integer('exam_diet_id');
        $status = $request->string('status')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $diets = ExamDiet::query()
            ->with('regulatoryBody:id,code')
            ->orderByDesc('exam_year')
            ->orderByDesc('id')
            ->get(['id', 'regulatory_body_id', 'title', 'exam_year', 'exam_type']);

        $pinsQuery = ResultPin::query()
            ->with([
                'student:id,program_id,exam_number,full_name',
                'student.program:id,cadre_code,name',
                'examDiet:id,title,exam_year,exam_type',
            ])
            ->when($dietId > 0, fn (Builder $q): Builder => $q->where('exam_diet_id', $dietId))
            ->when($status !== '', fn (Builder $q): Builder => $q->where('status', $status))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->whereHas('student', function (Builder $studentQuery) use ($search): void {
                    $studentQuery->where('exam_number', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id');

        $pins = $pinsQuery->paginate(30)->withQueryString()->through(
            fn (ResultPin $pin): array => [
                'id' => $pin->id,
                'student_id' => $pin->student_id,
                'exam_number' => $pin->student?->exam_number,
                'full_name' => $pin->student?->full_name,
                'program_code' => $pin->student?->program?->cadre_code,
                'exam_diet_id' => $pin->exam_diet_id,
                'exam_diet_title' => $pin->examDiet?->title,
                'pin_code' => $pin->pin_code_encrypted,
                'batch_reference' => $pin->batch_reference,
                'status' => $pin->status->value,
                'usage_count' => $pin->usage_count,
                'max_uses' => $pin->max_uses,
                'created_at' => $pin->created_at?->toDateTimeString(),
            ],
        );

        return Inertia::render('admin/ResultPins', [
            'pins' => $pins,
            'diets' => $diets,
            'filters' => [
                'exam_diet_id' => $dietId > 0 ? $dietId : null,
                'status' => $status !== '' ? $status : null,
                'search' => $search !== '' ? $search : null,
            ],
            'statuses' => array_map(
                static fn (PinStatus $item): array => [
                    'value' => $item->value,
                    'label' => ucfirst($item->value),
                ],
                PinStatus::cases(),
            ),
        ]);
    }

    public function generate(Request $request, PinIssuanceService $service): RedirectResponse
    {
        $validated = $request->validate([
            'exam_diet_id' => ['required', 'integer', 'exists:exam_diets,id'],
            'pin_length' => ['required', 'integer', 'min:5', 'max:8'],
            'only_missing' => ['sometimes', 'boolean'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $diet = ExamDiet::query()->findOrFail($request->integer('exam_diet_id'));

        $result = $service->issueBulkForExamDiet(
            examDiet: $diet,
            issuer: $request->user(),
            length: (int) $validated['pin_length'],
            onlyMissing: (bool) ($validated['only_missing'] ?? true),
            maxUses: isset($validated['max_uses']) ? (int) $validated['max_uses'] : null,
        );

        return back()->with(
            'success',
            "Generated {$result['generated']} PIN(s) in batch {$result['batch_reference']} ({$result['skipped_existing']} skipped with active PINs).",
        );
    }

    public function reset(Request $request, ResultPin $resultPin, PinIssuanceService $service): RedirectResponse
    {
        $validated = $request->validate([
            'pin_length' => ['sometimes', 'integer', 'min:5', 'max:8'],
        ]);

        $student = $resultPin->student;
        $examDiet = $resultPin->examDiet;

        if ($student === null || $examDiet === null) {
            abort(404);
        }

        $newPin = $service->resetStudentPin(
            student: $student,
            examDiet: $examDiet,
            issuer: $request->user(),
            length: (int) ($validated['pin_length'] ?? 5),
            maxUses: $resultPin->max_uses,
        );

        return back()->with(
            'success',
            "Reset PIN for {$student->exam_number}. New PIN: {$newPin->pin_code_encrypted}",
        );
    }

    public function revoke(ResultPin $resultPin, PinIssuanceService $service): RedirectResponse
    {
        $service->revokePin($resultPin);

        return back()->with('success', 'PIN revoked successfully.');
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $dietId = $request->integer('exam_diet_id');
        $status = $request->string('status')->trim()->toString();

        $pins = ResultPin::query()
            ->with(['student:id,exam_number,full_name', 'examDiet:id,title,exam_year'])
            ->when($dietId > 0, fn (Builder $q): Builder => $q->where('exam_diet_id', $dietId))
            ->when($status !== '', fn (Builder $q): Builder => $q->where('status', $status))
            ->orderBy('id')
            ->get();

        $filename = 'result-pins-export-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($pins): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['S/N', 'Exam Number', 'Full Name', 'Exam Diet', 'PIN', 'Status', 'Batch Reference', 'Uses']);

            foreach ($pins as $index => $pin) {
                fputcsv($handle, [
                    $index + 1,
                    $pin->student !== null ? $pin->student->exam_number : '',
                    $pin->student !== null ? $pin->student->full_name : '',
                    $pin->examDiet !== null ? $pin->examDiet->title : '',
                    $pin->pin_code_encrypted,
                    $pin->status->value,
                    $pin->batch_reference ?? '',
                    $pin->usage_count,
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function printSheet(Request $request): Response
    {
        $dietId = $request->integer('exam_diet_id');

        $diet = $dietId > 0
            ? ExamDiet::query()->with('regulatoryBody:id,code,name')->find($dietId)
            : null;

        $pins = ResultPin::query()
            ->with(['student:id,exam_number,full_name', 'examDiet:id,title,exam_year'])
            ->when($dietId > 0, fn (Builder $q): Builder => $q->where('exam_diet_id', $dietId))
            ->where('status', '!=', PinStatus::Revoked->value)
            ->orderBy('id')
            ->get()
            ->map(static fn (ResultPin $pin, int $index): array => [
                'sn' => $index + 1,
                'exam_number' => $pin->student?->exam_number,
                'full_name' => $pin->student?->full_name,
                'exam_diet_title' => $pin->examDiet?->title,
                'pin_code' => $pin->pin_code_encrypted,
                'batch_reference' => $pin->batch_reference,
            ]);

        return Inertia::render('admin/PinDistributionSheet', [
            'diet' => $diet,
            'pins' => $pins,
        ]);
    }
}
