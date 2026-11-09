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

type PageProps = {
    stats: Stat[];
    industries: string[];
    cities: string[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Organization' },
    { data: 'industry', title: 'Industry', searchable: false },
    { data: 'city', title: 'City', searchable: false },
    { data: 'contacts', title: 'Contacts', searchable: false },
    { data: 'customers', title: 'Customers', searchable: false },
    { data: 'created_at', title: 'Created', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function OrganizationsIndex() {
    const { stats, industries = [], cities = [] } = usePage<PageProps>().props;

    const initialValues = {
        industry: '',
        city: '',
        created_from: '',
        created_to: '',
    };

    const [values, setValues] = useState<Record<string, string>>(initialValues);
    const [tableHandle, setTableHandle] = useState<YajraTableHandle | null>(null);
    const isDateRangeInvalid = Boolean(values.created_from && values.created_to && values.created_from > values.created_to);

    const hasActiveFilters = Boolean(
        values.industry ||
        values.city ||
        values.created_from ||
        values.created_to
    );

    function handleFilterChange(name: string, value: string) {
        setValues((current) => ({ ...current, [name]: value }));
    }

    function handleClearFilters() {
        setValues({
            industry: '',
            city: '',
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
            ...(values.industry ? { industry: values.industry } : {}),
            ...(values.city ? { city: values.city } : {}),
            ...(values.created_from ? { created_from: values.created_from } : {}),
            ...(values.created_to ? { created_to: values.created_to } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(orderParams.sort ? { sort: orderParams.sort, direction: orderParams.direction || 'asc' } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/crm/organizations/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Industry Filter */}
            <select
                aria-label="Filter by Industry"
                value={values.industry}
                onChange={(e) => handleFilterChange('industry', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Industry: All</option>
                {industries.map((ind) => (
                    <option key={ind} value={ind}>
                        Industry: {ind}
                    </option>
                ))}
            </select>

            {/* City Filter */}
            <select
                aria-label="Filter by City"
                value={values.city}
                onChange={(e) => handleFilterChange('city', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">City: All</option>
                {cities.map((city) => (
                    <option key={city} value={city}>
                        City: {city}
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
                        Export Organizations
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
            <Head title="Organizations" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Organizations' }]}
                title="Organizations"
                description="Companies and accounts that contacts belong to."
                actions={
                    <ButtonLink href="/crm/organizations/create">
                        <IconPlus className="size-4" />
                        New organization
                    </ButtonLink>
                }
            />
            <ModuleSubnav module="organizations" />
            <FlashMessage />
            <StatCards stats={stats} />
            <YajraTable
                variant="table"
                ajaxUrl="/crm/organizations/data"
                columns={columns}
                order={[0, 'asc']}
                params={isDateRangeInvalid ? { ...values, created_to: '' } : values}
                onReady={setTableHandle}
                toolbar={toolbar}
                emptyMessage="No organizations found."
            />
        </>
    );
}

OrganizationsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
