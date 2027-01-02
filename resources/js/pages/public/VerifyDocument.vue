<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ToastViewport from '@/components/ToastViewport.vue';
import { index as verifyIndex } from '@/routes/verify';
import type { InstitutionSettings } from '@/types';

const page = usePage<{ institution: InstitutionSettings }>();
const institution = computed(() => page.props.institution);

type DocumentSnapshot = {
    reference_number?: string;
    issued_date_display: string;
    institution?: InstitutionSettings;
    student: {
        matric_number?: string;
        exam_number: string;
        full_name: string;
        passport_url: string | null;
        entry_year?: number | null;
        graduation_year?: number | null;
        graduation_session?: string | null;
        academic_record?: string;
        conduct?: string;
        testimonial_comment?: string;
    };
    regulatory_body?: {
        code: string;
        name: string;
        short_name: string;
        seal_image_path: string | null;
    };
    program: {
        name: string;
        department_name: string;
        cadre_code: string;
        grading_mode?: string;
    };
    exam_diet?: {
        title: string;
        exam_year: number;
    };
    attempt?: {
        attempt_ordinal: string;
        total_pct: number | null;
        overall_status: string;
    };
    components?: {
        code: string;
        title: string;
        raw_score: number | null;
        grade: string | null;
        status: string;
        custom_remark: string;
    }[];
    qualifying?: {
        exam_title: string;
        graduation_session: string;
        cgpa: string;
        scale_max: string;
        classification: string;
        overall_status: string;
        grading_system_name: string;
    };
    attestation?: {
        exam_period: string | null;
        status_label: string;
        signatory_title: string;
        validity_months: number;
        valid_until_date: string;
        valid_until_display: string;
    };
};

const props = defineProps<{
    verified: boolean;
    searched?: boolean;
    document: {
        document_type:
            | 'statement'
            | 'testimonial'
            | 'school_qualifying'
            | 'attestation';
        verification_token: string;
        issued_date: string;
        printed_count: number;
        passport_url?: string | null;
        is_expired?: boolean;
        valid_until?: string | null;
        snapshot: DocumentSnapshot;
    } | null;
}>();

const lookupToken = ref(props.document?.verification_token ?? '');

const resolvedPassportUrl = computed(
    () =>
        props.document?.passport_url ??
        props.document?.snapshot.student.passport_url ??
        null,
);

function submitLookup() {
    const trimmed = lookupToken.value.trim();
    if (trimmed === '') {
        return;
    }

    router.get(verifyIndex.url({ query: { token: trimmed } }));
}
</script>

