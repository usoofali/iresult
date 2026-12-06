<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import {
    exportCsv,
    generate as generatePins,
    index as pinsIndex,
    printSheet,
    reset as resetPin,
    revoke as revokePin,
} from '@/actions/App/Http/Controllers/Admin/ResultPinController';
import AdminLayout from '@/layouts/AdminLayout.vue';

type PinRow = {
    id: number;
    student_id: number;
    exam_number: string;
    full_name: string;
    program_code: string;
    exam_diet_id: number;
    exam_diet_title: string;
    pin_code: string;
    batch_reference: string | null;
    status: string;
    usage_count: number;
    max_uses: number | null;
};

type PaginatedPins = {
    data: PinRow[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
};

type DietOption = {
    id: number;
    title: string;
    exam_year: number;
    exam_type: string;
    regulatory_body?: { code: string };
};

const props = defineProps<{
    pins: PaginatedPins;
    diets: DietOption[];
    filters: {
        exam_diet_id: number | null;
        status: string | null;
        search: string | null;
    };
    statuses: { value: string; label: string }[];
}>();

const generateForm = useForm({
    exam_diet_id: props.diets[0]?.id ?? '',
    pin_length: 5,
    only_missing: true,
    max_uses: '' as string | number,
});

const filterState = ref({
    exam_diet_id: props.filters.exam_diet_id ?? '',
    status: props.filters.status ?? '',
    search: props.filters.search ?? '',
});

const revealedPinIds = ref<Record<number, boolean>>({});

function toggleReveal(id: number) {
    revealedPinIds.value[id] = !revealedPinIds.value[id];
}

function submitGenerate() {
    generateForm.post(generatePins.url(), {
        preserveScroll: true,
    });
}

function applyFilters() {
    router.get(
        pinsIndex.url(),
        {
            exam_diet_id: filterState.value.exam_diet_id || undefined,
            status: filterState.value.status || undefined,
            search: filterState.value.search || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function handleReset(pinId: number) {
    router.post(
        resetPin.url(pinId),
        { pin_length: 5 },
        { preserveScroll: true },
    );
}

function handleRevoke(pinId: number) {
    router.post(revokePin.url(pinId), {}, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout
        title="Result PIN Management"
        subtitle="Generate, search, reset, revoke, export, and print student result-checking PINs securely inside the Admin Portal."
    >
        <Head title="Result PIN Management" />

        <template #actions>
            <a
                :href="
                    exportCsv.url({
                        query: {
                            exam_diet_id: filterState.exam_diet_id || undefined,
                            status: filterState.status || undefined,
                        },
                    })
                "
                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
            >
                Export CSV
            </a>
            <Link
                :href="
                    printSheet.url({
                        query: {
                            exam_diet_id: filterState.exam_diet_id || undefined,
                        },
                    })
                "
                class="rounded-lg bg-emerald-800 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-900"
            >
                Print Distribution Sheet
            </Link>
        </template>

        <!-- Bulk Generate Card -->
        <section
            class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900"
        >
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                Bulk Generate PINs for Exam Diet
            </h2>
            <form
                class="mt-4 grid gap-4 sm:grid-cols-4"
                @submit.prevent="submitGenerate"
            >
                <div class="sm:col-span-2">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Exam Diet
                    </label>
                    <select
                        v-model="generateForm.exam_diet_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option
                            v-for="diet in diets"
                            :key="diet.id"
                            :value="diet.id"
                        >
                            {{ diet.regulatory_body?.code }}
                            {{ diet.exam_year }} — {{ diet.title }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        PIN Digits (5–8)
                    </label>
                    <input
                        v-model="generateForm.pin_length"
                        type="number"
                        min="5"
                        max="8"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Max Uses (blank = unlimited)
                    </label>
                    <input
                        v-model="generateForm.max_uses"
                        type="number"
                        min="1"
                        max="100"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 sm:col-span-4"
                >
                    <label
                        class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300"
                    >
                        <input
                            v-model="generateForm.only_missing"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300 text-emerald-700"
                        />
                        Only generate for students without an active PIN in this
                        diet
                    </label>

                    <button
                        type="submit"
                        :disabled="generateForm.processing"
                        class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                    >
                        Generate PINs
                    </button>
                </div>
            </form>
        </section>

        <!-- Filter & Table -->
        <section
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <form
                class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterState.search"
                    type="text"
                    placeholder="Search Exam No. or Name..."
                    class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                />
                <select
                    v-model="filterState.exam_diet_id"
                    class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                >
                    <option value="">All Exam Diets</option>
                    <option
                        v-for="diet in diets"
                        :key="diet.id"
                        :value="diet.id"
                    >
                        {{ diet.regulatory_body?.code }} {{ diet.exam_year }} —
                        {{ diet.title }}
                    </option>
                </select>
                <select
                    v-model="filterState.status"
                    class="w-full min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                >
                    <option value="">All Statuses</option>
                    <option
                        v-for="st in statuses"
                        :key="st.value"
                        :value="st.value"
                    >
                        {{ st.label }}
                    </option>
                </select>
                <button
                    type="submit"
                    class="w-full rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 dark:bg-slate-700"
                >
                    Filter ({{ pins.total }})
                </button>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="border-b border-slate-200 text-slate-500 dark:border-slate-800"
                    >
                        <tr>
                            <th class="py-2 pr-3">Exam Number</th>
                            <th class="py-2 pr-3">Student Name</th>
                            <th class="py-2 pr-3">Diet</th>
                            <th class="py-2 pr-3">PIN</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2 pr-3">Uses</th>
                            <th class="py-2 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="pin in pins.data"
                            :key="pin.id"
                            class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                        >
                            <td class="py-2 pr-3 font-semibold">
                                {{ pin.exam_number }}
                            </td>
                            <td class="py-2 pr-3">{{ pin.full_name }}</td>
                            <td class="py-2 pr-3 text-slate-500">
                                {{ pin.exam_diet_title }}
                            </td>
                            <td class="py-2 pr-3">
                                <code
                                    class="rounded bg-slate-100 px-2 py-0.5 font-mono font-bold dark:bg-slate-800"
                                >
                                    {{
                                        revealedPinIds[pin.id]
                                            ? pin.pin_code
                                            : '•••••'
                                    }}
                                </code>
                                <button
                                    type="button"
                                    class="ml-2 text-emerald-700 hover:underline dark:text-emerald-400"
                                    @click="toggleReveal(pin.id)"
                                >
                                    {{
                                        revealedPinIds[pin.id] ? 'Hide' : 'Show'
                                    }}
                                </button>
                            </td>
                            <td class="py-2 pr-3">
                                <span
                                    class="rounded-full px-2 py-0.5 font-semibold uppercase"
                                    :class="
                                        pin.status === 'active'
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : pin.status === 'revoked'
                                              ? 'bg-red-100 text-red-800'
                                              : 'bg-slate-100 text-slate-700'
                                    "
                                >
                                    {{ pin.status }}
                                </span>
                            </td>
                            <td class="py-2 pr-3">
                                {{ pin.usage_count
                                }}{{ pin.max_uses ? ` / ${pin.max_uses}` : '' }}
                            </td>
                            <td class="space-x-2 py-2 text-right font-semibold">
                                <button
                                    type="button"
                                    class="text-sky-700 hover:underline dark:text-sky-400"
                                    @click="handleReset(pin.id)"
                                >
                                    Reset
                                </button>
                                <button
                                    v-if="pin.status !== 'revoked'"
                                    type="button"
                                    class="text-red-600 hover:underline"
                                    @click="handleRevoke(pin.id)"
                                >
                                    Revoke
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="pins.links.length > 3" class="mt-4 flex flex-wrap gap-1">
                <template v-for="(link, idx) in pins.links" :key="idx">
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
