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
        <div className="space-y-2">
            <label htmlFor={htmlFor} className="block text-xs font-bold uppercase tracking-wider text-[#33466B]">
                {label}
                {required && <span className="ml-1 text-destructive font-bold">*</span>}
            </label>
            {children}
            <InputError message={error} />
        </div>
    );
}
