<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    commit as commitImport,
    destroy as destroyResult,
    index as qualifyingIndex,
    preview as previewImport,
    storeSingle,
    template as downloadTemplate,
} from '@/actions/App/Http/Controllers/Admin/QualifyingResultController';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { index as documentsIndex } from '@/routes/admin/documents';

type GradingBandItem = {
    id: number;
    min_cgpa: string;
    max_cgpa: string;
    classification: string;
    is_passing: boolean;
};

type GradingSystemItem = {
    id: number;
    name: string;
    scale_max: string;
    is_default: boolean;
    bands: GradingBandItem[];
};

type ProgramItem = {
    id: number;
    regulatory_body_id: number;
    grading_system_id: number | null;
    name: string;
    department_name: string;
    cadre_code: string;
    regulatory_body?: { id: number; code: string } | null;
    grading_system?: { id: number; name: string; scale_max: string } | null;
};

type QualifyingRow = {
    id: number;
    matric_number: string;
    exam_number: string | null;
    full_name: string | null;
    has_passport: boolean;
    program_name: string | null;
    cadre_code: string | null;
    body_code: string | null;
    grading_system_name: string | null;
    scale_max: number;
    graduation_session: string;
    cgpa: number;
    classification: string;
    is_passed: boolean;
    remarks: string | null;
};

type ImportPreview = {
    token: string;
    program_id: number;
    program_name: string;
    grading_system_id: number;
    grading_system_name: string;
    scale_max: number;
    total_rows: number;
    passed_count: number;
    failed_count: number;
    error_count: number;
    errors: string[];
    rows_preview: {
        matric_number: string;
        full_name: string;
        cgpa: number;
        graduation_session: string;
        classification: string;
        is_passed: boolean;
    }[];
};

