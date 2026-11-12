
import { Link } from '@inertiajs/react';
import {
    BarChart3,
    CalendarRange,
    ClipboardList,
    FileText,
    FolderKanban,
    ListChecks,
    Target,
    Ticket,
    Users,
    Video,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { DashboardMetric, MetricTone, TaskRow } from '@/types/dashboard';

export const cardClass =
    'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition-all hover:shadow-md';

export const toneText: Record<MetricTone, string> = {
    neutral: 'text-foreground',
    primary: 'text-primary',
    success: 'text-emerald-700',
    warning: 'text-amber-700',
    danger: 'text-red-700',
};

export const toneSoft: Record<MetricTone, string> = {
    neutral: 'bg-muted text-muted-foreground',
    primary: 'bg-blue-50 text-blue-700',
    success: 'bg-emerald-50 text-emerald-700',
    warning: 'bg-amber-50 text-amber-700',
    danger: 'bg-red-50 text-red-700',
};

export const toneDot: Record<MetricTone, string> = {
    neutral: 'bg-slate-400',
    primary: 'bg-blue-500',
    success: 'bg-emerald-500',
    warning: 'bg-amber-500',
    danger: 'bg-red-600',
};

const groupIcons: Record<string, LucideIcon> = {
    Tasks: ListChecks,
    Tickets: Ticket,
    Projects: FolderKanban,
    CRM: Target,
    HR: Users,
    Meetings: Video,
    Documents: FileText,
    Approvals: ClipboardList,
    'Weekly plan': CalendarRange,
};

export function Panel({
    title,
    href,
    linkLabel = 'View all',
    badge,
    children,
    className,
}: {
    title: string;
    href?: string;
    linkLabel?: string;
    badge?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition-all hover:shadow-md',
                className,
            )}
            aria-label={title}
        >
            <div className="flex items-center justify-between gap-2 border-b border-slate-200 bg-white px-5 py-3.5">
                <h2 className="flex items-center gap-2 text-sm font-bold tracking-tight text-slate-900">
                    <span
                        className="h-4 w-1.5 rounded-full bg-blue-500"
                        aria-hidden
                    />
                    {title}
                    {badge}
                </h2>

                {href && (
                    <Link
                        href={href}
                        className="text-xs font-semibold text-blue-600 transition-colors hover:text-blue-800 hover:underline"
                    >
                        {linkLabel}
                    </Link>
                )}
            </div>

            <div className="p-5">{children}</div>
        </section>
    );
}

export function Empty({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-xl border border-slate-200 bg-slate-50 px-4 py-6 text-center text-sm font-medium text-slate-500">
            {children}
        </p>
    );
}

export function Pill({
    tone,
    children,
}: {
    tone: MetricTone;
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold',
                toneSoft[tone],
            )}
        >
            {children}
        </span>
    );
}

/** One row of a list panel. */
export function ListRow({
    href,
    tone,
    title,
    meta,
    pill,
}: {
    href?: string | null;
    tone: MetricTone;
    title: string;
    meta?: ReactNode;
    pill?: ReactNode;
}) {
    const body = (
        <>
            <span
                className={cn(
                    'mt-1.5 size-2 shrink-0 rounded-full',
                    toneDot[tone],
                )}
                aria-hidden
            />

            <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-semibold text-slate-900">
                    {title}
                </span>

                {meta && (
                    <span className="mt-0.5 block truncate text-xs text-slate-500">
                        {meta}
                    </span>
                )}
            </span>

            {pill}
        </>
    );

    const rowClass =
        'flex items-start gap-3 rounded-lg px-2 py-3 -mx-2 transition-colors';

    return (
        <li className="border-t border-slate-100 first:border-t-0 first:pt-0">
            {href ? (
                <Link
                    href={href}
                    className={cn(
                        rowClass,
                        'hover:bg-blue-50 hover:text-blue-700',
                    )}
                >
                    {body}
                </Link>
            ) : (
                <div className={rowClass}>{body}</div>
            )}
        </li>
    );
}

export function TaskList({
    rows,
    empty,
    limit = 5,
}: {
    rows: TaskRow[];
    empty: string;
    limit?: number;
}) {
    if (rows.length === 0) {
        return <Empty>{empty}</Empty>;
    }

    return (
        <ul>
            {rows.slice(0, limit).map((row) => (
                <ListRow
                    key={row.id}
                    href={row.href}
                    tone={row.overdue ? 'danger' : 'primary'}
                    title={row.title}
                    meta={[row.number, row.project].filter(Boolean).join(' · ')}
                    pill={
                        <Pill tone={row.overdue ? 'danger' : 'primary'}>
                            {row.due_date
                                ? `${row.overdue ? 'Overdue · ' : ''}${row.due_date}`
                                : 'No date'}
                        </Pill>
                    }
                />
            ))}
        </ul>
    );
}

/** White KPI dashboard card with blue accents. */
export function KpiCard({
    metric,
}: {
    metric: DashboardMetric;
    hero?: boolean;
}) {
    const Icon = groupIcons[metric.group] ?? BarChart3;

    const alert =
        metric.value > 0 &&
        (metric.tone === 'danger' || metric.tone === 'warning');

    return (
        <Link
            href={metric.href}
            title={metric.hint ?? undefined}
            className="group relative flex flex-col justify-between overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition-all duration-300 hover:-translate-y-0.5 hover:border-blue-300 hover:shadow-md"
        >
            {/* Top blue accent line */}
            <span
                className="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-blue-500 via-blue-400 to-sky-300"
                aria-hidden="true"
            />

            {/* Card heading and icon */}
            <div className="relative z-10 flex items-center justify-between">
                <span className="text-[11px] font-bold uppercase tracking-[0.08em] text-slate-500 transition-colors group-hover:text-blue-600">
                    {metric.label}
                </span>

                <span
                    className={cn(
                        'grid size-9 place-items-center rounded-xl border transition-all duration-300',
                        alert
                            ? 'border-sky-200 bg-sky-50 text-sky-600'
                            : 'border-blue-100 bg-blue-50 text-blue-600 group-hover:border-blue-200 group-hover:bg-blue-600 group-hover:text-white',
                    )}
                >
                    <Icon
                        className="size-4.5"
                        strokeWidth={2.2}
                        aria-hidden
                    />
                </span>
            </div>

            {/* Metric value and view link */}
            <div className="relative z-10 mt-4 flex items-baseline justify-between">
                <span
                    className={cn(
                        'block text-[32px] leading-none font-black tracking-tight tabular-nums',
                        metric.value > 0
                            ? toneText[metric.tone]
                            : 'text-slate-900',
                    )}
                >
                    {metric.value}
                </span>

                <span className="text-xs font-semibold text-blue-600 opacity-0 transition-all group-hover:opacity-100">
                    View &rarr;
                </span>
            </div>
        </Link>
    );
}

/** Compact chip used for metrics that are not featured. */
export function MetricChip({ metric }: { metric: DashboardMetric }) {
    return (
        <Link
            href={metric.href}
            title={metric.hint ?? undefined}
            className="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm shadow-sm transition-all hover:border-blue-300 hover:bg-blue-50/50"
        >
            <span className="truncate text-xs font-semibold text-slate-600">
                {metric.label}
            </span>

            <span
                className={cn(
                    'text-sm font-bold tabular-nums',
                    metric.value > 0
                        ? toneText[metric.tone]
                        : 'text-slate-900',
                )}
            >
                {metric.value}
            </span>
        </Link>
    );
}
