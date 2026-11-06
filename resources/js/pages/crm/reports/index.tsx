import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import AppLayout from '../../../layouts/app-layout';

type Money = { currency: string; total: number; amount: number };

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
};

const label = (value: string) => value.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
const money = (amount: number, currency: string) =>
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
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead>
                    <tr className="border-b border-border text-muted-foreground">
                        {head.map((h, i) => (
                            <th key={h} className={`py-2 font-medium ${i > 0 ? 'text-right' : ''}`}>
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, r) => (
                        <tr key={r} className="border-b border-slate-100 last:border-0">
                            {row.map((cell, c) => (
                                <td key={c} className={`py-2 text-foreground ${c > 0 ? 'text-right' : ''}`}>
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function ReportsIndex({ filters, leads, pipeline, activities, tickets, customers }: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    function apply(event: FormEvent) {
        event.preventDefault();
        router.get('/crm/reports', { from, to }, { preserveState: true, preserveScroll: true });
    }

    const overdue = activities.by_user.reduce((acc, row) => acc + row.overdue, 0);
    const openTickets = sum(tickets.open_by_assignee);
    const wonCount = sum(pipeline.won);

    return (
        <>
            <Head title="CRM reports" />
            <PageHeader variant="hero" title="CRM reports" description="Leads, pipeline, follow-ups, tickets and customers." />

            <form onSubmit={apply} className="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-border bg-card p-5">
                <FormField label="From" htmlFor="from">
                    <Input id="from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                </FormField>
                <FormField label="To" htmlFor="to">
                    <Input id="to" type="date" value={to} onChange={(e) => setTo(e.target.value)} />
                </FormField>
                <Button type="submit">Apply</Button>
            </form>

            <div className="space-y-6">
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <Stat title="Leads created" value={leads.total} />
                    <Stat title="Conversion rate" value={`${leads.conversion_rate}%`} hint={`${leads.converted} converted`} />
                    <Stat title="Opportunities won" value={wonCount} hint={`Win rate ${pipeline.win_rate}%`} />
                    <Stat title="Overdue follow-ups" value={overdue} hint="All time, not completed" />
                    <Stat title="Open tickets" value={openTickets} hint="All time" />
                </div>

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
