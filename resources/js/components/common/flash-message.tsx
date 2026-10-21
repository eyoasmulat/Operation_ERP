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
            className={`mb-4 rounded-md p-3 text-sm ring-1 ${
                isError
                    ? 'bg-red-50 text-red-800 ring-red-200'
                    : 'bg-emerald-50 text-emerald-800 ring-emerald-200'
            }`}
        >
            {message}
        </div>
    );
}
