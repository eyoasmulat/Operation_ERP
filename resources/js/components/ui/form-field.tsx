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
            <label htmlFor={htmlFor} className="mb-1 block text-sm font-medium text-slate-700">
                {label}
                {required && <span className="ml-0.5 text-red-600">*</span>}
            </label>
            {children}
            <InputError message={error} />
        </div>
    );
}
