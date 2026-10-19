import type { TextareaHTMLAttributes } from 'react';

type Props = TextareaHTMLAttributes<HTMLTextAreaElement> & {
    hasError?: boolean;
};

export default function Textarea({ hasError = false, className = '', rows = 4, ...props }: Props) {
    return (
        <textarea
            {...props}
            rows={rows}
            className={`block w-full rounded-md border px-3 py-2 text-sm text-slate-900 shadow-sm placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 ${
                hasError ? 'border-red-400' : 'border-slate-300'
            } ${className}`}
        />
    );
}
