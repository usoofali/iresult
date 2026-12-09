<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import {
    destroy as destroyComponent,
    store as storeComponent,
    update as updateComponent,
} from '@/actions/App/Http/Controllers/Admin/AssessmentComponentController';
import {
    destroy as destroyGradingSystem,
    store as storeGradingSystem,
    update as updateGradingSystem,
} from '@/actions/App/Http/Controllers/Admin/GradingSystemController';
import {
    assignGradingSystem,
    destroy as destroyProgram,
    store as storeProgram,
    update as updateProgram,
} from '@/actions/App/Http/Controllers/Admin/ProgramController';
import {
    destroy as destroyBody,
    store as storeBody,
    update as updateBody,
} from '@/actions/App/Http/Controllers/Admin/RegulatoryBodyController';
import AdminLayout from '@/layouts/AdminLayout.vue';

type GradingBandItem = {
    id?: number;
    min_cgpa: string | number;
    max_cgpa: string | number;
    classification: string;
    is_passing: boolean;
};

type GradingSystemItem = {
    id: number;
    name: string;
    scale_max: string;
    description: string | null;
    is_default: boolean;
    bands: GradingBandItem[];
};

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
    grading_system_id: number | null;
    pass_statuses_json: string[];
    is_active: boolean;
    grading_system?: { id: number; name: string; scale_max: string } | null;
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
    gradingSystems: GradingSystemItem[];
    gradingModes: { value: string; label: string }[];
    componentTypes: { value: string; label: string }[];
}>();

const editingBodyId = ref<number | null>(null);
const sealPreviewUrl = ref<string | null>(null);
const sealInputRef = ref<HTMLInputElement | null>(null);
const bodyForm = useForm<{
    code: string;
    name: string;
    short_name: string;
    default_exam_title: string;
    primary_color: string;
    seal_image: File | null;
    remove_seal_image: boolean;
}>({
    code: '',
    name: '',
    short_name: '',
    default_exam_title: '',
    primary_color: '#0b5030',
    seal_image: null,
    remove_seal_image: false,
});

const editingProgramId = ref<number | null>(null);
const programForm = useForm<{
    regulatory_body_id: number | string;
    name: string;
    department_name: string;
    cadre_code: string;
    grading_mode: string;
    grading_system_id: number | string;
    pass_statuses: string;
}>({
    regulatory_body_id: props.bodies[0]?.id ?? '',
    name: '',
    department_name: '',
    cadre_code: '',
    grading_mode: props.gradingModes[0]?.value ?? 'weighted_components',
    grading_system_id:
        props.gradingSystems.find((g) => g.is_default)?.id ??
        props.gradingSystems[0]?.id ??
        '',
    pass_statuses: 'PASS, CREDIT, DISTINCTION',
});

function defaultBands(): GradingBandItem[] {
    return [
        {
            min_cgpa: '3.50',
            max_cgpa: '4.00',
            classification: 'Distinction',
            is_passing: true,
        },
        {
            min_cgpa: '3.00',
            max_cgpa: '3.49',
            classification: 'Upper Credit',
            is_passing: true,
        },
        {
            min_cgpa: '2.50',
            max_cgpa: '2.99',
            classification: 'Lower Credit',
            is_passing: true,
        },
        {
            min_cgpa: '2.00',
            max_cgpa: '2.49',
            classification: 'Pass',
            is_passing: true,
        },
        {
            min_cgpa: '0.00',
            max_cgpa: '1.99',
            classification: 'Fail',
            is_passing: false,
        },
    ];
}

const editingGradingSystemId = ref<number | null>(null);
const gradingSystemForm = useForm({
    name: '',
    scale_max: '4.00',
    description: '',
    is_default: false,
    bands: defaultBands(),
});

function addBandRow() {
    gradingSystemForm.bands.push({
        min_cgpa: '0.00',
        max_cgpa: gradingSystemForm.scale_max || '4.00',
        classification: '',
        is_passing: true,
    });
}

function removeBandRow(index: number) {
    if (gradingSystemForm.bands.length <= 1) {
        return;
    }

    gradingSystemForm.bands.splice(index, 1);
}

