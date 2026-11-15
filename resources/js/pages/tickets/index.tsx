import { Link, router, usePage } from '@inertiajs/react';
import { AlertCircle, Download, Plus, RotateCcw, Search } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import DashboardFilterNote from '../../components/common/dashboard-filter-note';
import ModuleSubnav from '../../components/common/module-subnav';
import YajraTable, { type YajraColumn, type YajraTableHandle } from '../../components/common/yajra-table';
import { Button } from '../../components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '../../components/shadcn/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../components/shadcn/dropdown-menu';
import TicketQuickViewModal from '../../components/tickets/ticket-quick-view-modal';
import type {
    TicketCategoryOption,
    TicketFieldDefinitionOption,
    TicketSelectOption,
    TicketTypeOption,
} from '../../components/tickets/ticket-types';
import { humanize } from '../../lib/projects';

type PageProps = {
    filters: {
        search: string;
        status: string;
        priority: string;
        severity: string;
        type: number | null;
        project: number | null;
        task: number | null;
        mine: boolean;
        unit: number | null;
        deadline: string;
        open: boolean;
        category: number | null;
        assignee: number | null;
        sla_status: string;
    };
    types: TicketTypeOption[];
    categories: TicketCategoryOption[];
    fieldDefinitions: TicketFieldDefinitionOption[];
    statuses: Record<string, string>;
    priorities: string[];
    severities: string[];
    units: { id: number; name: string }[];
    projects: TicketSelectOption[];
    users: TicketSelectOption[];
    can: { create: boolean; manageTypes: boolean };
};

const baseColumns: YajraColumn[] = [
    { data: 'ticket_number', title: 'ID' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false },
    { data: 'title', title: 'Subject' },
    { data: 'reporter', title: 'Contact' },
    { data: 'owner', title: 'Assignees' },
    { data: 'status', title: 'Status' },
    { data: 'created_at', title: 'Created At' },
    { data: 'category', title: 'Categories' },
];

