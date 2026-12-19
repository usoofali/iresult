<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\PassportImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PassportImportController extends Controller
{
    private const MAX_ARCHIVE_KB = 102400;

    private const MAX_ARCHIVE_BYTES = 104857600; // 100 MiB

    private const CHUNK_TTL_SECONDS = 21600; // 6 hours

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
            'uploadConfig' => [
                'max_archive_bytes' => self::MAX_ARCHIVE_BYTES,
                'chunk_size_bytes' => $this->resolveChunkSizeBytes(),
            ],
        ]);
    }

    public function uploadChunk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'chunk_index' => ['required', 'integer', 'min:0', 'max:4095'],
            'total_chunks' => ['required', 'integer', 'min:1', 'max:4096'],
            'total_size' => ['required', 'integer', 'min:1', 'max:'.self::MAX_ARCHIVE_BYTES],
            'filename' => ['required', 'string', 'max:255'],
            'chunk' => ['required', 'file'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $uploadId = (string) $validated['upload_id'];
        $chunkIndex = (int) $validated['chunk_index'];
        $totalChunks = (int) $validated['total_chunks'];
        $totalSize = (int) $validated['total_size'];
        $filename = basename((string) $validated['filename']);

        if ($chunkIndex >= $totalChunks) {
            return response()->json([
                'message' => 'Chunk index exceeds total chunks.',
            ], 422);
        }

        if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'zip') {
            return response()->json([
                'message' => 'Only .zip passport archives are supported.',
            ], 422);
        }

        $this->pruneStaleChunkUploads((int) $user->id);

        $disk = Storage::disk('local');
        $chunkDir = "passport-import-chunks/{$user->id}/{$uploadId}";
        $metaPath = "{$chunkDir}/meta.json";
        $partPath = "{$chunkDir}/archive.part";

        if ($chunkIndex === 0) {
            $disk->deleteDirectory($chunkDir);
            $disk->makeDirectory($chunkDir);
            $meta = [
                'next_index' => 0,
                'total_chunks' => $totalChunks,
                'total_size' => $totalSize,
                'received_bytes' => 0,
                'filename' => $filename,
            ];
        } else {
            if (! $disk->exists($metaPath)) {
                return response()->json([
                    'message' => 'Upload session expired or missing. Please select the file and retry.',
                ], 422);
            }

            /** @var array{next_index: int, total_chunks: int, total_size: int, received_bytes: int, filename: string}|null $meta */
            $meta = json_decode((string) $disk->get($metaPath), true);
            if (
                ! is_array($meta)
                || $meta['next_index'] !== $chunkIndex
                || $meta['total_chunks'] !== $totalChunks
                || $meta['total_size'] !== $totalSize
            ) {
                return response()->json([
                    'message' => 'Upload chunk sequence mismatch. Please retry.',
                ], 422);
            }
        }

        $uploadedChunk = $request->file('chunk');
        $sourcePath = $uploadedChunk?->getRealPath();
        $chunkSize = $uploadedChunk?->getSize();
        if ($uploadedChunk === null || $sourcePath === false || $chunkSize === false || $chunkSize <= 0) {
            return response()->json([
                'message' => 'Empty or unreadable upload chunk.',
            ], 422);
        }

        $newReceivedBytes = $meta['received_bytes'] + $chunkSize;
        if ($newReceivedBytes > self::MAX_ARCHIVE_BYTES || $newReceivedBytes > $totalSize) {
            $disk->deleteDirectory($chunkDir);

            return response()->json([
                'message' => 'Uploaded archive exceeds the maximum allowed size of 100 MB.',
            ], 422);
        }

        $sourceStream = @fopen($sourcePath, 'rb');
        $targetStream = @fopen($disk->path($partPath), $chunkIndex === 0 ? 'wb' : 'ab');
        if ($sourceStream === false || $targetStream === false) {
            if (is_resource($sourceStream)) {
                fclose($sourceStream);
            }
            if (is_resource($targetStream)) {
                fclose($targetStream);
            }

            return response()->json([
                'message' => 'Unable to persist uploaded archive chunk.',
            ], 500);
        }

        try {
            stream_copy_to_stream($sourceStream, $targetStream);
        } finally {
            fclose($sourceStream);
            fclose($targetStream);
        }

        $meta['next_index'] = $chunkIndex + 1;
        $meta['received_bytes'] = $newReceivedBytes;
        $disk->put($metaPath, (string) json_encode($meta));

        return response()->json([
            'received_chunks' => $meta['next_index'],
            'total_chunks' => $totalChunks,
        ]);
    }

    public function store(Request $request, PassportImportService $importer): RedirectResponse
    {
        if ($request->filled('upload_id')) {
            return $this->storeChunkedArchive($request, $importer);
        }

        $request->validate([
            'archive' => ['required', 'file', 'max:'.self::MAX_ARCHIVE_KB, 'mimes:zip'],
        ]);

        try {
            $report = $importer->importZip($request->file('archive'));
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'archive' => $exception->getMessage(),
            ]);
        }

        return $this->importSuccessRedirect($report);
    }

    public function searchStudents(Request $request): JsonResponse
    {
        $search = $request->string('search')->trim()->toString();
        if ($search === '') {
            return response()->json(['students' => []]);
        }

        $normalized = Student::normalizeForMatching($search);
        $isNumericId = ctype_digit($search);

        $students = Student::query()
            ->with('program:id,name,cadre_code')
            ->where(function (Builder $query) use ($search, $normalized, $isNumericId): void {
                if ($isNumericId) {
                    $query->orWhere('id', (int) $search);
                }

                $query->orWhere('exam_number', 'like', "%{$search}%")
                    ->orWhere('matric_number', 'like', "%{$search}%")
                    ->orWhere('full_name', 'like', "%{$search}%");

                if ($normalized !== '') {
                    $query->orWhere('normalized_exam_number', 'like', "%{$normalized}%")
                        ->orWhere('normalized_matric_number', 'like', "%{$normalized}%");
                }
            })
            ->when($isNumericId, fn (Builder $query): Builder => $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $search]))
            ->orderBy('full_name')
            ->limit(15)
            ->get(['id', 'program_id', 'exam_number', 'matric_number', 'full_name', 'passport_path'])
            ->map(static fn (Student $student): array => [
                'id' => $student->id,
                'exam_number' => $student->exam_number,
                'matric_number' => $student->matric_number,
                'full_name' => $student->full_name,
                'program_name' => $student->program?->name,
                'cadre_code' => $student->program?->cadre_code,
                'passport_path' => $student->passport_path,
                'passport_url' => $student->passport_path !== null ? '/storage/'.$student->passport_path : null,
            ])
            ->values()
            ->all();

        return response()->json(['students' => $students]);
    }

    public function storeSingle(Request $request, PassportImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $student = Student::query()->findOrFail((int) $validated['student_id']);

        try {
            $importer->importSingleForStudent($student, $request->file('photo'));
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'photo' => $exception->getMessage(),
            ]);
        }

        return back()->with('success', "Uploaded passport photo for {$student->full_name} ({$student->exam_number}).");
    }

    private function storeChunkedArchive(Request $request, PassportImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'uuid'],
        ]);

        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $uploadId = (string) $validated['upload_id'];
        $disk = Storage::disk('local');
        $chunkDir = "passport-import-chunks/{$user->id}/{$uploadId}";
        $metaPath = "{$chunkDir}/meta.json";
        $partPath = "{$chunkDir}/archive.part";

        if (! $disk->exists($metaPath) || ! $disk->exists($partPath)) {
            return back()->withErrors([
                'archive' => 'Uploaded archive session was not found. Please select the ZIP file and try again.',
            ]);
        }

        /** @var array{next_index: int, total_chunks: int, total_size: int, received_bytes: int, filename: string}|null $meta */
        $meta = json_decode((string) $disk->get($metaPath), true);
        if (
            ! is_array($meta)
            || $meta['next_index'] !== $meta['total_chunks']
            || $meta['received_bytes'] !== $meta['total_size']
            || $meta['received_bytes'] > self::MAX_ARCHIVE_BYTES
        ) {
            $disk->deleteDirectory($chunkDir);

            return back()->withErrors([
                'archive' => 'The chunked upload is incomplete. Please try uploading the ZIP archive again.',
            ]);
        }

        try {
            $report = $importer->importZipFromPath($disk->path($partPath));
        } catch (RuntimeException $exception) {
            return back()->withErrors([
                'archive' => $exception->getMessage(),
            ]);
        } finally {
            $disk->deleteDirectory($chunkDir);
        }

        return $this->importSuccessRedirect($report);
    }

    /**
     * @param  array{
     *     processed_images: int,
     *     matched_count: int,
     *     unmatched_files: list<string>,
     *     invalid_files: list<string>,
     *     matched_students: list<array{exam_number: string, full_name: string, filename: string}>,
     *     students_missing_passport_count: int,
     *     students_missing_passport: list<array{exam_number: string, full_name: string}>
     * }  $report
     */
    private function importSuccessRedirect(array $report): RedirectResponse
    {
        return redirect()
            ->route('admin.passport-imports.index')
            ->with('passport_report', $report)
            ->with('success', "Processed {$report['processed_images']} passport image(s); matched {$report['matched_count']} student(s).");
    }

    private function pruneStaleChunkUploads(int $userId): void
    {
        $disk = Storage::disk('local');
        $userRoot = "passport-import-chunks/{$userId}";
        if (! $disk->exists($userRoot)) {
            return;
        }

        $cutoff = time() - self::CHUNK_TTL_SECONDS;
        foreach ($disk->directories($userRoot) as $dir) {
            $metaPath = "{$dir}/meta.json";
            $lastModified = $disk->exists($metaPath)
                ? $disk->lastModified($metaPath)
                : 0;

            if ($lastModified < $cutoff) {
                $disk->deleteDirectory($dir);
            }
        }
    }

    private function resolveChunkSizeBytes(): int
    {
        $limits = array_filter([
            $this->parseIniSizeBytes((string) ini_get('upload_max_filesize')),
            $this->parseIniSizeBytes((string) ini_get('post_max_size')),
        ], static fn (int $bytes): bool => $bytes > 0);

        $effectiveMax = $limits === [] ? 2 * 1024 * 1024 : min($limits);
        $safeChunk = (int) floor($effectiveMax * 0.65);

        return max(256 * 1024, min(1024 * 1024, $safeChunk));
    }

    private function parseIniSizeBytes(string $value): int
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $trimmed === '-1') {
            return 0;
        }

        if (is_numeric($trimmed)) {
            return max(0, (int) $trimmed);
        }

        $unit = strtoupper(substr($trimmed, -1));
        $number = (int) substr($trimmed, 0, -1);

        return match ($unit) {
            'K' => $number * 1024,
            'M' => $number * 1048576,
            'G' => $number * 1073741824,
            default => max(0, (int) $trimmed),
        };
    }
}
