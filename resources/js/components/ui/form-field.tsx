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
        <div>
            <label htmlFor={htmlFor} className="mb-1.5 block text-[13px] font-semibold text-foreground">
                {label}
                {required && <span className="ml-0.5 text-destructive">*</span>}
            </label>
            {children}
            <InputError message={error} />
        </div>
    );
}
