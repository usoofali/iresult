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

type EvaluationOptions = {
    genders: string[];
    academic_records: string[];
    conducts: string[];
    comments: string[];
    defaults: {
        academic_record: string;
        conduct: string;
        testimonial_comment: string;
    };
};

const props = defineProps<{
    students: {
        data: StudentRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    programs: ProgramOption[];
    qualifyingSessions: string[];
    evaluationOptions: EvaluationOptions;
    filters: {
        program_id: number | null;
        search: string | null;
        missing_passport: boolean;
        missing_cgpa: boolean;
    };
    cgpaImportPreview: CgpaImportPreview | null;
}>();

function validateGraduationSession(value: string): string | null {
    const trimmed = value.trim();
    if (trimmed === '') {
        return null;
    }

    const match = /^(\d{4})\/(\d{4})$/.exec(trimmed);
    if (!match) {
        return 'Must be in YYYY/YYYY consecutive year format (e.g. 2025/2026).';
    }

    const startYear = Number(match[1]);
    const endYear = Number(match[2]);
    if (startYear < 1990 || startYear > 2099 || endYear !== startYear + 1) {
        return 'Second year must immediately follow the first (e.g. 2025/2026).';
    }

    return null;
}

function validateCgpa(
    value: string | number,
    scaleMax: number | null,
): string | null {
    const trimmed = String(value ?? '').trim();
    if (trimmed === '') {
        return null;
    }

    if (!/^\d+(\.\d{1,2})?$/.test(trimmed)) {
        return 'Enter a valid number with up to 2 decimal places (e.g. 3.65).';
    }

    const numeric = Number(trimmed);
    const maxAllowed = scaleMax ?? 10;
    if (Number.isNaN(numeric) || numeric < 0 || numeric > maxAllowed) {
        return `CGPA must be between 0.00 and ${maxAllowed.toFixed(2)}.`;
    }

    return null;
}

function sanitizeCgpaInput(raw: string): string {
    const cleaned = raw.replace(/[^0-9.]/g, '');
    const dotIndex = cleaned.indexOf('.');
    if (dotIndex === -1) {
        return cleaned;
    }

    const integerPart = cleaned.slice(0, dotIndex);
    const decimalPart = cleaned
        .slice(dotIndex + 1)
        .replace(/\./g, '')
        .slice(0, 2);

    return `${integerPart}.${decimalPart}`;
}

function formatCgpaOnBlur(value: string | number): string {
    const trimmed = String(value ?? '').trim();
    if (trimmed === '' || !/^\d+(\.\d{1,2})?$/.test(trimmed)) {
        return trimmed;
    }

    return Number(trimmed).toFixed(2);
}

function validateYear(
    value: string | number,
    label: string,
): string | null {
    const trimmed = String(value ?? '').trim();
    if (trimmed === '') {
        return null;
    }

    if (!/^\d{4}$/.test(trimmed)) {
        return `${label} must be a 4-digit year (e.g. 2023).`;
    }

    const year = Number(trimmed);
    if (year < 1990 || year > 2100) {
        return `${label} must be between 1990 and 2100.`;
    }

    return null;
}

function validateGraduationYear(
    gradValue: string | number,
    entryValue: string | number,
): string | null {
    const baseError = validateYear(gradValue, 'Graduation year');
    if (baseError !== null) {
        return baseError;
    }

    const gradTrimmed = String(gradValue ?? '').trim();
    const entryTrimmed = String(entryValue ?? '').trim();
    if (
        gradTrimmed !== '' &&
        entryTrimmed !== '' &&
        /^\d{4}$/.test(entryTrimmed) &&
        Number(gradTrimmed) < Number(entryTrimmed)
    ) {
        return 'Graduation year cannot be earlier than entry year.';
    }

    return null;
}

function validateGender(value: string): string | null {
    const trimmed = value.trim();
    if (trimmed === '') {
        return null;
    }

    if (!props.evaluationOptions.genders.includes(trimmed)) {
        return 'Select either Male or Female.';
    }

    return null;
}

function optionsWithCurrent(options: string[], current: string): string[] {
    if (current.trim() !== '' && !options.includes(current)) {
        return [...options, current];
    }

    return options;
}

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
    academic_record: props.evaluationOptions.defaults.academic_record,
    conduct: props.evaluationOptions.defaults.conduct,
    testimonial_comment: props.evaluationOptions.defaults.testimonial_comment,
    print_qualifying: false,
});

const selectedCreateProgram = computed(
    () =>
        props.programs.find((p) => p.id === Number(createForm.program_id)) ??
        null,
);

