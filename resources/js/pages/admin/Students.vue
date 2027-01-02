<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import {
    printAttestationSingle,
    printQualifyingSingle,
} from '@/actions/App/Http/Controllers/Admin/OfficialDocumentController';
import {
    cgpaTemplate,
    commitCgpaImport,
    index as studentsIndex,
    previewCgpaImport,
    store as storeStudent,
    update as updateStudent,
} from '@/actions/App/Http/Controllers/Admin/StudentController';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { index as documentsIndex } from '@/routes/admin/documents';

type GradingBandItem = {
    id: number;
    min_cgpa: string;
    max_cgpa: string;
    classification: string;
    is_passing: boolean;
};

type ProgramOption = {
    id: number;
    grading_system_id: number | null;
    name: string;
    department_name: string;
    cadre_code: string;
    regulatory_body?: { code: string };
    grading_system?: {
        id: number;
        name: string;
        scale_max: string;
        bands: GradingBandItem[];
    } | null;
};

type StudentRow = {
    id: number;
    program_id: number;
    exam_number: string;
    matric_number: string | null;
    full_name: string;
    gender: string | null;
    entry_year: number | null;
    graduation_year: number | null;
    graduation_session: string | null;
    cgpa: number | null;
    scale_max: number | null;
    grading_system_name: string | null;
    qualifying_classification: string | null;
    qualifying_is_passed: boolean;
    qualifying_ineligible_reason: string | null;
    passport_path: string | null;
    academic_record: string;
    conduct: string;
    testimonial_comment: string;
    program_name: string | null;
    cadre_code: string | null;
    body_code: string | null;
    latest_status: string | null;
    is_passed: boolean;
};

type CgpaImportPreview = {
    token: string;
    program_id: number;
    program_name: string;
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
    students: {
        data: StudentRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    programs: ProgramOption[];
    qualifyingSessions: string[];
    filters: {
        program_id: number | null;
        search: string | null;
        missing_passport: boolean;
        missing_cgpa: boolean;
    };
    cgpaImportPreview: CgpaImportPreview | null;
}>();

const showCreatePanel = ref(false);
const showImportPanel = ref(props.cgpaImportPreview !== null);

const createPassportInput = ref<HTMLInputElement | null>(null);
const createPassportPreview = ref<string | null>(null);

const createForm = useForm<{
    program_id: number | string;
    full_name: string;
    matric_number: string;
    exam_number: string;
    gender: string;
    entry_year: string | number;
    graduation_year: string | number;
    graduation_session: string;
    cgpa: string | number;
    passport: File | null;
    academic_record: string;
    conduct: string;
    testimonial_comment: string;
    print_qualifying: boolean;
}>({
    program_id: props.programs[0]?.id ?? '',
    full_name: '',
    matric_number: '',
    exam_number: '',
    gender: '',
    entry_year: '',
    graduation_year: '',
    graduation_session: '',
    cgpa: '',
    passport: null,
    academic_record: 'Good',
    conduct: 'Good',
    testimonial_comment: 'Satisfactory',
    print_qualifying: false,
});

const selectedCreateProgram = computed(
    () =>
        props.programs.find((p) => p.id === Number(createForm.program_id)) ??
        null,
);

const liveCreateClassification = computed(() => {
    const raw = createForm.cgpa;
    if (raw === '' || raw === null || Number.isNaN(Number(raw))) {
        return null;
    }

    const bands = selectedCreateProgram.value?.grading_system?.bands ?? [];
    const value = Math.round(Number(raw) * 100) / 100;

    return (
        bands.find(
            (b) => value >= Number(b.min_cgpa) && value <= Number(b.max_cgpa),
        ) ?? null
    );
});

const canCreateAndPrintQualifying = computed(
    () =>
        createForm.full_name.trim() !== '' &&
        createForm.matric_number.trim() !== '' &&
        createForm.graduation_session.trim() !== '' &&
        liveCreateClassification.value !== null &&
        liveCreateClassification.value.is_passing,
);

function clearCreatePassport() {
    if (createPassportPreview.value !== null) {
        URL.revokeObjectURL(createPassportPreview.value);
        createPassportPreview.value = null;
    }
    createForm.passport = null;
    if (createPassportInput.value) {
        createPassportInput.value.value = '';
    }
}

function onCreatePassportSelect(event: Event) {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;

    if (createPassportPreview.value !== null) {
        URL.revokeObjectURL(createPassportPreview.value);
        createPassportPreview.value = null;
    }

    createForm.passport = file;
    if (file !== null) {
        createPassportPreview.value = URL.createObjectURL(file);
    }
}

function submitCreateStudent(printAfter = false) {
    createForm.print_qualifying = printAfter;
    createForm.post(storeStudent.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset(
                'full_name',
                'matric_number',
                'exam_number',
                'gender',
                'entry_year',
                'graduation_year',
                'graduation_session',
                'cgpa',
                'passport',
            );
            createForm.print_qualifying = false;
            clearCreatePassport();
            if (!printAfter) {
                showCreatePanel.value = false;
            }
        },
    });
}

