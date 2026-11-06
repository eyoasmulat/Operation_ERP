import type { ButtonHTMLAttributes } from 'react';
import { cn } from '../../lib/utils';

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: 'primary' | 'secondary' | 'danger' | 'outline' | 'ghost' | 'default';
    size?: 'default' | 'sm' | 'lg' | 'icon';
    loading?: boolean;
};

const variants = {
    primary:
        'bg-[#0057C6] text-white shadow-[0_4px_14px_rgba(0,87,198,0.35)] hover:bg-[#004AAD] hover:shadow-[0_6px_20px_rgba(0,87,198,0.45)] hover:-translate-y-0.5 active:translate-y-0 transition-all font-bold tracking-tight disabled:opacity-50 disabled:pointer-events-none disabled:shadow-none',
    default:
        'bg-[#0057C6] text-white shadow-[0_4px_14px_rgba(0,87,198,0.35)] hover:bg-[#004AAD] hover:shadow-[0_6px_20px_rgba(0,87,198,0.45)] hover:-translate-y-0.5 active:translate-y-0 transition-all font-bold tracking-tight disabled:opacity-50 disabled:pointer-events-none disabled:shadow-none',
    secondary:
        'border border-[#C8DCF8] bg-white text-[#0A1F44] hover:bg-[#EEF4FB] hover:border-[#BED6F7] shadow-2xs active:translate-y-0 transition-all font-semibold disabled:opacity-50',
    outline:
        'border border-[#C8DCF8] bg-white text-[#0A1F44] hover:bg-[#EEF4FB] hover:border-[#BED6F7] shadow-2xs active:translate-y-0 transition-all font-semibold disabled:opacity-50',
    ghost: 'text-[#0A1F44] hover:bg-[#EEF4FB] hover:text-[#0057C6] transition-all font-semibold disabled:opacity-50',
    danger:
        'bg-destructive text-white shadow-[0_4px_14px_rgba(180,35,24,0.35)] hover:shadow-[0_6px_20px_rgba(180,35,24,0.45)] hover:-translate-y-0.5 active:translate-y-0 transition-all font-bold disabled:opacity-50',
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
