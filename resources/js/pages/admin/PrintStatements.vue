<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import CoatOfArms from '@/components/CoatOfArms.vue';
import { index as documentsIndex } from '@/actions/App/Http/Controllers/Admin/OfficialDocumentController';

type PrintableStatement = {
    id: number;
    verification_token: string;
    verification_url: string;
    qr_svg: string;
    issued_date: string;
    issued_date_ordinal: string;
    snapshot: {
        issued_date_display: string;
        issued_date_slash: string;
        student: {
            exam_number: string;
            full_name: string;
            passport_url: string | null;
        };
        regulatory_body: {
            code: string;
            name: string;
            short_name: string;
            default_exam_title: string | null;
        };
        program: {
            name: string;
            department_name: string;
            cadre_code: string;
            grading_mode: string;
            statement_columns_config: {
                labels?: Record<string, string>;
                show_total_percentage?: boolean;
                show_attempt_badge?: boolean;
            } | null;
        };
        exam_diet: {
            title: string;
            exam_year: number;
        };
        attempt: {
            attempt_number: number;
            attempt_ordinal: string;
            total_pct: number | null;
            overall_status: string;
        };
        components: {
            code: string;
            title: string;
            credit_unit: number | null;
            raw_score: number | null;
            grade: string | null;
            status: string;
            custom_remark: string;
        }[];
    };
};

defineProps<{
    documents: PrintableStatement[];
}>();

function labelForComponent(
    doc: PrintableStatement,
    code: string,
    title: string,
): string {
    const customLabel =
        doc.snapshot.program.statement_columns_config?.labels?.[code];
    if (customLabel) {
        return customLabel;
    }

    return title ? title.toUpperCase() : code;
}

function marksDisplay(
    doc: PrintableStatement,
    comp: PrintableStatement['snapshot']['components'][number],
): string {
    if (doc.snapshot.program.grading_mode === 'scored_graded_courses') {
        const score =
            comp.raw_score !== null ? String(Math.round(comp.raw_score)) : '—';

        return comp.grade ? `${score} (${comp.grade})` : score;
    }

    if (comp.raw_score !== null) {
        return comp.raw_score.toFixed(2);
    }

    return comp.status;
}

function triggerPrint() {
    window.print();
}
</script>

