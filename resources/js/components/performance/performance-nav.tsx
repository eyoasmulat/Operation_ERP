import { Link, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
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
        <nav aria-label="Performance sections" className="no-scrollbar -mx-1 flex gap-2 overflow-x-auto px-1 py-1">
            {links
                .filter((link) => link.show)
                .map((link) => (
                    <Link
                        key={link.key}
                        href={link.href}
                        aria-current={link.key === current ? 'page' : undefined}
                        className={cn(
                            'inline-flex h-9 shrink-0 items-center rounded-full border px-4 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none',
                            link.key === current ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card text-foreground hover:bg-secondary hover:text-secondary-foreground',
                        )}
                    >
                        {link.label}
                    </Link>
                ))}
        </nav>
    );
}

/** Pill-shaped tabs (the review detail tabs in the design). Pass to TabsList / TabsTrigger `className`. */
export const pillTabsList = 'flex-wrap items-center gap-2 overflow-visible';
export const pillTab =
    'mb-0 h-9 rounded-full border border-b border-border bg-card px-4 text-sm font-semibold text-foreground hover:bg-secondary data-[state=active]:border-primary data-[state=active]:bg-primary data-[state=active]:text-primary-foreground';
