<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { destroy } from '@/actions/App/Http/Controllers/Admin/AuthenticatedSessionController';
import { academicSetup, dashboard } from '@/routes/admin';
import { index as documentsIndex } from '@/routes/admin/documents';
import { index as examDietsIndex } from '@/routes/admin/exam-diets';
import { index as passportImportsIndex } from '@/routes/admin/passport-imports';
import { index as pinsIndex } from '@/routes/admin/pins';
import { index as qualifyingResultsIndex } from '@/routes/admin/qualifying-results';
import { index as resultImportsIndex } from '@/routes/admin/result-imports';
import { edit as settingsEdit } from '@/routes/admin/settings';
import { index as studentsIndex } from '@/routes/admin/students';
import type { Auth, FlashMessages, InstitutionSettings } from '@/types';

defineProps<{
    title: string;
    subtitle?: string;
}>();

const page = usePage<{
    auth: Auth;
    flash?: FlashMessages;
    institution: InstitutionSettings;
}>();
const user = computed(() => page.props.auth.user);
const institution = computed(() => page.props.institution);
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const mobileNavOpen = ref(false);

const navItems = computed(() => {
    const items = [
        {
            label: 'Overview',
            href: dashboard.url(),
            active: page.url === '/admin',
        },
        {
            label: 'Academic Setup',
            href: academicSetup.url(),
            active: page.url.startsWith('/admin/academic-setup'),
        },
        {
            label: 'Exam Diets',
            href: examDietsIndex.url(),
            active: page.url.startsWith('/admin/exam-diets'),
        },
        {
            label: 'Result Imports',
            href: resultImportsIndex.url(),
            active: page.url.startsWith('/admin/result-imports'),
        },
        {
            label: 'Qualifying Exam',
            href: qualifyingResultsIndex.url(),
            active: page.url.startsWith('/admin/qualifying-results'),
        },
        {
            label: 'Passport ZIP',
            href: passportImportsIndex.url(),
            active: page.url.startsWith('/admin/passport-imports'),
        },
        {
            label: 'Result PINs',
            href: pinsIndex.url(),
            active: page.url.startsWith('/admin/pins'),
        },
        {
            label: 'Students',
            href: studentsIndex.url(),
            active: page.url.startsWith('/admin/students'),
        },
        {
            label: 'Official Print',
            href: documentsIndex.url(),
            active: page.url.startsWith('/admin/documents'),
        },
    ];

    if (user.value?.role === 'admin') {
        items.push({
            label: 'Settings',
            href: settingsEdit.url(),
            active: page.url.startsWith('/admin/settings'),
        });
    }

    return items;
});
</script>

<template>
    <div
        class="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <header
            class="border-b border-emerald-950/20 bg-emerald-900 text-white shadow-sm print:hidden"
        >
            <div
                class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6 lg:px-8"
            >
                <div class="flex items-center gap-3">
                    <img
                        :src="institution.logo_path"
                        :alt="institution.institution_short_name"
                        class="h-10 w-10 rounded-full bg-white object-contain p-1"
                    />
                    <div>
                        <p
                            class="text-sm font-bold tracking-tight sm:text-base"
                        >
                            {{ institution.institution_short_name }} — Exam
                            Management Portal
                        </p>
                        <p class="text-xs text-emerald-100/85">
                            {{ institution.address }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <div v-if="user" class="hidden text-right sm:block">
                        <p class="text-sm font-semibold">{{ user.name }}</p>
                        <p
                            class="text-[11px] tracking-wider text-emerald-200 uppercase"
                        >
                            {{ user.role.replace('_', ' ') }}
                        </p>
                    </div>
                    <Link
                        :href="destroy()"
                        method="post"
                        as="button"
                        class="rounded-lg bg-white/15 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-white/25"
                    >
                        Sign Out
                    </Link>
                    <button
                        type="button"
                        class="rounded-lg border border-white/25 px-2.5 py-1.5 text-xs font-medium lg:hidden"
                        @click="mobileNavOpen = !mobileNavOpen"
                    >
                        Menu
                    </button>
                </div>
            </div>

            <nav
                class="border-t border-white/10 bg-emerald-950/35"
                :class="mobileNavOpen ? 'block' : 'hidden lg:block'"
            >
                <div
                    class="mx-auto flex max-w-7xl flex-col gap-1 px-4 py-2 sm:px-6 lg:flex-row lg:flex-wrap lg:items-center lg:gap-2 lg:px-8"
                >
                    <Link
                        v-for="item in navItems"
                        :key="item.href"
                        :href="item.href"
                        class="rounded-md px-3 py-1.5 text-xs font-semibold transition sm:text-sm"
                        :class="
                            item.active
                                ? 'bg-white text-emerald-950 shadow-xs'
                                : 'text-emerald-100 hover:bg-white/10 hover:text-white'
                        "
                    >
                        {{ item.label }}
                    </Link>
                </div>
            </nav>
        </header>

        <main class="mx-auto max-w-7xl space-y-6 px-4 py-7 sm:px-6 lg:px-8">
            <div
                class="flex flex-wrap items-end justify-between gap-4 print:hidden"
            >
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="subtitle"
                        class="mt-1 text-sm text-slate-600 dark:text-slate-400"
                    >
                        {{ subtitle }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <slot name="actions" />
                </div>
            </div>

            <div
                v-if="flashSuccess"
                class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200 print:hidden"
            >
                {{ flashSuccess }}
            </div>

            <div
                v-if="flashError"
                class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm font-medium text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200 print:hidden"
            >
                {{ flashError }}
            </div>

            <slot />
        </main>
    </div>
</template>