const props = defineProps<{
    programs: ProgramItem[];
    gradingSystems: GradingSystemItem[];
    sessions: string[];
    results: {
        data: QualifyingRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    filters: {
        program_id: number | null;
        graduation_session: string | null;
        search: string | null;
    };
    preview: ImportPreview | null;
}>();

const firstProgram = props.programs[0];
const defaultSystemId: number | string =
    firstProgram?.grading_system_id ??
    props.gradingSystems.find((g) => g.is_default)?.id ??
    props.gradingSystems[0]?.id ??
    '';

const importForm = useForm<{
    program_id: number | string;
    grading_system_id: number | string;
    default_session: string;
    file: File | null;
}>({
    program_id: firstProgram?.id ?? '',
    grading_system_id: defaultSystemId,
    default_session: '',
    file: null,
});

const singleForm = useForm<{
    program_id: number | string;
    grading_system_id: number | string;
    matric_number: string;
    full_name: string;
    cgpa: string;
    graduation_session: string;
    exam_number: string;
    remarks: string;
}>({
    program_id: firstProgram?.id ?? '',
    grading_system_id: defaultSystemId,
    matric_number: '',
    full_name: '',
    cgpa: '',
    graduation_session: '2025/2026',
    exam_number: '',
    remarks: '',
});

const filterState = ref({
    program_id: props.filters.program_id ?? '',
    graduation_session: props.filters.graduation_session ?? '',
    search: props.filters.search ?? '',
});

function defaultSystemForProgram(programId: number | string): number | string {
    const program = props.programs.find((p) => p.id === Number(programId));
    if (program?.grading_system_id) {
        return program.grading_system_id;
    }

    return (
        props.gradingSystems.find((g) => g.is_default)?.id ??
        props.gradingSystems[0]?.id ??
        ''
    );
}

function onImportProgramChange() {
    importForm.grading_system_id = defaultSystemForProgram(
        importForm.program_id,
    );
}

function onSingleProgramChange() {
    singleForm.grading_system_id = defaultSystemForProgram(
        singleForm.program_id,
    );
}

const liveSingleClassification = computed(() => {
    const raw = singleForm.cgpa;
    if (raw === '' || Number.isNaN(Number(raw))) {
        return null;
    }

    const cgpa = Math.round(Number(raw) * 100) / 100;
    const system = props.gradingSystems.find(
        (g) => g.id === Number(singleForm.grading_system_id),
    );
    if (!system) {
        return null;
    }

    return (
        system.bands.find(
            (b) => cgpa >= Number(b.min_cgpa) && cgpa <= Number(b.max_cgpa),
        ) ?? null
    );
});

const templateUrl = computed(() => {
    const progId = Number(importForm.program_id || 0);
    if (progId <= 0) {
        return '#';
    }

    return downloadTemplate.url(progId);
});

function onFileSelect(event: Event) {
    const target = event.target as HTMLInputElement;
    importForm.file = target.files?.[0] ?? null;
}

function submitPreview() {
    importForm.post(previewImport.url(), {
        forceFormData: true,
        preserveScroll: true,
    });
}

function submitCommit() {
    if (!props.preview) {
        return;
    }

    router.post(
        commitImport.url(),
        { token: props.preview.token },
        {
            preserveScroll: true,
            onSuccess: () => importForm.reset('file'),
        },
    );
}

function submitSingle() {
    singleForm.post(storeSingle.url(), {
        preserveScroll: true,
        onSuccess: () =>
            singleForm.reset(
                'matric_number',
                'full_name',
                'cgpa',
                'exam_number',
                'remarks',
            ),
    });
}

function applyFilters() {
    router.get(
        qualifyingIndex.url(),
        {
            program_id: filterState.value.program_id || undefined,
            graduation_session:
                filterState.value.graduation_session || undefined,
            search: filterState.value.search || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function removeResult(id: number) {
    router.delete(destroyResult.url(id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <AdminLayout
        title="School Qualifying Examination Results"
        subtitle="Import or record student CGPAs by programme and graduation session. Overall classification (Distinction, Credit, Pass) is evaluated automatically from the assigned Grading System."
    >
        <Head title="Qualifying Results" />

        <template #actions>
            <Link
                :href="documentsIndex.url({ query: { mode: 'qualifying' } })"
                class="rounded-lg bg-emerald-800 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
            >
                Print Qualifying Statements
            </Link>
        </template>

        <div class="grid min-w-0 gap-6 lg:grid-cols-2">
            <!-- Bulk Import -->
            <section
                class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2
                        class="text-base font-semibold text-slate-900 dark:text-white"
                    >
                        Bulk Import CGPAs (CSV / XLSX)
                    </h2>
                    <a
                        v-if="importForm.program_id"
                        :href="templateUrl"
                        class="rounded border border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200"
                    >
                        Download Template
                    </a>
                </div>

                <form
                    class="mt-4 grid gap-3 sm:grid-cols-2"
                    @submit.prevent="submitPreview"
                >
                    <div class="sm:col-span-2">
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Programme
                        </label>
                        <select
                            v-model="importForm.program_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                            @change="onImportProgramChange"
                        >
                            <option
                                v-for="prog in programs"
                                :key="prog.id"
                                :value="prog.id"
                            >
                                {{ prog.regulatory_body?.code }} —
                                {{ prog.name }} ({{ prog.cadre_code }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Grading System (Set / Programme)
                        </label>
                        <select
                            v-model="importForm.grading_system_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        >
                            <option
                                v-for="gs in gradingSystems"
                                :key="gs.id"
                                :value="gs.id"
                            >
                                {{ gs.name }} (0–{{ gs.scale_max }})
                            </option>
                        </select>
                        <p
                            v-if="importForm.errors.grading_system_id"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ importForm.errors.grading_system_id }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Default Session (if blank in file)
                        </label>
                        <input
                            v-model="importForm.default_session"
                            type="text"
                            placeholder="e.g. 2025/2026"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Spreadsheet (.csv or .xlsx)
                        </label>
                        <input
                            type="file"
                            accept=".csv,.xlsx,.txt"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                            @change="onFileSelect"
                        />
                        <p
                            v-if="importForm.errors.file"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ importForm.errors.file }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="importForm.processing"
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                        >
                            {{
                                importForm.processing
                                    ? 'Validating...'
                                    : 'Preview & Classify CGPAs'
                            }}
                        </button>
                    </div>
                </form>
            </section>

            <!-- Single Candidate Quick Entry -->
            <section
                class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
            >
                <h2
                    class="text-base font-semibold text-slate-900 dark:text-white"
                >
                    Single Candidate Qualifying Entry
                </h2>
                <form
                    class="mt-4 grid gap-3 sm:grid-cols-2"
                    @submit.prevent="submitSingle"
                >
                    <div class="sm:col-span-2">
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Programme
                        </label>
                        <select
                            v-model="singleForm.program_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                            @change="onSingleProgramChange"
                        >
                            <option
                                v-for="prog in programs"
                                :key="prog.id"
                                :value="prog.id"
                            >
                                {{ prog.regulatory_body?.code }} —
                                {{ prog.name }} ({{ prog.cadre_code }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Matric Number
                        </label>
                        <input
                            v-model="singleForm.matric_number"
                            type="text"
                            required
                            placeholder="e.g. CSHT/CHEW/23/001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>

                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Graduation Session
                        </label>
                        <input
                            v-model="singleForm.graduation_session"
                            type="text"
                            required
                            placeholder="e.g. 2025/2026"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Full Name
                        </label>
                        <input
                            v-model="singleForm.full_name"
                            type="text"
                            required
                            placeholder="Student Full Name"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>

                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            CGPA
                        </label>
                        <input
                            v-model="singleForm.cgpa"
                            type="number"
                            step="0.01"
                            min="0"
                            max="10"
                            required
                            placeholder="e.g. 3.65"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        <p
                            v-if="liveSingleClassification"
                            class="mt-1 text-xs font-semibold"
                            :class="
                                liveSingleClassification.is_passing
                                    ? 'text-emerald-700'
                                    : 'text-red-600'
                            "
                        >
                            Grade: {{ liveSingleClassification.classification }}
                        </p>
                        <p
                            v-if="singleForm.errors.cgpa"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ singleForm.errors.cgpa }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Grading System
                        </label>
                        <select
                            v-model="singleForm.grading_system_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        >
                            <option
                                v-for="gs in gradingSystems"
                                :key="gs.id"
                                :value="gs.id"
                            >
                                {{ gs.name }}
                            </option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Professional Exam No. (Optional — links passport
                            automatically if already uploaded)
                        </label>
                        <input
                            v-model="singleForm.exam_number"
                            type="text"
                            placeholder="e.g. B/130/074/24"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="singleForm.processing"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-60 dark:bg-slate-700"
                        >
                            Save Qualifying Record
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <!-- Import Preview -->
        <section
            v-if="preview"
            class="space-y-4 rounded-xl border border-emerald-200 bg-white p-6 shadow-xs dark:border-emerald-900 dark:bg-slate-900"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2
                        class="text-base font-bold text-slate-900 dark:text-white"
                    >
                        Import Preview — {{ preview.program_name }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        Grading System: {{ preview.grading_system_name }} •
                        {{ preview.total_rows }} valid row(s):
                        <span class="font-semibold text-emerald-700"
                            >{{ preview.passed_count }} passed</span
                        >,
                        <span class="font-semibold text-red-600"
                            >{{ preview.failed_count }} failed</span
                        >
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
                    @click="submitCommit"
                >
                    Confirm &amp; Import {{ preview.total_rows }} Record(s)
                </button>
            </div>

            <div
                v-if="preview.errors.length > 0"
                class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900"
            >
                <p class="font-bold">
                    Skipped / Invalid Rows ({{ preview.error_count }}):
                </p>
                <ul class="mt-1 list-disc pl-4">
                    <li v-for="(err, idx) in preview.errors" :key="idx">
                        {{ err }}
                    </li>
                </ul>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-200 text-slate-500">
                        <tr>
                            <th class="py-2 pr-3">Matric Number</th>
                            <th class="py-2 pr-3">Full Name</th>
                            <th class="py-2 pr-3">Session</th>
                            <th class="py-2 pr-3">CGPA</th>
                            <th class="py-2">Classification</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in preview.rows_preview"
                            :key="`${row.matric_number}-${row.graduation_session}`"
                            class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                        >
                            <td class="py-1.5 pr-3 font-semibold">
                                {{ row.matric_number }}
                            </td>
                            <td class="py-1.5 pr-3">{{ row.full_name }}</td>
                            <td class="py-1.5 pr-3">
                                {{ row.graduation_session }}
                            </td>
                            <td class="py-1.5 pr-3 font-semibold">
                                {{ row.cgpa.toFixed(2) }}
                            </td>
                            <td class="py-1.5">
                                <span
                                    class="rounded-full px-2 py-0.5 font-semibold"
                                    :class="
                                        row.is_passed
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-red-100 text-red-800'
                                    "
                                >
                                    {{ row.classification }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Saved Records -->
        <section
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <form
                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterState.search"
                    type="text"
                    placeholder="Search Matric No. or Name..."
                    class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                />
                <select
                    v-model="filterState.program_id"
                    class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                >
                    <option value="">All Programmes</option>
                    <option
                        v-for="prog in programs"
                        :key="prog.id"
                        :value="prog.id"
                    >
                        {{ prog.cadre_code }} — {{ prog.name }}
                    </option>
                </select>
                <select
                    v-model="filterState.graduation_session"
                    class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                >
                    <option value="">All Sessions</option>
                    <option v-for="sess in sessions" :key="sess" :value="sess">
                        {{ sess }}
                    </option>
                </select>
                <button
                    type="submit"
                    class="w-full rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-slate-700"
                >
                    Filter ({{ results.total }})
                </button>
            </form>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                    >
                        <tr>
                            <th class="py-2 pr-3">Matric Number</th>
                            <th class="py-2 pr-3">Full Name</th>
                            <th class="py-2 pr-3">Programme</th>
                            <th class="py-2 pr-3">Session</th>
                            <th class="py-2 pr-3">CGPA</th>
                            <th class="py-2 pr-3">Grade / Status</th>
                            <th class="py-2 pr-3">Passport</th>
                            <th class="py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in results.data"
                            :key="row.id"
                            class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                        >
                            <td class="py-2 pr-3 font-semibold">
                                {{ row.matric_number }}
                            </td>
                            <td class="py-2 pr-3">{{ row.full_name }}</td>
                            <td class="py-2 pr-3">
                                {{ row.program_name }}
                            </td>
                            <td class="py-2 pr-3">
                                {{ row.graduation_session }}
                            </td>
                            <td class="py-2 pr-3 font-semibold">
                                {{ row.cgpa.toFixed(2) }} /
                                {{ row.scale_max.toFixed(2) }}
                            </td>
                            <td class="py-2 pr-3">
                                <span
                                    class="rounded-full px-2 py-0.5 font-semibold"
                                    :class="
                                        row.is_passed
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-red-100 text-red-800'
                                    "
                                >
                                    {{ row.classification }}
                                </span>
                            </td>
                            <td class="py-2 pr-3">
                                <span
                                    :class="
                                        row.has_passport
                                            ? 'text-emerald-700'
                                            : 'text-amber-700'
                                    "
                                >
                                    {{
                                        row.has_passport
                                            ? 'Uploaded'
                                            : 'Missing'
                                    }}
                                </span>
                            </td>
                            <td class="py-2 text-right">
                                <button
                                    type="button"
                                    class="text-red-600 hover:underline"
                                    @click="removeResult(row.id)"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                        <tr v-if="results.data.length === 0">
                            <td
                                colspan="8"
                                class="py-6 text-center text-slate-500"
                            >
                                No qualifying examination records found yet.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="results.links.length > 3"
                class="mt-4 flex flex-wrap gap-1"
            >
                <template v-for="(link, idx) in results.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        class="rounded border px-2.5 py-1 text-xs"
                        :class="
                            link.active
                                ? 'border-emerald-800 bg-emerald-800 text-white'
                                : 'border-slate-300 bg-white text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200'
                        "
                        v-html="link.label"
                    />
                </template>
            </div>
        </section>
    </AdminLayout>
</template>
