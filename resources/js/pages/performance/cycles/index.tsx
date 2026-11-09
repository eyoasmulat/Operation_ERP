import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Download, Plus, X } from 'lucide-react';
import { useState } from 'react';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import PerformancePage from '../../../components/performance/performance-page';
import { StatCard, StatGrid } from '../../../components/performance/stat-card';
import { Button } from '../../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';

type Props = {
    can: { manage: boolean };
    stats: { cycles: number; open: number; draft: number; employees_in_open: number };
};

const ALL = '__all__';

const columns: YajraColumn[] = [
    { data: 'name', title: 'Cycle', searchable: false, orderable: false },
    { data: 'period', title: 'Period', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'progress', title: 'Progress', searchable: false, orderable: false },
    { data: 'due', title: 'Deadlines', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right w-24' },
];

export default function Cycles() {
    const { can, stats } = usePage<Props>().props;
    const [status, setStatus] = useState('');

    const params: Record<string, string> = {};
    if (status) params.status = status;

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>('.dataTables_filter input, input[type="search"]');
        const currentSearch = searchInput?.value || '';

        const exportParams = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/performance/cycles/export?${exportParams.toString()}`;
    }

    const cycleToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <Select value={status || ALL} onValueChange={(value) => setStatus(value === ALL ? '' : value)}>
                <SelectTrigger size="sm" aria-label="Status" className="h-9 w-auto min-w-36 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>Status: All</SelectItem>
                    <SelectItem value="draft">Draft</SelectItem>
                    <SelectItem value="open">Open</SelectItem>
                    <SelectItem value="closed">Closed</SelectItem>
                </SelectContent>
            </Select>

            {status && (
                <Button variant="ghost" size="sm" onClick={() => setStatus('')} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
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
            section="cycles"
            crumb="Cycles"
            title="Review cycles"
            description="A cycle is a review period with its own deadlines, participants and criteria."
            actions={
                <>
                    {can.manage && (
                        <Button asChild variant="outline">
                            <Link href="/performance/criteria">Criteria</Link>
                        </Button>
                    )}
                    {can.manage && (
                        <Button asChild>
                            <Link href="/performance/cycles/create">
                                <Plus aria-hidden /> New cycle
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            <StatGrid>
                <StatCard label="Cycles" value={stats.cycles} />
                <StatCard label="Open" value={stats.open} />
                <StatCard label="Draft" value={stats.draft} />
                <StatCard label="Employees in open cycle" value={stats.employees_in_open} />
            </StatGrid>

            <YajraTable
                ajaxUrl="/performance/cycles/data"
                columns={columns}
                order={null}
                params={params}
                toolbar={cycleToolbar}
                variant="table"
                itemsLabel="cycles"
                searchPlaceholder="Search cycles by name"
                emptyMessage="No cycles yet. Create one to start reviewing."
            />
        </PerformancePage>
    );
}