function startEditGradingSystem(system: GradingSystemItem) {
    editingGradingSystemId.value = system.id;
    gradingSystemForm.clearErrors();
    gradingSystemForm.name = system.name;
    gradingSystemForm.scale_max = String(system.scale_max);
    gradingSystemForm.description = system.description ?? '';
    gradingSystemForm.is_default = system.is_default;
    gradingSystemForm.bands = system.bands.map((b) => ({
        min_cgpa: String(b.min_cgpa),
        max_cgpa: String(b.max_cgpa),
        classification: b.classification,
        is_passing: b.is_passing,
    }));
}

function resetGradingSystemForm() {
    editingGradingSystemId.value = null;
    gradingSystemForm.reset();
    gradingSystemForm.scale_max = '4.00';
    gradingSystemForm.bands = defaultBands();
}

function submitGradingSystem() {
    if (editingGradingSystemId.value !== null) {
        gradingSystemForm.put(
            updateGradingSystem.url(editingGradingSystemId.value),
            {
                preserveScroll: true,
                onSuccess: () => resetGradingSystemForm(),
            },
        );

        return;
    }

    gradingSystemForm.post(storeGradingSystem.url(), {
        preserveScroll: true,
        onSuccess: () => resetGradingSystemForm(),
    });
}

function removeGradingSystem(id: number) {
    router.delete(destroyGradingSystem.url(id), {
        preserveScroll: true,
    });
}

function updateProgramGradingSystem(programId: number, event: Event) {
    const value = (event.target as HTMLSelectElement).value;
    router.patch(
        assignGradingSystem.url(programId),
        { grading_system_id: value ? Number(value) : null },
        { preserveScroll: true },
    );
}

const activeProgramIdForComponent = ref<number | null>(null);
const editingComponentId = ref<number | null>(null);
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

function revokeBlobPreview() {
    if (sealPreviewUrl.value?.startsWith('blob:')) {
        URL.revokeObjectURL(sealPreviewUrl.value);
    }
}

function handleSealImageChange(event: Event) {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;

    revokeBlobPreview();
    bodyForm.clearErrors('seal_image');
    bodyForm.seal_image = file;
    bodyForm.remove_seal_image = false;

    if (file) {
        sealPreviewUrl.value = URL.createObjectURL(file);
    } else if (editingBodyId.value !== null) {
        sealPreviewUrl.value =
            props.bodies.find((body) => body.id === editingBodyId.value)
                ?.seal_image_path ?? null;
    } else {
        sealPreviewUrl.value = null;
    }
}

function handleRemoveSealToggle() {
    if (bodyForm.remove_seal_image) {
        revokeBlobPreview();
        bodyForm.seal_image = null;
        if (sealInputRef.value) {
            sealInputRef.value.value = '';
        }
        sealPreviewUrl.value = null;
    } else if (editingBodyId.value !== null) {
        sealPreviewUrl.value =
            props.bodies.find((body) => body.id === editingBodyId.value)
                ?.seal_image_path ?? null;
    }
}

