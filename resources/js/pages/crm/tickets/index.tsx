import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronDown,
    Clock,
    Download,
    Plus,
    Ticket as TicketIcon,
    X,
} from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { FilterSelect } from '../../../components/common/filter-select';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { Button } from '../../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import TicketQuickViewModal from '../../../components/tickets/ticket-quick-view-modal';
import type { TicketCategoryOption } from '../../../components/tickets/ticket-types';
import AppLayout from '../../../layouts/app-layout';

type Props = {
    filters: {
        queue?: string;
        search?: string;
        status?: string;
        priority?: string;
        channel?: string;
        sla_status?: string;
        customer_id?: number | null;
        organization_id?: number | null;
        category?: number | null;
    };
    metrics: {
        total_open: number;
        sla_breached: number;
        pending_first_response: number;
        total_resolved: number;
        unassigned?: number;
        my_open?: number;
        waiting_customer?: number;
        sla_at_risk?: number;
    };
    channels: Record<string, string>;
    priorities: string[];
    statuses: Record<string, string>;
    categories?: TicketCategoryOption[];
    can?: { create?: boolean };
};

const columns: YajraColumn[] = [
    { data: 'ticket_number', title: 'Ticket' },
    { data: 'customer', title: 'Customer / Org' },
    { data: 'type', title: 'Type', orderable: false },
    { data: 'owner', title: 'Owner' },
    { data: 'category', title: 'Category', orderable: false, searchable: false },
    { data: 'priority', title: 'Priority' },
    { data: 'severity', title: 'Severity' },
    { data: 'status', title: 'Status' },
    { data: 'sla_status', title: 'SLA Status' },
    { data: 'channel', title: 'Channel' },
    { data: 'reported_on', title: 'Reported' },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function TicketsIndex({
    filters,
    metrics,
    channels,
    priorities,
    statuses,
    categories = [],
    can = { create: true },
}: Props) {
    const [queue, setQueue] = useState(filters.queue || '');
    const [status, setStatus] = useState(filters.status || '');
    const [priority, setPriority] = useState(filters.priority || '');
    const [channel, setChannel] = useState(filters.channel || '');
    const [slaStatus, setSlaStatus] = useState(filters.sla_status || '');
    const [category, setCategory] = useState(filters.category ? String(filters.category) : '');
    const [quickViewId, setQuickViewId] = useState<number | null>(null);
    const [reloadKey, setReloadKey] = useState(0);

    const params: Record<string, string> = {};
    if (queue) params.queue = queue;
    if (status) params.status = status;
    if (priority) params.priority = priority;
    if (channel) params.channel = channel;
    if (slaStatus) params.sla_status = slaStatus;
    if (category) params.category = category;
    if (filters.customer_id) params.customer_id = String(filters.customer_id);
    if (filters.organization_id) params.organization_id = String(filters.organization_id);

    const hasActiveFilters = Boolean(queue || status || priority || channel || slaStatus || category);

    function clearFilters() {
        setQueue('');
        setStatus('');
        setPriority('');
        setChannel('');
        setSlaStatus('');
        setCategory('');
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>('.dataTables_filter input, input[type="search"]');
        const currentSearch = searchInput?.value || '';

        const exportParams = new URLSearchParams({
            format,
            ...params,
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/crm/tickets/export?${exportParams.toString()}`;
    }

    const queueTabs = [
        { key: '', label: 'All Tickets', count: undefined },
        { key: 'unassigned', label: 'Unassigned', count: metrics.unassigned ?? 0 },
        { key: 'my_open', label: 'My Open', count: metrics.my_open ?? 0 },
        { key: 'waiting_customer', label: 'Waiting on Customer', count: metrics.waiting_customer ?? 0 },
        { key: 'sla_at_risk', label: 'SLA At Risk / Breached', count: metrics.sla_at_risk ?? metrics.sla_breached },
        { key: 'all_open', label: 'All Open', count: metrics.total_open },
    ];

    const statusOptions = Object.entries(statuses).map(([value, label]) => ({ value, label }));
    const priorityOptions = priorities.map((p) => ({ value: p, label: p.charAt(0).toUpperCase() + p.slice(1) }));
    const channelOptions = Object.entries(channels).map(([value, label]) => ({ value, label }));
    const categoryOptions = categories.map((c) => ({ value: String(c.id), label: c.name }));
    const slaOptions = [
        { value: 'pending', label: 'Pending Response' },
        { value: 'at_risk', label: 'At Risk / Near Breach' },
        { value: 'breached', label: 'SLA Breached' },
        { value: 'responded', label: 'Responded' },
    ];

    const ticketToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {categoryOptions.length > 0 && (
                <FilterSelect label="Category" value={category} onChange={setCategory} options={categoryOptions} />
            )}
            <FilterSelect label="Status" value={status} onChange={setStatus} options={statusOptions} />
            <FilterSelect label="Priority" value={priority} onChange={setPriority} options={priorityOptions} />
            <FilterSelect label="Channel" value={channel} onChange={setChannel} options={channelOptions} />
            <FilterSelect label="SLA" value={slaStatus} onChange={setSlaStatus} options={slaOptions} />

            {hasActiveFilters && (
                <Button variant="ghost" size="sm" onClick={clearFilters} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                        <Download className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Export CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Export Excel
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <div className="w-full space-y-6">
            <Head title="Support Tickets — CRM" />

            <PageHeader
                title="Support Tickets"
                description="Manage customer and contact support requests with automated SLA response time enforcement."
                actions={
                    can.create && (
                        <Button asChild className="rounded-xl">
                            <Link href="/crm/tickets/create">
                                <Plus className="mr-1.5 size-4" /> New Ticket
                            </Link>
                        </Button>
                    )
                }
            />

            <FlashMessage />

            <div className="space-y-6">
                {/* SLA / Operational Metrics Strip */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <TicketIcon className="size-4 text-blue-500" /> Open Tickets
                        </div>
                        <div className="mt-2 text-2xl font-bold tracking-tight text-foreground">{metrics.total_open}</div>
                    </div>
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <AlertTriangle className="size-4 text-red-500" /> SLA Breached
                        </div>
                        <div className="mt-2 text-2xl font-bold tracking-tight text-red-600">{metrics.sla_breached}</div>
                    </div>
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <Clock className="size-4 text-amber-500" /> Awaiting 1st Response
                        </div>
                        <div className="mt-2 text-2xl font-bold tracking-tight text-amber-600">{metrics.pending_first_response}</div>
                    </div>
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <CheckCircle2 className="size-4 text-emerald-500" /> Total Resolved
                        </div>
                        <div className="mt-2 text-2xl font-bold tracking-tight text-emerald-600">{metrics.total_resolved}</div>
                    </div>
                </div>

                {/* Support Queue Tabs */}
                <div className="flex flex-wrap items-center gap-1.5 border-b border-border pb-2">
                    {queueTabs.map((tab) => {
                        const active = queue === tab.key;
                        return (
                            <button
                                key={tab.key || 'all'}
                                type="button"
                                onClick={() => setQueue(tab.key)}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                                    active
                                        ? 'bg-primary text-primary-foreground shadow-2xs'
                                        : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground'
                                }`}
                            >
                                <span>{tab.label}</span>
                                {tab.count !== undefined && (
                                    <span
                                        className={`rounded-full px-1.5 py-0.2 text-[10px] font-bold ${
                                            active ? 'bg-primary-foreground/20 text-primary-foreground' : 'bg-background text-foreground'
                                        }`}
                                    >
                                        {tab.count}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                <YajraTable
                    ajaxUrl="/crm/tickets/data"
                    columns={columns}
                    order={null}
                    params={params}
                    reloadKey={reloadKey}
                    onAction={(action, data) => {
                        if (action === 'quick-view' && data.id) {
                            setQuickViewId(Number(data.id));
                        }
                    }}
                    toolbar={ticketToolbar}
                    variant="table"
                    itemsLabel="tickets"
                    searchPlaceholder="Search by ticket #, subject, customer..."
                    emptyMessage="No tickets found matching the criteria."
                />

                <TicketQuickViewModal
                    ticketId={quickViewId}
                    onClose={() => setQuickViewId(null)}
                    onUpdated={() => setReloadKey((k) => k + 1)}
                    surface="crm"
                />
            </div>
        </div>
    );
}

TicketsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
