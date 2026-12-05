<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { store as storeComponent } from '@/actions/App/Http/Controllers/Admin/AssessmentComponentController';
import { destroy as destroyComponent } from '@/actions/App/Http/Controllers/Admin/AssessmentComponentController';
import { store as storeProgram } from '@/actions/App/Http/Controllers/Admin/ProgramController';
import { store as storeBody } from '@/actions/App/Http/Controllers/Admin/RegulatoryBodyController';
import AdminLayout from '@/layouts/AdminLayout.vue';

type ComponentItem = {
    id: number;
    program_id: number;
    code: string;
    title: string;
    component_type: string;
    max_score: string | null;
    weight_pct: string | null;
    pass_mark: string | null;
    credit_unit: number | null;
    sort_order: number;
};

type ProgramItem = {
    id: number;
    regulatory_body_id: number;
    name: string;
    department_name: string;
    cadre_code: string;
    grading_mode: string;
    pass_statuses_json: string[];
    is_active: boolean;
    assessment_components: ComponentItem[];
};

type BodyItem = {
    id: number;
    code: string;
    name: string;
    short_name: string;
    default_exam_title: string | null;
    primary_color: string;
    seal_image_path: string | null;
    is_active: boolean;
    programs: ProgramItem[];
};

const props = defineProps<{
    bodies: BodyItem[];
    gradingModes: { value: string; label: string }[];
    componentTypes: { value: string; label: string }[];
}>();

const bodyForm = useForm({
    code: '',
    name: '',
    short_name: '',
    default_exam_title: '',
    primary_color: '#0b5030',
});

const programForm = useForm({
    regulatory_body_id: props.bodies[0]?.id ?? '',
    name: '',
    department_name: '',
    cadre_code: '',
    grading_mode: props.gradingModes[0]?.value ?? 'weighted_components',
    pass_statuses: 'PASS, CREDIT, DISTINCTION',
});

const activeProgramIdForComponent = ref<number | null>(null);
const componentForm = useForm({
    program_id: 0,
    code: '',
    title: '',
    component_type: 'course',
    max_score: '',
    weight_pct: '',
    pass_mark: '',
    credit_unit: '',
    sort_order: '1',
});

function submitBody() {
    bodyForm.post(storeBody.url(), {
        preserveScroll: true,
        onSuccess: () => bodyForm.reset(),
    });
}

function submitProgram() {
    programForm.post(storeProgram.url(), {
        preserveScroll: true,
        onSuccess: () =>
            programForm.reset('name', 'department_name', 'cadre_code'),
    });
}

function openComponentModal(programId: number) {
    activeProgramIdForComponent.value = programId;
    componentForm.program_id = programId;
}

function submitComponent() {
    componentForm.post(storeComponent.url(), {
        preserveScroll: true,
        onSuccess: () => {
            componentForm.reset(
                'code',
                'title',
                'max_score',
                'weight_pct',
                'pass_mark',
                'credit_unit',
            );
            activeProgramIdForComponent.value = null;
        },
    });
}

