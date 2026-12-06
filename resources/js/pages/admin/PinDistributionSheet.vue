<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index as pinsIndex } from '@/actions/App/Http/Controllers/Admin/ResultPinController';
import type { InstitutionSettings } from '@/types';

const page = usePage<{ institution: InstitutionSettings }>();
const institution = computed(() => page.props.institution);

defineProps<{
    diet: {
        id: number;
        title: string;
        exam_year: number;
        regulatory_body?: { code: string; name: string };
    } | null;
    pins: {
        sn: number;
        exam_number: string;
        full_name: string;
        exam_diet_title: string;
        pin_code: string;
        batch_reference: string | null;
    }[];
}>();

function printPage() {
    window.print();
}
</script>

<template>
    <div
        class="min-h-screen bg-white px-4 py-5 text-slate-900 sm:p-6 print:p-0"
    >
        <Head title="PIN Distribution Sheet" />

        <div class="mx-auto max-w-5xl">
            <div
                class="mb-6 flex flex-col gap-3 border-b border-slate-300 pb-4 sm:flex-row sm:items-center sm:justify-between print:hidden"
            >
                <Link
                    :href="pinsIndex.url()"
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-center text-xs font-semibold text-slate-700 sm:w-auto"
                >
                    Back to PIN Management
                </Link>
                <button
                    type="button"
                    class="w-full rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white sm:w-auto"
                    @click="printPage"
                >
                    Print PIN Sheet
                </button>
            </div>

            <div class="mb-6 text-center">
                <h1 class="text-lg font-bold uppercase">
                    {{ institution.institution_name }}
                </h1>
                <p class="text-sm font-semibold text-slate-700">
                    Confidential Student Result PIN Distribution Sheet
                </p>
                <p v-if="diet" class="mt-1 text-xs text-slate-600">
                    {{ diet.regulatory_body?.name }} — {{ diet.title }} ({{
                        diet.exam_year
                    }})
                </p>
            </div>

            <div class="overflow-x-auto">
                <table
                    class="w-full border-collapse border border-slate-400 text-left text-xs"
                >
                    <thead>
                        <tr class="bg-slate-100">
                            <th class="border border-slate-400 px-2.5 py-1.5">
                                S/N
                            </th>
                            <th class="border border-slate-400 px-2.5 py-1.5">
                                Exam Number
                            </th>
                            <th class="border border-slate-400 px-2.5 py-1.5">
                                Candidate Name
                            </th>
                            <th class="border border-slate-400 px-2.5 py-1.5">
                                Exam Diet
                            </th>
                            <th class="border border-slate-400 px-2.5 py-1.5">
                                Result PIN
                            </th>
                            <th class="border border-slate-400 px-2.5 py-1.5">
                                Batch Ref
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in pins" :key="row.sn">
                            <td class="border border-slate-300 px-2.5 py-1.5">
                                {{ row.sn }}
                            </td>
                            <td
                                class="border border-slate-300 px-2.5 py-1.5 font-semibold"
                            >
                                {{ row.exam_number }}
                            </td>
                            <td class="border border-slate-300 px-2.5 py-1.5">
                                {{ row.full_name }}
                            </td>
                            <td class="border border-slate-300 px-2.5 py-1.5">
                                {{ row.exam_diet_title }}
                            </td>
                            <td
                                class="border border-slate-300 px-2.5 py-1.5 font-mono font-bold"
                            >
                                {{ row.pin_code }}
                            </td>
                            <td class="border border-slate-300 px-2.5 py-1.5">
                                {{ row.batch_reference ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
