<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { logout } from '@/actions/App/Http/Controllers/Student/StudentResultController';
import type { InstitutionSettings } from '@/types';

const page = usePage<{ institution: InstitutionSettings }>();
const institution = computed(() => page.props.institution);

type ComponentItem = {
    id: number;
    code: string;
    title: string;
    component_type: string;
    max_score: number | null;
    weight_pct: number | null;
    credit_unit: number | null;
    raw_score: number | null;
    weighted_pct: number | null;
    grade: string | null;
    status: string;
    custom_remark: string | null;
};

type SlipPayload = {
    student: {
        id: number;
        exam_number: string;
        full_name: string;
        gender: string | null;
        passport_url: string | null;
    };
    regulatory_body: {
        code: string;
        name: string;
        short_name: string;
        seal_image_path: string | null;
        primary_color: string;
    };
    program: {
        name: string;
        department_name: string;
        cadre_code: string;
        grading_mode:
            | 'weighted_components'
            | 'scored_graded_courses'
            | 'status_only_courses';
    };
    exam_diet: {
        id: number;
        title: string;
        exam_year: number;
        exam_period: string | null;
        exam_type: string;
    };
    attempt: {
        id: number;
        attempt_number: number;
        sub_total: number | null;
        sub_total_pct: number | null;
        total_pct: number | null;
        overall_status: string;
        overall_remark: string | null;
        referred_or_carryover_items: string | null;
        is_passed: boolean;
    };
    components: ComponentItem[];
};

const props = defineProps<{
    slip: SlipPayload;
}>();

const paperComponents = computed(() =>
    props.slip.components.filter((c) => c.component_type === 'paper'),
);

const nonPaperComponents = computed(() =>
    props.slip.components.filter((c) => c.component_type !== 'paper'),
);

const attemptOrdinal = computed(() => {
    const num = props.slip.attempt.attempt_number;
    const mod100 = num % 100;
    if (mod100 >= 11 && mod100 <= 13) {
        return `${num}th Attempt`;
    }
    const suffix =
        num % 10 === 1
            ? 'st'
            : num % 10 === 2
              ? 'nd'
              : num % 10 === 3
                ? 'rd'
                : 'th';

    return `${num}${suffix} Attempt`;
});

const bannerStyle = computed(() => {
    if (props.slip.attempt.is_passed) {
        return 'border-emerald-300 bg-emerald-50 text-emerald-900';
    }
    if (
        ['REFER', 'CARRY OVER', 'RESIT'].includes(
            props.slip.attempt.overall_status.toUpperCase(),
        )
    ) {
        return 'border-amber-300 bg-amber-50 text-amber-900';
    }
    return 'border-red-300 bg-red-50 text-red-900';
});

function statusBadgeClass(status: string): string {
    const upper = status.toUpperCase();
    if (['PASS', 'CREDIT', 'DISTINCTION'].includes(upper)) {
        return 'bg-emerald-100 text-emerald-800';
    }
    if (['REFER', 'RESIT', 'CARRY OVER'].includes(upper)) {
        return 'bg-amber-100 text-amber-800';
    }
    return 'bg-red-100 text-red-800';
}

function printSlip() {
    window.print();
}
</script>

