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
                'block w-full rounded-[10px] border bg-card px-3 py-2.5 text-sm text-foreground placeholder:text-muted-foreground focus:ring-3 focus:outline-none',
                hasError
                    ? 'border-destructive focus:border-destructive focus:ring-destructive/15'
                    : 'border-input focus:border-ring focus:ring-ring/15',
                className,
            )}
        />
    );
}
