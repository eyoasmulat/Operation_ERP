import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, Download, Plus, X } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import WeeklyPlanNav from '../../../components/projects/weekly-plan-nav';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { Button } from '../../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';

type PageProps = {
    filters: {
        status: string | null;
    };
    can: {
        create: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'report_number', title: 'Report', orderable: true },
    { data: 'period', title: 'Period', orderable: false, searchable: false },
    { data: 'status', title: 'Status', orderable: true },
    { data: 'owner', title: 'Owner', orderable: false },
    { data: 'reviewer', title: 'Reviewer', orderable: false },
    { data: 'results', title: 'Results', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function WeeklyPlanReportsIndex() {
    const { filters, can } = usePage<PageProps>().props;
    const [status, setStatus] = useState<string>(filters?.status || '');

    const hasActiveFilters = Boolean(status);

    function handleClearFilters() {
        setStatus('');
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleExport(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/weekly-plans/reports/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <select
                aria-label="Filter by Status"
                value={status}
                onChange={(e) => setStatus(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All</option>
                <option value="draft">Status: Draft</option>
                <option value="submitted">Status: Submitted</option>
                <option value="approved">Status: Approved</option>
                <option value="returned">Status: Returned</option>
            </select>

            {hasActiveFilters && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={handleClearFilters}
                    className="h-10 text-xs text-muted-foreground hover:text-foreground"
                >
                    <X className="mr-1 h-3.5 w-3.5" />
                    Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-10 text-xs font-medium">
                        <Download className="mr-1.5 h-3.5 w-3.5" />
                        Export
                        <ChevronDown className="ml-1 h-3 w-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuLabel className="text-xs">Quick Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Download as CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Download as Excel
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-xs">Background Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv', true)}>
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx', true)}>
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            {can?.create && (
                <Button asChild size="sm" className="h-10">
                    <Link href="/weekly-plans/reports/create">
                        <Plus className="mr-1 h-4 w-4" />
                        Create report
                    </Link>
                </Button>
            )}
        </div>
    );

    return (
        <AccessShell
            title="Weekly management reports"
            description="Submitted weekly performance summaries for management review."
        >
            <WeeklyPlanNav />

            <div className="space-y-4">
                <YajraTable
                    id="weekly-plan-reports-table"
                    url="/weekly-plans/reports/data"
                    columns={columns}
                    variant="table"
                    toolbar={toolbar}
                    filterPayload={{
                        status,
                    }}
                />
            </div>
        </AccessShell>
    );
}
