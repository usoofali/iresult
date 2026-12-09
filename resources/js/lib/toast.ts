import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { FlashMessages } from '@/types';

export type ToastVariant = 'success' | 'error' | 'info';

export type ToastItem = {
    id: number;
    type: ToastVariant;
    title: string;
    message: string;
    durationMs: number;
    remainingMs: number;
    startedAt: number | null;
    paused: boolean;
};

type ToastOptions = {
    type?: ToastVariant;
    title?: string;
    message: string;
    durationMs?: number;
};

const DEFAULT_SUCCESS_DURATION_MS = 5500;
const DEFAULT_INFO_DURATION_MS = 5500;
const MAX_VISIBLE_TOASTS = 5;

const toasts = ref<ToastItem[]>([]);
const lastAnnouncement = ref('');

let nextToastId = 1;
let listenersInitialized = false;
let initialPageHandled = false;
const timers = new Map<number, ReturnType<typeof setTimeout>>();

function clearToastTimer(id: number): void {
    const handle = timers.get(id);
    if (handle !== undefined) {
        clearTimeout(handle);
        timers.delete(id);
    }
}

function scheduleAutoDismiss(toast: ToastItem): void {
    if (toast.durationMs <= 0 || toast.paused || toast.remainingMs <= 0) {
        return;
    }

    clearToastTimer(toast.id);
    toast.startedAt = Date.now();
    const handle = setTimeout(() => {
        dismissToast(toast.id);
    }, toast.remainingMs);
    timers.set(toast.id, handle);
}

function announceToast(title: string, message: string): void {
    if (typeof document === 'undefined') {
        return;
    }

    const spokenText = title ? `${title}: ${message}` : message;
    const doc = document as Document & {
        ariaNotify?: (
            text: string,
            options?: { priority?: 'normal' | 'high' },
        ) => void;
    };

    if (typeof doc.ariaNotify === 'function') {
        doc.ariaNotify(spokenText, { priority: 'high' });

        return;
    }

    lastAnnouncement.value = '';
    queueMicrotask(() => {
        lastAnnouncement.value = spokenText;
    });
}

export function useToast() {
    return {
        toasts,
        lastAnnouncement,
        addToast,
        toastSuccess,
        toastError,
        toastInfo,
        dismissToast,
        pauseToast,
        resumeToast,
    };
}

export function addToast(options: ToastOptions): number {
    const message = options.message.trim();
    if (message === '') {
        return -1;
    }

    const type: ToastVariant = options.type ?? 'info';
    const title =
        options.title ??
        (type === 'success'
            ? 'Success'
            : type === 'error'
              ? 'Error'
              : 'Notice');
    const durationMs =
        options.durationMs ??
        (type === 'error'
            ? 0
            : type === 'success'
              ? DEFAULT_SUCCESS_DURATION_MS
              : DEFAULT_INFO_DURATION_MS);

    const existing = toasts.value.find(
        (item) => item.type === type && item.message === message,
    );
    if (existing) {
        clearToastTimer(existing.id);
        existing.remainingMs = durationMs;
        existing.paused = false;
        scheduleAutoDismiss(existing);
        announceToast(existing.title, existing.message);

        return existing.id;
    }

    const id = nextToastId++;
    const item: ToastItem = {
        id,
        type,
        title,
        message,
        durationMs,
        remainingMs: durationMs,
        startedAt: null,
        paused: false,
    };

    if (toasts.value.length >= MAX_VISIBLE_TOASTS) {
        const oldest = toasts.value[0];
        if (oldest) {
            dismissToast(oldest.id);
        }
    }

    toasts.value = [...toasts.value, item];
    scheduleAutoDismiss(item);
    announceToast(item.title, item.message);

    return id;
}

export function toastSuccess(message: string, title = 'Success'): number {
    return addToast({
        type: 'success',
        title,
        message,
        durationMs: DEFAULT_SUCCESS_DURATION_MS,
    });
}

export function toastError(message: string, title = 'Error'): number {
    return addToast({
        type: 'error',
        title,
        message,
        durationMs: 0,
    });
}

export function toastInfo(message: string, title = 'Notice'): number {
    return addToast({
        type: 'info',
        title,
        message,
        durationMs: DEFAULT_INFO_DURATION_MS,
    });
}

export function dismissToast(id: number): void {
    clearToastTimer(id);
    toasts.value = toasts.value.filter((item) => item.id !== id);
}

export function pauseToast(id: number): void {
    const item = toasts.value.find((entry) => entry.id === id);
    if (!item || item.paused || item.durationMs <= 0) {
        return;
    }

    clearToastTimer(id);
    if (item.startedAt !== null) {
        const elapsed = Date.now() - item.startedAt;
        item.remainingMs = Math.max(250, item.remainingMs - elapsed);
    }
    item.startedAt = null;
    item.paused = true;
}

export function resumeToast(id: number): void {
    const item = toasts.value.find((entry) => entry.id === id);
    if (!item || !item.paused || item.durationMs <= 0) {
        return;
    }

    item.paused = false;
    scheduleAutoDismiss(item);
}

function handleFeedbackPayload(
    flash?: FlashMessages | null,
    errors?: Record<string, string | undefined> | null,
): void {
    const seenMessages = new Set<string>();

    const successMessage = flash?.success?.trim();
    if (successMessage) {
        toastSuccess(successMessage);
    }

    const flashErrorMessage = flash?.error?.trim();
    if (flashErrorMessage) {
        seenMessages.add(flashErrorMessage);
        toastError(flashErrorMessage);
    }

    const errorMessages = Object.values(errors ?? {})
        .map((value) => (typeof value === 'string' ? value.trim() : ''))
        .filter((value) => value !== '' && !seenMessages.has(value));

    const uniqueErrors = [...new Set(errorMessages)];
    if (uniqueErrors.length === 1) {
        toastError(uniqueErrors[0]);
    } else if (uniqueErrors.length > 1) {
        const extra = uniqueErrors.length - 1;
        toastError(
            `${uniqueErrors[0]} (+${extra} more error${extra === 1 ? '' : 's'}).`,
            'Action Failed',
        );
    }
}

export function initInertiaToastListeners(initialProps?: {
    flash?: FlashMessages;
    errors?: Record<string, string | undefined>;
}): void {
    if (!initialPageHandled && initialProps) {
        initialPageHandled = true;
        handleFeedbackPayload(initialProps.flash, initialProps.errors);
    }

    if (listenersInitialized || typeof window === 'undefined') {
        return;
    }

    listenersInitialized = true;

    router.on('success', (event) => {
        const props = event.detail.page.props as {
            flash?: FlashMessages;
        };
        handleFeedbackPayload(props.flash, null);
    });

    router.on('error', (event) => {
        const props = event.detail.page?.props as
            | { flash?: FlashMessages }
            | undefined;
        handleFeedbackPayload(props?.flash, event.detail.errors);
    });

    router.on('networkError', () => {
        toastError(
            'Network connection failed. Please check your connection and try again.',
            'Connection Error',
        );
    });
}
