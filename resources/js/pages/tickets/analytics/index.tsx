import { Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, formatDateTime, inputClass, primaryButton } from '../../../components/access/ui';
import ModuleSubnav from '../../../components/common/module-subnav';
import { DonutChart, HorizontalBars } from '../../../components/dashboard/dashboard-charts';
import { humanize } from '../../../lib/projects';
import type { ChartPoint } from '../../../types/dashboard';

type EscalationRow = {
    id: number;
    ticket_id: number;
    ticket_number: string | null;
    ticket_title: string | null;
    rule_name: string | null;
    trigger_type: string | null;
    notified_count: number;
    triggered_at: string | null;
};

type PageProps = {
    period: 'daily' | 'weekly' | 'monthly' | 'custom' | 'all' | string;
    date_from: string;
    date_to: string;
    kpis: {
        total: number;
        open: number;
        closed: number;
        sla_breached: number;
        avg_response_hours: number | null;
        avg_resolution_hours: number | null;
    };
    by_contact: ChartPoint[];
    by_category: ChartPoint[];
    by_status: ChartPoint[];
    by_sla: ChartPoint[];
    recent_escalations: EscalationRow[];
};

const PERIODS = [
    { key: 'daily', label: 'Daily' },
    { key: 'weekly', label: 'Weekly' },
    { key: 'monthly', label: 'Monthly' },
    { key: 'all', label: 'All Time' },
    { key: 'custom', label: 'Custom' },
];

export default function TicketAnalyticsIndex() {
    const {
        period,
        date_from,
        date_to,
        kpis,
        by_contact,
        by_category,
        by_status,
        by_sla,
        recent_escalations,
    } = usePage<PageProps>().props;

    const [customFrom, setCustomFrom] = useState(date_from);
    const [customTo, setCustomTo] = useState(date_to);
    const [activePeriod, setActivePeriod] = useState(period);

    function selectPeriod(next: string) {
        setActivePeriod(next);
        if (next !== 'custom') {
            router.get('/tickets/analytics', { period: next }, { preserveState: true, preserveScroll: true });
        }
    }

    function applyCustomRange(e: FormEvent) {
        e.preventDefault();
        router.get(
            '/tickets/analytics',
            { period: 'custom', date_from: customFrom, date_to: customTo },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <AccessShell
            variant="hero"
            title="Ticket Analytics & Escalations"
            description="Volume, SLA compliance, contact collection breakdown, and recent multi-tier escalations."
        >
            <ModuleSubnav module="tickets" />

            {/* Time Period Filter Bar */}
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-3">
                <div className="flex flex-wrap items-center gap-1.5">
                    {PERIODS.map((p) => (
                        <button
                            key={p.key}
                            type="button"
                            onClick={() => selectPeriod(p.key)}
                            className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                                activePeriod === p.key
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted/60 text-muted-foreground hover:bg-muted hover:text-foreground'
                            }`}
                        >
                            {p.label}
                        </button>
                    ))}
                </div>

                {activePeriod === 'custom' && (
                    <form onSubmit={applyCustomRange} className="flex flex-wrap items-center gap-2">
                        <input
                            type="date"
                            value={customFrom}
                            onChange={(e) => setCustomFrom(e.target.value)}
                            className={`${inputClass} h-9 w-auto text-xs`}
                        />
                        <span className="text-xs text-muted-foreground">to</span>
                        <input
                            type="date"
                            value={customTo}
                            onChange={(e) => setCustomTo(e.target.value)}
                            className={`${inputClass} h-9 w-auto text-xs`}
                        />
                        <button type="submit" className={`${primaryButton} h-9 px-3 text-xs`}>
                            Apply
                        </button>
                    </form>
                )}
            </div>

            {/* KPI Cards */}
            <div className="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                <div className="rounded-xl border border-border bg-card p-4">
                    <div className="text-xs font-medium text-muted-foreground">Total Tickets</div>
                    <div className="mt-1 text-2xl font-bold tabular-nums text-foreground">{kpis.total}</div>
                </div>
                <div className="rounded-xl border border-border bg-card p-4">
                    <div className="text-xs font-medium text-muted-foreground">Open Tickets</div>
                    <div className="mt-1 text-2xl font-bold tabular-nums text-blue-600">{kpis.open}</div>
                </div>
                <div className="rounded-xl border border-border bg-card p-4">
                    <div className="text-xs font-medium text-muted-foreground">Closed Tickets</div>
                    <div className="mt-1 text-2xl font-bold tabular-nums text-emerald-600">{kpis.closed}</div>
                </div>
                <div className="rounded-xl border border-border bg-card p-4">
                    <div className="text-xs font-medium text-muted-foreground">SLA Breached</div>
                    <div className="mt-1 text-2xl font-bold tabular-nums text-rose-600">{kpis.sla_breached}</div>
                </div>
                <div className="rounded-xl border border-border bg-card p-4">
                    <div className="text-xs font-medium text-muted-foreground">Avg Response</div>
                    <div className="mt-1 text-2xl font-bold tabular-nums text-foreground">
                        {kpis.avg_response_hours !== null ? `${kpis.avg_response_hours}h` : '—'}
                    </div>
                </div>
                <div className="rounded-xl border border-border bg-card p-4">
                    <div className="text-xs font-medium text-muted-foreground">Avg Resolution</div>
                    <div className="mt-1 text-2xl font-bold tabular-nums text-foreground">
                        {kpis.avg_resolution_hours !== null ? `${kpis.avg_resolution_hours}h` : '—'}
                    </div>
                </div>
            </div>

            {/* Charts Grid */}
            <div className="mb-6 grid gap-6 lg:grid-cols-2">
                <Card title="Tickets Collected Per Contact" description="Distribution across reporters / collectors.">
                    <DonutChart points={by_contact} />
                </Card>

                <Card title="SLA Compliance Breakdown" description="Within SLA vs. due soon vs. breached.">
                    <DonutChart points={by_sla} />
                </Card>

                <Card title="Tickets by Category" description="Top categories in the selected period.">
                    <HorizontalBars points={by_category} />
                </Card>

                <Card title="Tickets by Status" description="Current workflow distribution.">
                    <HorizontalBars points={by_status} />
                </Card>
            </div>

            {/* Recent Escalations */}
            <Card title="Recent Automated Escalations" description="Triggered by critical creation or SLA overdue rules.">
                {recent_escalations.length === 0 ? (
                    <p className="text-sm text-muted-foreground">No escalations triggered in this period.</p>
                ) : (
                    <div className="divide-y divide-border">
                        {recent_escalations.map((esc) => (
                            <div key={esc.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={`/tickets/${esc.ticket_id}`}
                                        className="font-mono text-xs font-semibold text-primary hover:underline"
                                    >
                                        {esc.ticket_number ?? `#${esc.ticket_id}`}
                                    </Link>
                                    <span className="font-medium text-foreground">{esc.ticket_title}</span>
                                    <Badge tone="amber">{esc.rule_name ?? 'Escalation'}</Badge>
                                    {esc.trigger_type && <Badge tone="slate">{humanize(esc.trigger_type)}</Badge>}
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {esc.notified_count} notified · {formatDateTime(esc.triggered_at)}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </Card>
        </AccessShell>
    );
}
