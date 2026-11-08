import { Link, router, usePage } from '@inertiajs/react';
import { Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import DashboardFilterNote from '../../components/common/dashboard-filter-note';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { Button } from '../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../components/shadcn/dropdown-menu';
import { IconDownload } from '../../components/ui/icons';

type PageProps = {
    types: { id: number; name: string; slug: string }[];
    categories: { id: number; name: string; slug: string }[];
    statuses: Record<string, string>;
    units: { id: number; name: string }[];
    owners: { id: number; name: string }[];
    filters: {
        type: string;
        category: string;
        status: string;
        unit: number | null;
        owner: string;
        mine: boolean;
        awaiting: boolean;
        expiring: boolean;
        review_due: boolean;
        archived_only: boolean;
        project: number | null;
        task: number | null;
        ticket: number | null;
        employee: number | null;
    };
    can: { upload: boolean; manageTypes: boolean };
};

const columns: YajraColumn[] = [
    { data: 'title', title: 'Document' },
    { data: 'kind', title: 'Type', orderable: false, searchable: false },
    { data: 'owner', title: 'Owner / department', orderable: false, searchable: false },
    { data: 'state', title: 'Status', orderable: false, searchable: false },
    { data: 'dates', title: 'Dates', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

const idParam = (value: number | null) => (value === null ? '' : String(value));

export default function DocumentsIndex() {
    const { types, categories, statuses, units, owners, filters, can } = usePage<PageProps>().props;
    const [type, setType] = useState(filters.type || '');
    const [category, setCategory] = useState(filters.category || '');
    const [status, setStatus] = useState(filters.status || '');
    const [unit, setUnit] = useState(idParam(filters.unit));
    const [owner, setOwner] = useState(filters.owner || '');
    const [mine, setMine] = useState(filters.mine);
    const [expiring, setExpiring] = useState(filters.expiring);
    const [reviewDue, setReviewDue] = useState(filters.review_due);
    const [archived, setArchived] = useState(filters.archived_only);

    const note = filters.awaiting
        ? 'documents waiting for your review'
        : filters.project || filters.task || filters.ticket || filters.employee
            ? 'documents linked to one record'
            : null;

    const hasActiveFilters = Boolean(
        type ||
        category ||
        status ||
        unit ||
        owner ||
        mine ||
        expiring ||
        reviewDue ||
        archived
    );

    function handleClearFilters() {
        setType('');
        setCategory('');
        setStatus('');
        setUnit('');
        setOwner('');
        setMine(false);
        setExpiring(false);
        setReviewDue(false);
        setArchived(false);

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
            ...(type ? { type } : {}),
            ...(category ? { category } : {}),
            ...(status ? { status } : {}),
            ...(unit ? { unit } : {}),
            ...(owner ? { owner } : {}),
            ...(mine ? { mine: '1' } : {}),
            ...(expiring ? { expiring: '1' } : {}),
            ...(reviewDue ? { review_due: '1' } : {}),
            ...(archived ? { archived_only: '1' } : {}),
            ...(filters.awaiting ? { awaiting: '1' } : {}),
            ...(filters.project ? { project: String(filters.project) } : {}),
            ...(filters.task ? { task: String(filters.task) } : {}),
            ...(filters.ticket ? { ticket: String(filters.ticket) } : {}),
            ...(filters.employee ? { employee: String(filters.employee) } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/documents/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Type Filter */}
            <select
                aria-label="Filter by Type"
                value={type}
                onChange={(e) => setType(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Type: All</option>
                {types.map((t) => (
                    <option key={t.id} value={t.slug}>
                        {t.name}
                    </option>
                ))}
            </select>

            {/* Category Filter */}
            <select
                aria-label="Filter by Category"
                value={category}
                onChange={(e) => setCategory(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Category: All</option>
                {categories.map((c) => (
                    <option key={c.id} value={c.name}>
                        {c.name}
                    </option>
                ))}
            </select>

            {/* Status Filter */}
            <select
                aria-label="Filter by Status"
                value={status}
                onChange={(e) => setStatus(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All</option>
                {Object.entries(statuses).map(([val, label]) => (
                    <option key={val} value={val}>
                        Status: {label}
                    </option>
                ))}
            </select>

            {/* Department Filter */}
            <select
                aria-label="Filter by Department"
                value={unit}
                onChange={(e) => setUnit(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Department: All</option>
                {units.map((u) => (
                    <option key={u.id} value={String(u.id)}>
                        {u.name}
                    </option>
                ))}
            </select>

            {/* Mine Filter */}
            <button
                type="button"
                onClick={() => setMine(!mine)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${mine
                        ? 'border-primary bg-primary/10 text-primary'
                        : 'border-input bg-(--ait-card-header-well) text-muted-foreground hover:text-foreground'
                    }`}
            >
                Mine only
            </button>

            {/* Expiring Filter */}
            <button
                type="button"
                onClick={() => setExpiring(!expiring)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${expiring
                        ? 'border-warning/50 bg-warning/10 text-warning-foreground dark:text-warning'
                        : 'border-input bg-(--ait-card-header-well) text-muted-foreground hover:text-foreground'
                    }`}
            >
                Expiring
            </button>

            {/* Review Due Filter */}
            <button
                type="button"
                onClick={() => setReviewDue(!reviewDue)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${reviewDue
                        ? 'border-info/50 bg-info/10 text-info-foreground dark:text-info'
                        : 'border-input bg-(--ait-card-header-well) text-muted-foreground hover:text-foreground'
                    }`}
            >
                Review due
            </button>

            {/* Clear Filters */}
            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 px-2 text-xs font-medium text-muted-foreground hover:text-foreground underline underline-offset-4"
                >
                    Clear filters
                </button>
            )}

            {/* Export Dropdown */}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-10 gap-2 rounded-[10px] border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/15"
                    >
                        <IconDownload className="size-3.5 text-muted-foreground" />
                        <span>Export</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel className="text-xs font-semibold">Direct Download</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')} className="cursor-pointer text-xs">
                        Download CSV (.csv)
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')} className="cursor-pointer text-xs">
                        Download Excel (.xlsx)
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-xs font-semibold">Background Export (&gt;500 rows)</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv', true)} className="cursor-pointer text-xs">
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx', true)} className="cursor-pointer text-xs">
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title="Documents"
            description="The company's controlled documents: numbered, versioned, reviewed and linked to the work they belong to."
            actions={
                <>
                    {can.manageTypes && (
                        <Button variant="outline" asChild>
                            <Link href="/documents/taxonomy">
                                <Tags /> Types & categories
                            </Link>
                        </Button>
                    )}
                    {can.upload && (
                        <Button asChild>
                            <Link href="/documents/create">
                                <Plus /> New document
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            {note && <DashboardFilterNote label={note} clearHref="/documents" />}

            <YajraTable
                ajaxUrl="/documents/data"
                columns={columns}
                order={null}
                variant="table"
                toolbar={toolbar}
                params={{
                    type,
                    category,
                    status,
                    unit,
                    owner,
                    mine: mine ? '1' : '',
                    expiring: expiring ? '1' : '',
                    review_due: reviewDue ? '1' : '',
                    archived_only: archived ? '1' : '',
                    awaiting: filters.awaiting ? '1' : '',
                    project: idParam(filters.project),
                    task: idParam(filters.task),
                    ticket: idParam(filters.ticket),
                    employee: idParam(filters.employee),
                }}
                emptyMessage="No documents to show."
                searchPlaceholder="Search by title, number, or file name"
            />
        </AccessShell>
    );
}
