import { Link, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Card, Table, inputClass } from '@/components/access/ui';
import { reviewStatusLabel } from '@/components/performance/review-status';
import type { Option } from '@/types/performance';

type Summary = {
    total: number;
    by_status: Record<string, number>;
    completion_rate: number | null;
    overdue: { self_assessment: number; manager_assessment: number; approval: number };
    rating_distribution: Record<string, number> | null;
    rating_distribution_hidden: boolean;
    goals: { agreed: number; achieved: number; partially_achieved: number; missed: number; overdue: number };
    development: { plans: Record<string, number>; recommendations: Record<string, number> };
    feedback_given: number;
    units: { unit: string; total: number; released: number; overdue: number }[];
};
type Props = { filters: { cycle_id?: string; unit_id?: string; status?: string }; summary: Summary; options: { cycles: Option[]; units: Option[]; statuses: string[] }; export_limit: number };

const Stat = ({ label, value }: { label: string; value: string | number }) => <div className="rounded-2xl border border-border bg-card p-4"><p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{label}</p><p className="mt-1 text-2xl font-bold">{value}</p></div>;

export default function Reports() {
    const { filters, summary, options, export_limit } = usePage<Props>().props;
    const [cycle, setCycle] = useState(filters.cycle_id ?? '');
    const [unit, setUnit] = useState(filters.unit_id ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const query = new URLSearchParams(Object.entries({ cycle_id: cycle, unit_id: unit, status }).filter(([, v]) => v !== '')).toString();
    const apply = () => router.get('/performance/reports', Object.fromEntries(new URLSearchParams(query)), { preserveScroll: true });

    return (
        <AccessShell title="Performance report" description="Progress and outcomes in aggregate. No ranking of people and no score built from counts." actions={<a className="inline-flex items-center gap-2 text-sm font-semibold text-primary hover:underline" href={`/performance/reports/export${query ? `?${query}` : ''}`}><Download className="size-4" /> Export CSV</a>}>
            <Link href="/performance" className="text-sm font-medium text-primary hover:underline">All performance</Link>
            <Card>
                <form className="grid gap-3 sm:grid-cols-4" onSubmit={(e) => { e.preventDefault(); apply(); }} aria-label="Report filters">
                    <select aria-label="Cycle" className={inputClass} value={cycle} onChange={(e) => setCycle(e.target.value)}><option value="">All cycles</option>{options.cycles.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}</select>
                    <select aria-label="Unit" className={inputClass} value={unit} onChange={(e) => setUnit(e.target.value)}><option value="">All units</option>{options.units.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}</select>
                    <select aria-label="Status" className={inputClass} value={status} onChange={(e) => setStatus(e.target.value)}><option value="">All statuses</option>{options.statuses.map((s) => <option key={s} value={s}>{reviewStatusLabel(s)}</option>)}</select>
                    <button className="h-11 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground">Apply</button>
                </form>
                <p className="mt-2 text-xs text-muted-foreground">Exports are limited to {export_limit.toLocaleString()} reviews and contain no comments or narrative text.</p>
            </Card>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Reviews" value={summary.total} />
                <Stat label="Completion" value={summary.completion_rate === null ? '—' : `${summary.completion_rate}%`} />
                <Stat label="Overdue stages" value={summary.overdue.self_assessment + summary.overdue.manager_assessment + summary.overdue.approval} />
                <Stat label="Feedback given" value={summary.feedback_given} />
            </div>

            <Card title="Reviews by status"><ul className="grid gap-2 text-sm sm:grid-cols-4">{Object.entries(summary.by_status).map(([s, n]) => <li key={s}>{reviewStatusLabel(s)}: <strong>{n}</strong></li>)}</ul>
                <p className="mt-3 text-sm text-muted-foreground">Overdue: self-assessment {summary.overdue.self_assessment} · manager {summary.overdue.manager_assessment} · approval {summary.overdue.approval}</p></Card>

            <Card title="Rating distribution (released reviews)">
                {summary.rating_distribution ? <ul className="grid gap-2 text-sm sm:grid-cols-5">{Object.entries(summary.rating_distribution).map(([r, n]) => <li key={r}>Rating {r}: <strong>{n}</strong></li>)}</ul>
                    : <p className="text-sm text-muted-foreground">{summary.rating_distribution_hidden ? 'Hidden: too few released reviews to show a distribution without pointing at individuals.' : 'No released reviews yet.'}</p>}
            </Card>

            <Card title="Goals"><p className="text-sm">{summary.goals.agreed} agreed · {summary.goals.achieved} achieved · {summary.goals.partially_achieved} partially achieved · {summary.goals.missed} missed · {summary.goals.overdue} overdue</p></Card>
            <Card title="Development"><p className="text-sm">Plans: {Object.entries(summary.development.plans).map(([s, n]) => `${s.replace('_', ' ')} ${n}`).join(' · ') || '—'}</p><p className="mt-1 text-sm">Training recommendations: {Object.entries(summary.development.recommendations).map(([s, n]) => `${s} ${n}`).join(' · ') || '—'}</p></Card>

            {summary.units.length > 0 && (
                <Table>
                    <thead className="bg-muted/50 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase"><tr><th className="px-4 py-3">Unit</th><th className="px-4 py-3">Reviews</th><th className="px-4 py-3">Released</th><th className="px-4 py-3">Overdue</th></tr></thead>
                    <tbody className="divide-y divide-border">{summary.units.map((u) => <tr key={u.unit}><td className="px-4 py-3">{u.unit}</td><td className="px-4 py-3">{u.total}</td><td className="px-4 py-3">{u.released}</td><td className="px-4 py-3">{u.overdue}</td></tr>)}</tbody>
                </Table>
            )}
        </AccessShell>
    );
}
