<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index as documentsIndex } from '@/actions/App/Http/Controllers/Admin/OfficialDocumentController';
import type { InstitutionSettings } from '@/types';

type PrintableAttestationLetter = {
    id: number;
    verification_token: string;
    verification_url: string;
    qr_svg: string;
    issued_date: string;
    issued_date_ordinal: string;
    snapshot: {
        reference_number?: string;
        issued_date_display: string;
        issued_date_slash: string;
        institution?: InstitutionSettings;
        student: {
            matric_number: string | null;
            exam_number: string;
            full_name: string;
            gender: string | null;
            entry_year: number | null;
            graduation_year: number | null;
            graduation_session: string | null;
            academic_record: string;
            conduct: string;
        };
        regulatory_body: {
            code: string;
            name: string;
            short_name: string;
        };
        program: {
            name: string;
            department_name: string;
            cadre_code: string;
        };
        attestation: {
            exam_period: string | null;
            status_label: string;
            signatory_title: string;
            validity_months: number;
            valid_until_date: string;
            valid_until_display: string;
        };
    };
};

defineProps<{
    documents: PrintableAttestationLetter[];
}>();

const page = usePage<{ institution: InstitutionSettings }>();
const fallbackInstitution = computed(() => page.props.institution);

function instFor(doc: PrintableAttestationLetter): InstitutionSettings {
    return doc.snapshot.institution ?? fallbackInstitution.value;
}

function identifierLabel(doc: PrintableAttestationLetter): string {
    const matric = doc.snapshot.student.matric_number?.trim();
    const exam = doc.snapshot.student.exam_number?.trim();

    if (matric && exam && matric !== exam) {
        return `Matriculation Number: ${matric} / Examination Number: ${exam}`;
    }

    if (matric) {
        return `Matriculation Number: ${matric}`;
    }

    return `Examination Number: ${exam}`;
}

function bodyDisplayName(doc: PrintableAttestationLetter): string {
    const { name, code } = doc.snapshot.regulatory_body;
    if (name && code) {
        return `${name} (${code})`;
    }

    return name || code || 'the relevant National Regulatory Body';
}

function departmentDisplay(doc: PrintableAttestationLetter): string {
    const raw = doc.snapshot.program.department_name?.trim() ?? '';
    if (!raw) {
        return '';
    }

    return /^Department of\s+/i.test(raw) ? raw : `Department of ${raw}`;
}

function completionPeriod(doc: PrintableAttestationLetter): string | null {
    const session = doc.snapshot.student.graduation_session?.trim();
    if (session) {
        return `${session} academic session`;
    }

    if (doc.snapshot.student.graduation_year) {
        return `${doc.snapshot.student.graduation_year} academic year`;
    }

    return null;
}

function pronounsFor(doc: PrintableAttestationLetter): {
    subject: string;
    subjectCapitalized: string;
    object: string;
    possessive: string;
} {
    const gender = doc.snapshot.student.gender?.trim().toLowerCase();
    if (gender === 'male') {
        return {
            subject: 'he',
            subjectCapitalized: 'He',
            object: 'him',
            possessive: 'his',
        };
    }

    if (gender === 'female') {
        return {
            subject: 'she',
            subjectCapitalized: 'She',
            object: 'her',
            possessive: 'her',
        };
    }

    return {
        subject: 'the candidate',
        subjectCapitalized: 'The candidate',
        object: 'the candidate',
        possessive: "the candidate's",
    };
}

function triggerPrint() {
    window.print();
}
</script>

