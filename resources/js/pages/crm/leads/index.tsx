import { Head, router, usePage } from '@inertiajs/react';
import { useState, useEffect, type ReactNode } from 'react';
import { Upload, UserCheck, Layers, X } from 'lucide-react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn, type YajraTableHandle } from '../../../components/common/yajra-table';
import StatCards, { type Stat } from '../../../components/crm/stat-cards';
import LeadBulkAssignModal from '../../../components/crm/lead-bulk-assign-modal';
import LeadBulkStatusModal from '../../../components/crm/lead-bulk-status-modal';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import { IconDownload, IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';
import type { Option, StatusOption } from '../../../types/crm';
import type { SharedProps } from '../../../types';

type PageProps = {
    filters: { status: string };
    stats: Stat[];
    statuses: StatusOption[];
    sources: Option[];
    owners: Option[];
    organizationalUnits?: Option[];
    can_manage?: boolean;
};

const columns: YajraColumn[] = [
    {
        data: 'checkbox',
        title: '<input type="checkbox" id="select-all-leads" class="size-4 rounded border-input cursor-pointer" aria-label="Select all leads on page" />',
        orderable: false,
        searchable: false,
        className: 'w-10 text-center',
    },
    { data: 'name', title: 'Lead' },
    { data: 'company', title: 'Company', searchable: false },
    { data: 'source', title: 'Source', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'assignee', title: 'Assignee', searchable: false, orderable: false },
    { data: 'score', title: 'Score', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'sla', title: 'SLA / Health', searchable: false, orderable: false },
    { data: 'created_at', title: 'Created', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function LeadsIndex() {
    const {
        filters,
        stats,
        statuses = [],
        sources = [],
        owners = [],
        organizationalUnits = [],
        can_manage: canManage = false,
    } = usePage<PageProps>().props;

    const canImport = usePage<SharedProps>().props.auth.permissions.includes('crm_leads.import');

    const initialValues = {
        status: filters?.status === 'all' ? '' : (filters?.status ?? ''),
        assignment: '',
        sla_health: '',
        source_id: '',
        owner_id: '',
        organizational_unit_id: '',
        created_from: '',
        created_to: '',
    };

    const [values, setValues] = useState<Record<string, string>>(initialValues);
    const [tableHandle, setTableHandle] = useState<YajraTableHandle | null>(null);
    const [selectedLeadIds, setSelectedLeadIds] = useState<number[]>([]);
    const [isBulkAssignOpen, setIsBulkAssignOpen] = useState(false);
    const [isBulkStatusOpen, setIsBulkStatusOpen] = useState(false);

    // Attach event listener for row checkboxes and select-all
    useEffect(() => {
        function handleCheckboxChange(e: Event) {
            const target = e.target as HTMLInputElement;
            if (target && target.classList.contains('lead-select-checkbox')) {
                const id = Number(target.dataset.id);
                if (!id) return;
                setSelectedLeadIds((prev) =>
                    target.checked ? [...new Set([...prev, id])] : prev.filter((item) => item !== id)
                );
            } else if (target && target.id === 'select-all-leads') {
                const checked = target.checked;
                const pageCheckboxes = document.querySelectorAll<HTMLInputElement>('.lead-select-checkbox');
                const pageIds: number[] = [];
                pageCheckboxes.forEach((cb) => {
                    cb.checked = checked;
                    const id = Number(cb.dataset.id);
                    if (id) pageIds.push(id);
                });
                setSelectedLeadIds((prev) =>
                    checked ? [...new Set([...prev, ...pageIds])] : prev.filter((id) => !pageIds.includes(id))
                );
            }
        }

        document.addEventListener('change', handleCheckboxChange);
        return () => document.removeEventListener('change', handleCheckboxChange);
    }, []);

    const isDateRangeInvalid = Boolean(values.created_from && values.created_to && values.created_from > values.created_to);

    const hasActiveFilters = Boolean(
        values.status ||
        values.assignment ||
        values.sla_health ||
        values.source_id ||
        values.owner_id ||
        values.organizational_unit_id ||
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
            sla_health: '',
            source_id: '',
            owner_id: '',
            organizational_unit_id: '',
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
            ...(values.sla_health ? { sla_health: values.sla_health } : {}),
            ...(values.source_id ? { source_id: values.source_id } : {}),
            ...(values.owner_id ? { owner_id: values.owner_id } : {}),
            ...(values.organizational_unit_id ? { organizational_unit_id: values.organizational_unit_id } : {}),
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

            {/* SLA / Health Filter */}
            <select
                aria-label="Filter by SLA Health"
                value={values.sla_health}
                onChange={(e) => handleFilterChange('sla_health', e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">SLA: All</option>
                <option value="breached">SLA: Breached</option>
                <option value="stale">SLA: Stale Leads</option>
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

            {/* Owner Filter - only available for users with lead management permission */}
            {canManage && (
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
            )}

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
                    <div className="flex items-center gap-2">
                        {canImport && (
                            <ButtonLink href="/crm/leads/import" variant="secondary">
                                <Upload className="size-4" />
                                Import
                            </ButtonLink>
                        )}
                        <ButtonLink href="/crm/leads/create">
                            <IconPlus className="size-4" />
                            New lead
                        </ButtonLink>
                    </div>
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

            {/* Sticky Floating Bulk Actions Bar */}
            {selectedLeadIds.length > 0 && (
                <div className="fixed bottom-6 left-1/2 -translate-x-1/2 z-40 flex items-center gap-3 bg-slate-900 text-white px-5 py-3 rounded-2xl shadow-2xl border border-slate-700 animate-in fade-in slide-in-from-bottom-4">
                    <span className="text-xs font-semibold bg-primary text-white px-2.5 py-1 rounded-full">
                        {selectedLeadIds.length} selected
                    </span>

                    <div className="h-4 w-px bg-slate-700" />

                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        onClick={() => setIsBulkAssignOpen(true)}
                        className="bg-slate-800 hover:bg-slate-700 text-white border-slate-600 text-xs h-8 gap-1.5"
                    >
                        <UserCheck className="size-3.5" />
                        <span>Bulk Assign</span>
                    </Button>

                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        onClick={() => setIsBulkStatusOpen(true)}
                        className="bg-slate-800 hover:bg-slate-700 text-white border-slate-600 text-xs h-8 gap-1.5"
                    >
                        <Layers className="size-3.5" />
                        <span>Change Status</span>
                    </Button>

                    <button
                        type="button"
                        onClick={() => {
                            setSelectedLeadIds([]);
                            document.querySelectorAll<HTMLInputElement>('.lead-select-checkbox').forEach((cb) => {
                                cb.checked = false;
                            });
                            const selectAll = document.getElementById('select-all-leads') as HTMLInputElement | null;
                            if (selectAll) selectAll.checked = false;
                        }}
                        className="text-slate-400 hover:text-white transition-colors p-1 rounded-md"
                        title="Clear selection"
                    >
                        <X className="size-4" />
                    </button>
                </div>
            )}

            {/* Bulk Modals */}
            <LeadBulkAssignModal
                open={isBulkAssignOpen}
                onClose={() => setIsBulkAssignOpen(false)}
                selectedLeadIds={selectedLeadIds}
                users={owners}
                onSuccess={() => {
                    setSelectedLeadIds([]);
                    tableHandle?.reload();
                }}
            />

            <LeadBulkStatusModal
                open={isBulkStatusOpen}
                onClose={() => setIsBulkStatusOpen(false)}
                selectedLeadIds={selectedLeadIds}
                statuses={statuses}
                onSuccess={() => {
                    setSelectedLeadIds([]);
                    tableHandle?.reload();
                }}
            />
        </>
    );
}

LeadsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
