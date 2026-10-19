import type { SelectHTMLAttributes } from 'react';

type Props = SelectHTMLAttributes<HTMLSelectElement> & {
    hasError?: boolean;
};

export default function Select({ hasError = false, className = '', children, ...props }: Props) {
    return (
        <select
            {...props}
            className={`block w-full rounded-md border bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 ${
                hasError ? 'border-red-400' : 'border-slate-300'
            } ${className}`}
        >
            {children}
        </select>
    );
}
