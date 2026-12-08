<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index as documentsIndex } from '@/actions/App/Http/Controllers/Admin/OfficialDocumentController';
import type { InstitutionSettings } from '@/types';

type QualifyingBand = {
    min_cgpa: string;
    max_cgpa: string;
    classification: string;
    is_passing: boolean;
};

type PrintableQualifyingStatement = {
    id: number;
    verification_token: string;
    verification_url: string;
    qr_svg: string;
    issued_date: string;
    issued_date_ordinal: string;
    snapshot: {
        issued_date_display: string;
        issued_date_slash: string;
        institution?: InstitutionSettings;
        student: {
            matric_number: string;
            exam_number: string;
            full_name: string;
            passport_url: string | null;
        };
        program: {
            name: string;
            department_name: string;
            cadre_code: string;
        };
        qualifying: {
            exam_title: string;
            graduation_session: string;
            cgpa: string;
            scale_max: string;
            classification: string;
            is_passed: boolean;
            overall_status: string;
            remarks: string | null;
            grading_system_name: string;
            bands: QualifyingBand[];
        };
    };
};

defineProps<{
    documents: PrintableQualifyingStatement[];
}>();

const page = usePage<{ institution: InstitutionSettings }>();
const fallbackInstitution = computed(() => page.props.institution);

function instFor(doc: PrintableQualifyingStatement): InstitutionSettings {
    return doc.snapshot.institution ?? fallbackInstitution.value;
}

function triggerPrint() {
    window.print();
}
</script>

