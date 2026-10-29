import type { ButtonHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: 'primary' | 'secondary' | 'danger';
    loading?: boolean;
};

const variants = {
    primary: 'bg-primary text-primary-foreground hover:bg-brand-teal-hover disabled:opacity-50',
    secondary: 'border border-input bg-card text-foreground hover:bg-secondary hover:text-secondary-foreground disabled:opacity-50',
    danger: 'bg-destructive text-white hover:opacity-90 disabled:opacity-50',
};

export default function Button({ variant = 'primary', loading = false, className = '', children, disabled, ...props }: Props) {
    return (
        <button
            {...props}
            disabled={disabled || loading}
            className={cn(
                'inline-flex h-10 items-center justify-center gap-2 rounded-[10px] px-4 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none disabled:cursor-not-allowed',
                variants[variant],
                className,
            )}
        >
            {loading ? 'Please wait…' : children}
        </button>
    );
}
