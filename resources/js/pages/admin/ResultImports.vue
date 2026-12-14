<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    commit as commitImport,
    preview as previewImport,
    template as templateRoute,
} from '@/actions/App/Http/Controllers/Admin/ResultImportController';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { index as resultsIndex } from '@/routes/admin/results';

type ProgramOption = {
    id: number;
    regulatory_body_id: number;
    name: string;
    cadre_code: string;
    grading_mode: string;
    assessment_components_count: number;
};

type BodyOption = {
    id: number;
    code: string;
    name: string;
    programs: ProgramOption[];
};

type DietOption = {
    id: number;
    regulatory_body_id: number;
    program_id: number | null;
    title: string;
    exam_year: number;
    exam_type: string;
};

type PreviewPayload = {
    token: string;
    program_name?: string;
    exam_diet_title?: string;
    summary: {
        total_rows: number;
        valid_rows: number;
        new_students: number;
        existing_students: number;
        passed_count: number;
        non_passed_count: number;
        warning_count: number;
        error_count: number;
    };
    warnings: string[];
    errors: string[];
    sample_rows: {
        exam_number: string;
        full_name: string;
        attempt_number: number;
        overall_status: string;
        overall_remark: string;
        is_passed: boolean;
        referred_or_carryover_items: string | null;
    }[];
};

const props = defineProps<{
    bodies: BodyOption[];
    diets: DietOption[];
    preview: PreviewPayload | null;
}>();

const firstBody = props.bodies[0];
const firstProgram = firstBody?.programs[0];

const form = useForm({
    regulatory_body_id: firstBody?.id ?? '',
    program_id: firstProgram?.id ?? '',
    exam_diet_id: '',
    file: null as File | null,
});

const filteredPrograms = computed(() => {
    const body = props.bodies.find(
        (b) => b.id === Number(form.regulatory_body_id),
    );
    return body ? body.programs : [];
});

const filteredDiets = computed(() => {
    const bodyId = Number(form.regulatory_body_id);
    const programId = Number(form.program_id);
    return props.diets.filter(
        (d) =>
            d.regulatory_body_id === bodyId &&
            (d.program_id === null || d.program_id === programId),
    );
});

const selectedProgramTemplateUrl = computed(() => {
    const id = Number(form.program_id);
    return id > 0 ? templateRoute.url(id) : '#';
});

function handleFileChange(event: Event) {
    const target = event.target as HTMLInputElement;
    form.file = target.files?.[0] ?? null;
}

function submitPreview() {
    form.post(previewImport.url(), {
        forceFormData: true,
        preserveScroll: true,
    });
}

function confirmCommit() {
    if (!props.preview) {
        return;
    }

    router.post(
        commitImport.url(),
        { token: props.preview.token },
        { preserveScroll: true },
    );
}
</script>

