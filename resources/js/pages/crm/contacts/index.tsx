import { Head, router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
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
import type { Option } from '../../../types/crm';

type PageProps = {
    filters: { organization_id: number | null };
    stats: Stat[];
    organizations: Option[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Contact' },
    { data: 'organization', title: 'Organization', searchable: false },
    { data: 'email', title: 'Email', searchable: false },
    { data: 'phone', title: 'Phone', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'created_at', title: 'Created', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function ContactsIndex() {
    const { filters, stats, organizations = [], owners = [] } = usePage<PageProps>().props;

    const initialValues = {
        organization_id: filters?.organization_id ? String(filters.organization_id) : '',
        owner_id: '',
        created_from: '',
        created_to: '',
    };

    const [values, setValues] = useState<Record<string, string>>(initialValues);
    const [tableHandle, setTableHandle] = useState<YajraTableHandle | null>(null);
    const isDateRangeInvalid = Boolean(values.created_from && values.created_to && values.created_from > values.created_to);

    const hasActiveFilters = Boolean(
        values.organization_id ||
        values.owner_id ||
        values.created_from ||
        values.created_to
    );

    function handleFilterChange(name: string, value: string) {
        setValues((current) => ({ ...current, [name]: value }));
    }

    function handleClearFilters() {
        setValues({
            organization_id: '',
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
            ...(values.organization_id ? { organization_id: values.organization_id } : {}),
            ...(values.owner_id ? { owner_id: values.owner_id } : {}),
            ...(values.created_from ? { created_from: values.created_from } : {}),
            ...(values.created_to ? { created_to: values.created_to } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(orderParams.sort ? { sort: orderParams.sort, direction: orderParams.direction || 'asc' } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/crm/contacts/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Organization Filter */}
            <select
                aria-label="Filter by Organization"
                value={values.organization_id}
                onChange={(e) => handleFilterChange('organization_id', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Organization: All</option>
                {organizations.map((org) => (
                    <option key={org.id} value={String(org.id)}>
                        Organization: {org.name}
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
                        Export Contacts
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
            <Head title="Contacts" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Contacts' }]}
                title="Contacts"
                description="People you work with."
                actions={
                    <ButtonLink href="/crm/contacts/create">
                        <IconPlus className="size-4" />
                        New contact
                    </ButtonLink>
                }
            />
            <FlashMessage />
            <StatCards stats={stats} />
            <YajraTable
                variant="table"
                ajaxUrl="/crm/contacts/data"
                columns={columns}
                order={[0, 'asc']}
                params={isDateRangeInvalid ? { ...values, created_to: '' } : values}
                onReady={setTableHandle}
                toolbar={toolbar}
                emptyMessage="No contacts yet. Add one with New contact."
            />
        </>
    );
}

ContactsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
