import { Head, router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import StatCards, { type Stat } from '../../../components/crm/stat-cards';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import ButtonLink from '../../../components/ui/button-link';
import { IconDownload, IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';
import type { Option } from '../../../types/crm';

type PageProps = {
    filters: { stage: number | null; status: string };
    stats: Stat[];
    stages: Option[];
    owners: Option[];
    organizationalUnits?: Option[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Opportunity' },
    { data: 'customer', title: 'Customer', searchable: false },
    { data: 'stage', title: 'Stage', searchable: false },
    { data: 'amount', title: 'Value', searchable: false },
    { data: 'close_date', title: 'Close date', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function OpportunitiesIndex() {
    const { filters, stats, stages = [], owners = [], organizationalUnits = [] } = usePage<PageProps>().props;

    const initialValues = {
        status: filters?.status && filters.status !== 'all' ? filters.status : filters?.stage ? String(filters.stage) : '',
        owner_id: '',
        organizational_unit_id: '',
        close_date_from: '',
        close_date_to: '',
    };

    const [values, setValues] = useState<Record<string, string>>(initialValues);

    const hasActiveFilters = Boolean(
        values.status ||
        values.owner_id ||
        values.organizational_unit_id ||
        values.close_date_from ||
        values.close_date_to
    );

    function handleFilterChange(name: string, value: string) {
        setValues((current) => ({ ...current, [name]: value }));
    }

    function handleClearFilters() {
        setValues({
            status: '',
            owner_id: '',
            organizational_unit_id: '',
            close_date_from: '',
            close_date_to: '',
        });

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
            ...(values.status ? { status: values.status } : {}),
            ...(values.owner_id ? { owner_id: values.owner_id } : {}),
            ...(values.organizational_unit_id ? { organizational_unit_id: values.organizational_unit_id } : {}),
            ...(values.close_date_from ? { close_date_from: values.close_date_from } : {}),
            ...(values.close_date_to ? { close_date_to: values.close_date_to } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/crm/opportunities/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Stage Filter */}
            <select
                aria-label="Filter by stage or status"
                value={values.status}
                onChange={(e) => handleFilterChange('status', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Stage: All</option>
                <option value="open">Status: Open</option>
                <option value="won">Status: Won</option>
                <option value="lost">Status: Lost</option>
                {stages.map((stage) => (
                    <option key={stage.id} value={String(stage.id)}>
                        Stage: {stage.name}
                    </option>
                ))}
            </select>

            {/* Owner Filter */}
            <select
                aria-label="Filter by Owner"
                value={values.owner_id}
                onChange={(e) => handleFilterChange('owner_id', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Owner: All</option>
                {owners.map((owner) => (
                    <option key={owner.id} value={String(owner.id)}>
                        Owner: {owner.name}
                    </option>
                ))}
            </select>

            {/* Team / Unit Filter */}
            {organizationalUnits.length > 0 && (
                <select
                    aria-label="Filter by Team"
                    value={values.organizational_unit_id}
                    onChange={(e) => handleFilterChange('organizational_unit_id', e.target.value)}
                    className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
                >
                    <option value="">Team: All</option>
                    {organizationalUnits.map((unit) => (
                        <option key={unit.id} value={String(unit.id)}>
                            Team: {unit.name}
                        </option>
                    ))}
                </select>
            )}

            {/* Expected Close Date Range */}
            <div className="flex items-center gap-1.5 rounded-[10px] border border-input bg-(--ait-card-header-well) px-2 py-1">
                <span className="text-[11px] font-medium text-muted-foreground">Close from:</span>
                <input
                    type="date"
                    aria-label="Expected close from date"
                    value={values.close_date_from}
                    onChange={(e) => handleFilterChange('close_date_from', e.target.value)}
                    className="bg-transparent text-xs text-foreground focus:outline-none"
                />
                <span className="text-[11px] font-medium text-muted-foreground">To:</span>
                <input
                    type="date"
                    aria-label="Expected close to date"
                    value={values.close_date_to}
                    onChange={(e) => handleFilterChange('close_date_to', e.target.value)}
                    className="bg-transparent text-xs text-foreground focus:outline-none"
                />
            </div>

            {/* Clear Filters Button */}
            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                    Clear filters
                </button>
            )}

            {/* Export Dropdown */}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted"
                    >
                        <IconDownload className="size-3.5" />
                        <span>Export</span>
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel className="text-xs text-muted-foreground font-semibold">
                        Export Opportunities
                    </DropdownMenuLabel>
                    <DropdownMenuItem onSelect={() => handleExport('csv', false)}>
                        <span>Export as CSV (.csv)</span>
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => handleExport('xlsx', false)}>
                        <span>Export as Excel (.xlsx)</span>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onSelect={() => handleExport('xlsx', true)}>
                        <div className="flex flex-col">
                            <span>Queue in Background</span>
                            <span className="text-[10px] text-muted-foreground">
                                Recommended for large datasets
                            </span>
                        </div>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <>
            <Head title="Opportunities" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Opportunities' }]}
                title="Opportunities"
                description="Deals moving through the sales pipeline."
                actions={
                    <ButtonLink href="/crm/opportunities/create">
                        <IconPlus className="size-4" />
                        New opportunity
                    </ButtonLink>
                }
            />
            <ModuleSubnav module="opportunities" />
            <FlashMessage />
            <StatCards stats={stats} />
            <YajraTable
                variant="table"
                ajaxUrl="/crm/opportunities/data"
                columns={columns}
                order={[0, 'desc']}
                params={values}
                toolbar={toolbar}
                emptyMessage="No opportunities yet."
            />
        </>
    );
}

OpportunitiesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
