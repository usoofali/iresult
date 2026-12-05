<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { academicSetup } from '@/routes/admin';
import { index as documentsIndex } from '@/routes/admin/documents';
import { index as examDietsIndex } from '@/routes/admin/exam-diets';
import { index as passportImportsIndex } from '@/routes/admin/passport-imports';
import { index as pinsIndex } from '@/routes/admin/pins';
import { index as resultImportsIndex } from '@/routes/admin/result-imports';
import { index as studentsIndex } from '@/routes/admin/students';

type BodySummary = {
    id: number;
    code: string;
    name: string;
    short_name: string;
    seal_image_path: string | null;
    primary_color: string;
    programs_count: number;
    exam_diets_count: number;
    students_count: number;
    attempts_count: number;
    passed_count: number;
};

defineProps<{
    stats: {
        regulatory_bodies: number;
        programs: number;
        exam_diets: number;
        students: number;
        passed_attempts: number;
        non_passed_attempts: number;
        active_pins: number;
    };
    bodies: BodySummary[];
}>();
</script>

<template>
    <AdminLayout
        title="Examination Dashboard"
        subtitle="Overview of regulatory bodies, exam diets, imported results, and result PINs."
    >
        <Head title="Exam Management Dashboard" />

        <template #actions>
            <Link
                :href="documentsIndex.url()"
                class="rounded-lg bg-amber-700 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-amber-800"
            >
                Official Print
            </Link>
            <Link
                :href="resultImportsIndex.url()"
                class="rounded-lg bg-emerald-800 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-900"
            >
                Import Results
            </Link>
            <Link
                :href="passportImportsIndex.url()"
                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
            >
                Upload Passports
            </Link>
        </template>

        <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <p
                    class="text-xs font-medium tracking-wide text-slate-500 uppercase"
                >
                    Regulatory Bodies
                </p>
                <p
                    class="mt-2 text-3xl font-bold text-slate-900 dark:text-white"
                >
                    {{ stats.regulatory_bodies }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ stats.programs }} active programmes
                </p>
            </div>

            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <p
                    class="text-xs font-medium tracking-wide text-slate-500 uppercase"
                >
                    Total Candidates
                </p>
                <p
                    class="mt-2 text-3xl font-bold text-slate-900 dark:text-white"
                >
                    {{ stats.students }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Across {{ stats.exam_diets }} exam diets
                </p>
            </div>

            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <p
                    class="text-xs font-medium tracking-wide text-slate-500 uppercase"
                >
                    Eligible / Passed
                </p>
                <p
                    class="mt-2 text-3xl font-bold text-emerald-700 dark:text-emerald-400"
                >
                    {{ stats.passed_attempts }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ stats.non_passed_attempts }} refer / carryover / resit /
                    repeat
                </p>
            </div>

            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <p
                    class="text-xs font-medium tracking-wide text-slate-500 uppercase"
                >
                    Usable Result PINs
                </p>
                <p
                    class="mt-2 text-3xl font-bold text-slate-900 dark:text-white"
                >
                    {{ stats.active_pins }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Encrypted &amp; rate-limited
                </p>
            </div>
        </section>

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Link
                :href="academicSetup.url()"
                class="rounded-xl border border-slate-200 bg-white p-4 transition hover:border-emerald-600 dark:border-slate-800 dark:bg-slate-900"
            >
                <p class="text-sm font-semibold text-slate-900 dark:text-white">
                    Academic Setup
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Configure boards, programmes, grading modes &amp;
                    components.
                </p>
            </Link>
            <Link
                :href="examDietsIndex.url()"
                class="rounded-xl border border-slate-200 bg-white p-4 transition hover:border-emerald-600 dark:border-slate-800 dark:bg-slate-900"
            >
                <p class="text-sm font-semibold text-slate-900 dark:text-white">
                    Exam Diets
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Manage Regular &amp; Resit diets and control result release.
                </p>
            </Link>
            <Link
                :href="pinsIndex.url()"
                class="rounded-xl border border-slate-200 bg-white p-4 transition hover:border-emerald-600 dark:border-slate-800 dark:bg-slate-900"
            >
                <p class="text-sm font-semibold text-slate-900 dark:text-white">
                    PIN Distribution
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Bulk-generate PINs, reset, revoke, export CSV, or print
                    sheets.
                </p>
            </Link>
            <Link
                :href="studentsIndex.url()"
                class="rounded-xl border border-slate-200 bg-white p-4 transition hover:border-emerald-600 dark:border-slate-800 dark:bg-slate-900"
            >
                <p class="text-sm font-semibold text-slate-900 dark:text-white">
                    Student Profiles
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Review candidates and edit testimonial conduct &amp;
                    comments.
                </p>
            </Link>
        </section>

        <section>
            <h2
                class="mb-4 text-lg font-semibold text-slate-900 dark:text-white"
            >
                Regulatory Bodies &amp; Examination Datasets
            </h2>

            <div class="grid gap-5 md:grid-cols-3">
                <article
                    v-for="body in bodies"
                    :key="body.id"
                    class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <span
                                class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-bold text-white"
                                :style="{ backgroundColor: body.primary_color }"
                            >
                                {{ body.code }}
                            </span>
                            <h3
                                class="mt-2 text-base font-semibold text-slate-900 dark:text-white"
                            >
                                {{ body.name }}
                            </h3>
                        </div>
                        <img
                            v-if="body.seal_image_path"
                            :src="body.seal_image_path"
                            :alt="body.short_name"
                            class="h-12 w-12 shrink-0 rounded-lg border border-slate-100 bg-white object-contain p-1"
                        />
                    </div>

                    <dl
                        class="mt-5 grid grid-cols-3 gap-2 border-t border-slate-100 pt-4 text-center dark:border-slate-800"
                    >
                        <div>
                            <dt class="text-xs text-slate-500">Candidates</dt>
                            <dd
                                class="mt-0.5 text-lg font-bold text-slate-900 dark:text-white"
                            >
                                {{ body.students_count }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Passed</dt>
                            <dd
                                class="mt-0.5 text-lg font-bold text-emerald-700 dark:text-emerald-400"
                            >
                                {{ body.passed_count }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Diets</dt>
                            <dd
                                class="mt-0.5 text-lg font-bold text-slate-900 dark:text-white"
                            >
                                {{ body.exam_diets_count }}
                            </dd>
                        </div>
                    </dl>
                </article>
            </div>
        </section>
    </AdminLayout>
</template>
