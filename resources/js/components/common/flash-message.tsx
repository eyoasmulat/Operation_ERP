import { usePage } from '@inertiajs/react';
import type { SharedProps } from '../../types';

export default function FlashMessage() {
    const { flash } = usePage<SharedProps>().props;

    if (!flash?.status) {
        return null;
    }

    return (
        <div role="status" className="mb-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800 ring-1 ring-emerald-200">
            {flash.status}
        </div>
    );
}
