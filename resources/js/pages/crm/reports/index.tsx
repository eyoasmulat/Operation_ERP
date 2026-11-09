import { Head, router } from '@inertiajs/react';
import {
    Activity as ActivityIcon,
    DollarSign,
    Megaphone,
    Percent,
    Target,
    TrendingUp,
    Users,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import PageHeader from '../../../components/common/page-header';
import { Badge } from '../../../components/shadcn/badge';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import AppLayout from '../../../layouts/app-layout';

type Money = { currency: string; total: number; amount: number };

type EmployeePerformance = {
    user_id: number;
    name: string;
    assigned_cohort: number;
    active_workload: number;
    activities_performed: number;
    overdue_follow_ups: number;
    avg_first_response_minutes: number | null;
    leads_qualified: number;
    opportunities_won: number;
    won_revenue: number;
};

type CampaignReport = {
    id: number;
    name: string;
    number: string;
    type: string;
    channel: string | null;
    status: string;
    currency: string;
    spend: number;
    total_leads: number;
    qualified_leads: number;
    cpl: number;
    cpql: number;
    won_opportunities: number;
    attributed_revenue: number;
    roi: number | null;
};

type CampaignSummary = {
    total_spend: number;
    total_leads: number;
    total_qualified: number;
    total_revenue: number;
    overall_cpl: number;
    overall_cpql: number;
    overall_roi: number | null;
};

type Props = {
    filters: { from: string; to: string };
    leads: {
        total: number;
        converted: number;
        conversion_rate: number;
        by_status: { status: string; total: number }[];
        by_source: { source: string; total: number }[];
    };
    pipeline: {
        open: { stage: string; currency: string; total: number; amount: number }[];
        won: Money[];
        lost: Money[];
        win_rate: number;
    };
    activities: {
        by_user: { user: string; overdue: number; upcoming: number }[];
        calls_meetings: { type: string; total: number; completed: number }[];
    };
    tickets: {
        by_status: { status: string; total: number }[];
        by_priority: { priority: string; total: number }[];
        open_by_assignee: { user: string; total: number }[];
    };
    customers: { by_month: { month: string; total: number }[] };
    employee_performance: EmployeePerformance[];
    campaign_analytics: {
        summary: CampaignSummary | null;
        campaigns: CampaignReport[];
    };
};

const label = (value: string) => value.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
const money = (amount: number, currency: string = 'ETB') =>
    `${currency} ${amount.toLocaleString(undefined, { maximumFractionDigits: 0 })}`;
const sum = (rows: { total: number }[]) => rows.reduce((acc, row) => acc + row.total, 0);

function Stat({ title, value, hint }: { title: string; value: ReactNode; hint?: string }) {
    return (
        <div className="rounded-xl bg-card p-5 border border-border">
            <p className="text-sm text-muted-foreground">{title}</p>
            <p className="mt-1 text-2xl font-semibold text-foreground">{value}</p>
            {hint && <p className="mt-1 text-xs text-muted-foreground">{hint}</p>}
        </div>
    );
}

function Section({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) {
    return (
        <section className="rounded-2xl border border-border bg-card p-6">
            <h2 className="text-sm font-semibold text-foreground">{title}</h2>
            {hint && <p className="mt-1 text-xs text-muted-foreground">{hint}</p>}
            <div className="mt-4">{children}</div>
        </section>
    );
}

function Rows({ head, rows, empty = 'No data for this period.' }: { head: string[]; rows: ReactNode[][]; empty?: string }) {
    if (rows.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <div className="overflow-hidden rounded-lg border border-border/70 bg-card/40 shadow-2xs">
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border/80 bg-(--ait-card-header-well) text-xs font-bold uppercase tracking-wider text-muted-foreground">
                            {head.map((h, i) => (
                                <th
                                    key={h}
                                    className={`py-3 bg-(--ait-card-header-well) text-foreground/80 font-semibold ${
                                        i === 0
                                            ? 'pl-4 pr-3 text-left'
                                            : i === head.length - 1
                                              ? 'pl-3 pr-4 text-right'
                                              : 'px-3 text-right'
                                    }`}
                                >
                                    {h}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border/30">
                        {rows.map((row, r) => (
                            <tr key={r} className="hover:bg-muted/20 transition-colors">
                                {row.map((cell, c) => (
                                    <td
                                        key={c}
                                        className={`py-2.5 text-foreground ${
                                            c === 0 ? 'pl-4 pr-3 text-left' : c === row.length - 1 ? 'pl-3 pr-4 text-right' : 'px-3 text-right'
                                        }`}
                                    >
                                        {cell}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export default function ReportsIndex({
    filters,
    leads,
    pipeline,
    activities,
    tickets,
    customers,
    employee_performance = [],
    campaign_analytics = { summary: null, campaigns: [] },
}: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    function apply(event: FormEvent) {
        event.preventDefault();
        router.get('/crm/reports', { from, to }, { preserveState: true, preserveScroll: true });
    }

    const overdue = activities.by_user.reduce((acc, row) => acc + row.overdue, 0);
    const openTickets = sum(tickets.open_by_assignee);
    const wonCount = sum(pipeline.won);

    const campSummary = campaign_analytics.summary;

    return (
        <>
            <Head title="CRM Reports & Performance Analytics" />
            <PageHeader
                variant="hero"
                title="CRM Performance & Funnel Reports"
                description="3-Dimension employee performance, campaign ROI & CPL/CPQL, pipeline velocity, follow-ups, and tickets."
            />

            <form onSubmit={apply} className="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-border bg-card p-5">
                <FormField label="From" htmlFor="from">
                    <Input id="from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                </FormField>
                <FormField label="To" htmlFor="to">
                    <Input id="to" type="date" value={to} onChange={(e) => setTo(e.target.value)} />
                </FormField>
                <Button type="submit">Apply Date Filter</Button>
            </form>

            <div className="space-y-6">
                {/* Executive KPI Overview */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <Stat title="Leads created" value={leads.total} />
                    <Stat title="Conversion rate" value={`${leads.conversion_rate}%`} hint={`${leads.converted} converted`} />
                    <Stat title="Opportunities won" value={wonCount} hint={`Win rate ${pipeline.win_rate}%`} />
                    <Stat title="Overdue follow-ups" value={overdue} hint="All time, open" />
                    <Stat title="Open tickets" value={openTickets} hint="All open support tickets" />
                </div>

                {/* 1. Marketing Campaigns Funnel, CPL, CPQL & ROI (§9-10) */}
                <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-5">
                    <div className="flex flex-wrap items-center justify-between gap-4 border-b border-border pb-4">
                        <div className="flex items-center gap-2">
                            <Megaphone className="size-5 text-primary" />
                            <div>
                                <h2 className="text-base font-bold text-foreground">Marketing Campaigns: Funnel, CPL, CPQL & ROI</h2>
                                <p className="text-xs text-muted-foreground">
                                    Acquisition economics, cost per lead, cost per qualified lead, and won revenue attribution.
                                </p>
                            </div>
                        </div>

                        {campSummary && campSummary.total_spend > 0 && (
                            <Badge variant="outline" className="text-xs font-semibold px-2.5 py-1">
                                Total Campaign Spend: {money(campSummary.total_spend)}
                            </Badge>
                        )}
                    </div>

                    {campSummary && (
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
                            <div className="rounded-xl border border-border bg-muted/20 p-3">
                                <div className="text-xs text-muted-foreground">Total Spend</div>
                                <div className="mt-1 text-lg font-bold text-foreground">{money(campSummary.total_spend)}</div>
                            </div>
                            <div className="rounded-xl border border-border bg-muted/20 p-3">
                                <div className="text-xs text-muted-foreground">Leads Generated</div>
                                <div className="mt-1 text-lg font-bold text-foreground">{campSummary.total_leads}</div>
                            </div>
                            <div className="rounded-xl border border-border bg-muted/20 p-3">
                                <div className="text-xs text-muted-foreground">Qualified Leads</div>
                                <div className="mt-1 text-lg font-bold text-foreground">{campSummary.total_qualified}</div>
                            </div>
                            <div className="rounded-xl border border-border bg-muted/20 p-3">
                                <div className="text-xs text-muted-foreground">Cost per Lead (CPL)</div>
                                <div className="mt-1 text-lg font-bold text-foreground">{money(campSummary.overall_cpl)}</div>
                            </div>
                            <div className="rounded-xl border border-border bg-muted/20 p-3">
                                <div className="text-xs text-muted-foreground">Cost per Qual (CPQL)</div>
                                <div className="mt-1 text-lg font-bold text-foreground">{money(campSummary.overall_cpql)}</div>
                            </div>
                            <div className="rounded-xl border border-border bg-muted/20 p-3">
                                <div className="text-xs text-muted-foreground">Attributed Won Rev</div>
                                <div className="mt-1 text-lg font-bold text-emerald-700">{money(campSummary.total_revenue)}</div>
                            </div>
                            <div className="rounded-xl border border-border bg-muted/20 p-3">
                                <div className="text-xs text-muted-foreground">Campaign ROI</div>
                                <div className="mt-1 text-lg font-bold text-foreground">
                                    {campSummary.overall_roi !== null ? (
                                        <span className={campSummary.overall_roi >= 0 ? 'text-emerald-600' : 'text-rose-600'}>
                                            {campSummary.overall_roi > 0 ? `+${campSummary.overall_roi}%` : `${campSummary.overall_roi}%`}
                                        </span>
                                    ) : (
                                        '—'
                                    )}
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="overflow-hidden rounded-lg border border-border/70 bg-card/50 shadow-2xs">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border/80 bg-(--ait-card-header-well) text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    <tr>
                                        <th className="py-3.5 pl-5 pr-3 bg-(--ait-card-header-well) text-foreground/85">Campaign</th>
                                        <th className="py-3.5 px-3 bg-(--ait-card-header-well) text-foreground/85">Type / Channel</th>
                                        <th className="py-3.5 px-3 text-right bg-(--ait-card-header-well) text-foreground/85">Spend</th>
                                        <th className="py-3.5 px-3 text-right bg-(--ait-card-header-well) text-foreground/85">Leads</th>
                                        <th className="py-3.5 px-3 text-right bg-(--ait-card-header-well) text-foreground/85">Qualified</th>
                                        <th className="py-3.5 px-3 text-right bg-(--ait-card-header-well) text-foreground/85">CPL</th>
                                        <th className="py-3.5 px-3 text-right bg-(--ait-card-header-well) text-foreground/85">CPQL</th>
                                        <th className="py-3.5 px-3 text-right bg-(--ait-card-header-well) text-foreground/85">Won Opps</th>
                                        <th className="py-3.5 px-3 text-right bg-(--ait-card-header-well) text-foreground/85">Attributed Revenue</th>
                                        <th className="py-3.5 pl-3 pr-5 text-right bg-(--ait-card-header-well) text-foreground/85">ROI</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border/40">
                                    {campaign_analytics.campaigns.map((camp) => (
                                        <tr key={camp.id} className="hover:bg-muted/20 transition-colors">
                                            <td className="py-3 pl-5 pr-3">
                                                <div className="font-semibold text-foreground">{camp.name}</div>
                                                <div className="text-xs text-muted-foreground">{camp.number}</div>
                                            </td>
                                            <td className="py-3 px-3">
                                                <span className="capitalize">{label(camp.type)}</span>
                                                {camp.channel && <span className="text-xs text-muted-foreground block">{camp.channel}</span>}
                                            </td>
                                            <td className="py-3 px-3 text-right font-medium">{money(camp.spend, camp.currency)}</td>
                                            <td className="py-3 px-3 text-right">{camp.total_leads}</td>
                                            <td className="py-3 px-3 text-right">{camp.qualified_leads}</td>
                                            <td className="py-3 px-3 text-right">{money(camp.cpl, camp.currency)}</td>
                                            <td className="py-3 px-3 text-right">{money(camp.cpql, camp.currency)}</td>
                                            <td className="py-3 px-3 text-right font-semibold">{camp.won_opportunities}</td>
                                            <td className="py-3 px-3 text-right font-semibold text-emerald-700">
                                                {money(camp.attributed_revenue, camp.currency)}
                                            </td>
                                            <td className="py-3 pl-3 pr-5 text-right font-bold">
                                                {camp.roi !== null ? (
                                                    <span className={camp.roi >= 0 ? 'text-emerald-600' : 'text-rose-600'}>
                                                        {camp.roi > 0 ? `+${camp.roi}%` : `${camp.roi}%`}
                                                    </span>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                        </tr>
                                    ))}

                                    {campaign_analytics.campaigns.length === 0 && (
                                        <tr>
                                            <td colSpan={10} className="py-6 text-center text-sm text-muted-foreground">
                                                No campaigns active or recorded during this date window.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {/* 2. Employee Performance: 3 Dimensions (Assignment, Activity, Outcomes) (§10) */}
                <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-4">
                    <div className="flex items-center gap-2 border-b border-border pb-4">
                        <Users className="size-5 text-primary" />
                        <div>
                            <h2 className="text-base font-bold text-foreground">Employee Performance: 3-Dimension Matrix</h2>
                            <p className="text-xs text-muted-foreground">
                                Assignment cohorts (via lead assignment histories), activity execution (speed & volume), and commercial outcomes.
                            </p>
                        </div>
                    </div>

                    <div className="overflow-hidden rounded-lg border border-border/70 bg-card/50 shadow-2xs">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border/80 bg-(--ait-card-header-well) text-xs font-semibold uppercase text-muted-foreground">
                                    <tr className="border-b border-border/60 bg-(--ait-card-header-well)">
                                        <th className="py-3 pl-6 pr-4 text-foreground/90 font-bold">Sales Rep / Agent</th>
                                        <th className="py-3 px-3 text-center bg-blue-50/70 text-blue-900 font-bold" colSpan={2}>
                                            1. Assignment Cohort
                                        </th>
                                        <th className="py-3 px-3 text-center bg-purple-50/70 text-purple-900 font-bold" colSpan={3}>
                                            2. Activity Execution
                                        </th>
                                        <th className="py-3 pl-3 pr-6 text-center bg-emerald-50/70 text-emerald-900 font-bold" colSpan={3}>
                                            3. Commercial Outcomes
                                        </th>
                                    </tr>
                                    <tr className="border-b border-border/70 bg-(--ait-card-header-well) text-[11px] text-muted-foreground font-semibold">
                                        <th className="py-2.5 pl-6 pr-4 bg-(--ait-card-header-well) text-foreground/80">Name</th>
                                        <th className="py-2.5 px-3 text-right bg-(--ait-card-header-well)">Leads Assigned</th>
                                        <th className="py-2.5 px-3 text-right bg-(--ait-card-header-well)">Active Workload</th>
                                        <th className="py-2.5 px-3 text-right bg-(--ait-card-header-well)">Activities Done</th>
                                        <th className="py-2.5 px-3 text-right bg-(--ait-card-header-well)">Overdue Tasks</th>
                                        <th className="py-2.5 px-3 text-right bg-(--ait-card-header-well)">Avg 1st Resp (min)</th>
                                        <th className="py-2.5 px-3 text-right bg-(--ait-card-header-well)">Leads Qualified</th>
                                        <th className="py-2.5 px-3 text-right bg-(--ait-card-header-well)">Opps Won</th>
                                        <th className="py-2.5 pl-3 pr-6 text-right bg-(--ait-card-header-well)">Won Revenue</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border/40">
                                    {employee_performance.map((emp) => (
                                        <tr key={emp.user_id} className="hover:bg-muted/20 transition-colors">
                                            <td className="py-3.5 pl-6 pr-4 font-semibold text-foreground">{emp.name}</td>
                                            <td className="py-3.5 px-3 text-right font-medium">{emp.assigned_cohort}</td>
                                            <td className="py-3.5 px-3 text-right text-muted-foreground">{emp.active_workload}</td>
                                            <td className="py-3.5 px-3 text-right font-medium">{emp.activities_performed}</td>
                                            <td className="py-3.5 px-3 text-right">
                                                {emp.overdue_follow_ups > 0 ? (
                                                    <span className="text-rose-600 font-semibold">{emp.overdue_follow_ups}</span>
                                                ) : (
                                                    <span className="text-muted-foreground">0</span>
                                                )}
                                            </td>
                                            <td className="py-3.5 px-3 text-right font-mono text-xs">
                                                {emp.avg_first_response_minutes !== null ? `${emp.avg_first_response_minutes}m` : '—'}
                                            </td>
                                            <td className="py-3.5 px-3 text-right font-semibold text-foreground">{emp.leads_qualified}</td>
                                            <td className="py-3.5 px-3 text-right font-semibold text-emerald-700">{emp.opportunities_won}</td>
                                            <td className="py-3.5 pl-3 pr-6 text-right font-bold text-foreground">
                                                {emp.won_revenue > 0 ? money(emp.won_revenue) : '—'}
                                            </td>
                                        </tr>
                                    ))}

                                    {employee_performance.length === 0 && (
                                        <tr>
                                            <td colSpan={9} className="py-6 text-center text-sm text-muted-foreground">
                                                No sales activity or assignments recorded in this period.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {/* Grid of standard CRM reports */}
                <div className="grid gap-6 lg:grid-cols-2">
                    <Section title="Leads by status" hint="Leads created in the period">
                        <Rows head={['Status', 'Leads']} rows={leads.by_status.map((r) => [label(r.status), r.total])} />
                    </Section>
                    <Section title="Leads by source" hint="Leads created in the period">
                        <Rows head={['Source', 'Leads']} rows={leads.by_source.map((r) => [r.source, r.total])} />
                    </Section>

                    <Section title="Open pipeline" hint="Open opportunities right now, by stage and currency">
                        <Rows
                            head={['Stage', 'Opportunities', 'Estimated value']}
                            rows={pipeline.open.map((r) => [r.stage, r.total, money(r.amount, r.currency)])}
                        />
                    </Section>
                    <Section title="Won and lost" hint="Closed in the period">
                        <Rows
                            head={['Outcome', 'Opportunities', 'Value']}
                            rows={[
                                ...pipeline.won.map((r) => ['Won', r.total, money(r.amount, r.currency)]),
                                ...pipeline.lost.map((r) => ['Lost', r.total, money(r.amount, r.currency)]),
                            ]}
                        />
                    </Section>

                    <Section title="Follow-ups per person" hint="Not completed. Assignee, or owner if unassigned">
                        <Rows
                            head={['Person', 'Overdue', 'Upcoming']}
                            rows={activities.by_user.map((r) => [r.user, r.overdue, r.upcoming])}
                        />
                    </Section>
                    <Section title="Calls and meetings" hint="Created in the period">
                        <Rows
                            head={['Type', 'Total', 'Completed']}
                            rows={activities.calls_meetings.map((r) => [label(r.type), r.total, r.completed])}
                        />
                    </Section>

                    <Section title="Tickets by status" hint="Created in the period">
                        <Rows head={['Status', 'Tickets']} rows={tickets.by_status.map((r) => [label(r.status), r.total])} />
                    </Section>
                    <Section title="Tickets by priority" hint="Created in the period">
                        <Rows head={['Priority', 'Tickets']} rows={tickets.by_priority.map((r) => [label(r.priority), r.total])} />
                    </Section>

                    <Section title="Open tickets per assignee" hint="All open tickets right now">
                        <Rows head={['Assignee', 'Open tickets']} rows={tickets.open_by_assignee.map((r) => [r.user, r.total])} />
                    </Section>
                    <Section title="New customers per month" hint="Created in the period">
                        <Rows head={['Month', 'Customers']} rows={customers.by_month.map((r) => [r.month, r.total])} />
                    </Section>
                </div>
            </div>
        </>
    );
}

ReportsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
