import { Link, usePage } from '@inertiajs/react';
import type { SharedProps } from '../../types';

/** Links between the attendance screens; each is only shown to people who may open it. */
export default function AttendanceNav({ current }: { current: 'records' | 'exceptions' | 'corrections' | 'schedules' }) {
    const { auth } = usePage<SharedProps>().props;
    const can = (permission: string) => auth.permissions.includes(permission);

    const links = [
        { key: 'records', href: '/attendance', label: 'Records', show: true },
        { key: 'exceptions', href: '/attendance/exceptions', label: 'Exceptions', show: true },
        { key: 'corrections', href: '/attendance/corrections', label: 'Correction requests', show: true },
        { key: 'schedules', href: '/attendance/schedules', label: 'Work schedules', show: can('attendance.manage_schedules') },
    ].filter((link) => link.show);

    return (
        <nav className="flex flex-wrap items-center gap-2" aria-label="Attendance">
            {links.map((link) => (
                <Link
                    key={link.key}
                    href={link.href}
                    aria-current={link.key === current ? 'page' : undefined}
                    className={`rounded-full px-3 py-1 text-sm font-medium ${link.key === current ? 'bg-brand-teal text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'}`}
                >
                    {link.label}
                </Link>
            ))}
        </nav>
    );
}
