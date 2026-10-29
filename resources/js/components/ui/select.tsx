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
                'block h-10 w-full rounded-[10px] border bg-card px-3 text-sm text-foreground focus:ring-3 focus:outline-none',
                hasError
                    ? 'border-destructive focus:border-destructive focus:ring-destructive/15'
                    : 'border-input focus:border-ring focus:ring-ring/15',
                className,
            )}
        >
            {children}
        </select>
    );
}
