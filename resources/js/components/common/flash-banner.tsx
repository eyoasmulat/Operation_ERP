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
                <p role="status" className="rounded-xl border border-[#B4E8CD] bg-[#E4F6EC] px-4 py-3 text-sm font-semibold text-[#0F7A4A]">
                    {flash.success}
                </p>
            )}
            {flash.error && (
                <p role="alert" className="rounded-xl border border-[#FECDCA] bg-[#FDECEA] px-4 py-3 text-sm font-semibold text-[#B42318]">
                    {flash.error}
                </p>
            )}
            {flash.status && (
                <p role="status" className="relative overflow-hidden rounded-xl border border-[#BED6F7] bg-[#E8F1FF] px-4 py-3 pl-4 text-sm font-semibold text-[#003F94] before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-[#0057C6]">
                    {flash.status}
                </p>
            )}
        </div>
    );
}
