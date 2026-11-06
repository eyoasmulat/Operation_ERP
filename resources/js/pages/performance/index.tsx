import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { FilterCheck, FilterSelect } from '@/components/common/filter-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import PerformancePage from '@/components/performance/performance-page';
import { reviewStatusLabel } from '@/components/performance/review-status';
import { StatCard, StatGrid } from '@/components/performance/stat-card';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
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

const roles: Option[] = [
    { value: 'reviewer', label: 'I am the reviewer' },
    { value: 'approver', label: 'I am the approver' },
];

export default function PerformanceIndex() {
    const { filters, overview, options, can } = usePage<Props>().props;
    const [status, setStatus] = useState(filters.status ?? '');
    const [cycle, setCycle] = useState(filters.cycle_id ?? '');
    const [role, setRole] = useState(filters.role ?? '');
    const [overdue, setOverdue] = useState(filters.overdue === '1');
    const [typed, setTyped] = useState(filters.q ?? '');
    const [q, setQ] = useState(filters.q ?? '');

    // Wait for a short pause in typing so the table is not reloaded on every key.
    useEffect(() => {
        const timer = window.setTimeout(() => setQ(typed.trim()), 300);

        return () => window.clearTimeout(timer);
    }, [typed]);

    const params: Record<string, string> = {};
    if (status) params.status = status;
    if (cycle) params.cycle_id = cycle;
    if (role) params.role = role;
    if (overdue) params.overdue = '1';
    if (q) params.q = q;

    return (
        <PerformancePage
            section="reviews"
            crumb="Reviews"
            title="Performance"
            description="Review cycles, assessments, goals, feedback and development."
            actions={
                <>
                    {can.configure && (
                        <Button asChild variant="outline">
                            <Link href="/performance/cycles">Cycles</Link>
                        </Button>
                    )}
                    {can.create && (
                        <Button asChild>
                            <Link href={cycle ? `/performance/create?cycle_id=${cycle}` : '/performance/create'}>
                                <Plus aria-hidden /> {cycle ? 'Add cycle review' : 'New review'}
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            <StatGrid>
                <StatCard label="Open reviews" value={overview.pending} />
                <StatCard label="Waiting for me" value={overview.awaiting_me} />
                <StatCard label="Released" value={overview.released} />
                <StatCard label="Overdue" value={overview.overdue} />
            </StatGrid>

            <div className="filter-panel flex flex-wrap items-center gap-2" role="search" aria-label="Review filters">
                <Input aria-label="Search employee" className="h-10 min-w-56 flex-1 rounded-xl bg-(--ait-card-header-well)" placeholder="Search employee" value={typed} onChange={(e) => setTyped(e.target.value)} />
                <FilterSelect label="Status" value={status} onChange={setStatus} options={options.statuses.map((s) => ({ value: s, label: reviewStatusLabel(s) }))} />
                <FilterSelect label="Cycle" value={cycle} onChange={setCycle} options={options.cycles} />
                <FilterSelect label="My role" value={role} onChange={setRole} options={roles} />
                <FilterCheck id="overdue-only" label="Overdue only" checked={overdue} onChange={setOverdue} />
            </div>

            <YajraTable
                ajaxUrl="/performance/data"
                columns={columns}
                order={null}
                params={params}
                variant="cards"
                controls="paging"
                itemsLabel="reviews"
                emptyMessage="No reviews match."
            />
        </PerformancePage>
    );
}
