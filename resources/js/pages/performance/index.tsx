import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Download, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { FilterCheck, FilterSelect } from '../../components/common/filter-select';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import PerformancePage from '../../components/performance/performance-page';
import { reviewStatusLabel } from '../../components/performance/review-status';
import { StatCard, StatGrid } from '../../components/performance/stat-card';
import { Button } from '../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../components/shadcn/dropdown-menu';
import type { Option } from '../../types/performance';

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
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right w-24' },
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

    const params: Record<string, string> = {};
    if (status) params.status = status;
    if (cycle) params.cycle_id = cycle;
    if (role) params.role = role;
    if (overdue) params.overdue = '1';

    const hasActiveFilters = Boolean(status || cycle || role || overdue);

    function clearFilters() {
        setStatus('');
        setCycle('');
        setRole('');
        setOverdue(false);
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>('.dataTables_filter input, input[type="search"]');
        const currentSearch = searchInput?.value || '';

        const exportParams = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(cycle ? { cycle_id: cycle } : {}),
            ...(role ? { role } : {}),
            ...(overdue ? { overdue: '1' } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/performance/export?${exportParams.toString()}`;
    }

    const reviewToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <FilterSelect label="Status" value={status} onChange={setStatus} options={options.statuses.map((s) => ({ value: s, label: reviewStatusLabel(s) }))} />
            <FilterSelect label="Cycle" value={cycle} onChange={setCycle} options={options.cycles} />
            <FilterSelect label="My role" value={role} onChange={setRole} options={roles} />
            <FilterCheck id="overdue-only" label="Overdue only" checked={overdue} onChange={setOverdue} />

            {hasActiveFilters && (
                <Button variant="ghost" size="sm" onClick={clearFilters} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                        <Download className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Export CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Export Excel
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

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

            <YajraTable
                ajaxUrl="/performance/data"
                columns={columns}
                order={null}
                params={params}
                toolbar={reviewToolbar}
                variant="table"
                itemsLabel="reviews"
                searchPlaceholder="Search employee, cycle or review"
                emptyMessage="No reviews match."
            />
        </PerformancePage>
    );
}