const createValidation = computed(() => {
    const scaleMax = selectedCreateProgram.value?.grading_system
        ? Number(selectedCreateProgram.value.grading_system.scale_max)
        : null;

    return {
        graduation_session: validateGraduationSession(
            createForm.graduation_session,
        ),
        cgpa: validateCgpa(createForm.cgpa, scaleMax),
        gender: validateGender(createForm.gender),
        entry_year: validateYear(createForm.entry_year, 'Entry year'),
        graduation_year: validateGraduationYear(
            createForm.graduation_year,
            createForm.entry_year,
        ),
    };
});

const createHasValidationErrors = computed(() =>
    Object.values(createValidation.value).some((err) => err !== null),
);

const liveCreateClassification = computed(() => {
    if (createValidation.value.cgpa !== null) {
        return null;
    }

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
        !createHasValidationErrors.value &&
        createForm.full_name.trim() !== '' &&
        createForm.matric_number.trim() !== '' &&
        createForm.graduation_session.trim() !== '' &&
        liveCreateClassification.value !== null &&
        liveCreateClassification.value.is_passing,
);

function onCreateCgpaInput(event: Event) {
    const target = event.target as HTMLInputElement;
    const sanitized = sanitizeCgpaInput(target.value);
    createForm.cgpa = sanitized;
    target.value = sanitized;
}

function onCreateCgpaBlur() {
    createForm.cgpa = formatCgpaOnBlur(createForm.cgpa);
}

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
    if (createHasValidationErrors.value) {
        return;
    }

    createForm.cgpa = formatCgpaOnBlur(createForm.cgpa);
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
            createForm.academic_record =
                props.evaluationOptions.defaults.academic_record;
            createForm.conduct = props.evaluationOptions.defaults.conduct;
            createForm.testimonial_comment =
                props.evaluationOptions.defaults.testimonial_comment;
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
    academic_record: props.evaluationOptions.defaults.academic_record,
    conduct: props.evaluationOptions.defaults.conduct,
    testimonial_comment: props.evaluationOptions.defaults.testimonial_comment,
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

const editValidation = computed(() => {
    const scaleMax = editingProgram.value?.grading_system
        ? Number(editingProgram.value.grading_system.scale_max)
        : null;

    return {
        graduation_session: validateGraduationSession(
            editForm.graduation_session,
        ),
        cgpa: validateCgpa(editForm.cgpa, scaleMax),
        gender: validateGender(editForm.gender),
        entry_year: validateYear(editForm.entry_year, 'Entry year'),
        graduation_year: validateGraduationYear(
            editForm.graduation_year,
            editForm.entry_year,
        ),
    };
});

const editHasValidationErrors = computed(() =>
    Object.values(editValidation.value).some((err) => err !== null),
);

const editAcademicRecordOptions = computed(() =>
    optionsWithCurrent(
        props.evaluationOptions.academic_records,
        editForm.academic_record,
    ),
);

const editConductOptions = computed(() =>
    optionsWithCurrent(props.evaluationOptions.conducts, editForm.conduct),
);

const editCommentOptions = computed(() =>
    optionsWithCurrent(
        props.evaluationOptions.comments,
        editForm.testimonial_comment,
    ),
);

const liveEditClassification = computed(() => {
    if (editValidation.value.cgpa !== null) {
        return null;
    }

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

function onEditCgpaInput(event: Event) {
    const target = event.target as HTMLInputElement;
    const sanitized = sanitizeCgpaInput(target.value);
    editForm.cgpa = sanitized;
    target.value = sanitized;
}

function onEditCgpaBlur() {
    editForm.cgpa = formatCgpaOnBlur(editForm.cgpa);
}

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
    if (!editingStudent.value || editHasValidationErrors.value) {
        return;
    }

    editForm.cgpa = formatCgpaOnBlur(editForm.cgpa);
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
                        Graduation Session (YYYY/YYYY)
                    </label>
                    <input
                        v-model="createForm.graduation_session"
                        type="text"
                        list="qualifying-sessions-datalist"
                        maxlength="9"
                        placeholder="e.g. 2025/2026"
                        class="mt-1 w-full min-w-0 rounded-lg border px-3 py-2 text-sm dark:bg-slate-800"
                        :class="
                            createValidation.graduation_session ||
                            createForm.errors.graduation_session
                                ? 'border-red-500 dark:border-red-500'
                                : 'border-slate-300 dark:border-slate-700'
                        "
                    />
                    <datalist id="qualifying-sessions-datalist">
                        <option
                            v-for="sess in qualifyingSessions"
                            :key="sess"
                            :value="sess"
                        />
                    </datalist>
                    <p
                        v-if="
                            createValidation.graduation_session ||
                            createForm.errors.graduation_session
                        "
                        class="mt-1 text-xs text-red-600"
                    >
                        {{
                            createValidation.graduation_session ??
                            createForm.errors.graduation_session
                        }}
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
                            (0.00–{{
                                selectedCreateProgram.grading_system.scale_max
                            }})
                        </span>
                    </label>
                    <input
                        :value="createForm.cgpa"
                        type="text"
                        inputmode="decimal"
                        placeholder="e.g. 3.65"
                        class="mt-1 w-full min-w-0 rounded-lg border px-3 py-2 text-sm dark:bg-slate-800"
                        :class="
                            createValidation.cgpa || createForm.errors.cgpa
                                ? 'border-red-500 dark:border-red-500'
                                : 'border-slate-300 dark:border-slate-700'
                        "
                        @input="onCreateCgpaInput"
                        @blur="onCreateCgpaBlur"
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
                        v-if="createValidation.cgpa || createForm.errors.cgpa"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ createValidation.cgpa ?? createForm.errors.cgpa }}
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
                        class="mt-1 w-full min-w-0 rounded-lg border px-3 py-2 text-sm dark:bg-slate-800"
                        :class="
                            createValidation.gender || createForm.errors.gender
                                ? 'border-red-500 dark:border-red-500'
                                : 'border-slate-300 dark:border-slate-700'
                        "
                    >
                        <option value="">— Optional —</option>
                        <option
                            v-for="gender in evaluationOptions.genders"
                            :key="gender"
                            :value="gender"
                        >
                            {{ gender }}
                        </option>
                    </select>
                    <p
                        v-if="
                            createValidation.gender || createForm.errors.gender
                        "
                        class="mt-1 text-xs text-red-600"
                    >
                        {{
                            createValidation.gender ?? createForm.errors.gender
                        }}
                    </p>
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
                            min="1990"
                            max="2100"
                            placeholder="2023"
                            class="mt-1 w-full min-w-0 rounded-lg border px-2.5 py-2 text-sm dark:bg-slate-800"
                            :class="
                                createValidation.entry_year ||
                                createForm.errors.entry_year
                                    ? 'border-red-500 dark:border-red-500'
                                    : 'border-slate-300 dark:border-slate-700'
                            "
                        />
                        <p
                            v-if="
                                createValidation.entry_year ||
                                createForm.errors.entry_year
                            "
                            class="mt-1 text-[11px] text-red-600"
                        >
                            {{
                                createValidation.entry_year ??
                                createForm.errors.entry_year
                            }}
                        </p>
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
                            min="1990"
                            max="2100"
                            placeholder="2026"
                            class="mt-1 w-full min-w-0 rounded-lg border px-2.5 py-2 text-sm dark:bg-slate-800"
                            :class="
                                createValidation.graduation_year ||
                                createForm.errors.graduation_year
                                    ? 'border-red-500 dark:border-red-500'
                                    : 'border-slate-300 dark:border-slate-700'
                            "
                        />
                        <p
                            v-if="
                                createValidation.graduation_year ||
                                createForm.errors.graduation_year
                            "
                            class="mt-1 text-[11px] text-red-600"
                        >
                            {{
                                createValidation.graduation_year ??
                                createForm.errors.graduation_year
                            }}
                        </p>
                    </div>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        1. Academic Record
                    </label>
                    <select
                        v-model="createForm.academic_record"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option
                            v-for="opt in evaluationOptions.academic_records"
                            :key="opt"
                            :value="opt"
                        >
                            {{ opt }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        2. Conduct
                    </label>
                    <select
                        v-model="createForm.conduct"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option
                            v-for="opt in evaluationOptions.conducts"
                            :key="opt"
                            :value="opt"
                        >
                            {{ opt }}
                        </option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        3. Testimonial Comment
                    </label>
                    <select
                        v-model="createForm.testimonial_comment"
                        class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option
                            v-for="opt in evaluationOptions.comments"
                            :key="opt"
                            :value="opt"
                        >
                            {{ opt }}
                        </option>
                    </select>
                </div>

                <div
                    class="flex flex-wrap items-center gap-2 pt-1 sm:col-span-2 lg:col-span-4"
                >
                    <button
                        type="submit"
                        :disabled="
                            createForm.processing || createHasValidationErrors
                        "
                        class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-40 dark:bg-slate-700"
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
                            >Graduation Session (YYYY/YYYY)</label
                        >
                        <input
                            v-model="editForm.graduation_session"
                            type="text"
                            list="qualifying-sessions-datalist"
                            maxlength="9"
                            placeholder="e.g. 2025/2026"
                            class="mt-1 w-full rounded-lg border bg-white px-3 py-1.5 text-sm dark:bg-slate-800"
                            :class="
                                editValidation.graduation_session ||
                                editForm.errors.graduation_session
                                    ? 'border-red-500 dark:border-red-500'
                                    : 'border-slate-300 dark:border-slate-700'
                            "
                        />
                        <p
                            v-if="
                                editValidation.graduation_session ||
                                editForm.errors.graduation_session
                            "
                            class="mt-1 text-xs text-red-600"
                        >
                            {{
                                editValidation.graduation_session ??
                                editForm.errors.graduation_session
                            }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium">
                            Career CGPA
                            <span
                                v-if="editingProgram?.grading_system"
                                class="text-slate-500"
                            >
                                (0.00–{{
                                    editingProgram.grading_system.scale_max
                                }})
                            </span>
                        </label>
                        <input
                            :value="editForm.cgpa"
                            type="text"
                            inputmode="decimal"
                            placeholder="e.g. 3.65"
                            class="mt-1 w-full rounded-lg border bg-white px-3 py-1.5 text-sm dark:bg-slate-800"
                            :class="
                                editValidation.cgpa || editForm.errors.cgpa
                                    ? 'border-red-500 dark:border-red-500'
                                    : 'border-slate-300 dark:border-slate-700'
                            "
                            @input="onEditCgpaInput"
                            @blur="onEditCgpaBlur"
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
                            v-if="editValidation.cgpa || editForm.errors.cgpa"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ editValidation.cgpa ?? editForm.errors.cgpa }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium">Gender</label>
                        <select
                            v-model="editForm.gender"
                            class="mt-1 w-full rounded-lg border bg-white px-3 py-1.5 text-sm dark:bg-slate-800"
                            :class="
                                editValidation.gender || editForm.errors.gender
                                    ? 'border-red-500 dark:border-red-500'
                                    : 'border-slate-300 dark:border-slate-700'
                            "
                        >
                            <option value="">— Optional —</option>
                            <option
                                v-for="gender in evaluationOptions.genders"
                                :key="gender"
                                :value="gender"
                            >
                                {{ gender }}
                            </option>
                        </select>
                        <p
                            v-if="
                                editValidation.gender || editForm.errors.gender
                            "
                            class="mt-1 text-xs text-red-600"
                        >
                            {{
                                editValidation.gender ?? editForm.errors.gender
                            }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >Entry Year</label
                        >
                        <input
                            v-model="editForm.entry_year"
                            type="number"
                            min="1990"
                            max="2100"
                            placeholder="2023"
                            class="mt-1 w-full rounded-lg border bg-white px-3 py-1.5 text-sm dark:bg-slate-800"
                            :class="
                                editValidation.entry_year ||
                                editForm.errors.entry_year
                                    ? 'border-red-500 dark:border-red-500'
                                    : 'border-slate-300 dark:border-slate-700'
                            "
                        />
                        <p
                            v-if="
                                editValidation.entry_year ||
                                editForm.errors.entry_year
                            "
                            class="mt-1 text-xs text-red-600"
                        >
                            {{
                                editValidation.entry_year ??
                                editForm.errors.entry_year
                            }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >Graduation Year</label
                        >
                        <input
                            v-model="editForm.graduation_year"
                            type="number"
                            min="1990"
                            max="2100"
                            placeholder="2026"
                            class="mt-1 w-full rounded-lg border bg-white px-3 py-1.5 text-sm dark:bg-slate-800"
                            :class="
                                editValidation.graduation_year ||
                                editForm.errors.graduation_year
                                    ? 'border-red-500 dark:border-red-500'
                                    : 'border-slate-300 dark:border-slate-700'
                            "
                        />
                        <p
                            v-if="
                                editValidation.graduation_year ||
                                editForm.errors.graduation_year
                            "
                            class="mt-1 text-xs text-red-600"
                        >
                            {{
                                editValidation.graduation_year ??
                                editForm.errors.graduation_year
                            }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >1. Academic Record</label
                        >
                        <select
                            v-model="editForm.academic_record"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        >
                            <option
                                v-for="opt in editAcademicRecordOptions"
                                :key="opt"
                                :value="opt"
                            >
                                {{ opt }}
                            </option>
                        </select>
                        <p
                            v-if="editForm.errors.academic_record"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ editForm.errors.academic_record }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium"
                            >2. Conduct</label
                        >
                        <select
                            v-model="editForm.conduct"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        >
                            <option
                                v-for="opt in editConductOptions"
                                :key="opt"
                                :value="opt"
                            >
                                {{ opt }}
                            </option>
                        </select>
                        <p
                            v-if="editForm.errors.conduct"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ editForm.errors.conduct }}
                        </p>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-2">
                        <label class="block text-xs font-medium"
                            >3. Comment</label
                        >
                        <select
                            v-model="editForm.testimonial_comment"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                        >
                            <option
                                v-for="opt in editCommentOptions"
                                :key="opt"
                                :value="opt"
                            >
                                {{ opt }}
                            </option>
                        </select>
                        <p
                            v-if="editForm.errors.testimonial_comment"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ editForm.errors.testimonial_comment }}
                        </p>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-4">
                        <button
                            type="submit"
                            :disabled="
                                editForm.processing || editHasValidationErrors
                            "
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-40"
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