export default function TicketsIndex() {
    const {
        filters,
        fieldDefinitions,
        statuses,
        priorities,
        can,
    } = usePage<PageProps>().props;

    const [quickSearch, setQuickSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);

    const [quickViewId, setQuickViewId] = useState<number | null>(null);
    const [reloadKey, setReloadKey] = useState(0);

    const [deleteConfirm, setDeleteConfirm] = useState<{ id: number; number: string } | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const [statusPrompt, setStatusPrompt] = useState<{
        id: number;
        newStatus: string;
        statusLabel: string;
        selectElement: HTMLSelectElement;
        previousValue: string;
    } | null>(null);
    const [statusReason, setStatusReason] = useState('');
    const [isSubmittingStatus, setIsSubmittingStatus] = useState(false);

    const tableHandleRef = useRef<YajraTableHandle | null>(null);

    const columns = useMemo<YajraColumn[]>(() => {
        const dynamicCols: YajraColumn[] = fieldDefinitions
            .filter((f) => f.show_in_table)
            .map((f) => ({
                data: `field_${f.key}`,
                title: f.name,
                orderable: false,
                searchable: true,
            }));

        return [...baseColumns, ...dynamicCols];
    }, [fieldDefinitions]);

    function handleQuickSearch() {
        if (tableHandleRef.current) {
            tableHandleRef.current.search(quickSearch);
        }
    }

    function handleResetAll() {
        setQuickSearch('');
        setStatus('');
        setPriority('');
        if (tableHandleRef.current) {
            tableHandleRef.current.clearSearch();
        }
    }

    function handleExport(format: 'csv' | 'xlsx', queue: boolean = false) {
        const currentSearch = tableHandleRef.current ? tableHandleRef.current.search() : quickSearch;

        const params = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(priority ? { priority } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/tickets/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    function handleAction(action: string, data: DOMStringMap, element: HTMLElement) {
        if (action === 'quick-view' && data.id) {
            setQuickViewId(Number(data.id));
        } else if (action === 'delete-ticket' && data.id) {
            setDeleteConfirm({ id: Number(data.id), number: data.number || String(data.id) });
        } else if (action === 'change-status' && data.id) {
            const select = element as HTMLSelectElement;
            const newStatus = select.value;
            const previous = data.current || '';
            const ticketId = Number(data.id);
            const requiresReason = newStatus === 'blocked' || newStatus === 'cancelled' || (newStatus === 'resolved' && data.hasCustomer === '1');

            if (requiresReason) {
                const label = statuses[newStatus] || humanize(newStatus);
                setStatusPrompt({
                    id: ticketId,
                    newStatus,
                    statusLabel: label,
                    selectElement: select,
                    previousValue: previous,
                });
                setStatusReason('');
            } else {
                router.post(
                    `/tickets/${ticketId}/status`,
                    { status: newStatus },
                    {
                        preserveScroll: true,
                        onSuccess: () => setReloadKey((k) => k + 1),
                        onError: () => {
                            select.value = previous;
                            setReloadKey((k) => k + 1);
                        },
                    },
                );
            }
        }
    }

    function confirmDelete() {
        if (!deleteConfirm) return;
        setIsDeleting(true);
        router.delete(`/tickets/${deleteConfirm.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteConfirm(null);
                setReloadKey((k) => k + 1);
            },
            onFinish: () => setIsDeleting(false),
        });
    }

    function submitStatusReason() {
        if (!statusPrompt) return;
        if (!statusReason.trim()) return;

        setIsSubmittingStatus(true);
        router.post(
            `/tickets/${statusPrompt.id}/status`,
            { status: statusPrompt.newStatus, reason: statusReason.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setStatusPrompt(null);
                    setStatusReason('');
                    setReloadKey((k) => k + 1);
                },
                onError: () => {
                    statusPrompt.selectElement.value = statusPrompt.previousValue;
                    setReloadKey((k) => k + 1);
                },
                onFinish: () => setIsSubmittingStatus(false),
            },
        );
    }

    function cancelStatusPrompt() {
        if (statusPrompt) {
            statusPrompt.selectElement.value = statusPrompt.previousValue;
            setStatusPrompt(null);
            setStatusReason('');
        }
    }

    const tableParams = useMemo(() => {
        const base: Record<string, string> = {};
        if (status) base.status = status;
        if (priority) base.priority = priority;
        return base;
    }, [status, priority]);

    const toolbar = (
        <div className="flex flex-wrap items-center gap-3">
            <div className="relative min-w-[200px] flex-1 sm:max-w-xs">
                <input
                    type="text"
                    placeholder="Quick Search..."
                    value={quickSearch}
                    onChange={(e) => setQuickSearch(e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                            handleQuickSearch();
                        }
                    }}
                    className="h-10 w-full rounded-lg border border-input bg-card px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-ring focus:outline-none"
                />
            </div>

            <select
                aria-label="Filter by Status"
                value={status}
                onChange={(e) => setStatus(e.target.value)}
                className="h-10 rounded-lg border border-input bg-card px-3 text-xs font-semibold text-foreground focus:border-ring focus:outline-none"
            >
                <option value="">All Statuses</option>
                {Object.entries(statuses).map(([val, label]) => (
                    <option key={val} value={val}>
                        {label}
                    </option>
                ))}
            </select>

            <select
                aria-label="Filter by Priority"
                value={priority}
                onChange={(e) => setPriority(e.target.value)}
                className="h-10 rounded-lg border border-input bg-card px-3 text-xs font-semibold text-foreground focus:border-ring focus:outline-none capitalize"
            >
                <option value="">All Priorities</option>
                {priorities.map((item) => (
                    <option key={item} value={item}>
                        {humanize(item)}
                    </option>
                ))}
            </select>

            <Button
                type="button"
                onClick={handleQuickSearch}
                className="h-10 gap-1.5 rounded-lg bg-blue-600 px-4 text-xs font-semibold text-white shadow-2xs hover:bg-blue-700"
            >
                <Search className="size-3.5" />
                Search
            </Button>

            <Button
                type="button"
                variant="outline"
                onClick={handleResetAll}
                className="h-10 gap-1.5 rounded-lg border-border bg-card px-4 text-xs font-semibold text-muted-foreground shadow-2xs hover:bg-muted hover:text-foreground"
            >
                <RotateCcw className="size-3.5" />
                Reset
            </Button>

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-10 gap-1.5 rounded-lg border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs hover:bg-muted"
                    >
                        <Download className="size-3.5" />
                        <span>Export</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel className="text-xs font-semibold text-muted-foreground">
                        Export Tickets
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
        <AccessShell
            variant="hero"
            title="Tickets, issues & risks"
            description="Operational issues, risks, field-service requests, and blockers in one unified engine."
            actions={
                can.create && (
                    <Button asChild className="rounded-xl bg-[#0057C6] text-white hover:bg-[#004AAD]">
                        <Link href="/tickets/create">
                            <Plus className="mr-1.5 size-4" /> New ticket
                        </Link>
                    </Button>
                )
            }
        >
            <ModuleSubnav module="tickets" />
            {filters.open && (
                <DashboardFilterNote label="open tickets (not closed or cancelled)" clearHref="/tickets" />
            )}

            <YajraTable
                ajaxUrl="/tickets/data"
                columns={columns}
                order={null}
                variant="table"
                toolbar={toolbar}
                params={tableParams}
                reloadKey={reloadKey}
                columnSearch
                onReady={(handle) => {
                    tableHandleRef.current = handle;
                }}
                onAction={handleAction}
                emptyMessage="No tickets found matching the criteria."
                searchPlaceholder="Quick search..."
            />

            <TicketQuickViewModal
                ticketId={quickViewId}
                onClose={() => setQuickViewId(null)}
                onUpdated={() => setReloadKey((k) => k + 1)}
            />

            {/* Status Change Reason Prompt Dialog */}
            <Dialog open={statusPrompt !== null} onOpenChange={(open) => !open && cancelStatusPrompt()}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Reason Required</DialogTitle>
                        <DialogDescription>
                            A reason is required when moving a ticket to <strong>{statusPrompt?.statusLabel}</strong>.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2">
                        <textarea
                            value={statusReason}
                            onChange={(e) => setStatusReason(e.target.value)}
                            placeholder="Enter the reason or resolution note..."
                            rows={3}
                            className="w-full rounded-lg border border-input bg-card p-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-ring focus:outline-none"
                        />
                    </div>
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" onClick={cancelStatusPrompt}>
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            onClick={submitStatusReason}
                            disabled={isSubmittingStatus || !statusReason.trim()}
                            className="bg-primary text-primary-foreground hover:bg-primary/90"
                        >
                            {isSubmittingStatus ? 'Updating...' : 'Update Status'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation Dialog */}
            <Dialog open={deleteConfirm !== null} onOpenChange={(open) => !open && setDeleteConfirm(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <div className="flex items-center gap-2 text-rose-600">
                            <AlertCircle className="size-5" />
                            <DialogTitle>Delete Ticket {deleteConfirm?.number}</DialogTitle>
                        </div>
                        <DialogDescription>
                            Are you sure you want to delete this ticket? All attached files and comments will be permanently removed. This action cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" onClick={() => setDeleteConfirm(null)}>
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={confirmDelete}
                            disabled={isDeleting}
                        >
                            {isDeleting ? 'Deleting...' : 'Delete Ticket'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
