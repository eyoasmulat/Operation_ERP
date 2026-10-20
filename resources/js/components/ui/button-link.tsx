import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = { href: string; variant?: 'primary' | 'secondary'; children: ReactNode };

const variants = {
    primary: 'bg-brand-teal text-white hover:bg-brand-teal-hover',
    secondary: 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50',
};

export default function ButtonLink({ href, variant = 'primary', children }: Props) {
    return (
        <Link
            href={href}
            className={`inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-medium ${variants[variant]}`}
        >
            {children}
        </Link>
    );
}
