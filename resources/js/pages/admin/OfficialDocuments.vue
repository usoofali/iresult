<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    index as documentsIndex,
    printAllTestimonials,
    printAttestationBatch,
    printAttestationSingle,
    printBatch,
    printQualifyingBatch,
    printQualifyingSingle,
    printSingle,
} from '@/actions/App/Http/Controllers/Admin/OfficialDocumentController';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { index as studentsIndex } from '@/routes/admin/students';

type AttemptRow = {
    id: number;
    exam_number: string;
    full_name: string;
    has_passport: boolean;
    body_code: string | null;
    cadre_code: string | null;
    program_name: string | null;
    exam_diet_title: string | null;
    exam_year: number | null;
    exam_type: string | null;
    attempt_number: number;
    overall_status: string;
    is_passed: boolean;
    statement_printed_count: number;
    testimonial_printed_count: number;
};

type QualifyingRow = {
    id: number;
    matric_number: string | null;
    exam_number: string | null;
    full_name: string | null;
    has_passport: boolean;
    body_code: string | null;
    cadre_code: string | null;
    program_name: string | null;
    graduation_session: string | null;
    cgpa: number | null;
    scale_max: number | null;
    classification: string | null;
    is_passed: boolean;
    ineligible_reason: string | null;
    printed_count: number;
};

type AttestationRow = {
    id: number;
    matric_number: string | null;
    exam_number: string;
    full_name: string;
    body_code: string | null;
    body_name: string | null;
    cadre_code: string | null;
    program_name: string | null;
    graduation_session: string | null;
    graduation_year: number | null;
    printed_count: number;
    last_issued_date: string | null;
};