onBeforeUnmount(() => {
    if (createPassportPreview.value !== null) {
        URL.revokeObjectURL(createPassportPreview.value);
    }
});

const filterState = ref({
    program_id: props.filters.program_id ?? '',
    search: props.filters.search ?? '',
    missing_passport: props.filters.missing_passport,
    missing_cgpa: props.filters.missing_cgpa,
});

const importForm = useForm<{
    program_id: number | string;
    default_session: string;
    file: File | null;
}>({
    program_id: props.programs[0]?.id ?? '',
    default_session: '',
    file: null,
});

const selectedImportProgram = computed(() =>
    props.programs.find((p) => p.id === Number(importForm.program_id)),
);

const importTemplateUrl = computed(() => {
    const progId = Number(importForm.program_id || 0);
    if (progId <= 0) {
        return '#';
    }

    return cgpaTemplate.url(progId);
});

const editingStudent = ref<StudentRow | null>(null);
const editForm = useForm({
    full_name: '',
    matric_number: '',
    gender: '',
    entry_year: '' as string | number,
    graduation_year: '' as string | number,
    graduation_session: '',
    cgpa: '' as string | number,
    academic_record: 'Good',
    conduct: 'Good',
    testimonial_comment: 'Satisfactory',
});

const editingProgram = computed(() => {
    if (!editingStudent.value) {
        return null;
    }

    return (
        props.programs.find((p) => p.id === editingStudent.value?.program_id) ??
        null
    );
});

const liveEditClassification = computed(() => {
    const raw = editForm.cgpa;
    if (raw === '' || raw === null || Number.isNaN(Number(raw))) {
        return null;
    }

    const bands = editingProgram.value?.grading_system?.bands ?? [];
    const value = Math.round(Number(raw) * 100) / 100;

    return (
        bands.find(
            (b) => value >= Number(b.min_cgpa) && value <= Number(b.max_cgpa),
        ) ?? null
    );
});

function applyFilter() {
    router.get(
        studentsIndex.url(),
        {
            program_id: filterState.value.program_id || undefined,
            search: filterState.value.search || undefined,
            missing_passport: filterState.value.missing_passport
                ? 1
                : undefined,
            missing_cgpa: filterState.value.missing_cgpa ? 1 : undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function openEdit(student: StudentRow) {
    editingStudent.value = student;
    editForm.clearErrors();
    editForm.full_name = student.full_name;
    editForm.matric_number = student.matric_number ?? '';
    editForm.gender = student.gender ?? '';
    editForm.entry_year = student.entry_year ?? '';
    editForm.graduation_year = student.graduation_year ?? '';
    editForm.graduation_session = student.graduation_session ?? '';
    editForm.cgpa = student.cgpa !== null ? student.cgpa.toFixed(2) : '';
    editForm.academic_record = student.academic_record;
    editForm.conduct = student.conduct;
    editForm.testimonial_comment = student.testimonial_comment;
}

function saveEdit() {
    if (!editingStudent.value) {
        return;
    }

    editForm.put(updateStudent.url(editingStudent.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            editingStudent.value = null;
        },
    });
}

function onImportFileSelect(event: Event) {
    const target = event.target as HTMLInputElement;
    importForm.file = target.files?.[0] ?? null;
}

function submitCgpaPreview() {
    importForm.post(previewCgpaImport.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showImportPanel.value = true;
        },
    });
}

