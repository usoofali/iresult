<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    exportCsv,
    index as resultsIndex,
    update as updateResult,
} from '@/actions/App/Http/Controllers/Admin/ResultController';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { index as resultImportsIndex } from '@/routes/admin/result-imports';

type ComponentResultItem = {
    component_id: number;
    result_id: number | null;
    code: string;
    title: string;
    component_type: string;
    max_score: number | null;
    weight_pct: number | null;
    pass_mark: number | null;
    credit_unit: number | null;
    raw_score: number | null;
    weighted_pct: number | null;
    grade: string | null;
    status: string;
    custom_remark: string;
};

type AttemptRow = {
    id: number;
    student_id: number;
    exam_diet_id: number;
    attempt_number: number;
    sub_total: number | null;
    sub_total_pct: number | null;
    total_pct: number | null;
    overall_status: string;
    overall_remark: string | null;
    referred_or_carryover_items: string | null;
    is_passed: boolean;
    student: {
        id: number | null;
        exam_number: string;
        matric_number: string | null;
        full_name: string;
    };
    program: {
        id: number | null;
        name: string;
        cadre_code: string;
        grading_mode: string;
        pass_statuses: string[];
    };
    regulatory_body: {
        code: string;
        short_name: string;
    };
    exam_diet: {
        id: number | null;
        title: string;
        exam_year: number | null;
        exam_type: string;
    };
    components: ComponentResultItem[];
};

type EditComponentPayload = {
    component_id: number;
    code: string;
    title: string;
    max_score: number | null;
    weight_pct: number | null;
    pass_mark: number | null;
    credit_unit: number | null;
    raw_score: string | number;
    weighted_pct: string | number;
    grade: string;
    status: string;
    custom_remark: string;
};

