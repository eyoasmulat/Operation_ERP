import type { ReactNode } from 'react';
import InputError from './input-error';

type Props = {
    label: string;
    htmlFor: string;
    error?: string;
    required?: boolean;
    children: ReactNode;
};

export default function FormField({ label, htmlFor, error, required = false, children }: Props) {
    return (
        <div className="space-y-1.5">
            <label htmlFor={htmlFor} className="block text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">
                {label}
                {required && <span className="ml-1 text-destructive font-bold">*</span>}
            </label>
            {children}
            <InputError message={error} />
        </div>
    );
}
