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
import type { Option, StatusOption } from '../../../types/crm';

type PageProps = {
    filters: { status: string; type: string };
    stats: Stat[];
    statuses: StatusOption[];
    types: StatusOption[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'subject', title: 'Activity' },
    { data: 'type', title: 'Type', searchable: false },
    { data: 'due_at', title: 'Due', searchable: false },
    { data: 'assigned', title: 'Assigned', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function ActivitiesIndex() {
    const { filters, stats, statuses = [], types = [], owners = [] } = usePage<PageProps>().props;

    const initialValues = {
        type: filters?.type === 'all' ? '' : (filters?.type ?? ''),
        status: filters?.status === 'all' ? '' : (filters?.status ?? ''),
        assigned_to_id: '',
        due_from: '',
        due_to: '',
    };

    const [values, setValues] = useState<Record<string, string>>(initialValues);

    const hasActiveFilters = Boolean(
        values.type ||
        values.status ||
        values.assigned_to_id ||
        values.due_from ||
        values.due_to
    );

    function handleFilterChange(name: string, value: string) {
        setValues((current) => ({ ...current, [name]: value }));
    }

    function handleClearFilters() {
        setValues({
            type: '',
            status: '',
            assigned_to_id: '',
            due_from: '',
            due_to: '',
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
            ...(values.type ? { type: values.type } : {}),
            ...(values.status ? { status: values.status } : {}),
            ...(values.assigned_to_id ? { assigned_to_id: values.assigned_to_id } : {}),
            ...(values.due_from ? { due_from: values.due_from } : {}),
            ...(values.due_to ? { due_to: values.due_to } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/crm/activities/export?${params.toString()}`;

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
                value={values.type}
                onChange={(e) => handleFilterChange('type', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Type: All</option>
                {types.map((t) => (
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

            {/* Assigned Filter */}
            <select
                aria-label="Filter by Assigned"
                value={values.assigned_to_id}
                onChange={(e) => handleFilterChange('assigned_to_id', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Assigned: All</option>
                {owners.map((owner) => (
                    <option key={owner.id} value={String(owner.id)}>
                        Assigned: {owner.name}
                    </option>
                ))}
            </select>

            {/* Due Date Range */}
            <div className="flex items-center gap-1.5 rounded-[10px] border border-input bg-(--ait-card-header-well) px-2 py-1">
                <span className="text-[11px] font-medium text-muted-foreground">Due from:</span>
                <input
                    type="date"
                    aria-label="Due from date"
                    value={values.due_from}
                    onChange={(e) => handleFilterChange('due_from', e.target.value)}
                    className="bg-transparent text-xs text-foreground focus:outline-none"
                />
                <span className="text-[11px] font-medium text-muted-foreground">To:</span>
                <input
                    type="date"
                    aria-label="Due to date"
                    value={values.due_to}
                    onChange={(e) => handleFilterChange('due_to', e.target.value)}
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
                        Export Activities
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
            <Head title="Activities" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Activities' }]}
                title="Activities"
                description="Calls, meetings, tasks and follow-ups."
                actions={
                    <ButtonLink href="/crm/activities/create">
                        <IconPlus className="size-4" />
                        New activity
                    </ButtonLink>
                }
            />
            <ModuleSubnav module="activities" />
            <FlashMessage />
            <StatCards stats={stats} />
            <YajraTable
                variant="table"
                ajaxUrl="/crm/activities/data"
                columns={columns}
                order={[2, 'asc']}
                params={values}
                toolbar={toolbar}
                emptyMessage="No activities yet."
            />
        </>
    );
}

ActivitiesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
