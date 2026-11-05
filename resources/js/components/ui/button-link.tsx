import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '../../lib/utils';

type Props = { href: string; variant?: 'primary' | 'secondary' | 'outline'; children: ReactNode; className?: string };

const variants = {
    primary: 'bg-primary text-primary-foreground hover:bg-brand-teal-hover',
    secondary: 'border border-input bg-card text-foreground hover:bg-secondary hover:text-secondary-foreground',
    outline: 'border border-input bg-card text-foreground hover:bg-secondary hover:text-secondary-foreground',
};

export default function ButtonLink({ href, variant = 'primary', children, className }: Props) {
    return (
        <Link
            href={href}
            className={cn(
                'inline-flex h-10 items-center justify-center gap-2 rounded-[10px] px-4 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none',
                variants[variant],
                className,
            )}
        >
            {children}
        </Link>
    );
}
