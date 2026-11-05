import { Link } from '@inertiajs/react';
import { cn } from '../../lib/utils';

type Current = 'plans' | 'my-week' | 'review' | 'rollup' | 'commitment-statuses';

export default function WeeklyPlanNav({ current }: { current: Current }) {
    const links: { key: Current; href: string; label: string }[] = [
        { key: 'plans', href: '/weekly-plans', label: 'All plans' },
        { key: 'my-week', href: '/weekly-plans/my-week', label: 'My week' },
        { key: 'review', href: '/weekly-plans/review', label: 'Awaiting review' },
        { key: 'rollup', href: '/weekly-plans/rollup', label: 'Week rollup' },
        { key: 'commitment-statuses', href: '/weekly-plans/commitment-statuses', label: 'Commitment statuses' },
    ];

    return (
        <nav className="no-scrollbar flex gap-7 overflow-x-auto border-b border-border" aria-label="Weekly planning">
            {links.map((link) => (
                <Link
                    key={link.key}
                    href={link.href}
                    aria-current={link.key === current ? 'page' : undefined}
                    className={cn(
                        '-mb-px inline-flex h-12 shrink-0 items-center border-b-2 text-sm font-medium whitespace-nowrap transition-colors',
                        link.key === current ? 'border-primary font-semibold text-primary' : 'border-transparent text-muted-foreground hover:text-foreground',
                    )}
                >
                    {link.label}
                </Link>
            ))}
        </nav>
    );
}
