import type { ButtonHTMLAttributes } from 'react';
import { cn } from '../../lib/utils';

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: 'primary' | 'secondary' | 'danger' | 'outline' | 'ghost' | 'default';
    size?: 'default' | 'sm' | 'lg' | 'icon';
    loading?: boolean;
};

const variants = {
    primary:
        'bg-primary text-primary-foreground shadow-xs hover:bg-[#004AAD] hover:shadow-sm active:scale-[0.99] transition-all font-semibold disabled:opacity-50 disabled:pointer-events-none disabled:shadow-none',
    default:
        'bg-primary text-primary-foreground shadow-xs hover:bg-[#004AAD] hover:shadow-sm active:scale-[0.99] transition-all font-semibold disabled:opacity-50 disabled:pointer-events-none disabled:shadow-none',
    secondary:
        'border border-border bg-card text-foreground hover:bg-secondary hover:text-primary hover:border-primary/30 shadow-2xs active:scale-[0.99] transition-all font-semibold disabled:opacity-50',
    outline:
        'border border-border bg-card text-foreground hover:bg-secondary hover:text-primary hover:border-primary/30 shadow-2xs active:scale-[0.99] transition-all font-semibold disabled:opacity-50',
    ghost:
        'text-foreground/80 hover:bg-secondary/60 hover:text-primary transition-all font-semibold disabled:opacity-50',
    danger:
        'bg-destructive text-white shadow-xs hover:bg-destructive/90 active:scale-[0.99] transition-all font-semibold disabled:opacity-50',
};

const sizes = {
    default: 'h-10 px-4',
    sm: 'h-9 px-3 text-xs',
    lg: 'h-11 px-6',
    icon: 'size-9 p-0',
};

export default function Button({
    variant = 'primary',
    size = 'default',
    loading = false,
    className = '',
    children,
    disabled,
    ...props
}: Props) {
    return (
        <button
            {...props}
            disabled={disabled || loading}
            className={cn(
                'inline-flex items-center justify-center gap-2 rounded-xl text-sm font-semibold whitespace-nowrap transition-colors focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none disabled:cursor-not-allowed',
                sizes[size],
                variants[variant],
                className,
            )}
        >
            {loading ? 'Please wait…' : children}
        </button>
    );
}
