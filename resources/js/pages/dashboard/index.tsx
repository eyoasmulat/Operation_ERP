import { Head, Link, usePage } from '@inertiajs/react';
import type { SharedProps } from '../../types';

const stats = [
    { label: 'Total employees', value: '248', hint: '+12 this month', hintTone: 'up' as const },
    { label: 'Organizational units', value: '18', hint: '2 new', hintTone: 'neutral' as const },
    { label: 'Active user accounts', value: '231', hint: '93% of staff', hintTone: 'neutral' as const },
    { label: 'Pending changes', value: '7', hint: 'Needs review', hintTone: 'warn' as const },
];

const hireMonths = [
    { label: 'May', value: 8 },
    { label: 'Jun', value: 12 },
    { label: 'Jul', value: 10 },
    { label: 'Aug', value: 16 },
    { label: 'Sep', value: 18 },
    { label: 'Oct', value: 22 },
];

const headcountByUnit = [
    { label: 'Operations', value: 84 },
    { label: 'Engineering', value: 52 },
    { label: 'Sales', value: 41 },
    { label: 'Finance', value: 23 },
    { label: 'Human Resources', value: 13 },
];

const recentActivity = [
    {
        initials: 'HB',
        color: 'bg-sky-600',
        text: 'Hanna Bekele was moved to Operations',
        time: '2h ago',
    },
    {
        initials: 'DC',
        color: 'bg-violet-600',
        text: 'Daniel Chala invited as a user account',
        time: '5h ago',
    },
    {
        initials: 'SA',
        color: 'bg-brand-teal',
        text: 'Sales unit headcount updated',
        time: 'Yesterday',
    },
    {
        initials: 'MR',
        color: 'bg-amber-600',
        text: 'Marta Reta role changed to Unit Manager',
        time: 'Yesterday',
    },
];

function hintClass(tone: 'up' | 'neutral' | 'warn'): string {
    if (tone === 'up') {
        return 'text-emerald-700 bg-emerald-50 ring-emerald-100';
    }

    if (tone === 'warn') {
        return 'text-amber-700 bg-amber-50 ring-amber-100';
    }

    return 'text-slate-600 bg-slate-100 ring-slate-200';
}

