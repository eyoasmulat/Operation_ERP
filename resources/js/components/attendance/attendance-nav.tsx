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
        <nav className="no-scrollbar flex gap-7 overflow-x-auto border-b border-border" aria-label="Attendance">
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
