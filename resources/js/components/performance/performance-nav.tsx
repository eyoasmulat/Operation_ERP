import { Link, usePage } from '@inertiajs/react';
import { cn } from '../../lib/utils';
import type { SharedProps } from '../../types';

export type PerformanceSection = 'reviews' | 'me' | 'team' | 'goals' | 'feedback' | 'development' | 'reports' | 'cycles' | 'criteria';

/** The pill navigation of the Performance module (Reviews, My performance, My team, Goals, ...). */
export default function PerformanceNav({ current }: { current?: PerformanceSection }) {
    const { auth } = usePage<SharedProps>().props;
    const canConfigure = auth.permissions.includes('performance.configure');

    const links: { key: PerformanceSection; href: string; label: string; show: boolean }[] = [
        { key: 'reviews', href: '/performance', label: 'Reviews', show: true },
        { key: 'me', href: '/performance/me', label: 'My performance', show: true },
        { key: 'team', href: '/performance/team', label: 'My team', show: true },
        { key: 'goals', href: '/performance/goals', label: 'Goals', show: true },
        { key: 'feedback', href: '/performance/feedback', label: 'Feedback', show: true },
        { key: 'development', href: '/performance/development', label: 'Development', show: true },
        { key: 'reports', href: '/performance/reports', label: 'Reports', show: true },
        { key: 'cycles', href: '/performance/cycles', label: 'Cycles', show: canConfigure },
        { key: 'criteria', href: '/performance/criteria', label: 'Criteria', show: canConfigure },
    ];

    return (
        <nav
            aria-label="Performance sections"
            className="no-scrollbar mb-6 inline-flex max-w-full flex-wrap items-center gap-1.5 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-2xs lg:hidden"
        >
            {links
                .filter((link) => link.show)
                .map((link) => {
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

/** Pill-shaped tabs (the review detail tabs in the design). Pass to TabsList / TabsTrigger `className`. */
export const pillTabsList = 'flex-wrap items-center gap-2 overflow-visible';
export const pillTab =
    'mb-0 h-9 rounded-full border border-b border-border bg-card px-4 text-sm font-semibold text-foreground hover:bg-secondary data-[state=active]:border-primary data-[state=active]:bg-primary data-[state=active]:text-primary-foreground';
