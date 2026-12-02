import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';
import type { SharedProps } from '../../types';

export type ToastItem = {
    id: string;
    message: string;
    type: 'success' | 'status' | 'error';
    title?: string;
    timestamp: number;
};

/**
 * Programmatically trigger a toast notification from anywhere in the frontend.
 */
export function showToast(message: string, type: 'success' | 'status' | 'error' = 'status', title?: string) {
    if (typeof window !== 'undefined') {
        window.dispatchEvent(
            new CustomEvent('app:toast', {
                detail: { message, type, title },
            }),
        );
    }
}

export default function ToastContainer() {
    const { flash } = usePage<SharedProps>().props;
    const [toasts, setToasts] = useState<ToastItem[]>([]);
    const lastFlashRef = useRef<string | null>(null);

    // Watch Inertia flash props for status / success / error messages
    useEffect(() => {
        const message = flash?.success ?? flash?.status ?? flash?.error;
        if (!message) {
            return;
        }

        // Generate a unique fingerprint for this flash state
        const flashFingerprint = `${message}-${Date.now()}`;
        if (lastFlashRef.current === flashFingerprint) {
            return;
        }
        lastFlashRef.current = flashFingerprint;

        const type: 'success' | 'status' | 'error' = flash?.error
            ? 'error'
            : flash?.success
              ? 'success'
              : 'status';

        const isStatusChange =
            typeof message === 'string' &&
            (message.toLowerCase().includes('status') ||
                message.toLowerCase().includes('stage') ||
                message.toLowerCase().includes('completed') ||
                message.toLowerCase().includes('approved') ||
                message.toLowerCase().includes('rejected') ||
                message.toLowerCase().includes('transition'));

        const title =
            type === 'error'
                ? 'Action Failed'
                : isStatusChange
                  ? 'Status Updated'
                  : 'Action Completed';

        const newToast: ToastItem = {
            id: `toast-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
            message,
            type,
            title,
            timestamp: Date.now(),
        };

        setToasts((prev) => [newToast, ...prev.slice(0, 3)]);
    }, [flash]);

    // Listen for custom programmatic toast events
    useEffect(() => {
        const handleCustomToast = (event: Event) => {
            const customEvent = event as CustomEvent<{
                message: string;
                type?: 'success' | 'status' | 'error';
                title?: string;
            }>;
            const { message, type = 'status', title } = customEvent.detail || {};
            if (!message) {
                return;
            }

            const newToast: ToastItem = {
                id: `toast-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
                message,
                type,
                title: title ?? (type === 'error' ? 'Action Failed' : 'Status Updated'),
                timestamp: Date.now(),
            };

            setToasts((prev) => [newToast, ...prev.slice(0, 3)]);
        };

        window.addEventListener('app:toast', handleCustomToast);
        return () => window.removeEventListener('app:toast', handleCustomToast);
    }, []);

    const removeToast = (id: string) => {
        setToasts((prev) => prev.filter((t) => t.id !== id));
    };

    if (toasts.length === 0) {
        return null;
    }

    return (
        <aside
            aria-label="Notifications"
            aria-live="polite"
            className="pointer-events-none fixed top-4 right-4 z-[60] flex w-full max-w-sm flex-col gap-2.5 sm:top-5 sm:right-6 sm:max-w-md"
        >
            {toasts.map((toast) => (
                <ToastItemView key={toast.id} toast={toast} onDismiss={() => removeToast(toast.id)} />
            ))}
        </aside>
    );
}

function ToastItemView({ toast, onDismiss }: { toast: ToastItem; onDismiss: () => void }) {
    const [paused, setPaused] = useState(false);
    const [progress, setProgress] = useState(100);
    const duration = 4500; // 4.5 seconds

    useEffect(() => {
        if (paused) {
            return;
        }

        const interval = 50;
        const step = (interval / duration) * 100;

        const timer = setInterval(() => {
            setProgress((prev) => {
                if (prev <= step) {
                    clearInterval(timer);
                    onDismiss();
                    return 0;
                }
                return prev - step;
            });
        }, interval);

        return () => clearInterval(timer);
    }, [paused, onDismiss]);

    const isError = toast.type === 'error';
    const isSuccess = toast.type === 'success';

    const borderColor = isError
        ? 'border-destructive/30'
        : isSuccess
          ? 'border-emerald-600/30'
          : 'border-primary/30';

    const bgColor = isError
        ? 'bg-destructive/10'
        : isSuccess
          ? 'bg-emerald-500/10'
          : 'bg-primary/10';

    const iconColor = isError
        ? 'text-destructive'
        : isSuccess
          ? 'text-emerald-600'
          : 'text-primary';

    const progressBarColor = isError
        ? 'bg-destructive'
        : isSuccess
          ? 'bg-emerald-600'
          : 'bg-primary';

    return (
        <div
            role="status"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            className={`pointer-events-auto relative overflow-hidden rounded-2xl border ${borderColor} bg-card/95 p-4 text-card-foreground shadow-xl backdrop-blur-md transition-all duration-300 animate-in fade-in slide-in-from-top-3`}
        >
            <div className="flex items-start gap-3">
                <div className={`mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-xl ${bgColor} ${iconColor}`}>
                    {isError ? (
                        <AlertCircle className="size-4.5 stroke-[2.5]" aria-hidden />
                    ) : isSuccess ? (
                        <CheckCircle2 className="size-4.5 stroke-[2.5]" aria-hidden />
                    ) : (
                        <Info className="size-4.5 stroke-[2.5]" aria-hidden />
                    )}
                </div>

                <div className="min-w-0 flex-1">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-xs font-bold tracking-wide uppercase text-foreground">
                            {toast.title}
                        </p>
                        <button
                            type="button"
                            onClick={onDismiss}
                            className="rounded-lg p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            aria-label="Dismiss notification"
                        >
                            <X className="size-4" />
                        </button>
                    </div>
                    <p className="mt-1 text-sm font-medium leading-relaxed text-foreground/90">
                        {toast.message}
                    </p>
                </div>
            </div>

            {/* Auto-dismiss progress bar */}
            <div className="absolute inset-x-0 bottom-0 h-1 bg-muted/40">
                <div
                    className={`h-full transition-all duration-75 ${progressBarColor}`}
                    style={{ width: `${progress}%` }}
                />
            </div>
        </div>
    );
}

