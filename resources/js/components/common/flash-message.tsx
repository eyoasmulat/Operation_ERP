import { usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Info } from 'lucide-react';
import type { SharedProps } from '../../types';

export default function FlashMessage() {
    const { flash } = usePage<SharedProps>().props;
    const message = flash?.success ?? flash?.status ?? flash?.error;

    if (!message) {
        return null;
    }

    const isError = Boolean(flash?.error) && !flash?.success && !flash?.status;
    const isStatus = Boolean(flash?.status) && !flash?.success && !flash?.error;

    if (isError) {
        return (
            <div
                role="alert"
                className="mb-4 flex items-start gap-3 rounded-xl border border-destructive/25 bg-destructive/10 p-3.5 pl-4 text-sm font-semibold text-destructive shadow-2xs"
            >
                <AlertCircle className="mt-0.5 size-4.5 shrink-0" />
                <div className="flex-1 leading-snug">{message}</div>
            </div>
        );
    }

    if (isStatus) {
        return (
            <div
                role="status"
                className="relative mb-4 flex items-start gap-3 overflow-hidden rounded-xl border border-primary/20 bg-primary/5 p-3.5 pl-4 text-sm font-semibold text-primary shadow-2xs before:absolute before:inset-y-0 before:left-0 before:w-1 before:bg-linear-to-b before:from-[#0057C6] before:to-[#4DA3FF]"
            >
                <Info className="mt-0.5 size-4.5 shrink-0 text-primary" />
                <div className="flex-1 leading-snug">{message}</div>
            </div>
        );
    }

    return (
        <div
            role="status"
            className="mb-4 flex items-start gap-3 rounded-xl border border-emerald-600/20 bg-emerald-600/10 p-3.5 pl-4 text-sm font-semibold text-emerald-800 shadow-2xs"
        >
            <CheckCircle2 className="mt-0.5 size-4.5 shrink-0 text-emerald-600" />
            <div className="flex-1 leading-snug">{message}</div>
        </div>
    );
}
