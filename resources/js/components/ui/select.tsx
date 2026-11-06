import type { SelectHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

type Props = SelectHTMLAttributes<HTMLSelectElement> & {
    hasError?: boolean;
};

export default function Select({ hasError = false, className = '', children, ...props }: Props) {
    return (
        <select
            {...props}
            className={cn(
                'block h-11 w-full rounded-xl border bg-white px-3.5 text-sm text-[#0A1F44] shadow-2xs outline-none transition-all',
                hasError
                    ? 'border-destructive focus:border-destructive focus:ring-4 focus:ring-destructive/15'
                    : 'border-[#C8DCF8] hover:border-[#BED6F7] focus:border-[#0057C6] focus:ring-4 focus:ring-[#0057C6]/15',
                className,
            )}
        >
            {children}
        </select>
    );
}
