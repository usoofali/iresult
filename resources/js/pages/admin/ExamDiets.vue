<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    destroy as destroyDiet,
    store as storeDiet,
    togglePublish,
} from '@/actions/App/Http/Controllers/Admin/ExamDietController';
import AdminLayout from '@/layouts/AdminLayout.vue';

type DietItem = {
    id: number;
    regulatory_body_id: number;
    program_id: number | null;
    title: string;
    exam_year: number;
    exam_period: string | null;
    exam_type: string;
    is_published: boolean;
    published_at: string | null;
    exam_attempts_count: number;
    result_pins_count: number;
    regulatory_body?: { id: number; code: string; short_name: string };
    program?: { id: number; name: string; cadre_code: string } | null;
};

type BodyOption = {
    id: number;
    code: string;
    name: string;
    short_name: string;
    programs: { id: number; name: string; cadre_code: string }[];
};

const props = defineProps<{
    diets: DietItem[];
    bodies: BodyOption[];
    examTypes: { value: string; label: string }[];
}>();

const form = useForm({
    regulatory_body_id: props.bodies[0]?.id ?? '',
    program_id: '' as string | number,
    title: '',
    exam_year: new Date().getFullYear(),
    exam_period: '',
    exam_type: 'regular',
    is_published: false,
});

const availablePrograms = computed(() => {
    const body = props.bodies.find(
        (b) => b.id === Number(form.regulatory_body_id),
    );
    return body ? body.programs : [];
});

function submitDiet() {
    form.post(storeDiet.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset('title', 'exam_period'),
    });
}

function handleTogglePublish(id: number) {
    router.post(togglePublish.url(id), {}, { preserveScroll: true });
}

function handleDestroy(id: number) {
    router.delete(destroyDiet.url(id), { preserveScroll: true });
}
</script>

<template>
    <AdminLayout
        title="Exam Diets & Release Control"
        subtitle="Create Regular or Resit examination diets and control when results are published to the Student Portal."
    >
        <Head title="Exam Diets" />

        <section
            class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                Create Examination Diet
            </h2>
            <form
                class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3"
                @submit.prevent="submitDiet"
            >
                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Regulatory Body
                    </label>
                    <select
                        v-model="form.regulatory_body_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option
                            v-for="body in bodies"
                            :key="body.id"
                            :value="body.id"
                        >
                            {{ body.code }} — {{ body.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Programme (optional)
                    </label>
                    <select
                        v-model="form.program_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="">All programmes under body</option>
                        <option
                            v-for="prog in availablePrograms"
                            :key="prog.id"
                            :value="prog.id"
                        >
                            {{ prog.cadre_code }} — {{ prog.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Diet Type
                    </label>
                    <select
                        v-model="form.exam_type"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option
                            v-for="t in examTypes"
                            :key="t.value"
                            :value="t.value"
                        >
                            {{ t.label }}
                        </option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label
                        class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                    >
                        Examination Title
                    </label>
                    <input
                        v-model="form.title"
                        type="text"
                        required
                        placeholder="e.g. 2026 Resit National Pre-Certification Examination"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <p
                        v-if="form.errors.title"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ form.errors.title }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Year
                        </label>
                        <input
                            v-model="form.exam_year"
                            type="number"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div>
                        <label
                            class="block text-xs font-medium text-slate-600 dark:text-slate-400"
                        >
                            Period
                        </label>
                        <input
                            v-model="form.exam_period"
                            type="text"
                            placeholder="July 2026"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                </div>

                <div
                    class="flex flex-col items-start gap-3 sm:col-span-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <label
                        class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300"
                    >
                        <input
                            v-model="form.is_published"
                            type="checkbox"
                            class="h-4 w-4 shrink-0 rounded border-slate-300 text-emerald-700"
                        />
                        <span>Publish immediately for student checking</span>
                    </label>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60 sm:w-auto"
                    >
                        Create Exam Diet
                    </button>
                </div>
            </form>
        </section>

        <section
            class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900"
        >
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-slate-200 bg-slate-50 text-xs text-slate-500 uppercase dark:border-slate-800 dark:bg-slate-950"
                    >
                        <tr>
                            <th class="px-4 py-3">Body / Programme</th>
                            <th class="px-4 py-3">Diet Title</th>
                            <th class="px-4 py-3">Year / Type</th>
                            <th class="px-4 py-3">Attempts</th>
                            <th class="px-4 py-3">PINs</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="diet in diets"
                            :key="diet.id"
                            class="border-b border-slate-100 last:border-0 dark:border-slate-800"
                        >
                            <td class="px-4 py-3">
                                <span
                                    class="font-semibold text-slate-900 dark:text-white"
                                >
                                    {{ diet.regulatory_body?.code }}
                                </span>
                                <span
                                    v-if="diet.program"
                                    class="ml-1 text-xs text-slate-500"
                                >
                                    ({{ diet.program.cadre_code }})
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <p
                                    class="font-medium text-slate-900 dark:text-white"
                                >
                                    {{ diet.title }}
                                </p>
                                <p
                                    v-if="diet.exam_period"
                                    class="text-xs text-slate-500"
                                >
                                    {{ diet.exam_period }}
                                </p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <span class="font-semibold">{{
                                    diet.exam_year
                                }}</span>
                                <span
                                    class="ml-1.5 rounded bg-slate-100 px-2 py-0.5 uppercase dark:bg-slate-800"
                                >
                                    {{ diet.exam_type }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                {{ diet.exam_attempts_count }}
                            </td>
                            <td class="px-4 py-3">
                                {{ diet.result_pins_count }}
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                    :class="
                                        diet.is_published
                                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                            : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'
                                    "
                                >
                                    {{
                                        diet.is_published
                                            ? 'Published'
                                            : 'Draft'
                                    }}
                                </span>
                            </td>
                            <td
                                class="space-x-3 px-4 py-3 text-right text-xs font-semibold"
                            >
                                <button
                                    type="button"
                                    class="text-emerald-700 hover:underline dark:text-emerald-400"
                                    @click="handleTogglePublish(diet.id)"
                                >
                                    {{
                                        diet.is_published
                                            ? 'Unpublish'
                                            : 'Publish'
                                    }}
                                </button>
                                <button
                                    v-if="diet.exam_attempts_count === 0"
                                    type="button"
                                    class="text-red-600 hover:underline"
                                    @click="handleDestroy(diet.id)"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AdminLayout>
</template>
