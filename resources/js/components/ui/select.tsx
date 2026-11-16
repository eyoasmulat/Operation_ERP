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
                'block h-10 w-full rounded-xl border bg-card px-3.5 text-sm text-foreground shadow-2xs outline-none transition-all',
                hasError
                    ? 'border-destructive focus:border-destructive focus:ring-3 focus:ring-destructive/15'
                    : 'border-input hover:border-primary/40 focus:border-primary focus:ring-3 focus:ring-primary/15',
                className,
            )}
        >
            {children}
        </select>
    );
}
