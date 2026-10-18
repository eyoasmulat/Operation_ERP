import type { ReactNode } from 'react';
import InputError from './input-error';

type Props = {
    label: string;
    htmlFor: string;
    error?: string;
    required?: boolean;
    children: ReactNode;
};

export default function FormField({ label, htmlFor, error, required, children }: Props) {
    return (
        <div>
            <label htmlFor={htmlFor} className="block text-sm font-medium text-slate-700">
                {label}
                {required && <span className="text-red-600"> *</span>}
            </label>
            <div className="mt-1">{children}</div>
            <InputError message={error} />
        </div>
    );
}