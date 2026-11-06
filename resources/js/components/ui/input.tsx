import type { InputHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

type Props = InputHTMLAttributes<HTMLInputElement> & {
    hasError?: boolean;
};

export default function Input({ hasError = false, className = '', ...props }: Props) {
    return (
        <input
            {...props}
            className={cn(
                'block h-11 w-full rounded-xl border bg-white px-3.5 text-sm text-[#0A1F44] shadow-2xs outline-none transition-all placeholder:text-[#889AB5]',
                hasError
                    ? 'border-destructive focus:border-destructive focus:ring-4 focus:ring-destructive/15'
                    : 'border-[#C8DCF8] hover:border-[#BED6F7] focus:border-[#0057C6] focus:ring-4 focus:ring-[#0057C6]/15',
                className,
            )}
        />
    );
}