<template>
    <div
        class="min-h-screen bg-slate-50 px-4 py-10 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <Head
            :title="`Document Verification — ${institution.institution_short_name}`"
        />

        <div class="mx-auto max-w-2xl space-y-6">
            <div class="text-center">
                <img
                    :src="
                        document?.snapshot.institution?.logo_path ??
                        institution.logo_path
                    "
                    :alt="
                        document?.snapshot.institution
                            ?.institution_short_name ??
                        institution.institution_short_name
                    "
                    class="mx-auto mb-3 h-16 w-16 rounded-full bg-white object-contain p-1 shadow-xs"
                />
                <h1
                    class="text-lg font-bold text-emerald-900 uppercase dark:text-emerald-300"
                >
                    {{
                        document?.snapshot.institution?.institution_name ??
                        institution.institution_name
                    }}
                </h1>
                <p class="text-xs text-slate-500">
                    Official Document Authenticity Verification
                </p>
            </div>

            <!-- Token Lookup Form -->
            <form
                class="flex gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                @submit.prevent="submitLookup"
            >
                <input
                    v-model="lookupToken"
                    type="text"
                    required
                    placeholder="Enter verification token (e.g. 01K...)"
                    class="flex-1 rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs uppercase outline-none focus:border-emerald-700 dark:border-slate-700 dark:bg-slate-800"
                />
                <button
                    type="submit"
                    class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
                >
                    Verify
                </button>
            </form>

            <div
                v-if="searched === false"
                class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-600 shadow-xs dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400"
            >
                Scan the QR code printed on an official Statement of Result or
                Testimonial, or enter its verification token above to confirm
                authenticity.
            </div>

            <div
                v-else-if="!verified || !document"
                class="rounded-2xl border border-red-300 bg-red-50 p-8 text-center shadow-sm dark:border-red-800 dark:bg-red-950/40"
            >
                <p class="text-lg font-bold text-red-800 dark:text-red-300">
                    Invalid or Unrecognized Verification Token
                </p>
                <p class="mt-2 text-sm text-red-700 dark:text-red-400">
                    No official Statement of Result or Testimonial matches this
                    QR verification token. Please verify directly with the
                    Examination Office.
                </p>
            </div>

            <div
                v-else
                class="rounded-2xl border border-emerald-300 bg-white p-6 shadow-sm sm:p-8 dark:border-emerald-800 dark:bg-slate-900"
            >
                <div
                    class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3"
                    :class="
                        document.document_type === 'attestation' &&
                        document.is_expired
                            ? 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40'
                            : 'border-emerald-200 bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/40'
                    "
                >
                    <div>
                        <p
                            class="text-sm font-bold"
                            :class="
                                document.document_type === 'attestation' &&
                                document.is_expired
                                    ? 'text-amber-900 dark:text-amber-200'
                                    : 'text-emerald-900 dark:text-emerald-200'
                            "
                        >
                            {{
                                document.document_type === 'attestation' &&
                                document.is_expired
                                    ? 'Authentic Document — Validity Window Expired'
                                    : 'Authentic Official Document Verified'
                            }}
                        </p>
                        <p
                            class="text-xs"
                            :class="
                                document.document_type === 'attestation' &&
                                document.is_expired
                                    ? 'text-amber-800 dark:text-amber-300'
                                    : 'text-emerald-800 dark:text-emerald-300'
                            "
                        >
                            {{
                                document.document_type === 'statement'
                                    ? 'Official Statement of Result'
                                    : document.document_type ===
                                        'school_qualifying'
                                      ? 'School Qualifying Examinations Result'
                                      : document.document_type === 'attestation'
                                        ? 'Official Letter of Attestation (To Whom It May Concern)'
                                        : 'Official School Testimonial'
                            }}
                            • Token:
                            <code>{{ document.verification_token }}</code>
                        </p>
                    </div>
                    <span
                        class="rounded-full px-3 py-1 text-xs font-bold text-white"
                        :class="
                            document.document_type === 'attestation' &&
                            document.is_expired
                                ? 'bg-amber-700'
                                : 'bg-emerald-700'
                        "
                    >
                        {{
                            document.document_type === 'attestation' &&
                            document.is_expired
                                ? 'EXPIRED'
                                : 'VERIFIED'
                        }}
                    </span>
                </div>

                <div
                    v-if="
                        document.document_type === 'attestation' &&
                        document.is_expired
                    "
                    class="mb-5 rounded-xl border border-amber-300 bg-amber-50/70 px-4 py-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
                >
                    This Letter of Attestation was validly issued on
                    <strong>{{ document.issued_date }}</strong
                    >, but its 6-month validity window expired on
                    <strong>{{
                        document.valid_until ??
                        document.snapshot.attestation?.valid_until_display
                    }}</strong
                    >. Please request a freshly issued attestation letter or the
                    candidate's statutory certificate.
                </div>

                <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                    <div
                        v-if="resolvedPassportUrl"
                        class="shrink-0 overflow-hidden rounded-xl border-2 border-emerald-200 bg-slate-50 p-1 shadow-xs dark:border-emerald-800"
                    >
                        <img
                            :src="resolvedPassportUrl"
                            :alt="document.snapshot.student.full_name"
                            class="h-28 w-24 rounded-lg object-cover"
                        />
                    </div>
                    <dl class="grid flex-1 gap-2 text-xs sm:grid-cols-2">
                        <div>
                            <dt class="text-slate-500">Candidate Name</dt>
                            <dd class="font-bold">
                                {{ document.snapshot.student.full_name }}
                            </dd>
                        </div>
                        <div
                            v-if="
                                document.document_type === 'attestation' &&
                                document.snapshot.reference_number
                            "
                        >
                            <dt class="text-slate-500">
                                Official Reference Number
                            </dt>
                            <dd class="font-mono font-bold text-emerald-800 dark:text-emerald-300">
                                {{ document.snapshot.reference_number }}
                            </dd>
                        </div>
                        <div
                            v-if="
                                document.document_type ===
                                    'school_qualifying' ||
                                (document.document_type === 'attestation' &&
                                    document.snapshot.student.matric_number)
                            "
                        >
                            <dt class="text-slate-500">Matriculation Number</dt>
                            <dd class="font-bold">
                                {{
                                    document.snapshot.student.matric_number ||
                                    document.snapshot.student.exam_number
                                }}
                            </dd>
                        </div>
                        <div v-else>
                            <dt class="text-slate-500">Exam Number</dt>
                            <dd class="font-bold">
                                {{ document.snapshot.student.exam_number }}
                            </dd>
                        </div>
                        <div
                            v-if="
                                document.document_type === 'school_qualifying'
                            "
                        >
                            <dt class="text-slate-500">Graduation Session</dt>
                            <dd class="font-semibold">
                                {{
                                    document.snapshot.qualifying
                                        ?.graduation_session
                                }}
                            </dd>
                        </div>
                        <div v-else-if="document.snapshot.regulatory_body">
                            <dt class="text-slate-500">Regulatory Body</dt>
                            <dd class="font-semibold">
                                {{ document.snapshot.regulatory_body.name }} ({{
                                    document.snapshot.regulatory_body
                                        .short_name
                                }})
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Programme</dt>
                            <dd class="font-semibold">
                                {{ document.snapshot.program.name }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Date Issued</dt>
                            <dd class="font-semibold">
                                {{ document.issued_date }}
                            </dd>
                        </div>
                        <div v-if="document.document_type === 'attestation'">
                            <dt class="text-slate-500">Valid Until</dt>
                            <dd
                                class="font-bold"
                                :class="
                                    document.is_expired
                                        ? 'text-amber-700 dark:text-amber-400'
                                        : 'text-emerald-700 dark:text-emerald-400'
                                "
                            >
                                {{
                                    document.valid_until ??
                                    document.snapshot.attestation
                                        ?.valid_until_display
                                }}
                                (6 months)
                            </dd>
                        </div>
                        <div v-else>
                            <dt class="text-slate-500">Overall Result</dt>
                            <dd class="font-bold text-emerald-700">
                                {{
                                    document.document_type ===
                                    'school_qualifying'
                                        ? `${document.snapshot.qualifying?.classification} (CGPA ${document.snapshot.qualifying?.cgpa} / ${document.snapshot.qualifying?.scale_max})`
                                        : document.snapshot.attempt
                                              ?.overall_status
                                }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div
                    v-if="
                        document.document_type === 'attestation' &&
                        document.snapshot.attestation
                    "
                    class="mt-6 grid gap-3 rounded-xl bg-slate-50 p-4 text-xs sm:grid-cols-2 dark:bg-slate-800/60"
                >
                    <div class="sm:col-span-2">
                        <p class="text-slate-500">Attestation Status</p>
                        <p
                            class="text-sm font-bold text-emerald-800 dark:text-emerald-300"
                        >
                            {{ document.snapshot.attestation.status_label }}
                        </p>
                    </div>
                    <div>
                        <p class="text-slate-500">Department</p>
                        <p class="font-semibold">
                            {{ document.snapshot.program.department_name }}
                        </p>
                    </div>
                    <div>
                        <p class="text-slate-500">Exam Period / Session</p>
                        <p class="font-semibold">
                            {{
                                document.snapshot.attestation.exam_period ??
                                document.snapshot.student.graduation_session ??
                                '—'
                            }}
                        </p>
                    </div>
                    <div>
                        <p class="text-slate-500">Authorised Signatory</p>
                        <p class="font-semibold">
                            {{ document.snapshot.attestation.signatory_title }}
                        </p>
                    </div>
                    <div>
                        <p class="text-slate-500">Conduct / Academic Record</p>
                        <p class="font-semibold">
                            {{ document.snapshot.student.conduct ?? 'Good' }} /
                            {{
                                document.snapshot.student.academic_record ??
                                'Good'
                            }}
                        </p>
                    </div>
                </div>

                <div
                    v-else-if="
                        document.document_type === 'school_qualifying' &&
                        document.snapshot.qualifying
                    "
                    class="mt-6 grid gap-3 rounded-xl bg-slate-50 p-4 text-xs sm:grid-cols-3 dark:bg-slate-800/60"
                >
                    <div>
                        <p class="text-slate-500">Cumulative GPA (CGPA)</p>
                        <p
                            class="text-base font-bold text-emerald-800 dark:text-emerald-300"
                        >
                            {{ document.snapshot.qualifying.cgpa }} /
                            {{ document.snapshot.qualifying.scale_max }}
                        </p>
                    </div>
                    <div>
                        <p class="text-slate-500">Grade Classification</p>
                        <p class="text-base font-bold uppercase">
                            {{ document.snapshot.qualifying.classification }}
                        </p>
                    </div>
                    <div>
                        <p class="text-slate-500">Grading System</p>
                        <p class="font-semibold">
                            {{
                                document.snapshot.qualifying.grading_system_name
                            }}
                        </p>
                    </div>
                </div>

                <div
                    v-else-if="document.document_type === 'statement'"
                    class="mt-6 overflow-x-auto"
                >
                    <table
                        class="w-full border-collapse border border-slate-200 text-xs dark:border-slate-700"
                    >
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-800">
                                <th
                                    class="border border-slate-200 px-3 py-2 text-left dark:border-slate-700"
                                >
                                    Component
                                </th>
                                <th
                                    class="border border-slate-200 px-3 py-2 text-center dark:border-slate-700"
                                >
                                    Marks / Grade
                                </th>
                                <th
                                    class="border border-slate-200 px-3 py-2 text-center dark:border-slate-700"
                                >
                                    Remark
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="comp in document.snapshot.components"
                                :key="comp.code"
                            >
                                <td
                                    class="border border-slate-200 px-3 py-1.5 font-medium dark:border-slate-700"
                                >
                                    {{ comp.title || comp.code }}
                                </td>
                                <td
                                    class="border border-slate-200 px-3 py-1.5 text-center dark:border-slate-700"
                                >
                                    {{
                                        comp.raw_score !== null
                                            ? comp.raw_score.toFixed(2)
                                            : comp.status
                                    }}
                                    <span v-if="comp.grade"
                                        >({{ comp.grade }})</span
                                    >
                                </td>
                                <td
                                    class="border border-slate-200 px-3 py-1.5 text-center font-semibold dark:border-slate-700"
                                >
                                    {{ comp.custom_remark }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-else
                    class="mt-6 grid gap-3 rounded-xl bg-slate-50 p-4 text-xs sm:grid-cols-3 dark:bg-slate-800/60"
                >
                    <div>
                        <p class="text-slate-500">1. Academic Record</p>
                        <p class="font-bold">
                            {{ document.snapshot.student.academic_record }}
                        </p>
                    </div>
                    <div>
                        <p class="text-slate-500">2. Conduct</p>
                        <p class="font-bold">
                            {{ document.snapshot.student.conduct }}
                        </p>
                    </div>
                    <div>
                        <p class="text-slate-500">3. Comment</p>
                        <p class="font-bold">
                            {{ document.snapshot.student.testimonial_comment }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <ToastViewport />
    </div>
</template>