const props = defineProps<{
    attempts: {
        data: AttemptRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    bodies: { id: number; code: string; name: string }[];
    programs: {
        id: number;
        regulatory_body_id: number;
        name: string;
        cadre_code: string;
        grading_mode: string;
        pass_statuses_json: string[];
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
        regulatory_body_id: number | null;
        program_id: number | null;
        exam_diet_id: number | null;
        status: string;
        search: string | null;
    };
}>();

const filterState = ref({
    regulatory_body_id: props.filters.regulatory_body_id ?? '',
    program_id: props.filters.program_id ?? '',
    exam_diet_id: props.filters.exam_diet_id ?? '',
    status: props.filters.status || 'all',
    search: props.filters.search ?? '',
});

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

function applyFilters() {
    router.get(
        resultsIndex.url(),
        {
            regulatory_body_id:
                filterState.value.regulatory_body_id || undefined,
            program_id: filterState.value.program_id || undefined,
            exam_diet_id: filterState.value.exam_diet_id || undefined,
            status: filterState.value.status || 'all',
            search: filterState.value.search || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

const editingAttempt = ref<AttemptRow | null>(null);
const editForm = useForm<{
    attempt_number: number;
    overall_status: string;
    overall_remark: string;
    referred_or_carryover_items: string;
    sub_total: string | number;
    sub_total_pct: string | number;
    total_pct: string | number;
    components: EditComponentPayload[];
}>({
    attempt_number: 1,
    overall_status: 'PASS',
    overall_remark: '',
    referred_or_carryover_items: '',
    sub_total: '',
    sub_total_pct: '',
    total_pct: '',
    components: [],
});

const liveWillPass = computed(() => {
    if (!editingAttempt.value) {
        return false;
    }
    const normalized = editForm.overall_status.trim().toUpperCase();
    const passStatuses = editingAttempt.value.program.pass_statuses.map((s) =>
        s.trim().toUpperCase(),
    );

    return passStatuses.includes(normalized);
});

const statusSuggestions = computed(() => {
    const passStatuses = editingAttempt.value?.program.pass_statuses ?? [
        'PASS',
    ];

    return Array.from(
        new Set([
            ...passStatuses,
            'REFER',
            'RESIT',
            'CARRY OVER',
            'REPEAT',
            'FAIL',
        ]),
    );
});

function openEdit(attempt: AttemptRow) {
    editingAttempt.value = attempt;
    editForm.clearErrors();
    editForm.attempt_number = attempt.attempt_number;
    editForm.overall_status = attempt.overall_status;
    editForm.overall_remark = attempt.overall_remark ?? '';
    editForm.referred_or_carryover_items =
        attempt.referred_or_carryover_items ?? '';
    editForm.sub_total = attempt.sub_total ?? '';
    editForm.sub_total_pct = attempt.sub_total_pct ?? '';
    editForm.total_pct = attempt.total_pct ?? '';
    editForm.components = attempt.components.map((c) => ({
        component_id: c.component_id,
        code: c.code,
        title: c.title,
        max_score: c.max_score,
        weight_pct: c.weight_pct,
        pass_mark: c.pass_mark,
        credit_unit: c.credit_unit,
        raw_score: c.raw_score ?? '',
        weighted_pct: c.weighted_pct ?? '',
        grade: c.grade ?? '',
        status: c.status,
        custom_remark: c.custom_remark,
    }));
}

function closeEdit() {
    editingAttempt.value = null;
    editForm.clearErrors();
}

function recalculateFromComponents() {
    if (!editingAttempt.value) {
        return;
    }

    const mode = editingAttempt.value.program.grading_mode;
    const failedCodes: string[] = [];
    let weightedSum = 0;
    let hasWeighted = false;

    for (const comp of editForm.components) {
        const rawText = String(comp.raw_score ?? '').trim();
        const rawNumeric = rawText !== '' ? Number(rawText) : Number.NaN;

        if (mode === 'weighted_components' && !Number.isNaN(rawNumeric)) {
            const passMark = comp.pass_mark ?? 50;
            const status = rawNumeric < passMark ? 'REFER' : 'PASS';
            comp.status = status;
            comp.custom_remark = status;

            if (
                comp.weight_pct !== null &&
                comp.max_score !== null &&
                comp.max_score > 0
            ) {
                const weighted = Number(
                    ((rawNumeric / comp.max_score) * comp.weight_pct).toFixed(
                        2,
                    ),
                );
                comp.weighted_pct = weighted;
                weightedSum += weighted;
                hasWeighted = true;
            }

            if (status !== 'PASS') {
                failedCodes.push(comp.code);
            }
        } else if (
            mode === 'scored_graded_courses' &&
            !Number.isNaN(rawNumeric)
        ) {
            const passMark = comp.pass_mark ?? 40;
            const gradeUpper = comp.grade.trim().toUpperCase();
            const isFail =
                gradeUpper === 'F' ||
                (gradeUpper === '' && rawNumeric < passMark);
            const status = isFail ? 'CARRY OVER' : 'PASS';
            comp.status = status;
            comp.custom_remark = status;

            if (isFail) {
                const unitSuffix =
                    comp.credit_unit !== null ? `(${comp.credit_unit})` : '';
                failedCodes.push(
                    `${comp.code.replace(/\s+/g, '')}${unitSuffix}`,
                );
            }
        } else if (
            mode === 'status_only_courses' &&
            !Number.isNaN(rawNumeric)
        ) {
            const passMark = comp.pass_mark ?? 50;
            const status = rawNumeric < passMark ? 'RESIT' : 'PASS';
            comp.status = status;
            comp.custom_remark = status;

            if (status !== 'PASS') {
                failedCodes.push(comp.code);
            }
        } else {
            const statusUpper = (comp.status || 'PASS').trim().toUpperCase();
            comp.status = statusUpper;
            comp.custom_remark = statusUpper;
            if (statusUpper !== 'PASS') {
                failedCodes.push(comp.code);
            }
        }
    }

    if (mode === 'weighted_components' && hasWeighted) {
        editForm.total_pct = Number(weightedSum.toFixed(2));
    }

    if (failedCodes.length === 0) {
        editForm.overall_status = 'PASS';
        editForm.overall_remark = 'Pass';
        editForm.referred_or_carryover_items = '';
    } else {
        const failStatus =
            mode === 'weighted_components'
                ? 'REFER'
                : mode === 'scored_graded_courses'
                  ? 'CARRY OVER'
                  : 'RESIT';
        const itemsText = failedCodes.join(', ');
        editForm.overall_status = failStatus;
        editForm.overall_remark =
            mode === 'status_only_courses'
                ? `RESIT ${itemsText}`
                : failStatus
                      .toLowerCase()
                      .replace(/\b\w/g, (ch) => ch.toUpperCase());
        editForm.referred_or_carryover_items = itemsText;
    }
}

function saveEdit() {
    if (!editingAttempt.value) {
        return;
    }

    editForm.put(updateResult.url(editingAttempt.value.id), {
        preserveScroll: true,
        onSuccess: () => closeEdit(),
    });
}

function handleEscapeKey(event: KeyboardEvent) {
    if (event.key === 'Escape' && editingAttempt.value !== null) {
        closeEdit();
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleEscapeKey);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleEscapeKey);
});

function formatScoreOrStatus(
    attempt: AttemptRow,
    comp: ComponentResultItem,
): string {
    if (attempt.program.grading_mode === 'scored_graded_courses') {
        const score =
            comp.raw_score !== null ? String(Math.round(comp.raw_score)) : '—';

        return comp.grade ? `${score}${comp.grade}` : score;
    }

    if (comp.raw_score !== null) {
        return String(comp.raw_score);
    }

    return comp.status;
}

const exportUrl = computed(() =>
    exportCsv.url({
        query: {
            regulatory_body_id:
                filterState.value.regulatory_body_id || undefined,
            program_id: filterState.value.program_id || undefined,
            exam_diet_id: filterState.value.exam_diet_id || undefined,
            status: filterState.value.status || undefined,
            search: filterState.value.search || undefined,
        },
    }),
);
</script>

<template>
    <AdminLayout
        title="All Examination Results"
        subtitle="Browse, filter, edit, and update candidate examination scores, component statuses, and overall outcomes."
    >
        <Head title="All Examination Results" />

        <template #actions>
            <a
                :href="exportUrl"
                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                Export Filtered CSV
            </a>
            <Link
                :href="resultImportsIndex.url()"
                class="rounded-lg bg-emerald-800 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-900"
            >
                Import Results
            </Link>
        </template>

        <section
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <!-- Filter Bar -->
            <form
                class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterState.search"
                    type="text"
                    placeholder="Search Exam No., Matric No., or Name..."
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
                                ? `${diet.regulatory_body.code} — `
                                : ''
                        }}{{ diet.title }} ({{ diet.exam_year }} •
                        {{ diet.exam_type === 'resit' ? 'Resit' : 'Regular' }})
                    </option>
                </select>
                <select
                    v-model="filterState.status"
                    class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                >
                    <option value="all">All Outcomes</option>
                    <option value="passed">Passed Only</option>
                    <option value="non_passed">
                        Non-Passed (Refer / Resit / Repeat / Carry Over)
                    </option>
                </select>
                <button
                    type="submit"
                    class="w-full rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-slate-700"
                >
                    Filter ({{ attempts.total }})
                </button>
            </form>

            <!-- Results Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                    >
                        <tr>
                            <th class="py-2 pr-3">Candidate</th>
                            <th class="py-2 pr-3">Body / Programme</th>
                            <th class="py-2 pr-3">Exam Diet &amp; Attempt</th>
                            <th class="py-2 pr-3">Scores / Subjects</th>
                            <th class="py-2 pr-3">Total %</th>
                            <th class="py-2 pr-3">Outcome</th>
                            <th class="py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="attempt in attempts.data"
                            :key="attempt.id"
                            class="border-b border-slate-100 align-top last:border-0 dark:border-slate-800"
                        >
                            <td class="py-2.5 pr-3">
                                <p
                                    class="font-semibold text-slate-900 dark:text-white"
                                >
                                    {{ attempt.student.full_name }}
                                </p>
                                <p
                                    class="text-[11px] font-medium text-slate-500"
                                >
                                    {{ attempt.student.exam_number }}
                                </p>
                            </td>
                            <td class="py-2.5 pr-3">
                                <p class="font-semibold">
                                    {{ attempt.regulatory_body.code }} /
                                    {{ attempt.program.cadre_code }}
                                </p>
                                <p class="text-[11px] text-slate-500">
                                    {{ attempt.program.name }}
                                </p>
                            </td>
                            <td class="py-2.5 pr-3">
                                <p class="font-medium">
                                    {{ attempt.exam_diet.title }}
                                </p>
                                <p class="text-[11px] text-slate-500">
                                    {{ attempt.exam_diet.exam_year }} •
                                    {{
                                        attempt.exam_diet.exam_type === 'resit'
                                            ? 'Resit'
                                            : 'Regular'
                                    }}
                                    • Attempt #{{ attempt.attempt_number }}
                                </p>
                            </td>
                            <td class="py-2.5 pr-3">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="comp in attempt.components"
                                        :key="comp.component_id"
                                        class="inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[10px] font-medium"
                                        :class="
                                            comp.status === 'PASS'
                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300'
                                                : 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300'
                                        "
                                    >
                                        <span class="font-bold">{{
                                            comp.code
                                        }}</span>
                                        <span>{{
                                            formatScoreOrStatus(attempt, comp)
                                        }}</span>
                                    </span>
                                </div>
                            </td>
                            <td class="py-2.5 pr-3 font-semibold">
                                {{
                                    attempt.total_pct !== null
                                        ? `${attempt.total_pct.toFixed(2)}%`
                                        : '—'
                                }}
                            </td>
                            <td class="py-2.5 pr-3">
                                <span
                                    class="inline-block rounded-full px-2 py-0.5 font-semibold"
                                    :class="
                                        attempt.is_passed
                                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'
                                            : 'bg-red-100 text-red-800 dark:bg-red-950/60 dark:text-red-300'
                                    "
                                >
                                    {{ attempt.overall_status }}
                                </span>
                                <p
                                    v-if="
                                        attempt.referred_or_carryover_items ||
                                        attempt.overall_remark
                                    "
                                    class="mt-0.5 text-[11px] text-slate-500"
                                >
                                    {{
                                        attempt.referred_or_carryover_items ??
                                        attempt.overall_remark
                                    }}
                                </p>
                            </td>
                            <td class="py-2.5 text-right">
                                <button
                                    type="button"
                                    class="rounded border border-emerald-700 px-2.5 py-1 text-[11px] font-semibold text-emerald-800 transition hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950"
                                    @click="openEdit(attempt)"
                                >
                                    Edit Result
                                </button>
                            </td>
                        </tr>
                        <tr v-if="attempts.data.length === 0">
                            <td
                                colspan="7"
                                class="py-8 text-center text-slate-500"
                            >
                                No examination results match the current filter.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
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
        </section>

        <!-- Edit Result Modal -->
        <div
            v-if="editingAttempt"
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-result-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3 sm:p-5"
            @click.self="closeEdit"
        >
            <div
                class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-xl sm:p-6 dark:border-slate-800 dark:bg-slate-900"
            >
                <div
                    class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800"
                >
                    <div>
                        <h2
                            id="edit-result-title"
                            class="text-base font-bold text-slate-900 sm:text-lg dark:text-white"
                        >
                            Edit Examination Result —
                            {{ editingAttempt.student.full_name }}
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ editingAttempt.student.exam_number }} •
                            {{ editingAttempt.regulatory_body.code }} —
                            {{ editingAttempt.program.name }} •
                            {{ editingAttempt.exam_diet.title }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                        @click="closeEdit"
                    >
                        Close
                    </button>
                </div>

                <form class="mt-5 space-y-5" @submit.prevent="saveEdit">
                    <!-- Component / Subject Results Editor -->
                    <div>
                        <div
                            class="mb-2.5 flex flex-wrap items-center justify-between gap-2"
                        >
                            <h3
                                class="text-xs font-bold tracking-wide text-slate-700 uppercase dark:text-slate-300"
                            >
                                Subject / Component Scores &amp; Statuses
                            </h3>
                            <button
                                type="button"
                                class="rounded-lg border border-emerald-700 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100 dark:bg-emerald-950/60 dark:text-emerald-300"
                                @click="recalculateFromComponents"
                            >
                                Recalculate Outcome from Scores
                            </button>
                        </div>

                        <div
                            class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800"
                        >
                            <table class="w-full text-left text-xs">
                                <thead
                                    class="border-b border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-400"
                                >
                                    <tr>
                                        <th class="px-3 py-2">Component</th>
                                        <th class="px-3 py-2">Raw Score</th>
                                        <th
                                            v-if="
                                                editingAttempt.program
                                                    .grading_mode ===
                                                'weighted_components'
                                            "
                                            class="px-3 py-2"
                                        >
                                            Weighted %
                                        </th>
                                        <th
                                            v-if="
                                                editingAttempt.program
                                                    .grading_mode ===
                                                'scored_graded_courses'
                                            "
                                            class="px-3 py-2"
                                        >
                                            Grade
                                        </th>
                                        <th class="px-3 py-2">Status</th>
                                        <th class="px-3 py-2">Remark</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="comp in editForm.components"
                                        :key="comp.component_id"
                                        class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                                    >
                                        <td class="px-3 py-2">
                                            <p class="font-semibold">
                                                {{ comp.code }}
                                            </p>
                                            <p
                                                class="text-[11px] text-slate-500"
                                            >
                                                {{ comp.title }}
                                                <span
                                                    v-if="
                                                        comp.pass_mark !== null
                                                    "
                                                >
                                                    (Pass: {{ comp.pass_mark }})
                                                </span>
                                            </p>
                                        </td>
                                        <td class="px-3 py-2">
                                            <input
                                                v-model="comp.raw_score"
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                placeholder="—"
                                                class="w-24 rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                                            />
                                        </td>
                                        <td
                                            v-if="
                                                editingAttempt.program
                                                    .grading_mode ===
                                                'weighted_components'
                                            "
                                            class="px-3 py-2"
                                        >
                                            <input
                                                v-model="comp.weighted_pct"
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                max="100"
                                                placeholder="—"
                                                class="w-24 rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                                            />
                                        </td>
                                        <td
                                            v-if="
                                                editingAttempt.program
                                                    .grading_mode ===
                                                'scored_graded_courses'
                                            "
                                            class="px-3 py-2"
                                        >
                                            <input
                                                v-model="comp.grade"
                                                type="text"
                                                maxlength="10"
                                                placeholder="e.g. B"
                                                class="w-16 rounded border border-slate-300 px-2 py-1 text-xs uppercase dark:border-slate-700 dark:bg-slate-800"
                                            />
                                        </td>
                                        <td class="px-3 py-2">
                                            <input
                                                v-model="comp.status"
                                                type="text"
                                                list="component-status-options"
                                                required
                                                class="w-28 rounded border border-slate-300 px-2 py-1 text-xs uppercase dark:border-slate-700 dark:bg-slate-800"
                                            />
                                        </td>
                                        <td class="px-3 py-2">
                                            <input
                                                v-model="comp.custom_remark"
                                                type="text"
                                                placeholder="e.g. PASS"
                                                class="w-32 rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                                            />
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <datalist id="component-status-options">
                            <option value="PASS" />
                            <option value="REFER" />
                            <option value="RESIT" />
                            <option value="CARRY OVER" />
                            <option value="REPEAT" />
                            <option value="FAIL" />
                        </datalist>
                    </div>

                    <!-- Attempt Totals & Overall Status -->
                    <div
                        class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 sm:grid-cols-2 lg:grid-cols-3 dark:border-slate-800 dark:bg-slate-950/40"
                    >
                        <div>
                            <label class="block text-xs font-medium">
                                Attempt Number
                            </label>
                            <input
                                v-model.number="editForm.attempt_number"
                                type="number"
                                min="1"
                                max="20"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                            />
                            <p
                                v-if="editForm.errors.attempt_number"
                                class="mt-1 text-xs text-red-600"
                            >
                                {{ editForm.errors.attempt_number }}
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium">
                                Overall Status
                            </label>
                            <input
                                v-model="editForm.overall_status"
                                type="text"
                                list="overall-status-options"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm uppercase dark:border-slate-700 dark:bg-slate-800"
                            />
                            <datalist id="overall-status-options">
                                <option
                                    v-for="statusOption in statusSuggestions"
                                    :key="statusOption"
                                    :value="statusOption"
                                />
                            </datalist>
                            <p
                                class="mt-1 text-[11px] font-semibold"
                                :class="
                                    liveWillPass
                                        ? 'text-emerald-700 dark:text-emerald-400'
                                        : 'text-amber-700 dark:text-amber-400'
                                "
                            >
                                {{
                                    liveWillPass
                                        ? 'Passed (Eligible for Official Statements)'
                                        : 'Not Passed (Blocked from Official Print)'
                                }}
                            </p>
                            <p
                                v-if="editForm.errors.overall_status"
                                class="mt-1 text-xs text-red-600"
                            >
                                {{ editForm.errors.overall_status }}
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium">
                                Total Percentage (%)
                            </label>
                            <input
                                v-model="editForm.total_pct"
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                placeholder="Optional"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium">
                                Sub Total (Optional)
                            </label>
                            <input
                                v-model="editForm.sub_total"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="Optional"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium">
                                Sub Total % (Optional)
                            </label>
                            <input
                                v-model="editForm.sub_total_pct"
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                placeholder="Optional"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium">
                                Overall Remark
                            </label>
                            <input
                                v-model="editForm.overall_remark"
                                type="text"
                                placeholder="e.g. Pass or RESIT ENG"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>

                        <div class="sm:col-span-2 lg:col-span-3">
                            <label class="block text-xs font-medium">
                                Referred / Resit / Carryover Items
                            </label>
                            <input
                                v-model="editForm.referred_or_carryover_items"
                                type="text"
                                :disabled="liveWillPass"
                                placeholder="Cleared automatically when status is passing"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>
                    </div>

                    <div
                        class="flex flex-wrap items-center justify-end gap-2 pt-2"
                    >
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200"
                            @click="closeEdit"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                        >
                            {{
                                editForm.processing
                                    ? 'Saving...'
                                    : 'Save Result Changes'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
