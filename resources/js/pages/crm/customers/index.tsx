import { Head, router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn, type YajraTableHandle } from '../../../components/common/yajra-table';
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
import type { Option, StatusOption } from '../../../types/crm';

type PageProps = {
    filters: { status: string; party_type: string };
    stats: Stat[];
    statuses: StatusOption[];
    partyTypes: StatusOption[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'party', title: 'Customer' },
    { data: 'party_type', title: 'Type', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'created_at', title: 'Created', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function CustomersIndex() {
    const { filters, stats, statuses = [], partyTypes = [], owners = [] } = usePage<PageProps>().props;

    const initialValues = {
        status: filters?.status === 'all' ? '' : (filters?.status ?? ''),
        party_type: filters?.party_type === 'all' ? '' : (filters?.party_type ?? ''),
        owner_id: '',
        created_from: '',
        created_to: '',
    };

    const [values, setValues] = useState<Record<string, string>>(initialValues);
    const [tableHandle, setTableHandle] = useState<YajraTableHandle | null>(null);
    const isDateRangeInvalid = Boolean(values.created_from && values.created_to && values.created_from > values.created_to);

    const hasActiveFilters = Boolean(
        values.status ||
        values.party_type ||
        values.owner_id ||
        values.created_from ||
        values.created_to
    );

    function handleFilterChange(name: string, value: string) {
        setValues((current) => ({ ...current, [name]: value }));
    }

    function handleClearFilters() {
        setValues({
            status: '',
            party_type: '',
            owner_id: '',
            created_from: '',
            created_to: '',
        });

        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleExport(format: 'csv' | 'xlsx', queue: boolean = false) {
        if (isDateRangeInvalid) {
            alert('"From" date cannot be after "To" date.');
            return;
        }

        const currentSearch = tableHandle?.search() || '';
        const orderParams = tableHandle?.getOrderParams() || {};

        const params = new URLSearchParams({
            format,
            ...(values.status ? { status: values.status } : {}),
            ...(values.party_type ? { party_type: values.party_type } : {}),
            ...(values.owner_id ? { owner_id: values.owner_id } : {}),
            ...(values.created_from ? { created_from: values.created_from } : {}),
            ...(values.created_to ? { created_to: values.created_to } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(orderParams.sort ? { sort: orderParams.sort, direction: orderParams.direction || 'asc' } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/crm/customers/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Party Type Filter */}
            <select
                aria-label="Filter by Party Type"
                value={values.party_type}
                onChange={(e) => handleFilterChange('party_type', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Type: All</option>
                {partyTypes.map((t) => (
                    <option key={t.value ?? t.key} value={t.value ?? t.key}>
                        Type: {t.label}
                    </option>
                ))}
            </select>

            {/* Status Filter */}
            <select
                aria-label="Filter by Status"
                value={values.status}
                onChange={(e) => handleFilterChange('status', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All</option>
                {statuses.map((s) => (
                    <option key={s.value ?? s.key} value={s.value ?? s.key}>
                        Status: {s.label}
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

            {/* Created Date Range */}
            <div className="flex items-center gap-1.5 rounded-[10px] border border-input bg-(--ait-card-header-well) px-2 py-1">
                <span className="text-[11px] font-medium text-muted-foreground">From:</span>
                <input
                    type="date"
                    aria-label="Created from date"
                    value={values.created_from}
                    onChange={(e) => handleFilterChange('created_from', e.target.value)}
                    className="bg-transparent text-xs text-foreground focus:outline-none"
                />
                <span className="text-[11px] font-medium text-muted-foreground">To:</span>
                <input
                    type="date"
                    aria-label="Created to date"
                    value={values.created_to}
                    onChange={(e) => handleFilterChange('created_to', e.target.value)}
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
                        Export Customers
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
            <Head title="Customers" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Customers' }]}
                title="Customers"
                description="Organizations and individuals you serve."
                actions={
                    <ButtonLink href="/crm/customers/create">
                        <IconPlus className="size-4" />
                        New customer
                    </ButtonLink>
                }
            />
            <ModuleSubnav module="customers" />
            <FlashMessage />
            <StatCards stats={stats} />
            <YajraTable
                variant="table"
                ajaxUrl="/crm/customers/data"
                columns={columns}
                order={[4, 'desc']}
                params={values}
                toolbar={toolbar}
                emptyMessage="No customers yet. Convert a qualified lead or add one with New customer."
            />
        </>
    );
}

CustomersIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
