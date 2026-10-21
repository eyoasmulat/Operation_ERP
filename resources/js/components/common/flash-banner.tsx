import { usePage } from '@inertiajs/react';
import type { SharedProps } from '../../types';

export default function FlashBanner() {
    const { flash } = usePage<SharedProps>().props;

    if (!flash?.success && !flash?.error && !flash?.status) {
        return null;
    }

    return (
        <div className="mb-4 space-y-2">
            {flash.success && (
                <p role="status" className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800 ring-1 ring-emerald-200">
                    {flash.success}
                </p>
            )}
            {flash.error && (
                <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800 ring-1 ring-red-200">
                    {flash.error}
                </p>
            )}
            {flash.status && (
                <p role="status" className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200">
                    {flash.status}
                </p>
            )}
        </div>
    );
}