<template>
    <div
        class="min-h-screen bg-slate-100 px-3 py-6 text-slate-900 sm:px-6 print:bg-white print:p-0"
    >
        <Head :title="`Result Notification — ${slip.student.exam_number}`" />

        <div
            class="mx-auto max-w-4xl rounded-2xl border border-slate-200 bg-white p-5 shadow-md sm:p-8 print:max-w-none print:rounded-none print:border-0 print:p-4 print:shadow-none"
        >
            <!-- Letterhead -->
            <div
                class="flex flex-col items-center justify-between gap-4 border-b-4 pb-4 text-center sm:flex-row sm:text-left print:flex-row print:text-left"
                :style="{ borderColor: slip.regulatory_body.primary_color }"
            >
                <img
                    :src="institution.logo_path"
                    :alt="institution.institution_short_name"
                    class="h-20 w-20 shrink-0 object-contain"
                />

                <div class="flex-1 text-center">
                    <h1
                        class="font-display text-lg font-extrabold tracking-wide uppercase sm:text-xl"
                        :style="{ color: slip.regulatory_body.primary_color }"
                    >
                        {{ institution.institution_name }}
                    </h1>
                    <p class="mt-0.5 text-xs text-slate-600">
                        {{ institution.address }}
                    </p>
                    <p
                        class="mt-1 text-xs font-bold tracking-wide text-slate-800 uppercase"
                    >
                        {{ slip.program.department_name }}
                    </p>
                </div>

                <img
                    v-if="slip.regulatory_body.seal_image_path"
                    :src="slip.regulatory_body.seal_image_path"
                    :alt="slip.regulatory_body.short_name"
                    class="h-20 w-20 shrink-0 object-contain"
                />
            </div>

            <div class="my-5 text-center">
                <h2
                    class="font-display text-base font-bold tracking-wider text-slate-900 uppercase sm:text-lg"
                >
                    Online Result Notification Slip
                </h2>
                <p class="mt-1 text-xs font-semibold text-slate-600">
                    {{ slip.regulatory_body.name }} ({{
                        slip.regulatory_body.short_name
                    }}) — {{ slip.exam_diet.title }}
                </p>
                <p class="mt-1 text-[11px] text-slate-500 italic">
                    Issued for candidate reference only. Official Statements of
                    Result and Testimonials are issued exclusively by
                    Examination Management.
                </p>
            </div>

            <!-- Status Banner -->
            <div
                class="mb-5 rounded-lg border px-4 py-3 text-center text-sm"
                :class="bannerStyle"
            >
                <template v-if="slip.attempt.is_passed">
                    <p class="font-bold">
                        Congratulations, {{ slip.student.full_name }}!
                    </p>
                    <p class="mt-0.5 text-xs">
                        You have successfully passed the
                        {{ slip.program.name }} examination with an overall
                        grade of
                        <strong>{{ slip.attempt.overall_status }}</strong>.
                    </p>
                </template>
                <template v-else-if="slip.attempt.referred_or_carryover_items">
                    <p>
                        <strong
                            >Notice ({{ slip.attempt.overall_status }}):</strong
                        >
                        Outstanding requirement(s):
                        <strong>{{
                            slip.attempt.referred_or_carryover_items
                        }}</strong
                        >. Please consult your Head of Department for further
                        guidance.
                    </p>
                </template>
                <template v-else>
                    <p>
                        <strong>Notice:</strong> Your overall result status is
                        <strong>{{ slip.attempt.overall_status }}</strong>.
                        Please consult your Head of Department for further
                        guidance.
                    </p>
                </template>
            </div>

            <!-- Candidate Metadata -->
            <div
                class="mb-5 flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4 sm:flex-row sm:items-center print:flex-row print:items-center"
            >
                <div
                    class="grid flex-1 gap-2.5 text-xs sm:grid-cols-2 print:grid-cols-2"
                >
                    <div>
                        <span class="font-semibold text-slate-500"
                            >Candidate Name:</span
                        >
                        <span class="ml-1.5 font-bold text-slate-900">{{
                            slip.student.full_name
                        }}</span>
                    </div>
                    <div>
                        <span class="font-semibold text-slate-500"
                            >Examination / Index Number:</span
                        >
                        <span class="ml-1.5 font-bold text-slate-900">{{
                            slip.student.exam_number
                        }}</span>
                    </div>
                    <div v-if="slip.student.gender">
                        <span class="font-semibold text-slate-500"
                            >Gender:</span
                        >
                        <span class="ml-1.5 font-bold text-slate-900">{{
                            slip.student.gender
                        }}</span>
                    </div>
                    <div>
                        <span class="font-semibold text-slate-500"
                            >Programme:</span
                        >
                        <span class="ml-1.5 font-bold text-slate-900">
                            {{ slip.program.name }} ({{
                                slip.program.cadre_code
                            }})
                        </span>
                    </div>
                    <div>
                        <span class="font-semibold text-slate-500"
                            >Examination Diet:</span
                        >
                        <span class="ml-1.5 font-bold text-slate-900">
                            {{
                                slip.exam_diet.exam_period ??
                                slip.exam_diet.exam_year
                            }}
                            ({{ slip.exam_diet.exam_type.toUpperCase() }})
                        </span>
                    </div>
                    <div
                        v-if="
                            slip.program.grading_mode === 'weighted_components'
                        "
                    >
                        <span class="font-semibold text-slate-500"
                            >Attempt:</span
                        >
                        <span class="ml-1.5 font-bold text-slate-900">{{
                            attemptOrdinal
                        }}</span>
                    </div>
                </div>

                <img
                    v-if="slip.student.passport_url"
                    :src="slip.student.passport_url"
                    :alt="slip.student.full_name"
                    class="h-24 w-24 shrink-0 rounded-lg border border-slate-300 bg-white object-cover"
                />
            </div>

            <!-- Breakdown Table: Weighted Components (CHPRBN / MLSCN etc.) -->
            <div
                v-if="slip.program.grading_mode === 'weighted_components'"
                class="mb-5 overflow-x-auto"
            >
                <table
                    class="w-full border-collapse border border-slate-300 text-xs"
                >
                    <thead>
                        <tr class="bg-slate-100 text-slate-700">
                            <th
                                class="border border-slate-300 px-3 py-2 text-left"
                            >
                                Paper / Component
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Score Obtained
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Weight (%)
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Remark
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="comp in paperComponents" :key="comp.id">
                            <td
                                class="border border-slate-300 px-3 py-2 font-semibold"
                            >
                                {{ comp.code }} — {{ comp.title }}
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                {{ comp.raw_score?.toFixed(2) ?? '—' }}
                                <span v-if="comp.max_score">
                                    / {{ comp.max_score }}</span
                                >
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                —
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                <span
                                    class="rounded-full px-2.5 py-0.5 font-bold"
                                    :class="statusBadgeClass(comp.status)"
                                >
                                    {{ comp.custom_remark ?? comp.status }}
                                </span>
                            </td>
                        </tr>

                        <tr
                            v-if="slip.attempt.sub_total !== null"
                            class="bg-slate-50 font-semibold"
                        >
                            <td class="border border-slate-300 px-3 py-2">
                                Sub-Total (Theory Papers)
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                {{ slip.attempt.sub_total.toFixed(0) }} / 300
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                {{ slip.attempt.sub_total_pct?.toFixed(2) }}%
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                —
                            </td>
                        </tr>

                        <tr v-for="comp in nonPaperComponents" :key="comp.id">
                            <td
                                class="border border-slate-300 px-3 py-2 font-semibold"
                            >
                                {{ comp.code }} — {{ comp.title }}
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                {{ comp.raw_score?.toFixed(2) ?? '—' }}
                                <span v-if="comp.max_score">
                                    / {{ comp.max_score }}</span
                                >
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                {{
                                    comp.weighted_pct !== null
                                        ? `${comp.weighted_pct.toFixed(2)}%`
                                        : '—'
                                }}
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                <span
                                    class="rounded-full px-2.5 py-0.5 font-bold"
                                    :class="statusBadgeClass(comp.status)"
                                >
                                    {{ comp.custom_remark ?? comp.status }}
                                </span>
                            </td>
                        </tr>

                        <tr
                            v-if="slip.attempt.total_pct !== null"
                            class="bg-slate-100 font-bold"
                        >
                            <td class="border border-slate-300 px-3 py-2">
                                Total Final Percentage
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                —
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center text-sm"
                            >
                                {{ slip.attempt.total_pct.toFixed(2) }}%
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                <span
                                    class="rounded-full px-2.5 py-0.5 font-bold"
                                    :class="
                                        statusBadgeClass(
                                            slip.attempt.overall_status,
                                        )
                                    "
                                >
                                    {{ slip.attempt.overall_status }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Breakdown Table: Scored & Graded Courses (HRORBN) -->
            <div
                v-else-if="
                    slip.program.grading_mode === 'scored_graded_courses'
                "
                class="mb-5 overflow-x-auto"
            >
                <table
                    class="w-full border-collapse border border-slate-300 text-xs"
                >
                    <thead>
                        <tr class="bg-slate-100 text-slate-700">
                            <th
                                class="border border-slate-300 px-3 py-2 text-left"
                            >
                                Course Code
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-left"
                            >
                                Course Title
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Credit Unit
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Score
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Grade
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Remark
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="comp in slip.components" :key="comp.id">
                            <td
                                class="border border-slate-300 px-3 py-2 font-semibold"
                            >
                                {{ comp.code }}
                            </td>
                            <td class="border border-slate-300 px-3 py-2">
                                {{ comp.title }}
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                {{ comp.credit_unit ?? '—' }}
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                {{ comp.raw_score ?? '—' }}
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center font-bold"
                            >
                                {{ comp.grade ?? '—' }}
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                <span
                                    class="rounded-full px-2.5 py-0.5 font-bold"
                                    :class="statusBadgeClass(comp.status)"
                                >
                                    {{ comp.custom_remark ?? comp.status }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Breakdown Table: Status-Only Courses (PCN) -->
            <div v-else class="mb-5 overflow-x-auto">
                <table
                    class="w-full border-collapse border border-slate-300 text-xs"
                >
                    <thead>
                        <tr class="bg-slate-100 text-slate-700">
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Subject Code
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-left"
                            >
                                Subject Description
                            </th>
                            <th
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                Subject Result / Status
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="comp in slip.components" :key="comp.id">
                            <td
                                class="border border-slate-300 px-3 py-2 text-center font-semibold"
                            >
                                {{ comp.code }}
                            </td>
                            <td class="border border-slate-300 px-3 py-2">
                                {{ comp.title }}
                            </td>
                            <td
                                class="border border-slate-300 px-3 py-2 text-center"
                            >
                                <span
                                    class="rounded-full px-2.5 py-0.5 font-bold"
                                    :class="statusBadgeClass(comp.status)"
                                >
                                    {{ comp.status }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Summary Box -->
            <div
                class="mb-6 grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs sm:grid-cols-3"
            >
                <div>
                    <p class="font-semibold text-slate-500">Overall Status</p>
                    <span
                        class="mt-1 inline-block rounded-full px-3 py-0.5 font-bold"
                        :class="statusBadgeClass(slip.attempt.overall_status)"
                    >
                        {{ slip.attempt.overall_status }}
                    </span>
                </div>
                <div>
                    <p class="font-semibold text-slate-500">
                        Outstanding Requirement(s)
                    </p>
                    <p class="mt-1 font-bold text-slate-900">
                        {{ slip.attempt.referred_or_carryover_items ?? 'None' }}
                    </p>
                </div>
                <div>
                    <p class="font-semibold text-slate-500">Official Remark</p>
                    <p class="mt-1 font-bold text-slate-900">
                        {{
                            slip.attempt.overall_remark ??
                            slip.attempt.overall_status
                        }}
                    </p>
                </div>
            </div>

            <!-- Signatures -->
            <div
                class="mt-8 flex flex-col items-center justify-between gap-6 border-t border-slate-200 pt-6 sm:flex-row print:flex-row"
            >
                <div class="w-56 text-center">
                    <div class="h-10 border-b border-dashed border-slate-400" />
                    <p class="mt-1.5 text-xs font-bold text-slate-700">
                        Head of Department
                    </p>
                </div>

                <div class="w-56 text-center">
                    <img
                        src="/images/provost-signature.png"
                        alt="Provost Signature"
                        class="mx-auto h-12 object-contain"
                    />
                    <p
                        class="mt-1 border-t border-slate-400 pt-1 text-xs font-bold text-slate-700"
                    >
                        Provost / Registrar
                    </p>
                </div>
            </div>

            <!-- Actions -->
            <div class="mt-8 flex flex-wrap gap-3 print:hidden">
                <button
                    type="button"
                    class="flex-1 rounded-lg bg-sky-700 px-4 py-2.5 text-xs font-semibold text-white hover:bg-sky-800"
                    @click="printSlip"
                >
                    Print Notification Slip
                </button>
                <Link
                    :href="logout()"
                    method="post"
                    as="button"
                    class="flex-1 rounded-lg bg-slate-700 px-4 py-2.5 text-xs font-semibold text-white hover:bg-slate-800"
                >
                    Check Another Result / Logout
                </Link>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media print {
    @page {
        size: A4 portrait;
        margin: 15mm;
    }
}
</style>