function NewHiresChart() {
    const width = 560;
    const height = 220;
    const padding = { top: 20, right: 16, bottom: 32, left: 28 };
    const max = Math.max(...hireMonths.map((m) => m.value));
    const plotW = width - padding.left - padding.right;
    const plotH = height - padding.top - padding.bottom;

    const points = hireMonths.map((month, index) => {
        const x = padding.left + (index / (hireMonths.length - 1)) * plotW;
        const y = padding.top + plotH - (month.value / max) * plotH;

        return { ...month, x, y };
    });

    const line = points
        .map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`)
        .join(' ');

    const area = `${line} L ${points[points.length - 1].x} ${padding.top + plotH} L ${points[0].x} ${padding.top + plotH} Z`;

    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className="h-56 w-full"
            role="img"
            aria-label="New hires per month chart"
        >
            <defs>
                <linearGradient id="hireFill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stopColor="#0f766e" stopOpacity="0.28" />
                    <stop offset="100%" stopColor="#0f766e" stopOpacity="0.02" />
                </linearGradient>
            </defs>

            {[0.25, 0.5, 0.75, 1].map((ratio) => {
                const y = padding.top + plotH * (1 - ratio);

                return (
                    <line
                        key={ratio}
                        x1={padding.left}
                        x2={width - padding.right}
                        y1={y}
                        y2={y}
                        stroke="#e2e8f0"
                        strokeWidth="1"
                    />
                );
            })}

            <path d={area} fill="url(#hireFill)" />
            <path
                d={line}
                fill="none"
                stroke="#0f766e"
                strokeWidth="2.5"
                strokeLinecap="round"
                strokeLinejoin="round"
            />

            {points.map((point) => (
                <g key={point.label}>
                    <circle
                        cx={point.x}
                        cy={point.y}
                        r="4"
                        fill="#fff"
                        stroke="#0f766e"
                        strokeWidth="2"
                    />
                    <text
                        x={point.x}
                        y={height - 8}
                        textAnchor="middle"
                        className="fill-slate-500 text-[11px]"
                    >
                        {point.label}
                    </text>
                </g>
            ))}
        </svg>
    );
}

function HeadcountBars() {
    const max = Math.max(...headcountByUnit.map((unit) => unit.value));

    return (
        <ul className="space-y-4" aria-label="Headcount by unit">
            {headcountByUnit.map((unit) => (
                <li
                    key={unit.label}
                    className="grid grid-cols-[7.5rem_1fr_2rem] items-center gap-3"
                >
                    <span className="truncate text-sm text-slate-600">
                        {unit.label}
                    </span>

                    <div className="h-2.5 overflow-hidden rounded-full bg-slate-100">
                        <div
                            className="h-full rounded-full bg-brand-teal"
                            style={{ width: `${(unit.value / max) * 100}%` }}
                        />
                    </div>

                    <span className="text-right text-sm font-medium text-slate-800">
                        {unit.value}
                    </span>
                </li>
            ))}
        </ul>
    );
}

export default function Dashboard() {
    const { auth } = usePage<SharedProps>().props;
    const permissions = auth.permissions ?? [];

    const can = (permission: string) => permissions.includes(permission);
    const canCreateEmployee = can('employees.create');

    const links = [
        { href: '/dashboard', label: 'Dashboard', show: true },
        { href: '/employees', label: 'Employees', show: can('employees.view') },
        { href: '/attendance', label: 'Attendance', show: can('attendance.view') },
        { href: '/leave', label: 'Leave', show: can('leave.view') },
        {
            href: '/organization/units',
            label: 'Organization',
            show: can('organizational_units.view'),
        },
        { href: '/accounts', label: 'Accounts', show: can('accounts.view') },
        { href: '/access/roles', label: 'Roles', show: can('roles.view') },
        {
            href: '/access/users',
            label: 'User access',
            show:
                can('roles.assign') ||
                can('access_grants.view') ||
                can('access_grants.manage'),
        },
        {
            href: '/access/cross-unit',
            label: 'Cross-department',
            show: can('access_sharing.manage'),
        },
    ].filter((link) => link.show);

    return (
        <>
            <Head title="Dashboard" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 border-b border-slate-200 pb-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-slate-900">
                            Dashboard
                        </h1>
                        <p className="mt-1 text-sm text-slate-500">
                            Overview of your organization
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <span className="text-sm text-slate-600">
                            {auth.user?.name ?? 'User'}
                        </span>

                        <Link
                            as="button"
                            method="post"
                            href="/logout"
                            className="text-sm font-medium text-brand-teal hover:opacity-80"
                        >
                            Log out
                        </Link>
                    </div>
                </header>

                <nav
                    className="flex flex-wrap gap-x-5 gap-y-3"
                    aria-label="Main"
                >
                    {links.map((link) => (
                        <Link
                            key={link.href}
                            href={link.href}
                            className={`text-sm font-medium ${
                                link.href === '/dashboard'
                                    ? 'text-brand-teal'
                                    : 'text-slate-600 hover:text-slate-900'
                            }`}
                        >
                            {link.label}
                        </Link>
                    ))}
                </nav>

                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 className="text-xl font-semibold text-slate-900">
                            Welcome, {auth.user?.name ?? 'User'}
                        </h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Here is your organization at a glance.
                        </p>
                    </div>

                    {canCreateEmployee && (
                        <Link
                            href="/employees/create"
                            className="inline-flex items-center justify-center rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                        >
                            + Add employee
                        </Link>
                    )}
                </div>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {stats.map((stat) => (
                        <article
                            key={stat.label}
                            className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm"
                        >
                            <p className="text-sm text-slate-500">{stat.label}</p>

                            <div className="mt-3 flex items-end justify-between gap-3">
                                <p className="text-3xl font-semibold tracking-tight text-slate-900">
                                    {stat.value}
                                </p>

                                <span
                                    className={`rounded-full px-2 py-0.5 text-xs font-medium ring-1 ${hintClass(stat.hintTone)}`}
                                >
                                    {stat.hint}
                                </span>
                            </div>
                        </article>
                    ))}
                </section>

                <section className="grid gap-4 xl:grid-cols-5">
                    <article className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm xl:col-span-3">
                        <h2 className="text-base font-semibold text-slate-900">
                            New hires per month
                        </h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Mock trend for the last six months
                        </p>

                        <div className="mt-4">
                            <NewHiresChart />
                        </div>
                    </article>

                    <article className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm xl:col-span-2">
                        <h2 className="text-base font-semibold text-slate-900">
                            Headcount by unit
                        </h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Mock distribution across units
                        </p>

                        <div className="mt-6">
                            <HeadcountBars />
                        </div>
                    </article>
                </section>

                <section className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div className="mb-4">
                        <h2 className="text-base font-semibold text-slate-900">
                            Recent activity
                        </h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Sample events — will connect to real audit data later
                        </p>
                    </div>

                    <ul className="divide-y divide-slate-100">
                        {recentActivity.map((item) => (
                            <li
                                key={`${item.initials}-${item.time}-${item.text}`}
                                className="flex items-start gap-3 py-3.5 first:pt-0 last:pb-0"
                            >
                                <span
                                    className={`mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white ${item.color}`}
                                >
                                    {item.initials}
                                </span>

                                <div className="min-w-0 flex-1">
                                    <p className="text-sm text-slate-800">
                                        {item.text}
                                    </p>
                                    <p className="mt-0.5 text-xs text-slate-400">
                                        {item.time}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </>
    );
}