const props = defineProps<{
    mode: 'professional' | 'qualifying' | 'attestation';
    attempts: {
        data: AttemptRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    qualifyingResults: {
        data: QualifyingRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    attestationStudents: {
        data: AttestationRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    qualifyingSessions: string[];
    bodies: { id: number; code: string; name: string }[];
    programs: {
        id: number;
        regulatory_body_id: number;
        name: string;
        cadre_code: string;
    }[];
    diets: {
        id: number;
        regulatory_body_id: number;
        program_id: number | null;
        title: string;
        exam_year: number;
        exam_type: string;
        regulatory_body?: { id: number; code: string } | null;
    }[];
    filters: {
        mode: 'professional' | 'qualifying' | 'attestation';
        regulatory_body_id: number | null;
        program_id: number | null;
        exam_diet_id: number | null;
        graduation_session: string | null;
        exam_year: number | null;
        eligibility: string;
        search: string | null;
    };
}>();

const activeMode = ref<'professional' | 'qualifying' | 'attestation'>(
    props.mode ?? 'professional',
);

const filterState = ref({
    regulatory_body_id: props.filters.regulatory_body_id ?? '',
    program_id: props.filters.program_id ?? '',
    exam_diet_id: props.filters.exam_diet_id ?? '',
    graduation_session: props.filters.graduation_session ?? '',
    eligibility: props.filters.eligibility ?? 'passed',
    search: props.filters.search ?? '',
});

const issuedDate = ref(new Date().toISOString().slice(0, 10));
const attestationBodyOverrideId = ref<number | string>('');
const attestationExamPeriod = ref('');
const selectedAttemptIds = ref<number[]>([]);
const selectedQualifyingIds = ref<number[]>([]);
const selectedAttestationIds = ref<number[]>([]);

const filteredPrograms = computed(() => {
    const bodyId = Number(filterState.value.regulatory_body_id || 0);
    if (bodyId <= 0) {
        return props.programs;
    }

    return props.programs.filter((p) => p.regulatory_body_id === bodyId);
});

const filteredDiets = computed(() => {
    const bodyId = Number(filterState.value.regulatory_body_id || 0);
    const programId = Number(filterState.value.program_id || 0);

    return props.diets.filter((d) => {
        if (bodyId > 0 && d.regulatory_body_id !== bodyId) {
            return false;
        }
        if (
            programId > 0 &&
            d.program_id !== null &&
            d.program_id !== programId
        ) {
            return false;
        }

        return true;
    });
});

function onBodyFilterChange() {
    const programId = Number(filterState.value.program_id || 0);
    if (
        programId > 0 &&
        !filteredPrograms.value.some((p) => p.id === programId)
    ) {
        filterState.value.program_id = '';
    }

    const dietId = Number(filterState.value.exam_diet_id || 0);
    if (dietId > 0 && !filteredDiets.value.some((d) => d.id === dietId)) {
        filterState.value.exam_diet_id = '';
    }
}

function onProgramFilterChange() {
    const dietId = Number(filterState.value.exam_diet_id || 0);
    if (dietId > 0 && !filteredDiets.value.some((d) => d.id === dietId)) {
        filterState.value.exam_diet_id = '';
    }
}

const visibleAttemptIds = computed(() => props.attempts.data.map((a) => a.id));

const allVisibleSelected = computed(
    () =>
        visibleAttemptIds.value.length > 0 &&
        visibleAttemptIds.value.every((id) =>
            selectedAttemptIds.value.includes(id),
        ),
);

const selectedHasIneligibleForStatement = computed(() =>
    props.attempts.data.some(
        (a) => selectedAttemptIds.value.includes(a.id) && !a.is_passed,
    ),
);

function toggleSelectAll() {
    if (allVisibleSelected.value) {
        selectedAttemptIds.value = [];
    } else {
        selectedAttemptIds.value = [...visibleAttemptIds.value];
    }
}

const eligibleQualifyingIds = computed(() =>
    props.qualifyingResults.data.filter((q) => q.is_passed).map((q) => q.id),
);

const allQualifyingSelected = computed(
    () =>
        eligibleQualifyingIds.value.length > 0 &&
        eligibleQualifyingIds.value.every((id) =>
            selectedQualifyingIds.value.includes(id),
        ),
);

function toggleSelectAllQualifying() {
    if (allQualifyingSelected.value) {
        selectedQualifyingIds.value = [];
    } else {
        selectedQualifyingIds.value = [...eligibleQualifyingIds.value];
    }
}

const visibleAttestationIds = computed(() =>
    props.attestationStudents.data.map((s) => s.id),
);

const allAttestationSelected = computed(
    () =>
        visibleAttestationIds.value.length > 0 &&
        visibleAttestationIds.value.every((id) =>
            selectedAttestationIds.value.includes(id),
        ),
);

function toggleSelectAllAttestation() {
    if (allAttestationSelected.value) {
        selectedAttestationIds.value = [];
    } else {
        selectedAttestationIds.value = [...visibleAttestationIds.value];
    }
}

function switchMode(mode: 'professional' | 'qualifying' | 'attestation') {
    activeMode.value = mode;
    selectedAttemptIds.value = [];
    selectedQualifyingIds.value = [];
    selectedAttestationIds.value = [];
    applyFilters();
}

function applyFilters() {
    selectedAttemptIds.value = [];
    selectedQualifyingIds.value = [];
    selectedAttestationIds.value = [];
    router.get(
        documentsIndex.url(),
        {
            mode: activeMode.value,
            regulatory_body_id:
                filterState.value.regulatory_body_id || undefined,
            program_id: filterState.value.program_id || undefined,
            exam_diet_id: filterState.value.exam_diet_id || undefined,
            graduation_session:
                filterState.value.graduation_session || undefined,
            eligibility: filterState.value.eligibility || 'passed',
            search: filterState.value.search || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function submitBatch(documentType: 'statement' | 'testimonial') {
    if (selectedAttemptIds.value.length === 0) {
        return;
    }

    if (
        documentType === 'statement' &&
        selectedHasIneligibleForStatement.value
    ) {
        return;
    }

    router.post(printBatch.url(), {
        attempt_ids: selectedAttemptIds.value,
        document_type: documentType,
        issued_date: issuedDate.value,
    });
}

function submitAllTestimonials() {
    if (props.attempts.total === 0) {
        return;
    }

    router.post(printAllTestimonials.url(), {
        regulatory_body_id: filterState.value.regulatory_body_id || undefined,
        program_id: filterState.value.program_id || undefined,
        exam_diet_id: filterState.value.exam_diet_id || undefined,
        eligibility: filterState.value.eligibility || 'passed',
        search: filterState.value.search || undefined,
        issued_date: issuedDate.value,
    });
}

function submitQualifyingBatch() {
    if (selectedQualifyingIds.value.length === 0) {
        return;
    }

    router.post(printQualifyingBatch.url(), {
        student_ids: selectedQualifyingIds.value,
        issued_date: issuedDate.value,
    });
}

function submitAttestationBatch() {
    if (selectedAttestationIds.value.length === 0) {
        return;
    }

    router.post(printAttestationBatch.url(), {
        student_ids: selectedAttestationIds.value,
        issued_date: issuedDate.value,
        regulatory_body_id: attestationBodyOverrideId.value || undefined,
        exam_period: attestationExamPeriod.value.trim() || undefined,
    });
}

function attestationSingleUrl(studentId: number): string {
    return printAttestationSingle.url(studentId, {
        query: {
            issued_date: issuedDate.value,
            regulatory_body_id: attestationBodyOverrideId.value || undefined,
            exam_period: attestationExamPeriod.value.trim() || undefined,
        },
    });
}
</script>

<template>
    <AdminLayout
        title="Official Statement of Result & Testimonial Printing"
        subtitle="Generate and batch-print official QR-verified Statements of Result (A4 Portrait) and Testimonials (A4 Landscape). Strictly gated to passed candidates."
    >
        <Head title="Official Printing" />

        <section
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <!-- Document Track Switcher -->
            <div
                class="mb-5 flex flex-col gap-3 border-b border-slate-200 pb-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between dark:border-slate-800"
            >
                <div class="grid grid-cols-1 gap-2 sm:flex sm:flex-wrap">
                    <button
                        type="button"
                        class="w-full rounded-lg px-4 py-2 text-center text-xs font-semibold transition sm:w-auto"
                        :class="
                            activeMode === 'professional'
                                ? 'bg-emerald-800 text-white shadow-xs'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200'
                        "
                        @click="switchMode('professional')"
                    >
                        Professional Body Statements &amp; Testimonials ({{
                            attempts.total
                        }})
                    </button>
                    <button
                        type="button"
                        class="w-full rounded-lg px-4 py-2 text-center text-xs font-semibold transition sm:w-auto"
                        :class="
                            activeMode === 'qualifying'
                                ? 'bg-emerald-800 text-white shadow-xs'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200'
                        "
                        @click="switchMode('qualifying')"
                    >
                        School Qualifying Exam Statements ({{
                            qualifyingResults.total
                        }})
                    </button>
                    <button
                        type="button"
                        class="w-full rounded-lg px-4 py-2 text-center text-xs font-semibold transition sm:w-auto"
                        :class="
                            activeMode === 'attestation'
                                ? 'bg-emerald-800 text-white shadow-xs'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200'
                        "
                        @click="switchMode('attestation')"
                    >
                        To Whom / Attestation Letters ({{
                            attestationStudents.total
                        }})
                    </button>
                </div>

                <Link
                    v-if="activeMode === 'qualifying'"
                    :href="studentsIndex.url()"
                    class="w-full rounded-lg border border-emerald-700 px-3 py-1.5 text-center text-xs font-semibold text-emerald-800 hover:bg-emerald-50 sm:w-auto dark:text-emerald-300"
                >
                    Update / Import Student CGPAs
                </Link>
            </div>

            <template v-if="activeMode === 'professional'">
                <form
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6"
                    @submit.prevent="applyFilters"
                >
                    <input
                        v-model="filterState.search"
                        type="text"
                        placeholder="Search Exam No. or Name..."
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <select
                        v-model="filterState.regulatory_body_id"
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        @change="onBodyFilterChange"
                    >
                        <option value="">All Bodies</option>
                        <option
                            v-for="body in bodies"
                            :key="body.id"
                            :value="body.id"
                        >
                            {{ body.code }}
                        </option>
                    </select>
                    <select
                        v-model="filterState.program_id"
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        @change="onProgramFilterChange"
                    >
                        <option value="">All Programmes</option>
                        <option
                            v-for="prog in filteredPrograms"
                            :key="prog.id"
                            :value="prog.id"
                        >
                            {{ prog.cadre_code }} — {{ prog.name }}
                        </option>
                    </select>
                    <select
                        v-model="filterState.exam_diet_id"
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="">All Exam Diets</option>
                        <option
                            v-for="diet in filteredDiets"
                            :key="diet.id"
                            :value="diet.id"
                        >
                            {{
                                diet.regulatory_body?.code
                                    ? `${diet.regulatory_body.code} `
                                    : ''
                            }}{{ diet.exam_year }} — {{ diet.title }} ({{
                                diet.exam_type === 'resit'
                                    ? 'Resit'
                                    : 'Regular'
                            }})
                        </option>
                    </select>
                    <select
                        v-model="filterState.eligibility"
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="passed">Eligible Only (Passed)</option>
                        <option value="blocked">
                            Ineligible (Refer/Resit/Repeat)
                        </option>
                        <option value="all">All Attempts</option>
                    </select>
                    <button
                        type="submit"
                        class="w-full rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-slate-700"
                    >
                        Filter ({{ attempts.total }})
                    </button>
                </form>

                <!-- Batch Print Bar -->
                <div
                    class="mt-4 flex flex-col items-stretch justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center dark:border-slate-800 dark:bg-slate-950"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 text-xs sm:justify-start sm:gap-4"
                    >
                        <span
                            class="font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Selected:
                            {{ selectedAttemptIds.length }} candidate(s)
                        </span>
                        <label class="inline-flex items-center gap-2">
                            <span
                                class="font-medium text-slate-600 dark:text-slate-400"
                                >Issue Date:</span
                            >
                            <input
                                v-model="issuedDate"
                                type="date"
                                class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                        </label>
                    </div>

                    <div class="grid grid-cols-1 gap-2 sm:flex sm:flex-wrap">
                        <button
                            type="button"
                            :disabled="
                                selectedAttemptIds.length === 0 ||
                                selectedHasIneligibleForStatement
                            "
                            :title="
                                selectedHasIneligibleForStatement
                                    ? 'Statements require all selected candidates to have passed'
                                    : undefined
                            "
                            class="w-full rounded-lg bg-emerald-800 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-40 sm:w-auto"
                            @click="submitBatch('statement')"
                        >
                            Batch Print Statements
                        </button>
                        <button
                            type="button"
                            :disabled="selectedAttemptIds.length === 0"
                            class="w-full rounded-lg bg-amber-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-amber-800 disabled:opacity-40 sm:w-auto"
                            @click="submitBatch('testimonial')"
                        >
                            Batch Print Testimonials
                        </button>
                        <button
                            type="button"
                            :disabled="attempts.total === 0"
                            class="w-full rounded-lg border border-amber-700 bg-white px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-50 disabled:opacity-40 sm:w-auto dark:border-amber-600 dark:bg-slate-900 dark:text-amber-300 dark:hover:bg-slate-800"
                            @click="submitAllTestimonials"
                        >
                            Print All Testimonials ({{ attempts.total }})
                        </button>
                    </div>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead
                            class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                        >
                            <tr>
                                <th class="py-2 pr-3">
                                    <input
                                        type="checkbox"
                                        :checked="allVisibleSelected"
                                        class="h-4 w-4 rounded border-slate-300"
                                        @change="toggleSelectAll"
                                    />
                                </th>
                                <th class="py-2 pr-3">Exam Number</th>
                                <th class="py-2 pr-3">Candidate Name</th>
                                <th class="py-2 pr-3">Body / Cadre</th>
                                <th class="py-2 pr-3">Exam Diet</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 pr-3">Passport</th>
                                <th class="py-2 pr-3">Prints</th>
                                <th class="py-2 text-right">
                                    Official Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in attempts.data"
                                :key="row.id"
                                class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                            >
                                <td class="py-2 pr-3">
                                    <input
                                        v-model="selectedAttemptIds"
                                        type="checkbox"
                                        :value="row.id"
                                        class="h-4 w-4 rounded border-slate-300 text-emerald-700"
                                    />
                                </td>
                                <td class="py-2 pr-3 font-semibold">
                                    {{ row.exam_number }}
                                </td>
                                <td class="py-2 pr-3">{{ row.full_name }}</td>
                                <td class="py-2 pr-3">
                                    {{ row.body_code }} / {{ row.cadre_code }}
                                </td>
                                <td
                                    class="py-2 pr-3 text-slate-600 dark:text-slate-300"
                                >
                                    <span>{{
                                        row.exam_diet_title ?? '—'
                                    }}</span>
                                    <span
                                        v-if="row.exam_type"
                                        class="ml-1.5 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 uppercase dark:bg-slate-800 dark:text-slate-300"
                                    >
                                        {{
                                            row.exam_type === 'resit'
                                                ? 'Resit'
                                                : 'Regular'
                                        }}
                                    </span>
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
                                        {{ row.overall_status }}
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
                                <td class="py-2 pr-3 text-slate-500">
                                    Stmt: {{ row.statement_printed_count }} /
                                    Test:
                                    {{ row.testimonial_printed_count }}
                                </td>
                                <td
                                    class="space-x-2 py-2 text-right font-semibold"
                                >
                                    <Link
                                        v-if="row.is_passed"
                                        :href="
                                            printSingle.url(
                                                {
                                                    attempt: row.id,
                                                    type: 'statement',
                                                },
                                                {
                                                    query: {
                                                        issued_date: issuedDate,
                                                    },
                                                },
                                            )
                                        "
                                        class="text-emerald-700 hover:underline dark:text-emerald-400"
                                    >
                                        Statement
                                    </Link>
                                    <span v-else class="text-slate-400">
                                        Stmt Blocked ({{ row.overall_status }})
                                    </span>
                                    <Link
                                        :href="
                                            printSingle.url(
                                                {
                                                    attempt: row.id,
                                                    type: 'testimonial',
                                                },
                                                {
                                                    query: {
                                                        issued_date: issuedDate,
                                                    },
                                                },
                                            )
                                        "
                                        class="text-amber-700 hover:underline dark:text-amber-400"
                                    >
                                        Testimonial
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="attempts.links.length > 3"
                    class="mt-4 flex flex-wrap gap-1"
                >
                    <template v-for="(link, idx) in attempts.links" :key="idx">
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
            </template>

            <template v-else-if="activeMode === 'qualifying'">
                <form
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5"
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
                        <option value="">All Graduation Sessions</option>
                        <option
                            v-for="sess in qualifyingSessions"
                            :key="sess"
                            :value="sess"
                        >
                            {{ sess }}
                        </option>
                    </select>
                    <select
                        v-model="filterState.eligibility"
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="passed">Eligible Only (Passed)</option>
                        <option value="blocked">
                            Ineligible (Fail / Incomplete)
                        </option>
                        <option value="all">All Students</option>
                    </select>
                    <button
                        type="submit"
                        class="w-full rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-slate-700"
                    >
                        Filter ({{ qualifyingResults.total }})
                    </button>
                </form>

                <!-- Batch Print Bar -->
                <div
                    class="mt-4 flex flex-col items-stretch justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center dark:border-slate-800 dark:bg-slate-950"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 text-xs sm:justify-start sm:gap-4"
                    >
                        <span
                            class="font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Selected: {{ selectedQualifyingIds.length }}
                            candidate(s)
                        </span>
                        <label class="inline-flex items-center gap-2">
                            <span
                                class="font-medium text-slate-600 dark:text-slate-400"
                                >Issue Date:</span
                            >
                            <input
                                v-model="issuedDate"
                                type="date"
                                class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                        </label>
                    </div>

                    <button
                        type="button"
                        :disabled="selectedQualifyingIds.length === 0"
                        class="w-full rounded-lg bg-emerald-800 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-40 sm:w-auto"
                        @click="submitQualifyingBatch"
                    >
                        Batch Print Qualifying Statements
                    </button>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead
                            class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                        >
                            <tr>
                                <th class="py-2 pr-3">
                                    <input
                                        type="checkbox"
                                        :checked="allQualifyingSelected"
                                        class="h-4 w-4 rounded border-slate-300"
                                        @change="toggleSelectAllQualifying"
                                    />
                                </th>
                                <th class="py-2 pr-3">Matric Number</th>
                                <th class="py-2 pr-3">Candidate Name</th>
                                <th class="py-2 pr-3">Programme</th>
                                <th class="py-2 pr-3">Session</th>
                                <th class="py-2 pr-3">CGPA</th>
                                <th class="py-2 pr-3">Classification</th>
                                <th class="py-2 pr-3">Passport</th>
                                <th class="py-2 pr-3">Prints</th>
                                <th class="py-2 text-right">Official Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in qualifyingResults.data"
                                :key="row.id"
                                class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                            >
                                <td class="py-2 pr-3">
                                    <input
                                        v-if="row.is_passed"
                                        v-model="selectedQualifyingIds"
                                        type="checkbox"
                                        :value="row.id"
                                        class="h-4 w-4 rounded border-slate-300 text-emerald-700"
                                    />
                                </td>
                                <td class="py-2 pr-3 font-semibold">
                                    {{ row.matric_number ?? '—' }}
                                </td>
                                <td class="py-2 pr-3">{{ row.full_name }}</td>
                                <td class="py-2 pr-3">
                                    {{ row.program_name }}
                                </td>
                                <td class="py-2 pr-3">
                                    {{ row.graduation_session ?? '—' }}
                                </td>
                                <td class="py-2 pr-3 font-semibold">
                                    <template v-if="row.cgpa !== null">
                                        {{ row.cgpa.toFixed(2) }}
                                        <template v-if="row.scale_max !== null">
                                            / {{ row.scale_max.toFixed(2) }}
                                        </template>
                                    </template>
                                    <span v-else class="text-slate-400">—</span>
                                </td>
                                <td class="py-2 pr-3">
                                    <span
                                        v-if="row.classification"
                                        class="rounded-full px-2 py-0.5 font-semibold"
                                        :class="
                                            row.is_passed
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-red-100 text-red-800'
                                        "
                                    >
                                        {{ row.classification }}
                                    </span>
                                    <span v-else class="text-slate-400">—</span>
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
                                <td class="py-2 pr-3 text-slate-500">
                                    {{ row.printed_count }}
                                </td>
                                <td class="py-2 text-right font-semibold">
                                    <Link
                                        v-if="row.is_passed"
                                        :href="
                                            printQualifyingSingle.url(row.id, {
                                                query: {
                                                    issued_date: issuedDate,
                                                },
                                            })
                                        "
                                        class="text-emerald-700 hover:underline dark:text-emerald-400"
                                    >
                                        Qualifying Statement
                                    </Link>
                                    <Link
                                        v-else
                                        :href="
                                            studentsIndex.url({
                                                query: {
                                                    search:
                                                        row.matric_number ??
                                                        row.exam_number ??
                                                        row.full_name ??
                                                        undefined,
                                                },
                                            })
                                        "
                                        class="text-amber-700 hover:underline dark:text-amber-400"
                                    >
                                        Blocked ({{
                                            row.ineligible_reason ??
                                            'Incomplete'
                                        }})
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="qualifyingResults.data.length === 0">
                                <td
                                    colspan="10"
                                    class="py-6 text-center text-slate-500"
                                >
                                    No qualifying examination results match the
                                    current filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="qualifyingResults.links.length > 3"
                    class="mt-4 flex flex-wrap gap-1"
                >
                    <template
                        v-for="(link, idx) in qualifyingResults.links"
                        :key="idx"
                    >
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
            </template>

            <template v-else>
                <form
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5"
                    @submit.prevent="applyFilters"
                >
                    <input
                        v-model="filterState.search"
                        type="text"
                        placeholder="Search Name, Matric, or Exam No..."
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <select
                        v-model="filterState.regulatory_body_id"
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        @change="onBodyFilterChange"
                    >
                        <option value="">All Regulatory Bodies</option>
                        <option
                            v-for="body in bodies"
                            :key="body.id"
                            :value="body.id"
                        >
                            {{ body.code }} — {{ body.name }}
                        </option>
                    </select>
                    <select
                        v-model="filterState.program_id"
                        class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="">All Programmes</option>
                        <option
                            v-for="prog in filteredPrograms"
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
                        <option value="">All Graduation Sessions</option>
                        <option
                            v-for="sess in qualifyingSessions"
                            :key="sess"
                            :value="sess"
                        >
                            {{ sess }}
                        </option>
                    </select>
                    <button
                        type="submit"
                        class="w-full rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-slate-700"
                    >
                        Filter ({{ attestationStudents.total }})
                    </button>
                </form>

                <!-- Attestation Options & Batch Print Bar -->
                <div
                    class="mt-4 flex flex-col items-stretch justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 lg:flex-row lg:flex-wrap lg:items-center dark:border-slate-800 dark:bg-slate-950"
                >
                    <div
                        class="flex flex-wrap items-center gap-3 text-xs sm:gap-4"
                    >
                        <span
                            class="font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Selected: {{ selectedAttestationIds.length }}
                            student(s)
                        </span>
                        <label class="inline-flex items-center gap-2">
                            <span
                                class="font-medium text-slate-600 dark:text-slate-400"
                                >Issue Date:</span
                            >
                            <input
                                v-model="issuedDate"
                                type="date"
                                class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                        </label>
                        <label class="inline-flex items-center gap-2">
                            <span
                                class="font-medium text-slate-600 dark:text-slate-400"
                                >Body Override:</span
                            >
                            <select
                                v-model="attestationBodyOverrideId"
                                class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                            >
                                <option value="">
                                    Default (Student Programme Body)
                                </option>
                                <option
                                    v-for="body in bodies"
                                    :key="body.id"
                                    :value="body.id"
                                >
                                    {{ body.code }} — {{ body.name }}
                                </option>
                            </select>
                        </label>
                        <label class="inline-flex items-center gap-2">
                            <span
                                class="font-medium text-slate-600 dark:text-slate-400"
                                >Exam Period:</span
                            >
                            <input
                                v-model="attestationExamPeriod"
                                type="text"
                                placeholder="Optional (e.g. Nov 2026)"
                                class="w-44 rounded border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                        </label>
                    </div>

                    <button
                        type="button"
                        :disabled="selectedAttestationIds.length === 0"
                        class="w-full rounded-lg bg-emerald-800 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-40 sm:w-auto"
                        @click="submitAttestationBatch"
                    >
                        Batch Print Attestation Letters
                    </button>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead
                            class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                        >
                            <tr>
                                <th class="py-2 pr-3">
                                    <input
                                        type="checkbox"
                                        :checked="allAttestationSelected"
                                        class="h-4 w-4 rounded border-slate-300"
                                        @change="toggleSelectAllAttestation"
                                    />
                                </th>
                                <th class="py-2 pr-3">Matric / Exam No.</th>
                                <th class="py-2 pr-3">Candidate Name</th>
                                <th class="py-2 pr-3">Programme</th>
                                <th class="py-2 pr-3">Regulatory Body</th>
                                <th class="py-2 pr-3">Session / Year</th>
                                <th class="py-2 pr-3">Prints</th>
                                <th class="py-2 text-right">Official Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in attestationStudents.data"
                                :key="row.id"
                                class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                            >
                                <td class="py-2 pr-3">
                                    <input
                                        v-model="selectedAttestationIds"
                                        type="checkbox"
                                        :value="row.id"
                                        class="h-4 w-4 rounded border-slate-300 text-emerald-700"
                                    />
                                </td>
                                <td class="py-2 pr-3 font-semibold">
                                    {{ row.matric_number ?? row.exam_number }}
                                </td>
                                <td class="py-2 pr-3">{{ row.full_name }}</td>
                                <td class="py-2 pr-3">
                                    {{ row.program_name ?? '—' }}
                                </td>
                                <td class="py-2 pr-3">
                                    {{ row.body_code ?? '—' }}
                                </td>
                                <td class="py-2 pr-3">
                                    {{
                                        row.graduation_session ??
                                        row.graduation_year ??
                                        '—'
                                    }}
                                </td>
                                <td class="py-2 pr-3 text-slate-500">
                                    {{ row.printed_count }}
                                    <span
                                        v-if="row.last_issued_date"
                                        class="ml-1 text-[10px] text-slate-400"
                                    >
                                        ({{ row.last_issued_date }})
                                    </span>
                                </td>
                                <td class="py-2 text-right font-semibold">
                                    <Link
                                        :href="attestationSingleUrl(row.id)"
                                        class="text-emerald-700 hover:underline dark:text-emerald-400"
                                    >
                                        Attestation Letter
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="attestationStudents.data.length === 0">
                                <td
                                    colspan="8"
                                    class="py-6 text-center text-slate-500"
                                >
                                    No students match the current filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="attestationStudents.links.length > 3"
                    class="mt-4 flex flex-wrap gap-1"
                >
                    <template
                        v-for="(link, idx) in attestationStudents.links"
                        :key="idx"
                    >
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
            </template>
        </section>
    </AdminLayout>
</template>