<template>
    <div
        class="min-h-screen bg-slate-200 px-3 py-4 text-slate-900 sm:px-6 sm:py-6 print:bg-white print:p-0"
    >
        <Head title="Print School Qualifying Statements" />

        <div
            class="mx-auto mb-4 flex w-full max-w-[210mm] flex-col gap-3 rounded-xl bg-white p-4 shadow-sm sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-5 sm:py-3 print:hidden"
        >
            <Link
                :href="documentsIndex.url({ query: { mode: 'qualifying' } })"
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
                    {{ documents.length }} Qualifying Statement(s) ready (A4
                    Portrait)
                </span>
                <button
                    type="button"
                    class="w-full rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 sm:w-auto"
                    @click="triggerPrint"
                >
                    Print A4 Statements
                </button>
            </div>
        </div>

        <div
            class="space-y-8 overflow-x-auto pb-4 print:space-y-0 print:overflow-visible print:pb-0"
        >
            <article
                v-for="doc in documents"
                :key="doc.id"
                class="statement-sheet relative mx-auto box-border flex h-[297mm] w-[210mm] shrink-0 flex-col justify-between bg-[#fcfdf9] p-[11mm] shadow-xl print:m-0 print:shadow-none"
            >
                <!-- Distinct College Emerald & Antique Gold Ornate Frame -->
                <div
                    class="pointer-events-none absolute inset-[5mm] border-[6px] border-[#064e3b]/85"
                    style="
                        background-image: repeating-linear-gradient(
                            135deg,
                            rgba(6, 78, 59, 0.05) 0px,
                            rgba(6, 78, 59, 0.05) 5px,
                            rgba(180, 83, 9, 0.05) 5px,
                            rgba(180, 83, 9, 0.05) 10px
                        );
                    "
                />
                <div
                    class="pointer-events-none absolute inset-[8.5mm] border-2 border-[#b45309]"
                />
                <div
                    class="pointer-events-none absolute inset-[10.5mm] border border-[#065f46]"
                />
                <!-- Decorative Corner Accents -->
                <div
                    class="pointer-events-none absolute top-[10.5mm] left-[10.5mm] h-7 w-7 border-t-4 border-l-4 border-[#064e3b]"
                />
                <div
                    class="pointer-events-none absolute top-[10.5mm] right-[10.5mm] h-7 w-7 border-t-4 border-r-4 border-[#064e3b]"
                />
                <div
                    class="pointer-events-none absolute bottom-[10.5mm] left-[10.5mm] h-7 w-7 border-b-4 border-l-4 border-[#064e3b]"
                />
                <div
                    class="pointer-events-none absolute right-[10.5mm] bottom-[10.5mm] h-7 w-7 border-r-4 border-b-4 border-[#064e3b]"
                />

                <!-- Circular Institution Watermark -->
                <img
                    :src="instFor(doc).logo_path"
                    alt=""
                    aria-hidden="true"
                    class="pointer-events-none absolute top-1/2 left-1/2 h-[105mm] w-[105mm] -translate-x-1/2 -translate-y-1/2 object-contain opacity-[0.08]"
                />

                <!-- Content Layer -->
                <div
                    class="relative z-10 flex flex-1 flex-col justify-between px-[8mm] py-[7mm]"
                >
                    <div>
                        <!-- Top Logos: Institution Logo + Nigerian Coat of Arms -->
                        <div class="flex items-center justify-center gap-6">
                            <img
                                :src="instFor(doc).logo_path"
                                :alt="instFor(doc).institution_short_name"
                                class="h-20 w-20 object-contain"
                            />
                            <img
                                src="/coat.png"
                                alt="Nigerian Coat of Arms"
                                class="h-20 w-24 object-contain"
                            />
                        </div>

                        <!-- Institution Header -->
                        <div
                            class="mt-2 border-b border-[#b45309]/40 pb-2 text-center"
                        >
                            <h1
                                class="font-display text-[21px] leading-tight font-extrabold tracking-wide text-[#064e3b] uppercase"
                            >
                                {{ instFor(doc).institution_name }}
                            </h1>
                            <p
                                class="mt-1 text-[11px] font-semibold tracking-wide text-[#92400e]"
                            >
                                ADDRESS: {{ instFor(doc).address }}
                            </p>
                        </div>

                        <!-- Title & Passport Row -->
                        <div
                            class="mt-5 flex items-start justify-between gap-5"
                        >
                            <div class="flex-1 pt-1 text-center">
                                <span
                                    class="inline-block rounded-full border border-[#b45309]/60 bg-[#fef3c7]/70 px-3.5 py-0.5 text-[10px] font-bold tracking-[0.18em] text-[#92400e] uppercase"
                                >
                                    Internal College Academic Record
                                </span>
                                <p
                                    class="mt-2 inline-block border-b-2 border-[#b45309]/70 px-6 pb-0.5 font-script text-[40px] leading-none text-[#064e3b]"
                                >
                                    Statement of Result
                                </p>
                                <p
                                    class="mt-2 font-display text-[13px] font-extrabold tracking-wide text-[#064e3b] uppercase"
                                >
                                    {{ doc.snapshot.qualifying.exam_title }}
                                </p>
                            </div>

                            <!-- Passport Box -->
                            <div
                                class="flex h-[34mm] w-[30mm] shrink-0 items-center justify-center overflow-hidden border-2 border-[#064e3b] bg-white p-0.5 shadow-xs"
                            >
                                <img
                                    v-if="doc.snapshot.student.passport_url"
                                    :src="doc.snapshot.student.passport_url"
                                    :alt="doc.snapshot.student.full_name"
                                    class="h-full w-full object-cover"
                                />
                                <span
                                    v-else
                                    class="px-2 text-center text-[9px] font-semibold text-slate-400 uppercase"
                                >
                                    Passport Photo
                                </span>
                            </div>
                        </div>

                        <!-- Candidate Metadata -->
                        <div class="mt-3 space-y-2 text-[13px]">
                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-48 shrink-0 font-bold text-[#064e3b] uppercase"
                                >
                                    Name of Candidate:
                                </span>
                                <span
                                    class="flex-1 border-b border-[#064e3b]/50 px-3 text-center font-certificate text-[25px] leading-tight font-bold text-[#064e3b] italic"
                                >
                                    {{ doc.snapshot.student.full_name }}
                                </span>
                            </div>

                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-48 shrink-0 font-bold text-[#064e3b] uppercase"
                                >
                                    Matriculation Number:
                                </span>
                                <span
                                    class="flex-1 border-b border-[#064e3b]/50 px-3 text-center font-certificate text-[18px] font-bold tracking-wider text-[#92400e] italic"
                                >
                                    {{ doc.snapshot.student.matric_number }}
                                </span>
                            </div>

                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-48 shrink-0 font-bold text-[#064e3b] uppercase"
                                >
                                    Programme of Study:
                                </span>
                                <span
                                    class="flex-1 border-b border-[#064e3b]/50 px-3 text-center font-certificate text-[18px] font-bold text-slate-900 italic"
                                >
                                    {{ doc.snapshot.program.name }}
                                </span>
                            </div>

                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-48 shrink-0 font-bold text-[#064e3b] uppercase"
                                >
                                    Department:
                                </span>
                                <span
                                    class="flex-1 border-b border-[#064e3b]/50 px-3 text-center font-certificate text-[18px] font-bold text-slate-900 italic"
                                >
                                    {{
                                        doc.snapshot.program.department_name.replace(
                                            /^Department of\s+/i,
                                            '',
                                        )
                                    }}
                                </span>
                            </div>

                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-48 shrink-0 font-bold text-[#064e3b] uppercase"
                                >
                                    Graduation Session:
                                </span>
                                <span
                                    class="flex-1 border-b border-[#064e3b]/50 px-3 text-center font-certificate text-[18px] font-semibold text-slate-900 italic"
                                >
                                    {{
                                        doc.snapshot.qualifying
                                            .graduation_session
                                    }}
                                </span>
                            </div>

                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-48 shrink-0 font-bold text-[#064e3b] uppercase"
                                >
                                    Date of Issue:
                                </span>
                                <span
                                    class="flex-1 border-b border-[#064e3b]/50 px-3 text-center font-certificate text-[18px] font-semibold text-slate-900 italic"
                                >
                                    {{ doc.snapshot.issued_date_display }}
                                </span>
                            </div>
                        </div>

                        <p
                            class="mt-5 text-center font-certificate text-[15px] leading-relaxed text-slate-800"
                        >
                            This is to certify that the candidate named above
                            satisfied the college curriculum requirements for
                            the above programme and attained the following
                            cumulative academic standing:
                        </p>

                        <!-- Official CGPA & Classification Table -->
                        <div class="mt-3">
                            <table
                                class="w-full border-collapse border-[1.5px] border-[#064e3b] text-[13px]"
                            >
                                <thead>
                                    <tr class="bg-[#064e3b] text-white">
                                        <th
                                            class="border border-[#064e3b] px-3 py-2 text-center font-bold uppercase"
                                        >
                                            Cumulative GPA (CGPA)
                                        </th>
                                        <th
                                            class="border border-[#064e3b] px-3 py-2 text-center font-bold uppercase"
                                        >
                                            Grade / Classification
                                        </th>
                                        <th
                                            class="border border-[#064e3b] px-3 py-2 text-center font-bold uppercase"
                                        >
                                            Overall Standing
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="bg-emerald-50/40">
                                        <td
                                            class="border border-[#064e3b] px-3 py-3 text-center text-[18px] font-extrabold text-[#064e3b]"
                                        >
                                            {{ doc.snapshot.qualifying.cgpa }}
                                            /
                                            {{
                                                doc.snapshot.qualifying
                                                    .scale_max
                                            }}
                                        </td>
                                        <td
                                            class="border border-[#064e3b] px-3 py-3 text-center text-[16px] font-extrabold tracking-wide text-[#92400e] uppercase"
                                        >
                                            {{
                                                doc.snapshot.qualifying
                                                    .classification
                                            }}
                                        </td>
                                        <td
                                            class="border border-[#064e3b] px-3 py-3 text-center text-[15px] font-bold text-[#064e3b] uppercase"
                                        >
                                            {{
                                                doc.snapshot.qualifying
                                                    .overall_status
                                            }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            <!-- Institutional Grading Scale Key -->
                            <div
                                v-if="doc.snapshot.qualifying.bands.length > 0"
                                class="mt-4 rounded border border-[#b45309]/50 bg-[#fefce8]/70 px-3 py-2"
                            >
                                <p
                                    class="text-center text-[10px] font-bold tracking-wider text-[#92400e] uppercase"
                                >
                                    Grading System Key ({{
                                        doc.snapshot.qualifying
                                            .grading_system_name
                                    }})
                                </p>
                                <div
                                    class="mt-1.5 flex flex-wrap justify-center gap-x-4 gap-y-1 text-[10.5px] text-slate-800"
                                >
                                    <span
                                        v-for="(band, idx) in doc.snapshot
                                            .qualifying.bands"
                                        :key="idx"
                                    >
                                        <strong class="text-[#064e3b]">{{
                                            band.classification
                                        }}</strong
                                        >: {{ band.min_cgpa }} –
                                        {{ band.max_cgpa }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <p
                            class="mt-4 text-center font-certificate text-[15px] font-semibold text-[#064e3b] italic"
                        >
                            Please accept our heartfelt congratulations on your
                            well-deserved success, and best wishes in your
                            future endeavours.
                        </p>
                    </div>

                    <!-- Footer: Blank Date Signed Line, Verification QR Code, Blank Provost Signature Line -->
                    <div class="mt-4 flex items-end justify-between gap-4">
                        <div class="w-44 pt-8 text-center">
                            <div class="h-6 border-b border-slate-800" />
                            <p
                                class="mt-1 text-[11px] font-bold tracking-wider text-slate-800 uppercase"
                            >
                                Examination Officer's Signature
                            </p>
                        </div>

                        <div class="flex flex-col items-center">
                            <div
                                class="h-[27mm] w-[27mm] bg-white"
                                v-html="doc.qr_svg"
                            />
                            <p
                                class="mt-0.5 font-mono text-[8px] text-slate-500"
                            >
                                {{ doc.verification_token }}
                            </p>
                        </div>

                        <div class="w-56 pt-8 text-center">
                            <div class="h-6 border-b border-slate-800" />
                            <p
                                class="mt-1 text-[11px] font-bold tracking-wide text-slate-800 uppercase"
                            >
                                Provost's Signature
                            </p>
                        </div>
                    </div>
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

    .statement-sheet {
        page-break-after: always;
        break-after: page;
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }

    .statement-sheet:last-child {
        page-break-after: auto;
        break-after: auto;
    }
}
</style>
