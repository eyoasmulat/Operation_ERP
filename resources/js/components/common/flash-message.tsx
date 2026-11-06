import { usePage } from '@inertiajs/react';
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
                className="mb-4 rounded-xl border border-[#FECDCA] bg-[#FDECEA] p-3.5 pl-4 text-sm font-semibold text-[#B42318]"
            >
                {message}
            </div>
        );
    }

    if (isStatus) {
        return (
            <div
                role="status"
                className="relative mb-4 overflow-hidden rounded-xl border border-[#BED6F7] bg-[#E8F1FF] p-3.5 pl-4 text-sm font-semibold text-[#003F94] before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-[#0057C6]"
            >
                {message}
            </div>
        );
    }

    return (
        <div
            role="status"
            className="mb-4 rounded-xl border border-[#B4E8CD] bg-[#E4F6EC] p-3.5 pl-4 text-sm font-semibold text-[#0F7A4A]"
        >
            {message}
        </div>
    );
}
