<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    store as storeArchive,
    uploadChunk,
} from '@/actions/App/Http/Controllers/Admin/PassportImportController';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { toastError } from '@/lib/toast';

type PassportReport = {
    processed_images: number;
    matched_count: number;
    unmatched_files: string[];
    invalid_files: string[];
    matched_students: {
        exam_number: string;
        full_name: string;
        filename: string;
    }[];
    students_missing_passport_count: number;
    students_missing_passport: {
        exam_number: string;
        full_name: string;
    }[];
};

const props = defineProps<{
    stats: {
        total_students: number;
        with_passport: number;
        missing_passport: number;
    };
    report: PassportReport | null;
    uploadConfig: {
        max_archive_bytes: number;
        chunk_size_bytes: number;
    };
}>();

const fileInputRef = ref<HTMLInputElement | null>(null);
const uploadError = ref<string | null>(null);
const chunkPhase = ref<'idle' | 'uploading' | 'processing'>('idle');
const chunkProgress = ref({ uploaded: 0, total: 0 });

const form = useForm({
    archive: null as File | null,
});

const isBusy = computed(() => form.processing || chunkPhase.value !== 'idle');

const uploadPercent = computed(() => {
    if (chunkProgress.value.total <= 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.round(
            (chunkProgress.value.uploaded / chunkProgress.value.total) * 100,
        ),
    );
});

const maxArchiveMb = computed(() =>
    Math.round(props.uploadConfig.max_archive_bytes / (1024 * 1024)),
);

const displayedError = computed(() => uploadError.value ?? form.errors.archive);

function readXsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : null;
}

function createUploadId(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0'));

    return `${hex.slice(0, 4).join('')}-${hex.slice(4, 6).join('')}-${hex.slice(6, 8).join('')}-${hex.slice(8, 10).join('')}-${hex.slice(10, 16).join('')}`;
}

function clearSelectedFile() {
    form.reset('archive');
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function onFileSelect(event: Event) {
    const target = event.target as HTMLInputElement;
    uploadError.value = null;
    form.clearErrors('archive');
    form.archive = target.files?.[0] ?? null;
}

async function submitChunkedArchive(file: File) {
    const chunkSize = Math.max(256 * 1024, props.uploadConfig.chunk_size_bytes);
    const totalChunks = Math.ceil(file.size / chunkSize);
    const uploadId = createUploadId();
    const xsrfToken = readXsrfToken();

    chunkPhase.value = 'uploading';
    chunkProgress.value = { uploaded: 0, total: totalChunks };

    try {
        for (let index = 0; index < totalChunks; index++) {
            const start = index * chunkSize;
            const end = Math.min(file.size, start + chunkSize);
            const slice = file.slice(start, end);

            const body = new FormData();
            body.append('upload_id', uploadId);
            body.append('chunk_index', String(index));
            body.append('total_chunks', String(totalChunks));
            body.append('total_size', String(file.size));
            body.append('filename', file.name);
            body.append('chunk', slice, `${file.name}.part`);

            const response = await fetch(uploadChunk.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                },
                body,
            });

            if (!response.ok) {
                let message = `Chunk ${index + 1} failed (${response.status}). Please retry.`;
                try {
                    const data = (await response.json()) as {
                        message?: string;
                    };
                    if (data.message) {
                        message = data.message;
                    }
                } catch {
                    // Use default error message when response body is not JSON
                }

                uploadError.value = message;
                toastError(message, 'Upload Failed');
                chunkPhase.value = 'idle';

                return;
            }

            chunkProgress.value = { uploaded: index + 1, total: totalChunks };
        }
    } catch {
        const message =
            'Network interruption while uploading archive. Please check your connection and retry.';
        uploadError.value = message;
        toastError(message, 'Upload Failed');
        chunkPhase.value = 'idle';

        return;
    }

    chunkPhase.value = 'processing';

    router.post(
        storeArchive.url(),
        { upload_id: uploadId },
        {
            preserveScroll: true,
            onError: (errors) => {
                uploadError.value =
                    errors.archive ??
                    errors.upload_id ??
                    'Failed to process uploaded archive.';
            },
            onSuccess: () => {
                clearSelectedFile();
            },
            onFinish: () => {
                chunkPhase.value = 'idle';
                chunkProgress.value = { uploaded: 0, total: 0 };
            },
        },
    );
}

function submitZip() {
    uploadError.value = null;

    if (!form.archive) {
        const message = 'Please choose a .zip archive to upload.';
        uploadError.value = message;
        toastError(message);

        return;
    }

    if (form.archive.size > props.uploadConfig.max_archive_bytes) {
        const message = `Selected ZIP (${(form.archive.size / (1024 * 1024)).toFixed(1)} MB) exceeds the ${maxArchiveMb.value} MB limit.`;
        uploadError.value = message;
        toastError(message);

        return;
    }

    if (form.archive.size > props.uploadConfig.chunk_size_bytes) {
        void submitChunkedArchive(form.archive);

        return;
    }

    form.post(storeArchive.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => clearSelectedFile(),
    });
}
</script>

