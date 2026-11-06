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

export const cardClass = 'rounded-2xl border border-border bg-card p-5 shadow-[0_1px_2px_rgba(10,31,68,0.04),0_8px_24px_-12px_rgba(10,31,68,0.12)]';

export const toneText: Record<MetricTone, string> = {
    neutral: 'text-foreground',
    primary: 'text-primary',
    success: 'text-emerald-700',
    warning: 'text-amber-700',
    danger: 'text-red-700',
};

export const toneSoft: Record<MetricTone, string> = {
    neutral: 'bg-muted text-muted-foreground',
    primary: 'bg-secondary text-primary',
    success: 'bg-emerald-50 text-emerald-700',
    warning: 'bg-amber-50 text-amber-700',
    danger: 'bg-red-50 text-red-700',
};

export const toneDot: Record<MetricTone, string> = {
    neutral: 'bg-slate-400',
    primary: 'bg-primary',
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

export function Panel({ title, href, linkLabel = 'View all', badge, children, className }: { title: string; href?: string; linkLabel?: string; badge?: ReactNode; children: ReactNode; className?: string }) {
    return (
        <section className={cn('overflow-hidden rounded-2xl border border-border bg-card shadow-1 transition-all hover:shadow-2', className)} aria-label={title}>
            <div className="card-well flex items-center justify-between gap-2 px-5 py-3.5">
                <h2 className="flex items-center gap-2 text-sm font-bold tracking-tight text-foreground">
                    <span className="h-3.5 w-1 rounded-full bg-primary" aria-hidden />
                    {title}
                    {badge}
                </h2>
                {href && (
                    <Link href={href} className="text-xs font-semibold text-primary hover:underline">
                        {linkLabel}
                    </Link>
                )}
            </div>
            <div className="p-5">{children}</div>
        </section>
    );
}

export function Empty({ children }: { children: ReactNode }) {
    return <p className="rounded-xl bg-muted/60 px-4 py-6 text-center text-sm text-muted-foreground">{children}</p>;
}

export function Pill({ tone, children }: { tone: MetricTone; children: ReactNode }) {
    return <span className={cn('shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold', toneSoft[tone])}>{children}</span>;
}

/** One row of a list panel: coloured dot, title and meta on the left, optional pill on the right. */
export function ListRow({ href, tone, title, meta, pill }: { href?: string | null; tone: MetricTone; title: string; meta?: ReactNode; pill?: ReactNode }) {
    const body = (
        <>
            <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', toneDot[tone])} aria-hidden />
            <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-semibold">{title}</span>
                {meta && <span className="mt-0.5 block truncate text-xs text-muted-foreground">{meta}</span>}
            </span>
            {pill}
        </>
    );
    const rowClass = 'flex items-start gap-3 py-3';

    return (
        <li className="border-t border-border first:border-t-0 first:pt-0">
            {href ? (
                <Link href={href} className={cn(rowClass, 'hover:text-primary')}>
                    {body}
                </Link>
            ) : (
                <div className={rowClass}>{body}</div>
            )}
        </li>
    );
}

export function TaskList({ rows, empty, limit = 5 }: { rows: TaskRow[]; empty: string; limit?: number }) {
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
                    pill={<Pill tone={row.overdue ? 'danger' : 'primary'}>{row.due_date ? `${row.overdue ? 'Overdue · ' : ''}${row.due_date}` : 'No date'}</Pill>}
                />
            ))}
        </ul>
    );
}

export function KpiCard({ metric }: { metric: DashboardMetric; hero?: boolean }) {
    const Icon = groupIcons[metric.group] ?? BarChart3;
    const alert = metric.value > 0 && (metric.tone === 'danger' || metric.tone === 'warning');

    return (
        <Link
            href={metric.href}
            title={metric.hint ?? undefined}
            className="group relative flex flex-col justify-between overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-card transition-all hover:border-primary/40 hover:shadow-2 hover:-translate-y-0.5"
        >
            <span className="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#0057C6] to-[#38BDF8]" aria-hidden="true" />
            <div className="flex items-center justify-between">
                <span className="text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">{metric.label}</span>
                <span className={cn('grid size-8 place-items-center rounded-lg', toneSoft[alert ? metric.tone : 'primary'])}>
                    <Icon className="size-4" strokeWidth={2} aria-hidden />
                </span>
            </div>
            <div className="mt-3">
                <span className={cn('block text-[30px] leading-none font-black tracking-tight tabular-nums', alert ? toneText[metric.tone] : 'text-foreground')}>
                    {metric.value}
                </span>
            </div>
        </Link>
    );
}

/** Compact chip used for the metrics that are not featured. */
export function MetricChip({ metric }: { metric: DashboardMetric }) {
    return (
        <Link
            href={metric.href}
            title={metric.hint ?? undefined}
            className="flex items-center justify-between gap-3 rounded-xl border border-border bg-card px-3.5 py-2.5 text-sm transition hover:border-primary/40"
        >
            <span className="truncate text-muted-foreground">{metric.label}</span>
            <span className={cn('font-bold tabular-nums', metric.value > 0 ? toneText[metric.tone] : 'text-foreground')}>{metric.value}</span>
        </Link>
    );
}
