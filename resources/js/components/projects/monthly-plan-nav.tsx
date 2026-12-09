import { Link } from '@inertiajs/react';
import { cn } from '../../lib/utils';

type Current = 'plans' | 'my-month' | 'review' | 'rollup' | 'reports' | 'commitment-statuses';

export default function MonthlyPlanNav({ current }: { current?: Current }) {
    const links: { key: Current; href: string; label: string }[] = [
        { key: 'plans', href: '/monthly-plans', label: 'All plans' },
        { key: 'my-month', href: '/monthly-plans/my-month', label: 'My month' },
        { key: 'review', href: '/monthly-plans/review', label: 'Awaiting review' },
        { key: 'rollup', href: '/monthly-plans/rollup', label: 'Month rollup' },
        { key: 'reports', href: '/monthly-plans/reports', label: 'Reports' },
        { key: 'commitment-statuses', href: '/monthly-plans/commitment-statuses', label: 'Commitment statuses' },
    ];

    return (
        <nav
            aria-label="Monthly planning navigation"
            className="no-scrollbar mb-6 inline-flex max-w-full flex-wrap items-center gap-1.5 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-2xs lg:hidden"
        >
            {links.map((link) => {
                const active = link.key === current;

                return (
                    <Link
                        key={link.key}
                        href={link.href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            'flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-sm whitespace-nowrap transition-all duration-150',
                            active
                                ? 'border border-primary/20 bg-primary/5 font-semibold text-primary shadow-xs'
                                : 'border border-transparent font-medium text-muted-foreground hover:bg-muted/50 hover:text-foreground',
                        )}
                    >
                        {active && <span className="size-1.5 rounded-full bg-primary" aria-hidden />}
                        {link.label}
                    </Link>
                );
            })}
        </nav>
    );
}
