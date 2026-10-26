import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Card, inputClass } from '@/components/access/ui';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { reviewStatusLabel } from '@/components/performance/review-status';
import { Button } from '@/components/shadcn/button';
import type { Option } from '@/types/performance';

type Props = {
    filters: { status?: string; cycle_id?: string; overdue?: string; role?: string; q?: string };
    overview: { pending: number; awaiting_me: number; released: number; overdue: number };
    options: { statuses: string[]; cycles: Option[] };
    can: { create: boolean; configure: boolean };
};

const columns: YajraColumn[] = [
    { data: 'employee', title: 'Employee', searchable: false, orderable: false },
    { data: 'review', title: 'Review', searchable: false, orderable: false },
    { data: 'period', title: 'Period', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'due', title: 'Stage due', searchable: false, orderable: false },
    { data: 'rating', title: 'Rating', searchable: false, orderable: false },
];

function Stat({ label, value, warn }: { label: string; value: number; warn?: boolean }) {
    return (
        <div className="rounded-2xl border border-border bg-card p-4">
            <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{label}</p>
            <p className={`mt-1 text-2xl font-bold ${warn && value > 0 ? 'text-destructive' : ''}`}>{value}</p>
        </div>
    );
}

export default function PerformanceIndex() {
    const { filters, overview, options, can } = usePage<Props>().props;
    const [status, setStatus] = useState(filters.status ?? '');
    const [cycle, setCycle] = useState(filters.cycle_id ?? '');
    const [role, setRole] = useState(filters.role ?? '');
    const [overdue, setOverdue] = useState(filters.overdue === '1');
    const [q, setQ] = useState(filters.q ?? '');

    const params: Record<string, string> = {};
    if (status) params.status = status;
    if (cycle) params.cycle_id = cycle;
    if (role) params.role = role;
    if (overdue) params.overdue = '1';
    if (q) params.q = q;

    return (
        <AccessShell
            title="Performance"
            description="Review cycles, assessments, goals, feedback and development."
            actions={
                <>
                    {can.create && <Button asChild><Link href="/performance/create"><Plus /> New review</Link></Button>}
                    {can.configure && <Button asChild variant="outline"><Link href="/performance/cycles">Cycles</Link></Button>}
                </>
            }
        >
            <nav aria-label="Performance sections" className="flex flex-wrap gap-4 text-sm font-semibold text-primary">
                <Link href="/performance/me" className="hover:underline">My performance</Link>
                <Link href="/performance/team" className="hover:underline">My team</Link>
                <Link href="/performance/goals" className="hover:underline">Goals</Link>
                <Link href="/performance/feedback" className="hover:underline">Feedback</Link>
                <Link href="/performance/development" className="hover:underline">Development</Link>
                <Link href="/performance/reports" className="hover:underline">Reports</Link>
            </nav>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Open reviews" value={overview.pending} />
                <Stat label="Waiting for me" value={overview.awaiting_me} />
                <Stat label="Released" value={overview.released} />
                <Stat label="Overdue" value={overview.overdue} warn />
            </div>

            <Card>
                <form className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" onSubmit={(e) => e.preventDefault()} aria-label="Review filters">
                    <input aria-label="Search employee" className={inputClass} placeholder="Employee name or number" value={q} onChange={(e) => setQ(e.target.value)} />
                    <select aria-label="Status" className={inputClass} value={status} onChange={(e) => setStatus(e.target.value)}>
                        <option value="">All statuses</option>
                        {options.statuses.map((s) => <option key={s} value={s}>{reviewStatusLabel(s)}</option>)}
                    </select>
                    <select aria-label="Cycle" className={inputClass} value={cycle} onChange={(e) => setCycle(e.target.value)}>
                        <option value="">All cycles</option>
                        {options.cycles.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
                    </select>
                    <select aria-label="My role" className={inputClass} value={role} onChange={(e) => setRole(e.target.value)}>
                        <option value="">Any role</option>
                        <option value="reviewer">I am the reviewer</option>
                        <option value="approver">I am the approver</option>
                    </select>
                    <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={overdue} onChange={(e) => setOverdue(e.target.checked)} /> Overdue only</label>
                </form>
            </Card>

            <div className="overflow-x-auto">
                <YajraTable ajaxUrl="/performance/data" columns={columns} order={null} params={params} emptyMessage="No reviews match." searchPlaceholder="Search…" />
            </div>
        </AccessShell>
    );
}
