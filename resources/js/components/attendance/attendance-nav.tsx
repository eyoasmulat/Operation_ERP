import { Link, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { SharedProps } from '../../types';

export default function AttendanceNav({ current }: { current: 'records' | 'corrections' | 'schedules' | 'statuses' }) {
    const { auth } = usePage<SharedProps>().props;
    const can = (permission: string) => auth.permissions.includes(permission);

    const links = [
        { key: 'records', href: '/attendance', label: 'Records', show: true },
        { key: 'corrections', href: '/attendance/corrections', label: 'Correction requests', show: true },
        { key: 'schedules', href: '/attendance/schedules', label: 'Work schedules', show: can('attendance.manage_schedules') },
        { key: 'statuses', href: '/attendance/statuses', label: 'Attendance statuses', show: can('attendance.manage_schedules') || can('system_settings.view') },
    ].filter((link) => link.show);

    return (
        <nav
            aria-label="Attendance navigation"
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
