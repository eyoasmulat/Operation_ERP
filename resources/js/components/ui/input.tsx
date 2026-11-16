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
                'block h-10 w-full rounded-xl border bg-card px-3.5 text-sm text-foreground shadow-2xs outline-none transition-all placeholder:text-muted-foreground/70',
                hasError
                    ? 'border-destructive focus:border-destructive focus:ring-3 focus:ring-destructive/15'
                    : 'border-input hover:border-primary/40 focus:border-primary focus:ring-3 focus:ring-primary/15',
                className,
            )}
        />
    );
}
