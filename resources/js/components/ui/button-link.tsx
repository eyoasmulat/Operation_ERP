import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '../../lib/utils';

type Props = {
    href: string;
    variant?: 'primary' | 'secondary' | 'outline' | 'ghost';
    size?: 'default' | 'sm' | 'lg' | 'icon';
    children: ReactNode;
    className?: string;
};

const sizes = {
    default: 'h-10 px-4',
    sm: 'h-9 px-3 text-xs',
    lg: 'h-11 px-6',
    icon: 'size-9 p-0',
};

const variants = {
    primary:
        'bg-primary text-primary-foreground shadow-xs hover:bg-[#004AAD] hover:shadow-sm active:scale-[0.99] transition-all font-semibold',
    secondary:
        'border border-border bg-card text-foreground hover:bg-secondary hover:text-primary hover:border-primary/30 shadow-2xs active:scale-[0.99] transition-all font-semibold',
    outline:
        'border border-border bg-card text-foreground hover:bg-secondary hover:text-primary hover:border-primary/30 shadow-2xs active:scale-[0.99] transition-all font-semibold',
    ghost:
        'text-foreground/80 hover:bg-secondary/60 hover:text-primary transition-all font-semibold',
};

export default function ButtonLink({ href, variant = 'primary', size = 'default', children, className }: Props) {
    return (
        <Link
            href={href}
            className={cn(
                'inline-flex items-center justify-center gap-2 rounded-xl text-sm font-semibold whitespace-nowrap transition-colors focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none',
                sizes[size],
                variants[variant],
                className,
            )}
        >
            {children}
        </Link>
    );
}
