import type { ButtonHTMLAttributes } from 'react';
import { cn } from '../../lib/utils';

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: 'primary' | 'secondary' | 'danger' | 'outline' | 'ghost' | 'default';
    size?: 'default' | 'sm' | 'lg' | 'icon';
    loading?: boolean;
};

const variants = {
    primary: 'bg-primary text-primary-foreground hover:bg-brand-teal-hover disabled:opacity-50',
    default: 'bg-primary text-primary-foreground hover:bg-brand-teal-hover disabled:opacity-50',
    secondary: 'border border-input bg-card text-foreground hover:bg-secondary hover:text-secondary-foreground disabled:opacity-50',
    outline: 'border border-input bg-card text-foreground hover:bg-secondary hover:text-secondary-foreground disabled:opacity-50',
    ghost: 'text-foreground hover:bg-secondary hover:text-secondary-foreground disabled:opacity-50',
    danger: 'bg-destructive text-white hover:opacity-90 disabled:opacity-50',
};

const sizes = {
    default: 'h-10 px-4',
    sm: 'h-9 px-3 text-xs',
    lg: 'h-11 px-6',
    icon: 'size-9 p-0',
};

export default function Button({ variant = 'primary', size = 'default', loading = false, className = '', children, disabled, ...props }: Props) {
    return (
        <button
            {...props}
            disabled={disabled || loading}
            className={cn(
                'inline-flex items-center justify-center gap-2 rounded-[10px] text-sm font-semibold whitespace-nowrap transition-colors focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none disabled:cursor-not-allowed',
                sizes[size],
                variants[variant],
                className,
            )}
        >
            {loading ? 'Please wait…' : children}
        </button>
    );
}
