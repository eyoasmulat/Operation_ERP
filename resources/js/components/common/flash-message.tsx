import { usePage } from '@inertiajs/react';
import type { SharedProps } from '../../types';

export default function FlashMessage() {
    const { flash } = usePage<SharedProps>().props;
    const message = flash?.success ?? flash?.status ?? flash?.error;

    if (!message) {
        return null;
    }

    const isError = Boolean(flash?.error) && !flash?.success && !flash?.status;

    return (
        <div
            role={isError ? 'alert' : 'status'}
            className={`mb-4 rounded-xl border p-3.5 text-sm font-medium ${
                isError ? 'border-red-200 bg-red-50 text-red-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'
            }`}
        >
            {message}
        </div>
    );
}