function startEditBody(body: BodyItem) {
    revokeBlobPreview();
    editingBodyId.value = body.id;
    bodyForm.clearErrors();
    bodyForm.code = body.code;
    bodyForm.name = body.name;
    bodyForm.short_name = body.short_name;
    bodyForm.default_exam_title = body.default_exam_title ?? '';
    bodyForm.primary_color = body.primary_color || '#0b5030';
    bodyForm.seal_image = null;
    bodyForm.remove_seal_image = false;
    sealPreviewUrl.value = body.seal_image_path;
    if (sealInputRef.value) {
        sealInputRef.value.value = '';
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function resetBodyForm() {
    revokeBlobPreview();
    editingBodyId.value = null;
    bodyForm.reset();
    bodyForm.primary_color = '#0b5030';
    bodyForm.seal_image = null;
    bodyForm.remove_seal_image = false;
    sealPreviewUrl.value = null;
    if (sealInputRef.value) {
        sealInputRef.value.value = '';
    }
    bodyForm.clearErrors();
}

function submitBody() {
    if (editingBodyId.value !== null) {
        bodyForm
            .transform((data) => ({
                ...data,
                _method: 'put',
            }))
            .post(updateBody.url(editingBodyId.value), {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => resetBodyForm(),
            });

        return;
    }

    bodyForm
        .transform((data) => data)
        .post(storeBody.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => resetBodyForm(),
        });
}

function removeBody(id: number) {
    router.delete(destroyBody.url(id), {
        preserveScroll: true,
        onSuccess: () => {
            if (editingBodyId.value === id) {
                resetBodyForm();
            }
        },
    });
}

function startEditProgram(program: ProgramItem) {
    editingProgramId.value = program.id;
    programForm.clearErrors();
    programForm.regulatory_body_id = program.regulatory_body_id;
    programForm.name = program.name;
    programForm.department_name = program.department_name;
    programForm.cadre_code = program.cadre_code;
    programForm.grading_mode = program.grading_mode;
    programForm.grading_system_id = program.grading_system_id ?? '';
    programForm.pass_statuses = program.pass_statuses_json.join(', ');
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function resetProgramForm() {
    editingProgramId.value = null;
    programForm.reset('name', 'department_name', 'cadre_code');
    programForm.regulatory_body_id = props.bodies[0]?.id ?? '';
    programForm.grading_mode =
        props.gradingModes[0]?.value ?? 'weighted_components';
    programForm.grading_system_id =
        props.gradingSystems.find((g) => g.is_default)?.id ??
        props.gradingSystems[0]?.id ??
        '';
    programForm.pass_statuses = 'PASS, CREDIT, DISTINCTION';
    programForm.clearErrors();
}

function submitProgram() {
    if (editingProgramId.value !== null) {
        programForm.put(updateProgram.url(editingProgramId.value), {
            preserveScroll: true,
            onSuccess: () => resetProgramForm(),
        });

        return;
    }

    programForm.post(storeProgram.url(), {
        preserveScroll: true,
        onSuccess: () => resetProgramForm(),
    });
}

function removeProgram(id: number) {
    router.delete(destroyProgram.url(id), {
        preserveScroll: true,
        onSuccess: () => {
            if (editingProgramId.value === id) {
                resetProgramForm();
            }
        },
    });
}

function openComponentModal(programId: number) {
    editingComponentId.value = null;
    activeProgramIdForComponent.value = programId;
    componentForm.reset(
        'code',
        'title',
        'max_score',
        'weight_pct',
        'pass_mark',
        'credit_unit',
    );
    componentForm.program_id = programId;
    componentForm.component_type = props.componentTypes[0]?.value ?? 'course';
    componentForm.sort_order = '1';
    componentForm.clearErrors();
}

function startEditComponent(programId: number, comp: ComponentItem) {
    editingComponentId.value = comp.id;
    activeProgramIdForComponent.value = programId;
    componentForm.clearErrors();
    componentForm.program_id = programId;
    componentForm.code = comp.code;
    componentForm.title = comp.title;
    componentForm.component_type = comp.component_type;
    componentForm.max_score = comp.max_score ?? '';
    componentForm.weight_pct = comp.weight_pct ?? '';
    componentForm.pass_mark = comp.pass_mark ?? '';
    componentForm.credit_unit =
        comp.credit_unit !== null ? String(comp.credit_unit) : '';
    componentForm.sort_order = String(comp.sort_order ?? 1);
}

function closeComponentModal() {
    activeProgramIdForComponent.value = null;
    editingComponentId.value = null;
    componentForm.clearErrors();
}

function submitComponent() {
    if (editingComponentId.value !== null) {
        componentForm.put(updateComponent.url(editingComponentId.value), {
            preserveScroll: true,
            onSuccess: () => closeComponentModal(),
        });

        return;
    }

    componentForm.post(storeComponent.url(), {
        preserveScroll: true,
        onSuccess: () => closeComponentModal(),
    });
}

function removeComponent(id: number) {
    router.delete(destroyComponent.url(id), {
        preserveScroll: true,
        onSuccess: () => {
            if (editingComponentId.value === id) {
                closeComponentModal();
            }
        },
    });
}

const activeTab = ref<'bodies' | 'programs' | 'grading'>('bodies');
</script>

<template>
    <AdminLayout
        title="Academic Setup"
        subtitle="Configure regulatory bodies, programmes & assessment components, and CGPA grading systems."
    >
        <Head title="Academic Setup" />

        <!-- Setup Tabs -->
        <div
            class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-xs sm:flex-row sm:flex-wrap dark:border-slate-800 dark:bg-slate-900"
        >
            <button
                type="button"
                class="w-full rounded-lg px-4 py-2 text-center text-xs font-semibold transition sm:w-auto"
                :class="
                    activeTab === 'bodies'
                        ? 'bg-emerald-800 text-white shadow-xs'
                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200'
                "
                @click="activeTab = 'bodies'"
            >
                Regulatory Bodies ({{ bodies.length }})
            </button>
            <button
                type="button"
                class="w-full rounded-lg px-4 py-2 text-center text-xs font-semibold transition sm:w-auto"
                :class="
                    activeTab === 'programs'
                        ? 'bg-emerald-800 text-white shadow-xs'
                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200'
                "
                @click="activeTab = 'programs'"
            >
                Programmes &amp; Components
            </button>
            <button
                type="button"
                class="w-full rounded-lg px-4 py-2 text-center text-xs font-semibold transition sm:w-auto"
                :class="
                    activeTab === 'grading'
                        ? 'bg-emerald-800 text-white shadow-xs'
                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200'
                "
                @click="activeTab = 'grading'"
            >
                CGPA Grading Systems ({{ gradingSystems.length }})
            </button>
        </div>

        <!-- Tab 1: Regulatory Bodies -->
        <div v-if="activeTab === 'bodies'" class="space-y-6">
            <!-- Create / Edit Regulatory Body -->
            <section
                class="min-w-0 rounded-xl border bg-white p-4 shadow-xs sm:p-6 dark:bg-slate-900"
                :class="
                    editingBodyId !== null
                        ? 'border-emerald-400 dark:border-emerald-700'
                        : 'border-slate-200 dark:border-slate-800'
                "
            >
                <div class="flex items-center justify-between gap-2">
                    <h2
                        class="text-base font-semibold text-slate-900 dark:text-white"
                    >
                        {{
                            editingBodyId !== null
                                ? 'Edit Regulatory Body'
                                : 'Add Regulatory Body'
                        }}
                    </h2>
                    <button
                        v-if="editingBodyId !== null"
                        type="button"
                        class="text-xs font-medium text-slate-500 hover:underline"
                        @click="resetBodyForm"
                    >
                        Cancel Edit
                    </button>
                </div>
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
                    <div
                        class="flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 sm:col-span-2 dark:border-slate-800 dark:bg-slate-950/40"
                    >
                        <img
                            v-if="sealPreviewUrl"
                            :src="sealPreviewUrl"
                            :alt="bodyForm.short_name || 'Board Seal Preview'"
                            class="h-14 w-14 shrink-0 rounded-lg border border-slate-200 bg-white object-contain p-1 shadow-xs"
                        />
                        <div
                            v-else
                            class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg border border-dashed border-slate-300 bg-white text-[10px] font-semibold tracking-wider text-slate-400 uppercase dark:border-slate-700 dark:bg-slate-900"
                        >
                            No Logo
                        </div>
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <label
                                class="block text-xs font-medium text-slate-700 dark:text-slate-300"
                            >
                                Board Logo / Seal (.png, .jpg, .webp — max 2 MB)
                            </label>
                            <input
                                ref="sealInputRef"
                                type="file"
                                accept=".png,.jpg,.jpeg,.webp"
                                class="block w-full max-w-sm rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                @change="handleSealImageChange"
                            />
                            <label
                                v-if="editingBodyId !== null"
                                class="inline-flex items-center gap-2 text-xs text-slate-500"
                            >
                                <input
                                    v-model="bodyForm.remove_seal_image"
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300"
                                    @change="handleRemoveSealToggle"
                                />
                                Remove current logo
                            </label>
                            <p
                                v-if="bodyForm.errors.seal_image"
                                class="text-xs text-red-600"
                            >
                                {{ bodyForm.errors.seal_image }}
                            </p>
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="bodyForm.processing"
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                        >
                            {{
                                editingBodyId !== null
                                    ? 'Update Regulatory Body'
                                    : 'Create Regulatory Body'
                            }}
                        </button>
                    </div>
                </form>
            </section>

            <!-- Configured Regulatory Bodies List -->
            <section
                class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
            >
                <h2
                    class="text-base font-semibold text-slate-900 dark:text-white"
                >
                    Configured Regulatory Bodies
                </h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="body in bodies"
                        :key="body.id"
                        class="flex items-start gap-3 rounded-lg border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/40"
                    >
                        <img
                            v-if="body.seal_image_path"
                            :src="body.seal_image_path"
                            :alt="body.short_name"
                            class="h-11 w-11 shrink-0 rounded-lg border border-slate-200 bg-white object-contain p-1"
                        />
                        <div class="min-w-0 flex-1">
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-xs font-bold text-white"
                                        :style="{
                                            backgroundColor: body.primary_color,
                                        }"
                                    >
                                        {{ body.code }}
                                    </span>
                                    <span
                                        class="text-xs font-medium text-slate-500"
                                    >
                                        {{ body.programs.length }} programme(s)
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 text-xs">
                                    <button
                                        type="button"
                                        class="font-semibold text-emerald-700 hover:underline dark:text-emerald-400"
                                        @click="startEditBody(body)"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="font-semibold text-red-600 hover:underline"
                                        @click="removeBody(body.id)"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>
                            <p
                                class="mt-1.5 text-sm font-bold text-slate-900 dark:text-white"
                            >
                                {{ body.name }}
                            </p>
                            <p
                                v-if="body.default_exam_title"
                                class="mt-0.5 text-xs text-slate-500"
                            >
                                Default Title: {{ body.default_exam_title }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Tab 2: Programmes & Components -->
        <div v-else-if="activeTab === 'programs'" class="space-y-6">
            <!-- Create / Edit Programme -->
            <section
                class="min-w-0 rounded-xl border bg-white p-4 shadow-xs sm:p-6 dark:bg-slate-900"
                :class="
                    editingProgramId !== null
                        ? 'border-emerald-400 dark:border-emerald-700'
                        : 'border-slate-200 dark:border-slate-800'
                "
            >
                <div class="flex items-center justify-between gap-2">
                    <h2
                        class="text-base font-semibold text-slate-900 dark:text-white"
                    >
                        {{
                            editingProgramId !== null
                                ? 'Edit Programme / Cadre'
                                : 'Add Programme / Cadre'
                        }}
                    </h2>
                    <button
                        v-if="editingProgramId !== null"
                        type="button"
                        class="text-xs font-medium text-slate-500 hover:underline"
                        @click="resetProgramForm"
                    >
                        Cancel Edit
                    </button>
                </div>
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
                            :disabled="editingProgramId !== null"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800"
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
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            CGPA Grading System (School Qualifying Exam)
                        </label>
                        <select
                            v-model="programForm.grading_system_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        >
                            <option value="">None / Unassigned</option>
                            <option
                                v-for="gs in gradingSystems"
                                :key="gs.id"
                                :value="gs.id"
                            >
                                {{ gs.name }} (0.00 – {{ gs.scale_max }})
                            </option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="programForm.processing"
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                        >
                            {{
                                editingProgramId !== null
                                    ? 'Update Programme'
                                    : 'Create Programme'
                            }}
                        </button>
                    </div>
                </form>
            </section>

            <!-- Existing Bodies, Programmes & Components -->
            <section class="space-y-5">
                <div
                    v-for="body in bodies"
                    :key="body.id"
                    class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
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
                                        {{
                                            program.pass_statuses_json.join(
                                                ', ',
                                            )
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center"
                                >
                                    <select
                                        :value="program.grading_system_id ?? ''"
                                        class="w-full min-w-0 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs sm:w-auto dark:border-slate-700 dark:bg-slate-900"
                                        title="CGPA Grading System"
                                        @change="
                                            updateProgramGradingSystem(
                                                program.id,
                                                $event,
                                            )
                                        "
                                    >
                                        <option value="">No CGPA Scale</option>
                                        <option
                                            v-for="gs in gradingSystems"
                                            :key="gs.id"
                                            :value="gs.id"
                                        >
                                            CGPA: {{ gs.name }}
                                        </option>
                                    </select>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                                        @click="startEditProgram(program)"
                                    >
                                        Edit Programme
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50 dark:border-red-900/60 dark:bg-slate-900"
                                        @click="removeProgram(program.id)"
                                    >
                                        Delete
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-emerald-700 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950"
                                        @click="openComponentModal(program.id)"
                                    >
                                        + Add Component
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="
                                    activeProgramIdForComponent === program.id
                                "
                                class="mt-4 rounded-lg border border-emerald-200 bg-white p-4 dark:border-emerald-900 dark:bg-slate-900"
                            >
                                <p
                                    class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200"
                                >
                                    {{
                                        editingComponentId !== null
                                            ? 'Edit Assessment Component'
                                            : 'Add Assessment Component'
                                    }}
                                </p>
                                <form
                                    class="grid gap-3 sm:grid-cols-4"
                                    @submit.prevent="submitComponent"
                                >
                                    <div class="min-w-0">
                                        <input
                                            v-model="componentForm.code"
                                            type="text"
                                            placeholder="Code (e.g. MLT 101)"
                                            required
                                            class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                        />
                                        <p
                                            v-if="componentForm.errors.code"
                                            class="mt-1 text-[11px] text-red-600"
                                        >
                                            {{ componentForm.errors.code }}
                                        </p>
                                    </div>
                                    <div class="min-w-0 sm:col-span-2">
                                        <input
                                            v-model="componentForm.title"
                                            type="text"
                                            placeholder="Component Title"
                                            required
                                            class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                        />
                                        <p
                                            v-if="componentForm.errors.title"
                                            class="mt-1 text-[11px] text-red-600"
                                        >
                                            {{ componentForm.errors.title }}
                                        </p>
                                    </div>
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
                                    <div class="grid grid-cols-2 gap-2">
                                        <input
                                            v-model="componentForm.credit_unit"
                                            type="number"
                                            placeholder="Unit"
                                            class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                        />
                                        <input
                                            v-model="componentForm.sort_order"
                                            type="number"
                                            placeholder="Order"
                                            class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                                        />
                                    </div>
                                    <div
                                        class="flex items-center gap-2 sm:col-span-4"
                                    >
                                        <button
                                            type="submit"
                                            :disabled="componentForm.processing"
                                            class="rounded-lg bg-emerald-800 px-3 py-1.5 text-xs font-semibold text-white"
                                        >
                                            {{
                                                editingComponentId !== null
                                                    ? 'Update Component'
                                                    : 'Save Component'
                                            }}
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                            @click="closeComponentModal"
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
                                            <th class="py-1.5 pr-3">
                                                Pass Mark
                                            </th>
                                            <th class="py-1.5 pr-3">
                                                Weight %
                                            </th>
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
                                            <td
                                                class="py-1.5 pr-3 font-semibold"
                                            >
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
                                            <td
                                                class="space-x-2 py-1.5 text-right whitespace-nowrap"
                                            >
                                                <button
                                                    type="button"
                                                    class="font-semibold text-emerald-700 hover:underline dark:text-emerald-400"
                                                    @click="
                                                        startEditComponent(
                                                            program.id,
                                                            comp,
                                                        )
                                                    "
                                                >
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    class="font-semibold text-red-600 hover:underline"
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
        </div>

        <!-- Tab 3: CGPA Grading Systems for School Qualifying Examination -->
        <section
            v-else-if="activeTab === 'grading'"
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2
                        class="text-base font-semibold text-slate-900 dark:text-white"
                    >
                        CGPA Grading Systems (School Qualifying Examination)
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Configure institutional/programme CGPA classification
                        scales (e.g. Distinction, Upper Credit, Lower Credit,
                        Pass, Fail) and assign them to each programme below.
                    </p>
                </div>
            </div>

            <div class="mt-5 grid gap-6 lg:grid-cols-2">
                <!-- Configured Scales -->
                <div class="space-y-3">
                    <div
                        v-for="gs in gradingSystems"
                        :key="gs.id"
                        class="rounded-lg border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/40"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <p
                                        class="text-sm font-bold text-slate-900 dark:text-white"
                                    >
                                        {{ gs.name }}
                                    </p>
                                    <span
                                        v-if="gs.is_default"
                                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800"
                                    >
                                        Default
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500">
                                    Scale Max: {{ gs.scale_max }}
                                    <span v-if="gs.description">
                                        • {{ gs.description }}
                                    </span>
                                </p>
                            </div>
                            <div class="flex items-center gap-2 text-xs">
                                <button
                                    type="button"
                                    class="font-semibold text-emerald-700 hover:underline dark:text-emerald-400"
                                    @click="startEditGradingSystem(gs)"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    class="font-semibold text-red-600 hover:underline"
                                    @click="removeGradingSystem(gs.id)"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-1.5">
                            <span
                                v-for="(band, bIdx) in gs.bands"
                                :key="bIdx"
                                class="rounded border px-2 py-0.5 text-[11px] font-medium"
                                :class="
                                    band.is_passing
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200'
                                        : 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200'
                                "
                            >
                                {{ band.min_cgpa }}–{{ band.max_cgpa }}:
                                <strong>{{ band.classification }}</strong>
                            </span>
                        </div>
                    </div>
                    <p
                        v-if="gradingSystemForm.errors.name"
                        class="text-xs text-red-600"
                    >
                        {{ gradingSystemForm.errors.name }}
                    </p>
                </div>

                <!-- Create / Edit Grading System Form -->
                <form
                    class="space-y-3 rounded-lg border border-slate-200 p-4 dark:border-slate-800"
                    @submit.prevent="submitGradingSystem"
                >
                    <div class="flex items-center justify-between">
                        <h3
                            class="text-sm font-bold text-slate-900 dark:text-white"
                        >
                            {{
                                editingGradingSystemId !== null
                                    ? 'Edit Grading System'
                                    : 'Add New Grading System'
                            }}
                        </h3>
                        <button
                            v-if="editingGradingSystemId !== null"
                            type="button"
                            class="text-xs text-slate-500 hover:underline"
                            @click="resetGradingSystemForm"
                        >
                            Cancel Edit
                        </button>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label
                                class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                            >
                                System Name
                            </label>
                            <input
                                v-model="gradingSystemForm.name"
                                type="text"
                                required
                                placeholder="e.g. Community Health 4.00 Scale"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                            >
                                Max CGPA Scale
                            </label>
                            <input
                                v-model="gradingSystemForm.scale_max"
                                type="number"
                                step="0.01"
                                min="1"
                                max="10"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <input
                                v-model="gradingSystemForm.description"
                                type="text"
                                placeholder="Optional notes (e.g. Applies to 2023+ sets)"
                                class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>
                        <label class="inline-flex items-center gap-2 text-xs">
                            <input
                                v-model="gradingSystemForm.is_default"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-300 text-emerald-700"
                            />
                            <span>Set as Default</span>
                        </label>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                CGPA Classification Bands
                            </span>
                            <button
                                type="button"
                                class="text-xs font-semibold text-emerald-700 hover:underline dark:text-emerald-400"
                                @click="addBandRow"
                            >
                                + Add Band
                            </button>
                        </div>

                        <div
                            v-for="(band, idx) in gradingSystemForm.bands"
                            :key="idx"
                            class="grid grid-cols-12 items-center gap-2"
                        >
                            <input
                                v-model="band.min_cgpa"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                placeholder="Min"
                                class="col-span-2 rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                            <input
                                v-model="band.max_cgpa"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                placeholder="Max"
                                class="col-span-2 rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                            <input
                                v-model="band.classification"
                                type="text"
                                required
                                placeholder="Label (e.g. Distinction)"
                                class="col-span-4 rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-800"
                            />
                            <label
                                class="col-span-3 inline-flex items-center gap-1 text-[11px]"
                            >
                                <input
                                    v-model="band.is_passing"
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300"
                                />
                                <span>Pass/Eligible</span>
                            </label>
                            <button
                                type="button"
                                class="col-span-1 text-right text-xs font-bold text-red-600 hover:underline"
                                @click="removeBandRow(idx)"
                            >
                                ×
                            </button>
                        </div>

                        <p
                            v-if="
                                (
                                    gradingSystemForm.errors as Record<
                                        string,
                                        string
                                    >
                                ).bands
                            "
                            class="text-xs text-red-600"
                        >
                            {{
                                (
                                    gradingSystemForm.errors as Record<
                                        string,
                                        string
                                    >
                                ).bands
                            }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="gradingSystemForm.processing"
                        class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                    >
                        {{
                            editingGradingSystemId !== null
                                ? 'Update Grading System'
                                : 'Save Grading System'
                        }}
                    </button>
                </form>
            </div>
        </section>
    </AdminLayout>
</template>
