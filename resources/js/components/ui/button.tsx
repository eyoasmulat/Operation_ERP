import type { ButtonHTMLAttributes } from 'react';

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: 'primary' | 'secondary';
    loading?: boolean;
};

const variants = {
    primary: 'bg-brand-teal text-white hover:bg-brand-teal-hover disabled:bg-brand-teal/50',
    secondary: 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50 disabled:text-slate-400',
};

export default function Button({ variant = 'primary', loading = false, className = '', children, disabled, ...props }: Props) {
    return (
        <button
            {...props}
            disabled={disabled || loading}
            className={`inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-medium ${variants[variant]} ${className}`}
        >
            {loading ? 'Please wait…' : children}
        </button>
    );
}
