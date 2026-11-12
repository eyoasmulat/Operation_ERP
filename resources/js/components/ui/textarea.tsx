import type { TextareaHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

type Props = TextareaHTMLAttributes<HTMLTextAreaElement> & {
    hasError?: boolean;
};

export default function Textarea({ hasError = false, className = '', rows = 4, ...props }: Props) {
    return (
        <textarea
            {...props}
            rows={rows}
            className={cn(
                'block w-full rounded-xl border bg-card p-3.5 text-sm text-foreground shadow-2xs outline-none transition-all placeholder:text-muted-foreground/70',
                hasError
                    ? 'border-destructive focus:border-destructive focus:ring-3 focus:ring-destructive/15'
                    : 'border-input hover:border-primary/40 focus:border-primary focus:ring-3 focus:ring-primary/15',
                className,
            )}
        />
    );
}