<template>
    <div
        class="min-h-screen bg-slate-200 py-6 text-slate-900 print:bg-white print:py-0"
    >
        <Head title="Print Statements of Result" />

        <div
            class="mx-auto mb-4 flex max-w-[210mm] items-center justify-between rounded-xl bg-white px-5 py-3 shadow-sm print:hidden"
        >
            <Link
                :href="documentsIndex.url()"
                class="rounded-lg border border-slate-300 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
                Back to Official Documents
            </Link>
            <div class="flex items-center gap-3">
                <span class="text-xs font-medium text-slate-500">
                    {{ documents.length }} Statement(s) ready (A4 Portrait)
                </span>
                <button
                    type="button"
                    class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
                    @click="triggerPrint"
                >
                    Print A4 Statements
                </button>
            </div>
        </div>

        <div class="space-y-8 print:space-y-0">
            <article
                v-for="doc in documents"
                :key="doc.id"
                class="statement-sheet relative mx-auto box-border flex h-[297mm] w-[210mm] flex-col justify-between bg-[#faf9f5] p-[11mm] shadow-xl print:m-0 print:shadow-none"
            >
                <!-- Ornate Outer Frame matching statement.jpg -->
                <div
                    class="pointer-events-none absolute inset-[5mm] border-[6px] border-[#64748b]/40"
                    style="
                        background-image: repeating-linear-gradient(
                            45deg,
                            rgba(127, 29, 29, 0.06) 0px,
                            rgba(127, 29, 29, 0.06) 4px,
                            rgba(30, 58, 138, 0.06) 4px,
                            rgba(30, 58, 138, 0.06) 8px
                        );
                    "
                />
                <div
                    class="pointer-events-none absolute inset-[9mm] border-2 border-[#7f1d1d]"
                />
                <div
                    class="pointer-events-none absolute inset-[10.5mm] border border-[#334155]"
                />

                <!-- Circular School Watermark -->
                <img
                    src="/images/school-logo.png"
                    alt=""
                    aria-hidden="true"
                    class="pointer-events-none absolute top-1/2 left-1/2 h-[105mm] w-[105mm] -translate-x-1/2 -translate-y-1/2 object-contain opacity-[0.09]"
                />

                <!-- Content Layer -->
                <div
                    class="relative z-10 flex flex-1 flex-col justify-between px-[8mm] py-[7mm]"
                >
                    <div>
                        <!-- Top Logos: School Logo + Nigerian Coat of Arms -->
                        <div class="flex items-center justify-center gap-6">
                            <img
                                src="/images/school-logo.png"
                                alt="School Logo"
                                class="h-20 w-20 object-contain"
                            />
                            <CoatOfArms />
                        </div>

                        <!-- Institution Header -->
                        <div class="mt-2 text-center">
                            <h1
                                class="font-sans text-[22px] leading-tight font-black tracking-tight text-[#1e3a5f] uppercase"
                            >
                                Community School of Health
                                <br />
                                Technology Gusau
                            </h1>
                            <p
                                class="mt-1 text-[11px] font-semibold text-[#7f1d1d]"
                            >
                                ADDRESS: No. 004, Janyau Along Gidan Dawa Road,
                                <br />
                                Gusau, Zamfara State
                            </p>
                        </div>

                        <!-- Title & Passport Row -->
                        <div
                            class="mt-2 flex items-start justify-between gap-4"
                        >
                            <div class="flex-1 pt-2 text-center">
                                <p
                                    class="border-b border-[#991b1b]/60 pb-0.5 font-serif text-[25px] text-[#991b1b] italic"
                                >
                                    Student Statement of Result
                                </p>
                                <p
                                    class="mt-2 text-[13px] font-extrabold tracking-wide text-[#1e293b] uppercase"
                                >
                                    {{
                                        doc.snapshot.regulatory_body
                                            .default_exam_title ||
                                        doc.snapshot.exam_diet.title
                                    }}
                                </p>
                            </div>

                            <!-- Passport Box -->
                            <div
                                class="flex h-[34mm] w-[30mm] shrink-0 items-center justify-center overflow-hidden border border-slate-700 bg-white/90"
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
                                    class="w-44 shrink-0 font-bold text-slate-800 uppercase"
                                >
                                    Name of Candidate
                                </span>
                                <span
                                    class="flex-1 border-b border-slate-700 px-2 font-serif text-[16px] font-semibold text-[#1e3a5f] italic"
                                >
                                    {{ doc.snapshot.student.full_name }}
                                </span>
                            </div>

                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-44 shrink-0 font-bold text-slate-800 uppercase"
                                >
                                    Candidates Number:
                                </span>
                                <span
                                    class="flex-1 border-b border-slate-700 px-2 font-serif text-[15px] font-bold text-[#991b1b] italic"
                                >
                                    {{ doc.snapshot.student.exam_number }}
                                </span>
                            </div>

                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-44 shrink-0 font-bold text-slate-800 uppercase"
                                >
                                    Date of Issued:
                                </span>
                                <span
                                    class="flex-1 border-b border-slate-700 px-2 font-serif text-[15px] font-semibold text-[#1e3a5f] italic"
                                >
                                    {{ doc.snapshot.issued_date_display }}
                                </span>
                            </div>

                            <div class="flex items-baseline gap-2">
                                <span
                                    class="w-44 shrink-0 font-bold text-slate-800 uppercase"
                                >
                                    Department:
                                </span>
                                <span
                                    class="flex-1 border-b border-slate-700 px-2 font-serif text-[15px] font-semibold text-[#1e3a5f] italic"
                                >
                                    {{
                                        doc.snapshot.program.department_name.replace(
                                            /^Department of\s+/i,
                                            '',
                                        )
                                    }}
                                </span>
                            </div>
                        </div>

                        <!-- Official Results Table -->
                        <div class="mt-5">
                            <table
                                class="w-full border-collapse border-[1.5px] border-slate-800 text-[13px]"
                            >
                                <thead>
                                    <tr class="bg-slate-200/70">
                                        <th
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold uppercase"
                                        >
                                            Subject
                                        </th>
                                        <th
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold uppercase"
                                        >
                                            Marks
                                        </th>
                                        <th
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold uppercase"
                                        >
                                            Remarks
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="comp in doc.snapshot.components"
                                        :key="comp.code"
                                    >
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 font-bold text-slate-900 uppercase"
                                        >
                                            {{
                                                labelForComponent(
                                                    doc,
                                                    comp.code,
                                                    comp.title,
                                                )
                                            }}
                                            <span
                                                v-if="comp.credit_unit"
                                                class="text-[11px] font-normal"
                                            >
                                                ({{ comp.credit_unit }} CU)
                                            </span>
                                        </td>
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold text-slate-900"
                                        >
                                            {{ marksDisplay(doc, comp) }}
                                        </td>
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold text-slate-900 uppercase"
                                        >
                                            {{ comp.custom_remark }}
                                        </td>
                                    </tr>

                                    <tr
                                        v-if="
                                            doc.snapshot.attempt.total_pct !==
                                            null
                                        "
                                        class="bg-slate-100/80"
                                    >
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 font-bold text-slate-900 uppercase"
                                        >
                                            Total Percentage
                                        </td>
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold text-slate-900"
                                        >
                                            {{
                                                doc.snapshot.attempt.total_pct.toFixed(
                                                    2,
                                                )
                                            }}
                                        </td>
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold text-slate-900 uppercase"
                                        >
                                            PASS
                                        </td>
                                    </tr>

                                    <tr class="bg-slate-100/80">
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 font-bold text-slate-900 uppercase"
                                        >
                                            Overall Result
                                        </td>
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold text-slate-900 uppercase"
                                        >
                                            {{
                                                doc.snapshot.attempt
                                                    .overall_status
                                            }}
                                        </td>
                                        <td
                                            class="border border-slate-800 px-3 py-1.5 text-center font-bold text-slate-900 uppercase"
                                        >
                                            {{
                                                doc.snapshot.attempt
                                                    .overall_status
                                            }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            <div class="mt-2 flex justify-end">
                                <p
                                    class="font-serif text-[16px] font-bold text-[#1e293b] italic"
                                >
                                    {{ doc.snapshot.attempt.attempt_ordinal }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Footer: Date, Verification QR Code, Provost Stamp & Signature -->
                    <div class="mt-4 flex items-end justify-between gap-4">
                        <div class="w-44 text-center">
                            <p
                                class="border-b border-slate-800 pb-0.5 font-serif text-[14px] text-[#1e3a5f] italic"
                            >
                                {{ doc.issued_date }}
                            </p>
                            <p
                                class="mt-1 text-[11px] font-bold tracking-wider text-slate-800 uppercase"
                            >
                                Date
                            </p>
                        </div>

                        <div class="flex flex-col items-center">
                            <div
                                class="h-[24mm] w-[24mm] border border-slate-300 bg-white p-0.5"
                                v-html="doc.qr_svg"
                            />
                            <p
                                class="mt-0.5 font-mono text-[8px] text-slate-500"
                            >
                                {{ doc.verification_token }}
                            </p>
                        </div>

                        <div class="relative w-56 pt-6 text-center">
                            <div
                                class="mx-auto mb-1 border-2 border-[#1e3a5f]/70 px-2 py-1 text-[9px] leading-tight font-extrabold text-[#1e3a5f]/80 uppercase"
                            >
                                Community School of Health
                                <br />
                                Technology Gusau
                                <br />
                                <span class="text-[8px] tracking-widest"
                                    >PROVOST</span
                                >
                            </div>
                            <img
                                src="/images/provost-signature.png"
                                alt="Provost Signature"
                                class="pointer-events-none mx-auto -mt-8 h-12 object-contain"
                            />
                            <p
                                class="border-t border-slate-800 pt-1 text-[11px] font-bold tracking-wide text-slate-800 uppercase"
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
    }

    .statement-sheet:last-child {
        page-break-after: auto;
        break-after: auto;
    }
}
</style>
