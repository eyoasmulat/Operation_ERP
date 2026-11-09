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
    filters: { status: string };
    stats: Stat[];
    statuses: StatusOption[];
    sources: Option[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Lead' },
    { data: 'company', title: 'Company', searchable: false },
    { data: 'source', title: 'Source', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'assignee', title: 'Assignee', searchable: false, orderable: false },
    { data: 'score', title: 'Score', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'created_at', title: 'Created', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function LeadsIndex() {
    const { filters, stats, statuses = [], sources = [], owners = [] } = usePage<PageProps>().props;

    const initialValues = {
        status: filters?.status === 'all' ? '' : (filters?.status ?? ''),
        assignment: '',
        source_id: '',
        owner_id: '',
        created_from: '',
        created_to: '',
    };

    const [values, setValues] = useState<Record<string, string>>(initialValues);
    const [tableHandle, setTableHandle] = useState<YajraTableHandle | null>(null);

    const isDateRangeInvalid = Boolean(values.created_from && values.created_to && values.created_from > values.created_to);

    const hasActiveFilters = Boolean(
        values.status ||
        values.assignment ||
        values.source_id ||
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
            assignment: '',
            source_id: '',
            owner_id: '',
            created_from: '',
            created_to: '',
        });

        tableHandle?.clearSearch();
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
            ...(values.assignment ? { assignment: values.assignment } : {}),
            ...(values.source_id ? { source_id: values.source_id } : {}),
            ...(values.owner_id ? { owner_id: values.owner_id } : {}),
            ...(values.created_from ? { created_from: values.created_from } : {}),
            ...(values.created_to ? { created_to: values.created_to } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(orderParams.sort ? { sort: orderParams.sort, direction: orderParams.direction || 'asc' } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/crm/leads/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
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

            {/* Assignment Filter */}
            <select
                aria-label="Filter by Assignment"
                value={values.assignment}
                onChange={(e) => handleFilterChange('assignment', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Assignment: All</option>
                <option value="unassigned">Assignment: Unassigned</option>
                <option value="assigned">Assignment: Assigned</option>
            </select>

            {/* Source Filter */}
            <select
                aria-label="Filter by Source"
                value={values.source_id}
                onChange={(e) => handleFilterChange('source_id', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Source: All</option>
                {sources.map((s) => (
                    <option key={s.id} value={String(s.id)}>
                        Source: {s.name}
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
                {owners.map((o) => (
                    <option key={o.id} value={String(o.id)}>
                        Owner: {o.name}
                    </option>
                ))}
            </select>

            {/* Date Range: From / To */}
            <div className="flex items-center gap-1.5">
                <input
                    type="date"
                    aria-label="Created From Date"
                    title="Created from"
                    value={values.created_from}
                    onChange={(e) => handleFilterChange('created_from', e.target.value)}
                    className={`h-10 rounded-[10px] border px-2.5 text-xs font-medium text-foreground focus:outline-none ${
                        isDateRangeInvalid
                            ? 'border-destructive bg-destructive/5 text-destructive focus:border-destructive'
                            : 'border-input bg-(--ait-card-header-well) focus:border-ring focus:ring-3 focus:ring-ring/15'
                    }`}
                />
                <span className="text-xs text-muted-foreground font-medium">to</span>
                <input
                    type="date"
                    aria-label="Created To Date"
                    title="Created to"
                    value={values.created_to}
                    onChange={(e) => handleFilterChange('created_to', e.target.value)}
                    className={`h-10 rounded-[10px] border px-2.5 text-xs font-medium text-foreground focus:outline-none ${
                        isDateRangeInvalid
                            ? 'border-destructive bg-destructive/5 text-destructive focus:border-destructive'
                            : 'border-input bg-(--ait-card-header-well) focus:border-ring focus:ring-3 focus:ring-ring/15'
                    }`}
                />
                {isDateRangeInvalid && (
                    <span className="text-xs font-medium text-destructive">Invalid date range</span>
                )}
            </div>

            {/* Clear Filters Button */}
            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-muted-foreground hover:bg-secondary hover:text-foreground transition-colors"
                >
                    Clear filters
                </button>
            )}

            {/* Export Dropdown */}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-xs hover:bg-secondary transition-colors"
                        aria-label="Export options"
                    >
                        <IconDownload className="size-3.5 text-muted-foreground" />
                        <span>Export</span>
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel>Export Table Data</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Download CSV (.csv)
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Download Excel (.xlsx)
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-[11px] text-muted-foreground font-normal">
                        Large datasets (queued in background)
                    </DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv', true)}>
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx', true)}>
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <>
            <Head title="Leads" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Leads' }]}
                title="Leads"
                description="Manage leads and follow them through the pipeline."
                actions={
                    <ButtonLink href="/crm/leads/create">
                        <IconPlus className="size-4" />
                        New lead
                    </ButtonLink>
                }
            />
            <ModuleSubnav module="leads" />
            <FlashMessage />
            <StatCards stats={stats} />

            <YajraTable
                variant="table"
                ajaxUrl="/crm/leads/data"
                columns={columns}
                order={null}
                params={isDateRangeInvalid ? { ...values, created_to: '' } : values}
                toolbar={toolbar}
                onReady={setTableHandle}
                emptyMessage="No leads match the selected criteria."
            />
        </>
    );
}

LeadsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