<template>
    <AdminLayout
        title="Bulk Result Import"
        subtitle="Download a programme template, upload CSV or XLSX examination sheets, review the validation preview, and commit."
    >
        <Head title="Bulk Result Import" />

        <template #actions>
            <Link
                :href="resultsIndex.url()"
                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
            >
                View All Results
            </Link>
        </template>

        <section
            class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4 dark:border-slate-800"
            >
                <h2
                    class="text-base font-semibold text-slate-900 dark:text-white"
                >
                    Upload Result Spreadsheet (.csv / .xlsx)
                </h2>
                <a
                    v-if="Number(form.program_id) > 0"
                    :href="selectedProgramTemplateUrl"
                    class="rounded-lg border border-emerald-700 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950"
                >
                    Download Sample Template (.csv)
                </a>
            </div>

            <form
                class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2"
                @submit.prevent="submitPreview"
            >
                <div class="min-w-0">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Regulatory Body
                    </label>
                    <select
                        v-model="form.regulatory_body_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        @change="
                            form.program_id = filteredPrograms[0]?.id ?? '';
                            form.exam_diet_id = '';
                        "
                    >
                        <option
                            v-for="body in bodies"
                            :key="body.id"
                            :value="body.id"
                        >
                            {{ body.code }} — {{ body.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Programme
                    </label>
                    <select
                        v-model="form.program_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option
                            v-for="prog in filteredPrograms"
                            :key="prog.id"
                            :value="prog.id"
                        >
                            {{ prog.cadre_code }} — {{ prog.name }} ({{
                                prog.assessment_components_count
                            }}
                            components)
                        </option>
                    </select>
                    <p
                        v-if="form.errors.program_id"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ form.errors.program_id }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Target Exam Diet
                    </label>
                    <select
                        v-model="form.exam_diet_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="" disabled>
                            Select an exam diet...
                        </option>
                        <option
                            v-for="diet in filteredDiets"
                            :key="diet.id"
                            :value="diet.id"
                        >
                            {{ diet.exam_year }} ({{
                                diet.exam_type.toUpperCase()
                            }}) — {{ diet.title }}
                        </option>
                    </select>
                    <p
                        v-if="form.errors.exam_diet_id"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ form.errors.exam_diet_id }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Result File (.csv or .xlsx)
                    </label>
                    <input
                        type="file"
                        accept=".csv,.txt,.xlsx"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        @change="handleFileChange"
                    />
                    <p
                        v-if="form.errors.file"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ form.errors.file }}
                    </p>
                </div>

                <div class="sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-emerald-800 px-5 py-2.5 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                    >
                        {{
                            form.processing
                                ? 'Parsing & Validating...'
                                : 'Validate & Preview Upload'
                        }}
                    </button>
                </div>
            </form>
        </section>

        <!-- Preview Panel -->
        <section
            v-if="preview"
            class="space-y-4 rounded-xl border border-emerald-300 bg-white p-6 shadow-xs dark:border-emerald-800 dark:bg-slate-900"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2
                        class="text-base font-bold text-slate-900 dark:text-white"
                    >
                        Validation Preview — {{ preview.program_name }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        Target Diet: {{ preview.exam_diet_title }}
                    </p>
                </div>

                <button
                    v-if="preview.summary.valid_rows > 0"
                    type="button"
                    class="rounded-lg bg-emerald-700 px-4 py-2 text-xs font-semibold text-white shadow-xs hover:bg-emerald-800"
                    @click="confirmCommit"
                >
                    Confirm &amp; Commit
                    {{ preview.summary.valid_rows }} Record(s)
                </button>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-6">
                <div
                    class="rounded-lg bg-slate-50 p-3 text-center dark:bg-slate-950"
                >
                    <p class="text-[11px] text-slate-500">Valid Rows</p>
                    <p class="text-lg font-bold">
                        {{ preview.summary.valid_rows }}
                    </p>
                </div>
                <div
                    class="rounded-lg bg-slate-50 p-3 text-center dark:bg-slate-950"
                >
                    <p class="text-[11px] text-slate-500">New Students</p>
                    <p class="text-lg font-bold text-sky-700">
                        {{ preview.summary.new_students }}
                    </p>
                </div>
                <div
                    class="rounded-lg bg-slate-50 p-3 text-center dark:bg-slate-950"
                >
                    <p class="text-[11px] text-slate-500">Existing</p>
                    <p class="text-lg font-bold">
                        {{ preview.summary.existing_students }}
                    </p>
                </div>
                <div
                    class="rounded-lg bg-emerald-50 p-3 text-center dark:bg-emerald-950/40"
                >
                    <p class="text-[11px] text-emerald-700">Passed</p>
                    <p class="text-lg font-bold text-emerald-700">
                        {{ preview.summary.passed_count }}
                    </p>
                </div>
                <div
                    class="rounded-lg bg-amber-50 p-3 text-center dark:bg-amber-950/40"
                >
                    <p class="text-[11px] text-amber-700">Refer / Resit</p>
                    <p class="text-lg font-bold text-amber-700">
                        {{ preview.summary.non_passed_count }}
                    </p>
                </div>
                <div
                    class="rounded-lg bg-red-50 p-3 text-center dark:bg-red-950/40"
                >
                    <p class="text-[11px] text-red-700">Errors</p>
                    <p class="text-lg font-bold text-red-700">
                        {{ preview.summary.error_count }}
                    </p>
                </div>
            </div>

            <div
                v-if="preview.errors.length > 0"
                class="rounded-lg border border-red-200 bg-red-50 p-4 text-xs text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
            >
                <p class="font-bold">Row Errors (skipped):</p>
                <ul class="mt-1 list-disc pl-4">
                    <li v-for="(err, idx) in preview.errors" :key="idx">
                        {{ err }}
                    </li>
                </ul>
            </div>

            <div
                v-if="preview.warnings.length > 0"
                class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <p class="font-bold">Validation Warnings:</p>
                <ul class="mt-1 list-disc pl-4">
                    <li v-for="(warn, idx) in preview.warnings" :key="idx">
                        {{ warn }}
                    </li>
                </ul>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                    >
                        <tr>
                            <th class="py-2 pr-3">Exam Number</th>
                            <th class="py-2 pr-3">Candidate Name</th>
                            <th class="py-2 pr-3">Attempt</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2 pr-3">Remark</th>
                            <th class="py-2 pr-3">Refer / Resit Items</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in preview.sample_rows"
                            :key="row.exam_number + '-' + row.attempt_number"
                            class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                        >
                            <td class="py-2 pr-3 font-semibold">
                                {{ row.exam_number }}
                            </td>
                            <td class="py-2 pr-3">{{ row.full_name }}</td>
                            <td class="py-2 pr-3">{{ row.attempt_number }}</td>
                            <td class="py-2 pr-3">
                                <span
                                    class="rounded-full px-2 py-0.5 font-semibold"
                                    :class="
                                        row.is_passed
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-amber-100 text-amber-800'
                                    "
                                >
                                    {{ row.overall_status }}
                                </span>
                            </td>
                            <td class="py-2 pr-3">{{ row.overall_remark }}</td>
                            <td class="py-2 pr-3">
                                {{ row.referred_or_carryover_items ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AdminLayout>
</template>
