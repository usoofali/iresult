<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import {
    index as studentsIndex,
    update as updateStudent,
} from '@/actions/App/Http/Controllers/Admin/StudentController';
import AdminLayout from '@/layouts/AdminLayout.vue';

type StudentRow = {
    id: number;
    exam_number: string;
    full_name: string;
    gender: string | null;
    entry_year: number | null;
    graduation_year: number | null;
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

const props = defineProps<{
    students: {
        data: StudentRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    programs: {
        id: number;
        name: string;
        cadre_code: string;
        regulatory_body?: { code: string };
    }[];
    filters: {
        program_id: number | null;
        search: string | null;
        missing_passport: boolean;
    };
}>();

const filterState = ref({
    program_id: props.filters.program_id ?? '',
    search: props.filters.search ?? '',
    missing_passport: props.filters.missing_passport,
});

const editingStudent = ref<StudentRow | null>(null);
const editForm = useForm({
    full_name: '',
    gender: '',
    entry_year: '' as string | number,
    graduation_year: '' as string | number,
    academic_record: 'Good',
    conduct: 'Good',
    testimonial_comment: 'Satisfactory',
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
        },
        { preserveState: true, preserveScroll: true },
    );
}

function openEdit(student: StudentRow) {
    editingStudent.value = student;
    editForm.full_name = student.full_name;
    editForm.gender = student.gender ?? '';
    editForm.entry_year = student.entry_year ?? '';
    editForm.graduation_year = student.graduation_year ?? '';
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
</script>

<template>
    <AdminLayout
        title="Students & Testimonial Evaluations"
        subtitle="Inspect student profiles, passport coverage, exam statuses, and update testimonial conduct and comment evaluations."
    >
        <Head title="Students" />

        <section
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <form
                class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                @submit.prevent="applyFilter"
            >
                <input
                    v-model="filterState.search"
                    type="text"
                    placeholder="Search Exam No. or Name..."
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
                class="mb-5 rounded-xl border border-emerald-300 bg-emerald-50/50 p-5 dark:border-emerald-800 dark:bg-emerald-950/30"
            >
                <div class="mb-3 flex items-center justify-between">
                    <h3
                        class="text-sm font-bold text-slate-900 dark:text-white"
                    >
                        Edit Profile &amp; Testimonial Evaluation —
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
                    class="grid gap-3 sm:grid-cols-4"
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
                    <div class="sm:col-span-2">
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
                    <div class="sm:col-span-4">
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
                        >
                            Save Evaluation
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
                            <th class="py-2 pr-3">Exam Number</th>
                            <th class="py-2 pr-3">Full Name</th>
                            <th class="py-2 pr-3">Programme</th>
                            <th class="py-2 pr-3">Latest Result</th>
                            <th class="py-2 pr-3">Evaluation</th>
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
                            <td class="py-2 pr-3 font-semibold">
                                {{ student.exam_number }}
                            </td>
                            <td class="py-2 pr-3">{{ student.full_name }}</td>
                            <td class="py-2 pr-3">
                                {{ student.body_code }} /
                                {{ student.cadre_code }}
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
                            <td class="py-2 pr-3 text-slate-500">
                                {{ student.academic_record }} /
                                {{ student.conduct }} /
                                {{ student.testimonial_comment }}
                            </td>
                            <td class="py-2 text-right">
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