<template>
    <div
        class="min-h-screen bg-slate-200 px-3 py-4 text-slate-900 sm:px-6 sm:py-6 print:bg-white print:p-0"
    >
        <Head title="Print Letters of Attestation" />

        <div
            class="mx-auto mb-4 flex w-full max-w-[210mm] flex-col gap-3 rounded-xl bg-white p-4 shadow-sm sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-5 sm:py-3 print:hidden"
        >
            <Link
                :href="documentsIndex.url({ query: { mode: 'attestation' } })"
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-center text-xs font-semibold text-slate-700 hover:bg-slate-50 sm:w-auto"
            >
                Back to Official Documents
            </Link>
            <div
                class="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center sm:gap-3"
            >
                <span
                    class="text-center text-xs font-medium text-slate-500 sm:text-left"
                >
                    {{ documents.length }} Letter(s) of Attestation ready (A4
                    Portrait)
                </span>
                <button
                    type="button"
                    class="w-full rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 sm:w-auto"
                    @click="triggerPrint"
                >
                    Print A4 Attestation Letters
                </button>
            </div>
        </div>

        <div
            class="space-y-8 overflow-x-auto pb-4 print:space-y-0 print:overflow-visible print:pb-0"
        >
            <article
                v-for="doc in documents"
                :key="doc.id"
                class="attestation-sheet relative mx-auto box-border flex h-[297mm] w-[210mm] shrink-0 flex-col justify-between bg-white px-[22mm] py-[18mm] text-slate-900 shadow-xl print:m-0 print:shadow-none"
            >
                <!-- Simple Formal Letterhead Page Border -->
                <div
                    class="pointer-events-none absolute inset-[9mm] border-[1.5px] border-[#064e3b]/80"
                />
                <div
                    class="pointer-events-none absolute inset-[11mm] border border-[#b45309]/50"
                />

                <!-- Subtle Institutional Watermark -->
                <img
                    :src="instFor(doc).logo_path"
                    alt=""
                    aria-hidden="true"
                    class="pointer-events-none absolute top-1/2 left-1/2 h-[105mm] w-[105mm] -translate-x-1/2 -translate-y-1/2 object-contain opacity-[0.045]"
                />

                <div class="relative z-10 flex flex-1 flex-col justify-between">
                    <!-- Official Institutional Letterhead -->
                    <div>
                        <header class="text-center">
                            <div class="flex items-center justify-center gap-4">
                                <img
                                    :src="instFor(doc).logo_path"
                                    :alt="instFor(doc).institution_short_name"
                                    class="h-18 w-18 object-contain"
                                />
                            </div>
                            <h1
                                class="mt-2 font-display text-[19px] leading-snug font-extrabold tracking-wide text-[#064e3b] uppercase"
                            >
                                {{ instFor(doc).institution_name }}
                            </h1>
                            <p
                                class="mt-1 text-[11px] font-medium text-slate-700"
                            >
                                {{ instFor(doc).address }}
                            </p>
                            <p
                                v-if="
                                    instFor(doc).email ||
                                    instFor(doc).phone ||
                                    instFor(doc).website
                                "
                                class="mt-0.5 text-[10.5px] text-slate-600"
                            >
                                <span v-if="instFor(doc).phone">
                                    Tel: {{ instFor(doc).phone }}
                                </span>
                                <span
                                    v-if="
                                        instFor(doc).phone &&
                                        (instFor(doc).email ||
                                            instFor(doc).website)
                                    "
                                >
                                    &nbsp;&bull;&nbsp;
                                </span>
                                <span v-if="instFor(doc).email">
                                    Email: {{ instFor(doc).email }}
                                </span>
                                <span
                                    v-if="
                                        instFor(doc).email &&
                                        instFor(doc).website
                                    "
                                >
                                    &nbsp;&bull;&nbsp;
                                </span>
                                <span v-if="instFor(doc).website">
                                    {{ instFor(doc).website }}
                                </span>
                            </p>

                            <div class="mt-3 space-y-0.5">
                                <div class="h-[2px] w-full bg-[#064e3b]" />
                                <div class="h-[0.75px] w-full bg-[#b45309]" />
                            </div>

                            <p
                                class="mt-1.5 text-[10px] font-bold tracking-[0.22em] text-[#064e3b] uppercase"
                            >
                                Office of the Provost
                            </p>
                        </header>

                        <!-- Date Row (Reference Number intentionally encoded only in QR verification record) -->
                        <div class="mt-7 flex justify-end text-[13px]">
                            <p class="font-medium text-slate-800">
                                <span class="font-semibold text-slate-900"
                                    >Date:</span
                                >
                                {{ doc.snapshot.issued_date_display }}
                            </p>
                        </div>

                        <!-- Salutation -->
                        <div class="mt-6">
                            <p
                                class="text-[13.5px] font-bold tracking-wide text-slate-900 uppercase"
                            >
                                TO WHOM IT MAY CONCERN
                            </p>
                        </div>

                        <!-- Subject Heading -->
                        <div class="mt-5 text-center">
                            <h2
                                class="inline-block border-b-[1.5px] border-slate-900 pb-0.5 text-[13.5px] leading-snug font-extrabold tracking-wide text-slate-900 uppercase"
                            >
                                LETTER OF ATTESTATION — CONFIRMATION OF
                                COMPLETION (AWAITING NATIONAL BOARD RESULT /
                                CERTIFICATE)
                            </h2>
                        </div>

                        <!-- Formal Body -->
                        <div
                            class="mt-6 space-y-4 text-justify text-[13.5px] leading-[1.8] text-slate-800"
                        >
                            <p>
                                This is to formally certify that
                                <strong class="text-slate-950 uppercase">{{
                                    doc.snapshot.student.full_name
                                }}</strong>
                                (<strong class="text-slate-900">{{
                                    identifierLabel(doc)
                                }}</strong
                                >) was a bona fide student of
                                <strong class="text-slate-950">{{
                                    instFor(doc).institution_name
                                }}</strong
                                ><template v-if="departmentDisplay(doc)"
                                    >, in the
                                    <strong class="text-slate-950">{{
                                        departmentDisplay(doc)
                                    }}</strong></template
                                >, where {{ pronounsFor(doc).subject }} duly
                                completed the prescribed course of training in
                                <strong class="text-slate-950">{{
                                    doc.snapshot.program.name
                                }}</strong
                                ><template v-if="completionPeriod(doc)">
                                    ({{ completionPeriod(doc) }})</template
                                >.
                            </p>

                            <p>
                                We confirm that the above-named graduate has
                                fulfilled all institutional academic
                                requirements and sat for the National Professional
                                Examination conducted by the
                                <strong class="text-slate-950">{{
                                    bodyDisplayName(doc)
                                }}</strong
                                ><template
                                    v-if="doc.snapshot.attestation.exam_period"
                                >
                                    ({{
                                        doc.snapshot.attestation.exam_period
                                    }})</template
                                >.
                                {{ pronounsFor(doc).subjectCapitalized }} is
                                currently awaiting the release of the official
                                examination result and/or statutory certificate
                                from the regulatory body.
                            </p>

                            <p>
                                During {{ pronounsFor(doc).possessive }} period
                                of study at this institution,
                                {{ pronounsFor(doc).possessive }} academic
                                record (<strong class="text-slate-950">{{
                                    doc.snapshot.student.academic_record
                                }}</strong
                                >) and conduct (<strong class="text-slate-950">{{
                                    doc.snapshot.student.conduct
                                }}</strong
                                >) were found to be satisfactory. Any courtesy,
                                provisional consideration, or assistance
                                accorded to {{ pronounsFor(doc).object }} for
                                employment or official purposes pending the
                                release of {{ pronounsFor(doc).possessive }}
                                statutory credentials will be greatly
                                appreciated.
                            </p>

                            <p>
                                Please note that this attestation is valid for
                                <strong class="text-slate-950"
                                    >six ({{
                                        doc.snapshot.attestation
                                            .validity_months
                                    }}) months</strong
                                >
                                from the date of issue (until
                                <strong class="text-slate-950">{{
                                    doc.snapshot.attestation.valid_until_display
                                }}</strong
                                >) and does not replace the statutory
                                certificate or license issued by the regulatory
                                body. The authenticity, validity status, and
                                official reference record of this attestation
                                may be independently verified by scanning the QR
                                code below.
                            </p>
                        </div>
                    </div>

                    <!-- Signatory Block & Verification QR Code -->
                    <footer class="mt-10 pt-4">
                        <div class="flex items-end justify-between gap-8">
                            <!-- Left: Provost Signatory & Official Stamp Area -->
                            <div class="w-64">
                                <p class="text-[13px] text-slate-800">
                                    Yours faithfully,
                                </p>

                                <div
                                    class="mt-12 border-b border-slate-900"
                                />
                                <p
                                    class="mt-1.5 text-[13px] font-bold tracking-wide text-slate-950 uppercase"
                                >
                                    {{
                                        doc.snapshot.attestation.signatory_title
                                    }}
                                </p>
                                <p class="text-[11px] text-slate-600">
                                    {{ instFor(doc).institution_name }}
                                </p>
                                <p
                                    class="mt-3 text-[10px] font-semibold tracking-wider text-slate-400 uppercase"
                                >
                                    [ Official Stamp / Seal ]
                                </p>
                            </div>

                            <!-- Right: QR Verification Signature (Reference Number encoded only in QR record) -->
                            <div class="flex flex-col items-center">
                                <div
                                    class="rounded border border-slate-200 bg-white p-1.5"
                                >
                                    <div
                                        class="h-[28mm] w-[28mm]"
                                        v-html="doc.qr_svg"
                                    />
                                </div>
                                <p
                                    class="mt-1.5 text-center text-[9.5px] font-semibold tracking-wide text-slate-600 uppercase"
                                >
                                    Scan to Verify Authenticity
                                </p>
                            </div>
                        </div>
                    </footer>
                </div>
            </article>
        </div>
    </div>
</template>

<style scoped>
@media print {
    @page {
        size: A4 portrait;
        margin: 0;
    }

    .attestation-sheet {
        page-break-after: always;
        break-after: page;
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }

    .attestation-sheet:last-child {
        page-break-after: auto;
        break-after: auto;
    }
}
</style>