function submitCgpaCommit() {
    if (!props.cgpaImportPreview) {
        return;
    }

    router.post(
        commitCgpaImport.url(),
        { token: props.cgpaImportPreview.token },
        {
            preserveScroll: true,
            onSuccess: () => {
                importForm.reset('file');
                showImportPanel.value = false;
            },
        },
    );
}
</script>

<template>
    <AdminLayout
        title="Students, CGPA & Testimonial Evaluations"
        subtitle="Manage student profiles, Matric Numbers, Graduation Sessions, Career CGPAs (graded via each programme's Grading System), and testimonial remarks."
    >
        <Head title="Students" />

        <template #actions>
            <button
                type="button"
                class="rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600"
                @click="showCreatePanel = !showCreatePanel"
            >
                {{ showCreatePanel ? 'Hide Add Student' : 'Add Student' }}
            </button>
            <button
                type="button"
                class="rounded-lg border border-emerald-700 bg-white px-3.5 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-50 dark:bg-slate-900 dark:text-emerald-300"
                @click="showImportPanel = !showImportPanel"
            >
                {{
                    showImportPanel
                        ? 'Hide Bulk CGPA Import'
                        : 'Bulk Import CGPAs (CSV / XLSX)'
                }}
            </button>
            <Link
                :href="documentsIndex.url({ query: { mode: 'qualifying' } })"
                class="rounded-lg bg-emerald-800 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
            >
                Print Qualifying Statements
            </Link>
        </template>

        <!-- Collapsible Add New Student Panel -->
        <section
            v-if="showCreatePanel"
            class="min-w-0 space-y-4 rounded-xl border border-emerald-200 bg-white p-4 shadow-xs sm:p-6 dark:border-emerald-900 dark:bg-slate-900"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2
                        class="text-base font-semibold text-slate-900 dark:text-white"
                    >
                        Add New Student Record
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Department and CGPA grading scale are resolved
                        automatically from the selected programme.
                    </p>
                </div>
                <button
                    type="button"
                    class="text-xs font-semibold text-slate-500 hover:underline"
                    @click="showCreatePanel = false"
                >
                    Close
                </button>
            </div>

            <form
                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                @submit.prevent="submitCreateStudent(false)"
            >
                <div class="sm:col-span-2">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Programme <span class="text-red-600">*</span>
                    </label>
                    <select
                        v-model="createForm.program_id"
                        required
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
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
                    <div
                        v-if="selectedCreateProgram"
                        class="mt-1 space-y-0.5 text-[11px]"
                    >
                        <p class="text-slate-500 dark:text-slate-400">
                            Department:
                            <strong class="text-slate-700 dark:text-slate-200">
                                {{ selectedCreateProgram.department_name }}
                            </strong>
                        </p>
                        <p
                            v-if="selectedCreateProgram.grading_system"
                            class="text-emerald-700 dark:text-emerald-400"
                        >
                            Grading System:
                            {{ selectedCreateProgram.grading_system.name }}
                            (0.00 –
                            {{
                                selectedCreateProgram.grading_system.scale_max
                            }})
                        </p>
                        <p v-else class="text-amber-700 dark:text-amber-400">
                            No Grading System assigned — set one in Academic
                            Setup to print Qualifying Statements.
                        </p>
                    </div>
                    <p
                        v-if="createForm.errors.program_id"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ createForm.errors.program_id }}
                    </p>
                </div>

                <div class="sm:col-span-2">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Candidate Full Name <span class="text-red-600">*</span>
                    </label>
                    <input
                        v-model="createForm.full_name"
                        type="text"
                        required
                        placeholder="e.g. RAHAMA MUSTAPHA"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <p
                        v-if="createForm.errors.full_name"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ createForm.errors.full_name }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Matric Number (Qualifying)
                    </label>
                    <input
                        v-model="createForm.matric_number"
                        type="text"
                        placeholder="e.g. CSHT/CHEW/23/001"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <p
                        v-if="createForm.errors.matric_number"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ createForm.errors.matric_number }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Exam Number (Optional)
                    </label>
                    <input
                        v-model="createForm.exam_number"
                        type="text"
                        placeholder="Defaults to Matric No."
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <p
                        v-if="createForm.errors.exam_number"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ createForm.errors.exam_number }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Graduation Session
                    </label>
                    <input
                        v-model="createForm.graduation_session"
                        type="text"
                        list="qualifying-sessions-datalist"
                        placeholder="e.g. 2025/2026"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <datalist id="qualifying-sessions-datalist">
                        <option
                            v-for="sess in qualifyingSessions"
                            :key="sess"
                            :value="sess"
                        />
                    </datalist>
                    <p
                        v-if="createForm.errors.graduation_session"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ createForm.errors.graduation_session }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Career CGPA
                        <span
                            v-if="selectedCreateProgram?.grading_system"
                            class="text-slate-500"
                        >
                            (0–{{
                                selectedCreateProgram.grading_system.scale_max
                            }})
                        </span>
                    </label>
                    <input
                        v-model="createForm.cgpa"
                        type="number"
                        step="0.01"
                        min="0"
                        :max="
                            selectedCreateProgram?.grading_system?.scale_max ??
                            10
                        "
                        placeholder="e.g. 3.65"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <p
                        v-if="liveCreateClassification"
                        class="mt-1 text-xs font-semibold"
                        :class="
                            liveCreateClassification.is_passing
                                ? 'text-emerald-700 dark:text-emerald-400'
                                : 'text-red-600'
                        "
                    >
                        Grade: {{ liveCreateClassification.classification }}
                    </p>
                    <p
                        v-if="createForm.errors.cgpa"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ createForm.errors.cgpa }}
                    </p>
                </div>

                <div class="sm:col-span-2">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Passport Photo (JPG, PNG, WEBP — max 5 MB)
                    </label>
                    <div class="mt-1 flex items-center gap-3">
                        <img
                            v-if="createPassportPreview"
                            :src="createPassportPreview"
                            alt="Passport preview"
                            class="h-12 w-12 shrink-0 rounded-lg border border-slate-300 object-cover dark:border-slate-700"
                        />
                        <input
                            ref="createPassportInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="block w-full min-w-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                            @change="onCreatePassportSelect"
                        />
                        <button
                            v-if="createForm.passport"
                            type="button"
                            class="shrink-0 rounded border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300"
                            @click="clearCreatePassport"
                        >
                            Clear
                        </button>
                    </div>
                    <p
                        v-if="createForm.errors.passport"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ createForm.errors.passport }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Gender
                    </label>
                    <select
                        v-model="createForm.gender"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="">— Optional —</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Entry Year
                        </label>
                        <input
                            v-model="createForm.entry_year"
                            type="number"
                            placeholder="2023"
                            class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-2.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Grad. Year
                        </label>
                        <input
                            v-model="createForm.graduation_year"
                            type="number"
                            placeholder="2026"
                            class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-2.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                </div>

                <div
                    class="flex flex-wrap items-center gap-2 pt-1 sm:col-span-2 lg:col-span-4"
                >
                    <button
                        type="submit"
                        :disabled="createForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-60 dark:bg-slate-700"
                    >
                        {{
                            createForm.processing &&
                            !createForm.print_qualifying
                                ? 'Saving...'
                                : 'Create Student'
                        }}
                    </button>
                    <button
                        type="button"
                        :disabled="
                            createForm.processing ||
                            !canCreateAndPrintQualifying
                        "
                        :title="
                            canCreateAndPrintQualifying
                                ? 'Save student and open School Qualifying Statement print view'
                                : 'Provide Full Name, Matric Number, Graduation Session, and a passing CGPA on a graded programme'
                        "
                        class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-40"
                        @click="submitCreateStudent(true)"
                    >
                        {{
                            createForm.processing && createForm.print_qualifying
                                ? 'Creating & Opening...'
                                : 'Create & Print Qualifying Statement'
                        }}
                    </button>
                </div>
            </form>
        </section>

        <!-- Collapsible Bulk CGPA Import Panel -->
        <section
            v-if="showImportPanel || cgpaImportPreview"
            class="min-w-0 space-y-4 rounded-xl border border-emerald-200 bg-white p-4 shadow-xs sm:p-6 dark:border-emerald-900 dark:bg-slate-900"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2
                        class="text-base font-semibold text-slate-900 dark:text-white"
                    >
                        Bulk Import Student CGPAs (CSV / XLSX)
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Updates student Matric Number, Graduation Session, and
                        CGPA using the selected programme's assigned Grading
                        System.
                    </p>
                </div>
                <a
                    v-if="importForm.program_id"
                    :href="importTemplateUrl"
                    class="rounded border border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200"
                >
                    Download CSV Template
                </a>
            </div>

            <form
                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                @submit.prevent="submitCgpaPreview"
            >
                <div class="min-w-0">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Programme
                    </label>
                    <select
                        v-model="importForm.program_id"
                        required
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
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
                    <p
                        v-if="selectedImportProgram?.grading_system"
                        class="mt-1 text-[11px] text-emerald-700 dark:text-emerald-400"
                    >
                        Scale: {{ selectedImportProgram.grading_system.name }}
                        (0.00 –
                        {{ selectedImportProgram.grading_system.scale_max }})
                    </p>
                    <p v-else class="mt-1 text-[11px] text-amber-700">
                        No Grading System assigned — set one in Academic Setup.
                    </p>
                </div>

                <div class="min-w-0">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Default Session (if blank in file)
                    </label>
                    <input
                        v-model="importForm.default_session"
                        type="text"
                        placeholder="e.g. 2025/2026"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                </div>

                <div class="min-w-0">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Spreadsheet (.csv or .xlsx)
                    </label>
                    <input
                        type="file"
                        accept=".csv,.xlsx,.txt"
                        required
                        class="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        @change="onImportFileSelect"
                    />
                    <p
                        v-if="importForm.errors.file"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ importForm.errors.file }}
                    </p>
                </div>

                <div class="flex items-end">
                    <button
                        type="submit"
                        :disabled="importForm.processing"
                        class="w-full rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                    >
                        {{
                            importForm.processing
                                ? 'Validating...'
                                : 'Preview & Classify'
                        }}
                    </button>
                </div>
            </form>

            <!-- Import Preview -->
            <div
                v-if="cgpaImportPreview"
                class="space-y-3 rounded-lg border border-emerald-200 bg-emerald-50/40 p-4 dark:border-emerald-900 dark:bg-emerald-950/20"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p
                            class="text-sm font-bold text-slate-900 dark:text-white"
                        >
                            Preview — {{ cgpaImportPreview.program_name }}
                        </p>
                        <p class="text-xs text-slate-600 dark:text-slate-300">
                            Scale: {{ cgpaImportPreview.grading_system_name }} •
                            {{ cgpaImportPreview.total_rows }} valid row(s):
                            <strong class="text-emerald-700"
                                >{{
                                    cgpaImportPreview.passed_count
                                }}
                                passed</strong
                            >,
                            <strong class="text-red-600"
                                >{{
                                    cgpaImportPreview.failed_count
                                }}
                                failed</strong
                            >
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
                        @click="submitCgpaCommit"
                    >
                        Confirm &amp; Update
                        {{ cgpaImportPreview.total_rows }} Student(s)
                    </button>
                </div>

                <div
                    v-if="cgpaImportPreview.errors.length > 0"
                    class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900"
                >
                    <p class="font-bold">
                        Skipped Rows ({{ cgpaImportPreview.error_count }}):
                    </p>
                    <ul class="mt-1 list-disc pl-4">
                        <li
                            v-for="(err, idx) in cgpaImportPreview.errors"
                            :key="idx"
                        >
                            {{ err }}
                        </li>
                    </ul>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-200 text-slate-500">
                            <tr>
                                <th class="py-1.5 pr-3">Matric Number</th>
                                <th class="py-1.5 pr-3">Full Name</th>
                                <th class="py-1.5 pr-3">Session</th>
                                <th class="py-1.5 pr-3">CGPA</th>
                                <th class="py-1.5">Classification</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in cgpaImportPreview.rows_preview"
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
            </div>
        </section>

        <section
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <form
                class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5"
                @submit.prevent="applyFilter"
            >
                <input
                    v-model="filterState.search"
                    type="text"
                    placeholder="Search Exam No., Matric No., or Name..."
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
                        {{ prog.regulatory_body?.code }} — {{ prog.cadre_code }}
                    </option>
                </select>
                <label
                    class="inline-flex min-w-0 items-center gap-2 py-1 text-xs font-medium sm:px-2"
                >
                    <input
                        v-model="filterState.missing_passport"
                        type="checkbox"
                        class="h-4 w-4 shrink-0 rounded border-slate-300 text-emerald-700"
                    />
                    <span>Missing passport only</span>
                </label>
                <label
                    class="inline-flex min-w-0 items-center gap-2 py-1 text-xs font-medium sm:px-2"
                >
                    <input
                        v-model="filterState.missing_cgpa"
                        type="checkbox"
                        class="h-4 w-4 shrink-0 rounded border-slate-300 text-emerald-700"
                    />
                    <span>Missing CGPA only</span>
                </label>
                <button
                    type="submit"
                    class="w-full rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-slate-700"
                >
                    Filter ({{ students.total }})
                </button>
            </form>

            <!-- Inline Edit Panel -->
            <div
                v-if="editingStudent"
                class="mb-5 rounded-xl border border-emerald-300 bg-emerald-50/50 p-4 sm:p-5 dark:border-emerald-800 dark:bg-emerald-950/30"
            >
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h3
                        class="text-sm font-bold text-slate-900 dark:text-white"
                    >
                        Edit Profile, CGPA &amp; Testimonial Evaluation —
                        {{ editingStudent.exam_number }}
                    </h3>
                    <button
                        type="button"
                        class="text-xs text-slate-500 hover:underline"
                        @click="editingStudent = null"
                    >
                        Close
                    </button>
                </div>

                <form
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    @submit.prevent="saveEdit"
                >
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium"
                            >Full Name</label
                        >
                        <input
                            v-model="editForm.full_name"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >Matric Number (Qualifying)</label
                        >
                        <input
                            v-model="editForm.matric_number"
                            type="text"
                            placeholder="e.g. CSHT/CHEW/23/001"
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        <p
                            v-if="editForm.errors.matric_number"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ editForm.errors.matric_number }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >Graduation Session (Qualifying)</label
                        >
                        <input
                            v-model="editForm.graduation_session"
                            type="text"
                            placeholder="e.g. 2025/2026"
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium">
                            Career CGPA
                            <span
                                v-if="editingProgram?.grading_system"
                                class="text-slate-500"
                            >
                                (0–{{
                                    editingProgram.grading_system.scale_max
                                }})
                            </span>
                        </label>
                        <input
                            v-model="editForm.cgpa"
                            type="number"
                            step="0.01"
                            min="0"
                            :max="
                                editingProgram?.grading_system?.scale_max ?? 10
                            "
                            placeholder="e.g. 3.65"
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        <p
                            v-if="liveEditClassification"
                            class="mt-1 text-xs font-semibold"
                            :class="
                                liveEditClassification.is_passing
                                    ? 'text-emerald-700'
                                    : 'text-red-600'
                            "
                        >
                            Grade: {{ liveEditClassification.classification }}
                        </p>
                        <p
                            v-if="editForm.errors.cgpa"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ editForm.errors.cgpa }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >Entry Year</label
                        >
                        <input
                            v-model="editForm.entry_year"
                            type="number"
                            placeholder="2023"
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >Graduation Year</label
                        >
                        <input
                            v-model="editForm.graduation_year"
                            type="number"
                            placeholder="2026"
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >1. Academic Record</label
                        >
                        <input
                            v-model="editForm.academic_record"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >2. Conduct</label
                        >
                        <input
                            v-model="editForm.conduct"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div class="sm:col-span-2 lg:col-span-3">
                        <label class="block text-xs font-medium"
                            >3. Comment</label
                        >
                        <input
                            v-model="editForm.testimonial_comment"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div class="sm:col-span-2 lg:col-span-4">
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
                        >
                            Save Student Profile
                        </button>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                    >
                        <tr>
                            <th class="py-2 pr-3">Passport</th>
                            <th class="py-2 pr-3">Exam / Matric No.</th>
                            <th class="py-2 pr-3">Full Name</th>
                            <th class="py-2 pr-3">Programme</th>
                            <th class="py-2 pr-3">CGPA / Qualifying</th>
                            <th class="py-2 pr-3">Prof. Result</th>
                            <th class="py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="student in students.data"
                            :key="student.id"
                            class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                        >
                            <td class="py-2 pr-3">
                                <img
                                    v-if="student.passport_path"
                                    :src="`/storage/${student.passport_path}`"
                                    :alt="student.full_name"
                                    class="h-9 w-9 rounded object-cover"
                                />
                                <span v-else class="text-[11px] text-slate-400"
                                    >Missing</span
                                >
                            </td>
                            <td class="py-2 pr-3">
                                <p class="font-semibold">
                                    {{ student.exam_number }}
                                </p>
                                <p
                                    v-if="student.matric_number"
                                    class="text-[11px] text-slate-500"
                                >
                                    Matric: {{ student.matric_number }}
                                </p>
                            </td>
                            <td class="py-2 pr-3">{{ student.full_name }}</td>
                            <td class="py-2 pr-3">
                                {{ student.body_code }} /
                                {{ student.cadre_code }}
                            </td>
                            <td class="py-2 pr-3">
                                <div v-if="student.cgpa !== null">
                                    <span class="font-semibold">
                                        {{ student.cgpa.toFixed(2) }}
                                        <template
                                            v-if="student.scale_max !== null"
                                        >
                                            / {{ student.scale_max.toFixed(2) }}
                                        </template>
                                    </span>
                                    <span
                                        v-if="student.qualifying_classification"
                                        class="ml-1.5 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                        :class="
                                            student.qualifying_is_passed
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-red-100 text-red-800'
                                        "
                                    >
                                        {{ student.qualifying_classification }}
                                    </span>
                                    <p
                                        v-if="student.graduation_session"
                                        class="text-[10px] text-slate-500"
                                    >
                                        Session:
                                        {{ student.graduation_session }}
                                    </p>
                                </div>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="py-2 pr-3">
                                <span
                                    v-if="student.latest_status"
                                    class="rounded-full px-2 py-0.5 font-semibold"
                                    :class="
                                        student.is_passed
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-amber-100 text-amber-800'
                                    "
                                >
                                    {{ student.latest_status }}
                                </span>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="space-x-3 py-2 text-right">
                                <Link
                                    :href="
                                        printAttestationSingle.url(student.id)
                                    "
                                    class="font-semibold text-slate-700 hover:underline dark:text-slate-300"
                                >
                                    Attestation
                                </Link>
                                <Link
                                    v-if="
                                        student.qualifying_ineligible_reason ===
                                        null
                                    "
                                    :href="
                                        printQualifyingSingle.url(student.id)
                                    "
                                    class="font-semibold text-amber-700 hover:underline dark:text-amber-400"
                                >
                                    Qualifying
                                </Link>
                                <button
                                    type="button"
                                    class="font-semibold text-emerald-700 hover:underline dark:text-emerald-400"
                                    @click="openEdit(student)"
                                >
                                    Edit
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="students.links.length > 3"
                class="mt-4 flex flex-wrap gap-1"
            >
                <template v-for="(link, idx) in students.links" :key="idx">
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
