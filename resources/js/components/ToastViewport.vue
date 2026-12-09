<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { initInertiaToastListeners, useToast } from '@/lib/toast';
import type { FlashMessages } from '@/types';

const page = usePage<{
    flash?: FlashMessages;
    errors?: Record<string, string | undefined>;
}>();

const { toasts, lastAnnouncement, dismissToast, pauseToast, resumeToast } =
    useToast();

const layerRef = ref<HTMLElement | null>(null);
const closeButtons = new Map<number, HTMLButtonElement>();
let supportsPopover = false;
let previousFocusElement: HTMLElement | null = null;
let focusTrackingAttached = false;

function setCloseButtonRef(id: number, el: unknown): void {
    if (el instanceof HTMLButtonElement) {
        closeButtons.set(id, el);
    } else {
        closeButtons.delete(id);
    }
}

function recordFocusOrigin(): void {
    if (typeof document === 'undefined') {
        return;
    }
    const active = document.activeElement;
    if (
        active instanceof HTMLElement &&
        layerRef.value &&
        !layerRef.value.contains(active)
    ) {
        previousFocusElement = active;
    }
}

function handleDocumentFocusIn(event: FocusEvent): void {
    const target = event.target;
    if (
        target instanceof HTMLElement &&
        layerRef.value &&
        !layerRef.value.contains(target)
    ) {
        previousFocusElement = target;
    }
}

function syncPopoverVisibility(): void {
    const layer = layerRef.value;
    if (!layer || !supportsPopover) {
        return;
    }

    if (toasts.value.length > 0) {
        if (!layer.matches(':popover-open')) {
            try {
                layer.showPopover();
            } catch {
                // Ignore if element is temporarily detached during transition
            }
        }
    } else if (layer.matches(':popover-open')) {
        try {
            layer.hidePopover();
        } catch {
            // Ignore if already closed
        }
    }
}

function handleDismiss(id: number): void {
    const index = toasts.value.findIndex((item) => item.id === id);
    const activeEl =
        typeof document !== 'undefined' ? document.activeElement : null;
    const toastElement =
        activeEl instanceof HTMLElement
            ? activeEl.closest<HTMLElement>('[data-toast-id]')
            : null;
    const isFocusedInDismissedToast =
        toastElement?.dataset.toastId === String(id);

    const remaining = toasts.value.filter((item) => item.id !== id);
    const nextCandidate =
        remaining[index] ?? remaining[Math.max(0, index - 1)] ?? null;

    dismissToast(id);

    if (!isFocusedInDismissedToast) {
        return;
    }

    void nextTick(() => {
        if (nextCandidate) {
            closeButtons.get(nextCandidate.id)?.focus();
        } else if (previousFocusElement?.isConnected) {
            previousFocusElement.focus();
        }
    });
}

function handleFocusOut(id: number, event: FocusEvent): void {
    const currentTarget = event.currentTarget as HTMLElement | null;
    const related = event.relatedTarget as Node | null;
    if (!currentTarget || (related && currentTarget.contains(related))) {
        return;
    }
    resumeToast(id);
}

watch(
    () => toasts.value.length,
    async (count, prevCount) => {
        if (count > 0 && prevCount === 0) {
            recordFocusOrigin();
        }
        await nextTick();
        syncPopoverVisibility();
    },
);

onMounted(() => {
    supportsPopover =
        typeof HTMLElement !== 'undefined' &&
        Object.hasOwn(HTMLElement.prototype, 'popover');

    if (supportsPopover && layerRef.value) {
        layerRef.value.setAttribute('popover', 'manual');
    }

    if (typeof document !== 'undefined' && !focusTrackingAttached) {
        document.addEventListener('focusin', handleDocumentFocusIn, true);
        focusTrackingAttached = true;
    }

    initInertiaToastListeners({
        flash: page.props.flash,
        errors: page.props.errors,
    });

    void nextTick(() => {
        syncPopoverVisibility();
    });
});

onBeforeUnmount(() => {
    if (typeof document !== 'undefined' && focusTrackingAttached) {
        document.removeEventListener('focusin', handleDocumentFocusIn, true);
        focusTrackingAttached = false;
    }

    if (supportsPopover && layerRef.value?.matches(':popover-open')) {
        try {
            layerRef.value.hidePopover();
        } catch {
            // Ignore cleanup errors
        }
    }
});
</script>

<template>
    <div role="region" aria-label="Notifications" class="print:hidden">
        <p class="sr-only">Screen reader notifications</p>
        <div class="sr-only" aria-live="assertive">
            {{ lastAnnouncement }}
        </div>

        <div
            v-show="toasts.length > 0"
            ref="layerRef"
            class="toast-popover-layer"
        >
            <article
                v-for="toast in toasts"
                :key="toast.id"
                :data-toast-id="toast.id"
                :role="toast.type === 'error' ? 'alert' : 'status'"
                class="toast-card flex items-start gap-3 rounded-xl border p-3.5 shadow-lg backdrop-blur-sm"
                :class="
                    toast.type === 'success'
                        ? 'border-emerald-300 bg-emerald-50/95 text-emerald-950 dark:border-emerald-700/80 dark:bg-emerald-950/95 dark:text-emerald-100'
                        : toast.type === 'error'
                          ? 'border-red-300 bg-red-50/95 text-red-950 dark:border-red-700/80 dark:bg-red-950/95 dark:text-red-100'
                          : 'border-slate-300 bg-white/95 text-slate-900 dark:border-slate-700 dark:bg-slate-900/95 dark:text-slate-100'
                "
                @mouseenter="pauseToast(toast.id)"
                @mouseleave="resumeToast(toast.id)"
                @focusin="pauseToast(toast.id)"
                @focusout="handleFocusOut(toast.id, $event)"
            >
                <span
                    class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full"
                    :class="
                        toast.type === 'success'
                            ? 'bg-emerald-600 text-white'
                            : toast.type === 'error'
                              ? 'bg-red-600 text-white'
                              : 'bg-slate-600 text-white'
                    "
                    aria-hidden="true"
                >
                    <svg
                        v-if="toast.type === 'success'"
                        class="h-3.5 w-3.5"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <polyline points="20 6 9 17 4 12" />
                    </svg>
                    <svg
                        v-else-if="toast.type === 'error'"
                        class="h-3.5 w-3.5"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <circle cx="12" cy="12" r="9" />
                        <line x1="12" y1="8" x2="12" y2="12" />
                        <line x1="12" y1="16" x2="12.01" y2="16" />
                    </svg>
                    <svg
                        v-else
                        class="h-3.5 w-3.5"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <circle cx="12" cy="12" r="9" />
                        <line x1="12" y1="16" x2="12" y2="12" />
                        <line x1="12" y1="8" x2="12.01" y2="8" />
                    </svg>
                </span>

                <div class="min-w-0 flex-1 text-sm leading-snug break-words">
                    <p class="font-semibold">{{ toast.title }}</p>
                    <p class="mt-0.5 text-xs opacity-90 sm:text-sm">
                        {{ toast.message }}
                    </p>
                </div>

                <button
                    :ref="(el) => setCloseButtonRef(toast.id, el)"
                    type="button"
                    aria-label="Close notification"
                    class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-current/70 transition hover:bg-black/10 hover:text-current focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current dark:hover:bg-white/10"
                    @click="handleDismiss(toast.id)"
                >
                    <svg
                        class="h-4 w-4"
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
            </article>
        </div>
    </div>
</template>