<template>
    <AdminLayout
        title="Bulk Passport Photo Upload (.zip)"
        subtitle="Upload a ZIP archive of .jpg/.png student passport photos matched automatically by normalized Exam Number or an optional manifest.csv."
    >
        <Head title="Bulk Passport Upload" />

        <section class="grid gap-4 sm:grid-cols-3">
            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <p class="text-xs font-medium text-slate-500 uppercase">
                    Total Students
                </p>
                <p class="mt-1 text-2xl font-bold">
                    {{ stats.total_students }}
                </p>
            </div>
            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <p class="text-xs font-medium text-slate-500 uppercase">
                    With Passport Photo
                </p>
                <p class="mt-1 text-2xl font-bold text-emerald-700">
                    {{ stats.with_passport }}
                </p>
            </div>
            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <p class="text-xs font-medium text-slate-500 uppercase">
                    Still Missing Passport
                </p>
                <p class="mt-1 text-2xl font-bold text-amber-700">
                    {{ stats.missing_passport }}
                </p>
            </div>
        </section>

        <section
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                Upload Passport Archive
            </h2>
            <p class="mt-1 text-xs text-slate-500">
                Example filenames: <code>B_130_114_23.jpg</code> or
                <code>B-130-114-23.png</code> will match
                <code>B/130/114/23</code>. You may also include a
                <code>manifest.csv</code> with columns
                <code>filename,exam_number</code>.
            </p>

            <form
                class="mt-4 flex flex-col items-stretch gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:gap-4"
                @submit.prevent="submitZip"
            >
                <div class="w-full min-w-0 flex-1">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        ZIP Archive (.zip, max {{ maxArchiveMb }} MB)
                    </label>
                    <input
                        ref="fileInputRef"
                        type="file"
                        accept=".zip"
                        required
                        :disabled="isBusy"
                        class="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800"
                        @change="onFileSelect"
                    />
                    <p v-if="displayedError" class="mt-1 text-xs text-red-600">
                        {{ displayedError }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="isBusy"
                    class="w-full rounded-lg bg-emerald-800 px-5 py-2.5 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60 sm:w-auto"
                >
                    <template v-if="chunkPhase === 'uploading'">
                        Uploading {{ uploadPercent }}%...
                    </template>
                    <template v-else-if="isBusy"> Processing ZIP... </template>
                    <template v-else>Upload &amp; Match Passports</template>
                </button>
            </form>

            <div v-if="chunkPhase !== 'idle'" class="mt-4 space-y-1.5">
                <div
                    class="flex items-center justify-between text-xs text-slate-600 dark:text-slate-300"
                >
                    <span v-if="chunkPhase === 'uploading'">
                        Uploading archive in parts ({{
                            chunkProgress.uploaded
                        }}
                        of {{ chunkProgress.total }})...
                    </span>
                    <span v-else>
                        All parts uploaded. Matching and optimizing passport
                        photos...
                    </span>
                    <span class="font-semibold">{{ uploadPercent }}%</span>
                </div>
                <div
                    class="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"
                >
                    <div
                        class="h-full bg-emerald-700 transition-all duration-150"
                        :style="{ width: `${uploadPercent}%` }"
                    />
                </div>
            </div>
        </section>

        <section
            v-if="report"
            class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900"
        >
            <h2 class="text-base font-bold text-slate-900 dark:text-white">
                Passport Import Report
            </h2>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div
                    class="rounded-lg bg-slate-50 p-3 text-center dark:bg-slate-950"
                >
                    <p class="text-xs text-slate-500">Images Processed</p>
                    <p class="text-xl font-bold">
                        {{ report.processed_images }}
                    </p>
                </div>
                <div
                    class="rounded-lg bg-emerald-50 p-3 text-center dark:bg-emerald-950/40"
                >
                    <p class="text-xs text-emerald-700">Matched</p>
                    <p class="text-xl font-bold text-emerald-700">
                        {{ report.matched_count }}
                    </p>
                </div>
                <div
                    class="rounded-lg bg-amber-50 p-3 text-center dark:bg-amber-950/40"
                >
                    <p class="text-xs text-amber-700">Unmatched Files</p>
                    <p class="text-xl font-bold text-amber-700">
                        {{ report.unmatched_files.length }}
                    </p>
                </div>
                <div
                    class="rounded-lg bg-red-50 p-3 text-center dark:bg-red-950/40"
                >
                    <p class="text-xs text-red-700">Invalid Files</p>
                    <p class="text-xl font-bold text-red-700">
                        {{ report.invalid_files.length }}
                    </p>
                </div>
            </div>

            <div
                v-if="report.unmatched_files.length > 0"
                class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-xs"
            >
                <p class="font-bold text-amber-900">Unmatched Filenames:</p>
                <p class="mt-1 text-amber-800">
                    {{ report.unmatched_files.join(', ') }}
                </p>
            </div>

            <div
                v-if="report.invalid_files.length > 0"
                class="rounded-lg border border-red-200 bg-red-50 p-4 text-xs"
            >
                <p class="font-bold text-red-900">Invalid / Corrupted Files:</p>
                <p class="mt-1 text-red-800">
                    {{ report.invalid_files.join(', ') }}
                </p>
            </div>

            <div v-if="report.students_missing_passport.length > 0">
                <p
                    class="mb-2 text-xs font-semibold text-slate-700 dark:text-slate-300"
                >
                    Students Still Missing Passports (showing up to 50 of
                    {{ report.students_missing_passport_count }}):
                </p>
                <div
                    class="max-h-56 overflow-y-auto rounded-lg border border-slate-200 p-3 text-xs dark:border-slate-800"
                >
                    <div
                        v-for="student in report.students_missing_passport"
                        :key="student.exam_number"
                        class="flex justify-between border-b border-slate-100 py-1 last:border-0 dark:border-slate-800"
                    >
                        <span class="font-semibold">{{
                            student.exam_number
                        }}</span>
                        <span>{{ student.full_name }}</span>
                    </div>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
