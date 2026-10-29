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
        <section className={cn(cardClass, className)} aria-label={title}>
            <div className="mb-4 flex items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-[15px] font-bold tracking-tight">
                    {title}
                    {badge}
                </h2>
                {href && (
                    <Link href={href} className="text-xs font-semibold text-primary hover:underline">
                        {linkLabel}
                    </Link>
                )}
            </div>
            {children}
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

export function KpiCard({ metric, hero = false }: { metric: DashboardMetric; hero?: boolean }) {
    const Icon = groupIcons[metric.group] ?? BarChart3;
    const alert = metric.value > 0 && (metric.tone === 'danger' || metric.tone === 'warning');

    return (
        <Link
            href={metric.href}
            title={metric.hint ?? undefined}
            className={cn(
                'group flex flex-col gap-4 rounded-2xl p-5 transition hover:-translate-y-0.5',
                hero
                    ? 'bg-gradient-to-br from-brand-navy-gradient-start to-brand-navy-gradient-end text-white shadow-[0_12px_28px_-12px_rgba(0,87,198,0.7)]'
                    : 'border border-border bg-card shadow-[0_1px_2px_rgba(10,31,68,0.04),0_8px_24px_-12px_rgba(10,31,68,0.12)] hover:border-primary/40',
            )}
        >
            <span className={cn('grid size-9 place-items-center rounded-xl', hero ? 'bg-white/20 text-white' : toneSoft[alert ? metric.tone : 'primary'])}>
                <Icon className="size-[18px]" strokeWidth={1.9} aria-hidden />
            </span>
            <span>
                <span className={cn('block text-[13px] font-medium', hero ? 'text-white/80' : 'text-muted-foreground')}>{metric.label}</span>
                <span className={cn('mt-1 block text-[34px] leading-none font-bold tracking-tight tabular-nums', !hero && (alert ? toneText[metric.tone] : 'text-foreground'))}>
                    {metric.value}
                </span>
            </span>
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
