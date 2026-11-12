import type { ReactNode } from 'react';
import InputError from './input-error';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    htmlFor: string;
    error?: string;
    hint?: string;
    required?: boolean;
    className?: string;
    children: ReactNode;
};

export default function FormField({ label, htmlFor, error, hint, required = false, className = '', children }: Props) {
    return (
        <div className={cn('space-y-1.5', className)}>
            <label htmlFor={htmlFor} className="block text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">
                {label}
                {required && <span className="ml-1 text-destructive font-bold">*</span>}
            </label>
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}
