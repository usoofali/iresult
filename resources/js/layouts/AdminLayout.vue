<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { destroy } from '@/actions/App/Http/Controllers/Admin/AuthenticatedSessionController';
import { home } from '@/routes';
import { academicSetup, dashboard } from '@/routes/admin';
import { index as documentsIndex } from '@/routes/admin/documents';
import { index as examDietsIndex } from '@/routes/admin/exam-diets';
import { index as passportImportsIndex } from '@/routes/admin/passport-imports';
import { index as pinsIndex } from '@/routes/admin/pins';
import { index as qualifyingResultsIndex } from '@/routes/admin/qualifying-results';
import { index as resultImportsIndex } from '@/routes/admin/result-imports';
import { edit as settingsEdit } from '@/routes/admin/settings';
import { index as studentsIndex } from '@/routes/admin/students';
import { index as verifyIndex } from '@/routes/verify';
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
        class="flex min-h-screen flex-col overflow-x-hidden bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <header
            class="border-b border-emerald-950/20 bg-emerald-900 text-white shadow-sm print:hidden"
        >
            <div
                class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3.5 sm:gap-4 sm:px-6 lg:px-8"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <img
                        :src="institution.logo_path"
                        :alt="institution.institution_short_name"
                        class="h-10 w-10 shrink-0 rounded-full bg-white object-contain p-1"
                    />
                    <div class="min-w-0">
                        <p
                            class="truncate text-sm font-bold tracking-tight sm:text-base"
                        >
                            {{ institution.institution_short_name }} — Exam
                            Management Portal
                        </p>
                        <p class="truncate text-xs text-emerald-100/85">
                            {{ institution.address }}
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    <div v-if="user" class="hidden text-right sm:block">
                        <p class="text-sm font-semibold">{{ user.name }}</p>
                        <p
                            class="text-[11px] tracking-wider text-emerald-200 uppercase"
                        >
                            {{ user.role.replace('_', ' ') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        aria-label="Toggle navigation menu"
                        :aria-expanded="mobileNavOpen"
                        class="inline-flex items-center justify-center rounded-lg border border-white/25 p-2 text-white transition hover:bg-white/10 lg:hidden"
                        @click="mobileNavOpen = !mobileNavOpen"
                    >
                        <svg
                            v-if="!mobileNavOpen"
                            class="h-5 w-5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <line x1="3" y1="6" x2="21" y2="6" />
                            <line x1="3" y1="12" x2="21" y2="12" />
                            <line x1="3" y1="18" x2="21" y2="18" />
                        </svg>
                        <svg
                            v-else
                            class="h-5 w-5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <line x1="18" y1="6" x2="6" y2="18" />
                            <line x1="6" y1="6" x2="18" y2="18" />
                        </svg>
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

                    <Link
                        :href="destroy()"
                        method="post"
                        as="button"
                        class="mt-1 rounded-md border border-white/20 bg-white/10 px-3 py-1.5 text-left text-xs font-semibold text-white transition hover:bg-white/20 sm:text-sm lg:mt-0 lg:ml-auto lg:text-center"
                    >
                        Sign Out
                    </Link>
                </div>
            </nav>
        </header>

        <main
            class="mx-auto w-full max-w-7xl min-w-0 flex-1 space-y-6 px-4 py-6 sm:px-6 sm:py-7 lg:px-8"
        >
            <div
                class="flex flex-col items-start justify-between gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:gap-4 print:hidden"
            >
                <div class="min-w-0">
                    <h1
                        class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl dark:text-white"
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

        <footer
            class="border-t border-slate-200 bg-white px-4 py-4 text-xs text-slate-600 sm:px-6 lg:px-8 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400 print:hidden"
        >
            <div
                class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 text-center sm:flex-row sm:text-left"
            >
                <p>
                    &copy; {{ new Date().getFullYear() }}
                    {{ institution.institution_name }} — Exam Management Portal.
                </p>
                <div class="flex flex-wrap items-center justify-center gap-4">
                    <Link
                        :href="home.url()"
                        class="font-medium hover:text-emerald-800 dark:hover:text-emerald-300"
                    >
                        Student Portal
                    </Link>
                    <Link
                        :href="verifyIndex.url()"
                        class="font-medium hover:text-emerald-800 dark:hover:text-emerald-300"
                    >
                        Document Verification
                    </Link>
                </div>
            </div>
        </footer>
    </div>
</template>