function removeComponent(id: number) {
    router.delete(destroyComponent.url(id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <AdminLayout
        title="Academic Setup"
        subtitle="Configure regulatory bodies (including MLSCN or new boards), programmes, grading modes, and assessment components."
    >
        <Head title="Academic Setup" />

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Create Regulatory Body -->
            <section
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <h2
                    class="text-base font-semibold text-slate-900 dark:text-white"
                >
                    Add Regulatory Body
                </h2>
                <form
                    class="mt-4 grid gap-3 sm:grid-cols-2"
                    @submit.prevent="submitBody"
                >
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Code
                        </label>
                        <input
                            v-model="bodyForm.code"
                            type="text"
                            placeholder="e.g. MLSCN"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        <p
                            v-if="bodyForm.errors.code"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ bodyForm.errors.code }}
                        </p>
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Short Name
                        </label>
                        <input
                            v-model="bodyForm.short_name"
                            type="text"
                            placeholder="e.g. MLSCN"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Full Board Name
                        </label>
                        <input
                            v-model="bodyForm.name"
                            type="text"
                            placeholder="Medical Laboratory Science Council of Nigeria"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Default Exam Title
                        </label>
                        <input
                            v-model="bodyForm.default_exam_title"
                            type="text"
                            placeholder="National Technician Examination"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Theme Color
                        </label>
                        <input
                            v-model="bodyForm.primary_color"
                            type="color"
                            class="mt-1 h-9 w-full rounded-lg border border-slate-300 p-1 dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="bodyForm.processing"
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                        >
                            Create Regulatory Body
                        </button>
                    </div>
                </form>
            </section>

            <!-- Create Programme -->
            <section
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <h2
                    class="text-base font-semibold text-slate-900 dark:text-white"
                >
                    Add Programme / Cadre
                </h2>
                <form
                    class="mt-4 grid gap-3 sm:grid-cols-2"
                    @submit.prevent="submitProgram"
                >
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Regulatory Body
                        </label>
                        <select
                            v-model="programForm.regulatory_body_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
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
                            Cadre Code
                        </label>
                        <input
                            v-model="programForm.cadre_code"
                            type="text"
                            placeholder="e.g. MLT"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        <p
                            v-if="programForm.errors.cadre_code"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ programForm.errors.cadre_code }}
                        </p>
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Programme Name
                        </label>
                        <input
                            v-model="programForm.name"
                            type="text"
                            placeholder="Medical Laboratory Technician"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Department Name
                        </label>
                        <input
                            v-model="programForm.department_name"
                            type="text"
                            placeholder="Department of Medical Laboratory"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Grading Mode
                        </label>
                        <select
                            v-model="programForm.grading_mode"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        >
                            <option
                                v-for="mode in gradingModes"
                                :key="mode.value"
                                :value="mode.value"
                            >
                                {{ mode.label }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Passing Statuses (comma-separated)
                        </label>
                        <input
                            v-model="programForm.pass_statuses"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="programForm.processing"
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                        >
                            Create Programme
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <!-- Existing Bodies, Programmes & Components -->
        <section class="space-y-5">
            <div
                v-for="body in bodies"
                :key="body.id"
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4 dark:border-slate-800"
                >
                    <div class="flex items-center gap-3">
                        <img
                            v-if="body.seal_image_path"
                            :src="body.seal_image_path"
                            :alt="body.short_name"
                            class="h-11 w-11 rounded-lg border border-slate-200 bg-white object-contain p-1"
                        />
                        <div>
                            <div class="flex items-center gap-2">
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs font-bold text-white"
                                    :style="{
                                        backgroundColor: body.primary_color,
                                    }"
                                >
                                    {{ body.code }}
                                </span>
                                <h3
                                    class="text-base font-bold text-slate-900 dark:text-white"
                                >
                                    {{ body.name }}
                                </h3>
                            </div>
                            <p
                                v-if="body.default_exam_title"
                                class="mt-0.5 text-xs text-slate-500"
                            >
                                Default Title: {{ body.default_exam_title }}
                            </p>
                        </div>
                    </div>
                </div>

                <div
                    v-if="body.programs.length === 0"
                    class="py-4 text-sm text-slate-500"
                >
                    No programmes configured yet.
                </div>

                <div v-else class="mt-4 space-y-4">
                    <div
                        v-for="program in body.programs"
                        :key="program.id"
                        class="rounded-lg border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/40"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <div>
                                <p
                                    class="text-sm font-bold text-slate-900 dark:text-white"
                                >
                                    {{ program.name }} ({{
                                        program.cadre_code
                                    }})
                                </p>
                                <p class="text-xs text-slate-500">
                                    {{ program.department_name }} • Mode:
                                    <span class="font-semibold">{{
                                        program.grading_mode
                                    }}</span>
                                    • Pass statuses:
                                    {{ program.pass_statuses_json.join(', ') }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="rounded-lg border border-emerald-700 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950"
                                @click="openComponentModal(program.id)"
                            >
                                + Add Component
                            </button>
                        </div>

                        <div
                            v-if="activeProgramIdForComponent === program.id"
                            class="mt-4 rounded-lg border border-emerald-200 bg-white p-4 dark:border-emerald-900 dark:bg-slate-900"
                        >
                            <form
                                class="grid gap-3 sm:grid-cols-4"
                                @submit.prevent="submitComponent"
                            >
                                <input
                                    v-model="componentForm.code"
                                    type="text"
                                    placeholder="Code (e.g. MLT 101)"
                                    required
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                />
                                <input
                                    v-model="componentForm.title"
                                    type="text"
                                    placeholder="Component Title"
                                    required
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs sm:col-span-2 dark:border-slate-700 dark:bg-slate-800"
                                />
                                <select
                                    v-model="componentForm.component_type"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                >
                                    <option
                                        v-for="t in componentTypes"
                                        :key="t.value"
                                        :value="t.value"
                                    >
                                        {{ t.label }}
                                    </option>
                                </select>
                                <input
                                    v-model="componentForm.max_score"
                                    type="number"
                                    step="0.01"
                                    placeholder="Max Score"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                />
                                <input
                                    v-model="componentForm.pass_mark"
                                    type="number"
                                    step="0.01"
                                    placeholder="Pass Mark"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                />
                                <input
                                    v-model="componentForm.weight_pct"
                                    type="number"
                                    step="0.01"
                                    placeholder="Weight %"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                />
                                <input
                                    v-model="componentForm.credit_unit"
                                    type="number"
                                    placeholder="Credit Unit"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                />
                                <div
                                    class="flex items-center gap-2 sm:col-span-4"
                                >
                                    <button
                                        type="submit"
                                        :disabled="componentForm.processing"
                                        class="rounded-lg bg-emerald-800 px-3 py-1.5 text-xs font-semibold text-white"
                                    >
                                        Save Component
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                        @click="
                                            activeProgramIdForComponent = null
                                        "
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        </div>

                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr
                                        class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                                    >
                                        <th class="py-1.5 pr-3">Code</th>
                                        <th class="py-1.5 pr-3">Title</th>
                                        <th class="py-1.5 pr-3">Type</th>
                                        <th class="py-1.5 pr-3">Max</th>
                                        <th class="py-1.5 pr-3">Pass Mark</th>
                                        <th class="py-1.5 pr-3">Weight %</th>
                                        <th class="py-1.5 pr-3">Unit</th>
                                        <th class="py-1.5 text-right">
                                            Action
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="comp in program.assessment_components"
                                        :key="comp.id"
                                        class="border-b border-slate-100 last:border-0 dark:border-slate-800/60"
                                    >
                                        <td class="py-1.5 pr-3 font-semibold">
                                            {{ comp.code }}
                                        </td>
                                        <td class="py-1.5 pr-3">
                                            {{ comp.title }}
                                        </td>
                                        <td class="py-1.5 pr-3 uppercase">
                                            {{ comp.component_type }}
                                        </td>
                                        <td class="py-1.5 pr-3">
                                            {{ comp.max_score ?? '—' }}
                                        </td>
                                        <td class="py-1.5 pr-3">
                                            {{ comp.pass_mark ?? '—' }}
                                        </td>
                                        <td class="py-1.5 pr-3">
                                            {{ comp.weight_pct ?? '—' }}
                                        </td>
                                        <td class="py-1.5 pr-3">
                                            {{ comp.credit_unit ?? '—' }}
                                        </td>
                                        <td class="py-1.5 text-right">
                                            <button
                                                type="button"
                                                class="text-red-600 hover:underline"
                                                @click="
                                                    removeComponent(comp.id)
                                                "
                                            >
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
