import { Link } from '@inertiajs/react';
import { cn } from '../../lib/utils';

type Current = 'plans' | 'my-week' | 'review' | 'rollup' | 'reports' | 'commitment-statuses';

export default function WeeklyPlanNav({ current }: { current?: Current }) {
    const links: { key: Current; href: string; label: string }[] = [
        { key: 'plans', href: '/weekly-plans', label: 'All plans' },
        { key: 'my-week', href: '/weekly-plans/my-week', label: 'My week' },
        { key: 'review', href: '/weekly-plans/review', label: 'Awaiting review' },
        { key: 'rollup', href: '/weekly-plans/rollup', label: 'Week rollup' },
        { key: 'reports', href: '/weekly-plans/reports', label: 'Reports' },
        { key: 'commitment-statuses', href: '/weekly-plans/commitment-statuses', label: 'Commitment statuses' },
    ];

    return (
        <nav
            aria-label="Weekly planning navigation"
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
                            'flex items-center gap-2 rounded-[10px] px-3.5 py-1.5 text-sm whitespace-nowrap transition-all duration-150',
                            active
                                ? 'border border-[#BED6F7] bg-(--ait-card-header-well) font-bold text-primary shadow-xs'
                                : 'border border-transparent font-medium text-[#4A607F] hover:bg-[#EEF4FB] hover:text-foreground',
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
