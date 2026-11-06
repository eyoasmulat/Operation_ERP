import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '../../lib/utils';

type Props = { href: string; variant?: 'primary' | 'secondary' | 'outline'; children: ReactNode; className?: string };

const variants = {
    primary:
        'bg-[#0057C6] text-white shadow-[0_4px_14px_rgba(0,87,198,0.35)] hover:bg-[#004AAD] hover:shadow-[0_6px_20px_rgba(0,87,198,0.45)] hover:-translate-y-0.5 active:translate-y-0 transition-all font-bold tracking-tight',
    secondary:
        'border border-[#C8DCF8] bg-white text-[#0A1F44] hover:bg-[#EEF4FB] hover:border-[#BED6F7] shadow-2xs active:translate-y-0 transition-all font-semibold',
    outline:
        'border border-[#C8DCF8] bg-white text-[#0A1F44] hover:bg-[#EEF4FB] hover:border-[#BED6F7] shadow-2xs active:translate-y-0 transition-all font-semibold',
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
