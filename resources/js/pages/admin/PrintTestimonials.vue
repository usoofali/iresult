<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index as documentsIndex } from '@/actions/App/Http/Controllers/Admin/OfficialDocumentController';
import type { InstitutionSettings } from '@/types';

type PrintableTestimonial = {
    id: number;
    verification_token: string;
    verification_url: string;
    qr_svg: string;
    issued_date: string;
    snapshot: {
        issued_date_slash: string;
        institution?: InstitutionSettings;
        student: {
            exam_number: string;
            full_name: string;
            entry_year: number | null;
            graduation_year: number | null;
            academic_record: string;
            conduct: string;
            testimonial_comment: string;
        };
        program: {
            name: string;
        };
        exam_diet: {
            exam_year: number;
        };
    };
};

defineProps<{
    documents: PrintableTestimonial[];
}>();

const page = usePage<{ institution: InstitutionSettings }>();
const fallbackInstitution = computed(() => page.props.institution);

function instFor(doc: PrintableTestimonial): InstitutionSettings {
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
        <Head title="Print Official Testimonials" />

        <div
            class="mx-auto mb-4 flex w-full max-w-[297mm] flex-col gap-3 rounded-xl bg-white p-4 shadow-sm sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-5 sm:py-3 print:hidden"
        >
            <Link
                :href="documentsIndex.url()"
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
                    {{ documents.length }} Testimonial(s) ready (A4 Landscape)
                </span>
                <button
                    type="button"
                    class="w-full rounded-lg bg-amber-700 px-4 py-2 text-xs font-semibold text-white hover:bg-amber-800 sm:w-auto"
                    @click="triggerPrint"
                >
                    Print A4 Testimonials
                </button>
            </div>
        </div>

        <div
            class="space-y-8 overflow-x-auto pb-4 print:space-y-0 print:overflow-visible print:pb-0"
        >
            <article
                v-for="doc in documents"
                :key="doc.id"
                class="testimonial-sheet relative mx-auto box-border flex h-[210mm] w-[297mm] shrink-0 flex-col justify-between overflow-hidden bg-[#f8f9f5] p-[12mm] shadow-xl print:m-0 print:shadow-none"
            >
                <!-- Geometric Green / Red Frame -->
                <div
                    class="pointer-events-none absolute inset-[4mm] border-[6px] border-[#1f3b2c]"
                />
                <div
                    class="pointer-events-none absolute inset-[8mm] rounded-2xl border-2 border-[#b91c1c]"
                />
                <!-- Top-left corner diagonal accent -->
                <div
                    class="pointer-events-none absolute -top-10 -left-10 h-44 w-44 rotate-45 bg-[#1f3b2c]"
                />
                <div
                    class="pointer-events-none absolute -top-6 -left-6 h-32 w-32 rotate-45 border-4 border-[#b91c1c] bg-[#b91c1c]/85"
                />
                <!-- Bottom-right corner diagonal accent -->
                <div
                    class="pointer-events-none absolute -right-10 -bottom-10 h-44 w-44 rotate-45 bg-[#1f3b2c]"
                />
                <div
                    class="pointer-events-none absolute -right-6 -bottom-6 h-32 w-32 rotate-45 border-4 border-[#b91c1c] bg-[#b91c1c]/85"
                />

                <!-- Circular Institution Watermark -->
                <img
                    :src="instFor(doc).logo_path"
                    alt=""
                    aria-hidden="true"
                    class="pointer-events-none absolute top-1/2 left-1/2 h-[95mm] w-[95mm] -translate-x-1/2 -translate-y-1/2 object-contain opacity-[0.09]"
                />

                <!-- Content -->
                <div
                    class="relative z-10 flex flex-1 flex-col justify-between px-[16mm] py-[7mm]"
                >
                    <!-- Header -->
                    <div class="flex items-center gap-6">
                        <img
                            :src="instFor(doc).logo_path"
                            :alt="instFor(doc).institution_short_name"
                            class="h-24 w-24 shrink-0 rounded-full bg-white object-contain p-1 shadow-xs"
                        />
                        <div class="flex-1 text-center">
                            <h1
                                class="font-display text-[25px] leading-tight font-extrabold tracking-wide text-[#1e3a5f] uppercase"
                            >
                                {{ instFor(doc).institution_name }}
                            </h1>
                            <p
                                class="mt-1 text-[12px] font-semibold tracking-wide text-[#991b1b]"
                            >
                                ADDRESS: {{ instFor(doc).address }}
                            </p>
                        </div>
                        <div class="w-24 shrink-0" />
                    </div>

                    <!-- Title & Body -->
                    <div class="mx-auto w-full max-w-[235mm] text-center">
                        <h2
                            class="inline-block border-b-2 border-[#991b1b]/50 px-12 pb-1 font-script text-[58px] leading-none text-[#991b1b]"
                        >
                            Testimonial
                        </h2>

                        <div
                            class="mt-4 space-y-2 font-certificate text-[17px] text-slate-900"
                        >
                            <p class="font-medium tracking-wide">
                                This is to certify that
                            </p>

                            <p
                                class="mx-auto max-w-[185mm] border-b border-slate-700 pb-0.5 text-[24px] font-bold tracking-wide text-[#1f3b2c] italic"
                            >
                                {{ doc.snapshot.student.full_name }}
                            </p>

                            <p class="flex items-baseline justify-center gap-3">
                                <span class="font-medium"
                                    >With Examination Number:</span
                                >
                                <span
                                    class="min-w-[85mm] border-b border-slate-700 px-3 text-[20px] font-bold tracking-wider text-[#991b1b] italic"
                                >
                                    {{ doc.snapshot.student.exam_number }}
                                </span>
                            </p>

                            <p class="pt-0.5 font-medium">
                                having duly completed the prescribed course of
                                study, sat for and passed the
                            </p>

                            <p class="flex items-baseline justify-center gap-3">
                                <span class="font-medium"
                                    >Final Qualifying Examination in:</span
                                >
                                <span
                                    class="min-w-[125mm] border-b border-slate-700 px-4 text-[20px] font-bold text-[#1e3a5f] italic"
                                >
                                    {{ doc.snapshot.program.name }}
                                </span>
                            </p>

                            <p
                                class="flex items-baseline justify-center gap-4 pt-0.5"
                            >
                                <span class="font-medium"
                                    >During the period from</span
                                >
                                <span
                                    class="min-w-[30mm] border-b border-slate-700 px-2 text-[19px] font-bold text-[#1e3a5f] italic"
                                >
                                    {{
                                        doc.snapshot.student.entry_year ??
                                        doc.snapshot.exam_diet.exam_year - 3
                                    }}
                                </span>
                                <span class="font-medium">to</span>
                                <span
                                    class="min-w-[30mm] border-b border-slate-700 px-2 text-[19px] font-bold text-[#1e3a5f] italic"
                                >
                                    {{
                                        doc.snapshot.student.graduation_year ??
                                        doc.snapshot.exam_diet.exam_year
                                    }}
                                </span>
                            </p>

                            <p class="pt-0.5 font-medium">
                                Throughout this period of study, the candidate
                                was found to possess the following qualities:
                            </p>
                        </div>

                        <!-- Centered Evaluation Block with Centered Remark Values -->
                        <div
                            class="mx-auto mt-3.5 w-[135mm] space-y-2 font-certificate text-[17px]"
                        >
                            <div
                                class="flex items-baseline justify-center gap-4"
                            >
                                <span
                                    class="w-44 shrink-0 text-left font-semibold text-slate-900"
                                >
                                    1. Academic Record:
                                </span>
                                <span
                                    class="flex-1 border-b border-slate-700 px-4 text-center text-[19px] font-bold text-[#1e3a5f] italic"
                                >
                                    {{ doc.snapshot.student.academic_record }}
                                </span>
                            </div>
                            <div
                                class="flex items-baseline justify-center gap-4"
                            >
                                <span
                                    class="w-44 shrink-0 text-left font-semibold text-slate-900"
                                >
                                    2. Conduct:
                                </span>
                                <span
                                    class="flex-1 border-b border-slate-700 px-4 text-center text-[19px] font-bold text-[#1e3a5f] italic"
                                >
                                    {{ doc.snapshot.student.conduct }}
                                </span>
                            </div>
                            <div
                                class="flex items-baseline justify-center gap-4"
                            >
                                <span
                                    class="w-44 shrink-0 text-left font-semibold text-slate-900"
                                >
                                    3. Comment:
                                </span>
                                <span
                                    class="flex-1 border-b border-slate-700 px-4 text-center text-[19px] font-bold text-[#1e3a5f] italic"
                                >
                                    {{
                                        doc.snapshot.student.testimonial_comment
                                    }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Footer: Date, QR Code, Blank Provost Signature Line (for wet-ink signature) -->
                    <div class="mt-3 flex items-end justify-between gap-6">
                        <div class="w-56 text-center">
                            <p
                                class="border-b border-slate-800 pb-0.5 font-certificate text-[17px] font-semibold text-[#1e3a5f] italic"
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
                                class="h-[27mm] w-[27mm] bg-white"
                                v-html="doc.qr_svg"
                            />
                            <p
                                class="mt-0.5 font-mono text-[8px] text-slate-500"
                            >
                                {{ doc.verification_token }}
                            </p>
                        </div>

                        <div class="w-60 pt-8 text-center">
                            <div class="h-6 border-b border-slate-800" />
                            <p
                                class="mt-1 text-[11px] font-bold tracking-wider text-slate-800 uppercase"
                            >
                                Provost's Signature
                            </p>
                            <p
                                class="mt-0.5 text-[10px] font-semibold text-slate-700 italic"
                            >
                                Any alteration renders this document invalid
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
        size: auto;
        margin: 0;
    }

    .testimonial-sheet {
        page-break-after: always;
        break-after: page;
    }

    .testimonial-sheet:last-child {
        page-break-after: auto;
        break-after: auto;
    }
}
</style>
