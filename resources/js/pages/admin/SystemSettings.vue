<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { update as updateSettings } from '@/actions/App/Http/Controllers/Admin/SystemSettingController';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { InstitutionSettings } from '@/types';

const props = defineProps<{
    settings: InstitutionSettings;
}>();

const logoPreviewUrl = ref<string>(props.settings.logo_path);

const form = useForm({
    institution_name: props.settings.institution_name,
    institution_short_name: props.settings.institution_short_name,
    address: props.settings.address,
    primary_color: props.settings.primary_color,
    email: props.settings.email ?? '',
    phone: props.settings.phone ?? '',
    website: props.settings.website ?? '',
    footer_text: props.settings.footer_text,
    logo: null as File | null,
    reset_logo: false,
});

function handleLogoChange(event: Event) {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;
    form.logo = file;
    form.reset_logo = false;

    if (file) {
        logoPreviewUrl.value = URL.createObjectURL(file);
    }
}

function submit() {
    form.post(updateSettings.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('logo', 'reset_logo');
        },
    });
}
</script>

<template>
    <AdminLayout
        title="System & Institution Settings"
        subtitle="Configure the institution name, address, logo, and branding used across the Student Portal, Admin Portal, Statements of Result, and Testimonials."
    >
        <Head title="System Settings" />

        <section
            class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900"
        >
            <form class="grid gap-5 sm:grid-cols-2" @submit.prevent="submit">
                <div
                    class="flex flex-wrap items-center gap-5 rounded-xl border border-slate-200 bg-slate-50/70 p-4 sm:col-span-2 dark:border-slate-800 dark:bg-slate-950/40"
                >
                    <img
                        :src="logoPreviewUrl"
                        :alt="form.institution_short_name"
                        class="h-20 w-20 rounded-full border border-slate-200 bg-white object-contain p-1.5 shadow-xs"
                    />
                    <div class="flex-1 space-y-2">
                        <label
                            class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                        >
                            Institution Logo (.png, .jpg, .webp — max 2 MB)
                        </label>
                        <input
                            type="file"
                            accept=".png,.jpg,.jpeg,.webp"
                            class="block w-full max-w-sm rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                            @change="handleLogoChange"
                        />
                        <label
                            class="inline-flex items-center gap-2 text-xs text-slate-500"
                        >
                            <input
                                v-model="form.reset_logo"
                                type="checkbox"
                                class="h-3.5 w-3.5 rounded border-slate-300"
                            />
                            Reset to default logo
                        </label>
                        <p v-if="form.errors.logo" class="text-xs text-red-600">
                            {{ form.errors.logo }}
                        </p>
                    </div>
                </div>

                <div>
                    <label
                        class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Institution Full Name
                    </label>
                    <input
                        v-model="form.institution_name"
                        type="text"
                        required
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <p
                        v-if="form.errors.institution_name"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ form.errors.institution_name }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Short Name / Acronym
                    </label>
                    <input
                        v-model="form.institution_short_name"
                        type="text"
                        required
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <p
                        v-if="form.errors.institution_short_name"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ form.errors.institution_short_name }}
                    </p>
                </div>

                <div class="sm:col-span-2">
                    <label
                        class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Institution Address
                    </label>
                    <input
                        v-model="form.address"
                        type="text"
                        required
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                    <p
                        v-if="form.errors.address"
                        class="mt-1 text-xs text-red-600"
                    >
                        {{ form.errors.address }}
                    </p>
                </div>

                <div>
                    <label
                        class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Contact Email (Optional)
                    </label>
                    <input
                        v-model="form.email"
                        type="email"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                </div>

                <div>
                    <label
                        class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Contact Phone (Optional)
                    </label>
                    <input
                        v-model="form.phone"
                        type="text"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                </div>

                <div>
                    <label
                        class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Website URL (Optional)
                    </label>
                    <input
                        v-model="form.website"
                        type="text"
                        placeholder="https://example.edu.ng"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                </div>

                <div>
                    <label
                        class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Primary Brand Color
                    </label>
                    <input
                        v-model="form.primary_color"
                        type="color"
                        class="mt-1.5 h-10 w-full rounded-lg border border-slate-300 p-1 dark:border-slate-700 dark:bg-slate-800"
                    />
                </div>

                <div class="sm:col-span-2">
                    <label
                        class="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                    >
                        Portal Footer Text
                    </label>
                    <input
                        v-model="form.footer_text"
                        type="text"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                    />
                </div>

                <div class="sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-emerald-800 px-5 py-2.5 text-xs font-semibold text-white hover:bg-emerald-900 disabled:opacity-60"
                    >
                        {{
                            form.processing
                                ? 'Saving...'
                                : 'Save Institution Settings'
                        }}
                    </button>
                </div>
            </form>
        </section>
    </AdminLayout>
</template>
