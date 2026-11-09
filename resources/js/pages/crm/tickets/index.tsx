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
import AppLayout from '../../../layouts/app-layout';

type Props = {
    filters: {
        search?: string;
        status?: string;
        priority?: string;
        channel?: string;
        sla_status?: string;
        customer_id?: number | null;
    };
    metrics: {
        total_open: number;
        sla_breached: number;
        pending_first_response: number;
        total_resolved: number;
    };
    channels: Record<string, string>;
    priorities: string[];
    statuses: Record<string, string>;
};

const columns: YajraColumn[] = [
    { data: 'ticket_number', title: 'Ticket' },
    { data: 'customer', title: 'Customer / Contact' },
    { data: 'priority', title: 'Priority' },
    { data: 'status', title: 'Status' },
    { data: 'sla_status', title: 'SLA Status' },
    { data: 'channel', title: 'Channel' },
    { data: 'reported_on', title: 'Reported' },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function TicketsIndex({ filters, metrics, channels, priorities, statuses }: Props) {
    const [status, setStatus] = useState(filters.status || '');
    const [priority, setPriority] = useState(filters.priority || '');
    const [channel, setChannel] = useState(filters.channel || '');
    const [slaStatus, setSlaStatus] = useState(filters.sla_status || '');

    const params: Record<string, string> = {};
    if (status) params.status = status;
    if (priority) params.priority = priority;
    if (channel) params.channel = channel;
    if (slaStatus) params.sla_status = slaStatus;
    if (filters.customer_id) params.customer_id = String(filters.customer_id);

    const hasActiveFilters = Boolean(status || priority || channel || slaStatus);

    function clearFilters() {
        setStatus('');
        setPriority('');
        setChannel('');
        setSlaStatus('');
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>('.dataTables_filter input, input[type="search"]');
        const currentSearch = searchInput?.value || '';

        const exportParams = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(priority ? { priority } : {}),
            ...(channel ? { channel } : {}),
            ...(slaStatus ? { sla_status: slaStatus } : {}),
            ...(filters.customer_id ? { customer_id: String(filters.customer_id) } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/crm/tickets/export?${exportParams.toString()}`;
    }

    const statusOptions = Object.entries(statuses).map(([value, label]) => ({ value, label }));
    const priorityOptions = priorities.map((p) => ({ value: p, label: p.charAt(0).toUpperCase() + p.slice(1) }));
    const channelOptions = Object.entries(channels).map(([value, label]) => ({ value, label }));
    const slaOptions = [
        { value: 'pending', label: 'Pending Response' },
        { value: 'breached', label: 'SLA Breached' },
        { value: 'responded', label: 'Responded' },
    ];

    const ticketToolbar = (
        <div className="flex flex-wrap items-center gap-2">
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
                    <Button asChild className="rounded-xl">
                        <Link href="/crm/tickets/create">
                            <Plus className="mr-1.5 size-4" /> New Ticket
                        </Link>
                    </Button>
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

                <YajraTable
                    ajaxUrl="/crm/tickets/data"
                    columns={columns}
                    order={null}
                    params={params}
                    toolbar={ticketToolbar}
                    variant="table"
                    itemsLabel="tickets"
                    searchPlaceholder="Search by ticket #, subject, customer..."
                    emptyMessage="No tickets found matching the criteria."
                />
            </div>
        </div>
    );
}

TicketsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
