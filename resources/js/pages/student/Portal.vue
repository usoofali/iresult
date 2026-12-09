<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { authenticate } from '@/actions/App/Http/Controllers/Student/StudentResultController';
import ToastViewport from '@/components/ToastViewport.vue';
import { login as adminLogin } from '@/routes/admin';
import type { InstitutionSettings } from '@/types';

const page = usePage<{ institution: InstitutionSettings }>();
const institution = computed(() => page.props.institution);

type PublishedDiet = {
    id: number;
    title: string;
    exam_year: number;
    exam_type: string;
    regulatory_body?: {
        id: number;
        code: string;
        short_name: string;
    };
};

defineProps<{
    publishedDiets: PublishedDiet[];
}>();

const showPin = ref(false);

const form = useForm({
    exam_number: '',
    pin: '',
    exam_diet_id: '',
});

function submit() {
    form.post(authenticate.url(), {
        onFinish: () => form.reset('pin'),
    });
}
</script>

<template>
    <div
        class="flex min-h-screen flex-col bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <Head
            :title="`Student Result Portal — ${institution.institution_short_name}`"
        />

        <header
            class="border-b-4 border-amber-500 bg-linear-to-r from-emerald-900 to-emerald-800 px-4 py-4 text-white shadow-md"
        >
            <div
                class="mx-auto flex max-w-5xl flex-col items-center gap-3 text-center sm:flex-row sm:text-left"
            >
                <img
                    :src="institution.logo_path"
                    :alt="institution.institution_name"
                    class="h-14 w-14 shrink-0 rounded-full bg-white object-contain p-1 shadow-sm"
                />
                <div class="min-w-0">
                    <h1
                        class="text-base font-bold tracking-wide uppercase sm:text-xl"
                    >
                        {{ institution.institution_name }}
                    </h1>
                    <p class="text-xs text-emerald-100/90 sm:text-sm">
                        Unified Student Examination Result Checking Portal
                    </p>
                </div>
            </div>
        </header>

        <main
            class="flex flex-1 items-center justify-center px-4 py-6 sm:py-10"
        >
            <div class="w-full max-w-md min-w-0">
                <div
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-lg sm:p-8 dark:border-slate-800 dark:bg-slate-900"
                >
                    <div class="mb-6 text-center">
                        <img
                            :src="institution.logo_path"
                            :alt="institution.institution_short_name"
                            class="mx-auto mb-3 h-16 w-16 object-contain"
                        />
                        <h2
                            class="text-xl font-bold text-emerald-900 dark:text-emerald-300"
                        >
                            Check Examination Result
                        </h2>
                        <p
                            class="mt-1 text-xs text-slate-500 dark:text-slate-400"
                        >
                            CHPRBN (CHEW) • HRORBN (HIM) • PCN (Pharmacy Tech)
                        </p>
                    </div>

                    <form class="space-y-4" @submit.prevent="submit">
                        <div>
                            <label
                                for="exam_number"
                                class="block text-sm font-semibold text-slate-700 dark:text-slate-300"
                            >
                                Exam / Index Number
                            </label>
                            <input
                                id="exam_number"
                                v-model="form.exam_number"
                                type="text"
                                required
                                autocomplete="off"
                                placeholder="e.g. B/130/074/24 or PD/CSG/23/61908"
                                class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 uppercase outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                            <p
                                v-if="form.errors.exam_number"
                                class="mt-1.5 text-xs font-medium text-red-600"
                            >
                                {{ form.errors.exam_number }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="pin"
                                class="block text-sm font-semibold text-slate-700 dark:text-slate-300"
                            >
                                Result Checking PIN
                            </label>
                            <div class="relative mt-1.5">
                                <input
                                    id="pin"
                                    v-model="form.pin"
                                    :type="showPin ? 'text' : 'password'"
                                    required
                                    maxlength="20"
                                    placeholder="Enter your PIN"
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 pr-16 text-sm text-slate-900 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                />
                                <button
                                    type="button"
                                    class="absolute top-1/2 right-3 -translate-y-1/2 text-xs font-bold text-slate-500 hover:text-slate-800 dark:hover:text-slate-200"
                                    @click="showPin = !showPin"
                                >
                                    {{ showPin ? 'HIDE' : 'SHOW' }}
                                </button>
                            </div>
                            <p
                                v-if="form.errors.pin"
                                class="mt-1.5 text-xs font-medium text-red-600"
                            >
                                {{ form.errors.pin }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="exam_diet_id"
                                class="block text-sm font-semibold text-slate-700 dark:text-slate-300"
                            >
                                Exam Diet (Optional)
                            </label>
                            <select
                                id="exam_diet_id"
                                v-model="form.exam_diet_id"
                                class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            >
                                <option value="">
                                    Auto-detect from Exam Number &amp; PIN
                                </option>
                                <option
                                    v-for="diet in publishedDiets"
                                    :key="diet.id"
                                    :value="diet.id"
                                >
                                    {{ diet.regulatory_body?.code }} —
                                    {{ diet.title }} ({{ diet.exam_year }} •
                                    {{
                                        diet.exam_type === 'resit'
                                            ? 'Resit Exam'
                                            : 'Regular Exam'
                                    }})
                                </option>
                            </select>
                            <p class="mt-1 text-[11px] text-slate-500">
                                Leave on Auto-detect to match the Regular or
                                Resit exam tied to your PIN, or pick a specific
                                diet.
                            </p>
                        </div>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="mt-2 flex w-full items-center justify-center rounded-lg bg-emerald-800 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-900 disabled:opacity-60"
                        >
                            {{
                                form.processing
                                    ? 'Verifying...'
                                    : 'Check Result Notification'
                            }}
                        </button>
                    </form>
                </div>
            </div>
        </main>

        <footer
            class="border-t border-slate-200 bg-slate-100 px-4 py-5 text-center text-xs text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400"
        >
            <div
                class="mx-auto flex max-w-5xl flex-col items-center justify-between gap-2 sm:flex-row"
            >
                <p>
                    &copy; {{ new Date().getFullYear() }}
                    {{ institution.institution_name }} —
                    {{ institution.address }}.
                </p>
                <Link
                    :href="adminLogin()"
                    class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-900 transition hover:bg-emerald-50 dark:border-slate-700 dark:bg-slate-800 dark:text-emerald-300 dark:hover:bg-slate-700"
                >
                    Login
                </Link>
            </div>
        </footer>

        <ToastViewport />
    </div>
</template>
