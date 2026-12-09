<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { store } from '@/actions/App/Http/Controllers/Admin/AuthenticatedSessionController';
import ToastViewport from '@/components/ToastViewport.vue';
import { home } from '@/routes';
import type { InstitutionSettings } from '@/types';

const page = usePage<{ institution: InstitutionSettings }>();
const institution = computed(() => page.props.institution);
</script>

<template>
    <div
        class="flex min-h-screen flex-col justify-center bg-slate-50 px-4 py-12 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <Head title="Staff Portal Login" />

        <div class="mx-auto w-full max-w-md">
            <div class="mb-8 text-center">
                <img
                    :src="institution.logo_path"
                    :alt="institution.institution_name"
                    class="mx-auto mb-4 h-20 w-20 rounded-full border border-emerald-200 bg-white object-contain p-1.5 shadow-sm"
                />
                <h1
                    class="text-xl font-bold tracking-tight text-emerald-900 dark:text-emerald-300"
                >
                    {{ institution.institution_name }}
                </h1>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                    Examination Result Management System — Staff Portal
                </p>
            </div>

            <div
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8 dark:border-slate-800 dark:bg-slate-900"
            >
                <h2
                    class="text-lg font-semibold text-slate-900 dark:text-white"
                >
                    Administrator / Exam Officer Sign In
                </h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    Sign in with your institutional staff credentials.
                </p>

                <Form
                    v-bind="store.form()"
                    class="mt-6 space-y-5"
                    #default="{ errors, processing }"
                >
                    <div>
                        <label
                            for="email"
                            class="block text-sm font-medium text-slate-700 dark:text-slate-300"
                        >
                            Email Address
                        </label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            autocomplete="email"
                            required
                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            placeholder="admin@cshtgusau.edu.ng"
                        />
                        <p
                            v-if="errors.email"
                            class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400"
                        >
                            {{ errors.email }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="password"
                            class="block text-sm font-medium text-slate-700 dark:text-slate-300"
                        >
                            Password
                        </label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            autocomplete="current-password"
                            required
                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                        />
                        <p
                            v-if="errors.password"
                            class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400"
                        >
                            {{ errors.password }}
                        </p>
                    </div>

                    <div class="flex items-center justify-between">
                        <label
                            class="inline-flex items-center gap-2 text-sm text-slate-600 dark:text-slate-400"
                        >
                            <input
                                type="checkbox"
                                name="remember"
                                value="1"
                                class="h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-700"
                            />
                            <span>Remember me</span>
                        </label>

                        <Link
                            :href="home()"
                            class="text-sm font-medium text-emerald-700 hover:text-emerald-800 dark:text-emerald-400"
                        >
                            Back to Home
                        </Link>
                    </div>

                    <button
                        type="submit"
                        :disabled="processing"
                        class="flex w-full items-center justify-center rounded-lg bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-emerald-900 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {{ processing ? 'Signing in...' : 'Sign In' }}
                    </button>
                </Form>
            </div>
        </div>

        <ToastViewport />
    </div>
</template>
