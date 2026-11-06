import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search, Ticket as TicketIcon, AlertTriangle, Clock, CheckCircle2 } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import AppLayout from '../../../layouts/app-layout';

type TicketItem = {
    id: number;
    ticket_number: string;
    title: string;
    status: string;
    priority: string;
    severity: string;
    reported_on: string | null;
    target_resolution_on: string | null;
    type: { id: number; name: string; kind: string } | null;
    customer: { id: number; name: string; account_number: string } | null;
    contact: { id: number; name: string; email: string } | null;
    owner: { id: number; name: string } | null;
    crm_meta: {
        channel: string | null;
        first_response_at: string | null;
        sla_response_due_at: string | null;
        is_sla_breached: boolean;
        sla_status: string;
    } | null;
};

type Props = {
    tickets: {
        data: TicketItem[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: {
        search: string;
        status: string;
        priority: string;
        channel: string;
        sla_status: string;
        customer_id: number | null;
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

const priorityStyles: Record<string, string> = {
    critical: 'bg-red-50 text-red-700 border-red-200',
    high: 'bg-orange-50 text-orange-700 border-orange-200',
    medium: 'bg-blue-50 text-blue-700 border-blue-200',
    low: 'bg-slate-50 text-slate-700 border-slate-200',
};

const statusStyles: Record<string, string> = {
    new: 'bg-blue-50 text-blue-700 border-blue-200',
    triaged: 'bg-indigo-50 text-indigo-700 border-indigo-200',
    in_progress: 'bg-amber-50 text-amber-700 border-amber-200',
    blocked: 'bg-rose-50 text-rose-700 border-rose-200',
    resolved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    closed: 'bg-slate-50 text-slate-600 border-slate-200',
    reopened: 'bg-purple-50 text-purple-700 border-purple-200',
};

export default function TicketsIndex({ tickets, filters, metrics, channels, priorities, statuses }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || '');
    const [priority, setPriority] = useState(filters.priority || '');
    const [channel, setChannel] = useState(filters.channel || '');
    const [slaStatus, setSlaStatus] = useState(filters.sla_status || '');

    function handleFilter() {
        router.get(
            '/crm/tickets',
            {
                search: search || undefined,
                status: status || undefined,
                priority: priority || undefined,
                channel: channel || undefined,
                sla_status: slaStatus || undefined,
                customer_id: filters.customer_id || undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function resetFilters() {
        setSearch('');
        setStatus('');
        setPriority('');
        setChannel('');
        setSlaStatus('');
        router.get('/crm/tickets');
    }

    return (
        <>
            <Head title="CRM · Support & Customer Tickets" />

            <div className="space-y-6">
                <FlashMessage />

                <PageHeader
                    title="Customer & Support Tickets"
                    description="Bridge operational tickets with CRM accounts, contacts, channels, and customer response SLAs."
                    breadcrumbs={[
                        { label: 'CRM', href: '/crm/customers' },
                        { label: 'Support Tickets' },
                    ]}
                    actions={
                        <Button asChild>
                            <Link href="/crm/tickets/create">
                                <Plus className="mr-1.5 size-4" /> New Ticket
                            </Link>
                        </Button>
                    }
                />

                {/* Metrics row */}
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <TicketIcon className="size-4 text-primary" /> Open Tickets
                        </div>
                        <div className="mt-2 text-2xl font-bold tracking-tight text-foreground">{metrics.total_open}</div>
                    </div>
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <Clock className="size-4 text-amber-500" /> Pending Response
                        </div>
                        <div className="mt-2 text-2xl font-bold tracking-tight text-amber-600">{metrics.pending_first_response}</div>
                    </div>
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <AlertTriangle className="size-4 text-destructive" /> SLA Breached
                        </div>
                        <div className="mt-2 text-2xl font-bold tracking-tight text-destructive">{metrics.sla_breached}</div>
                    </div>
                    <div className="rounded-xl border border-border bg-card p-4 shadow-2xs">
                        <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            <CheckCircle2 className="size-4 text-emerald-500" /> Total Resolved
                        </div>
                        <div className="mt-2 text-2xl font-bold tracking-tight text-emerald-600">{metrics.total_resolved}</div>
                    </div>
                </div>

                {/* Filters card */}
                <div className="rounded-2xl border border-border bg-card p-4 shadow-2xs">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                        <div className="relative lg:col-span-2">
                            <Search className="absolute left-3 top-2.5 size-4 text-muted-foreground" />
                            <Input
                                placeholder="Search by ticket #, subject, customer..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && handleFilter()}
                                className="pl-9"
                            />
                        </div>

                        <div>
                            <select
                                value={status}
                                onChange={(e) => setStatus(e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                            >
                                <option value="">All Statuses</option>
                                {Object.entries(statuses).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <select
                                value={priority}
                                onChange={(e) => setPriority(e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring capitalize"
                            >
                                <option value="">All Priorities</option>
                                {priorities.map((p) => (
                                    <option key={p} value={p}>
                                        {p}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <select
                                value={channel}
                                onChange={(e) => setChannel(e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                            >
                                <option value="">All Channels</option>
                                {Object.entries(channels).map(([k, name]) => (
                                    <option key={k} value={k}>
                                        {name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <select
                                value={slaStatus}
                                onChange={(e) => setSlaStatus(e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                            >
                                <option value="">All SLA Status</option>
                                <option value="pending">Pending Response</option>
                                <option value="breached">SLA Breached</option>
                                <option value="responded">Responded</option>
                            </select>
                        </div>
                    </div>

                    <div className="mt-3 flex items-center justify-end gap-2">
                        <Button variant="ghost" size="sm" onClick={resetFilters}>
                            Clear
                        </Button>
                        <Button size="sm" onClick={handleFilter}>
                            Apply Filters
                        </Button>
                    </div>
                </div>

                {/* Table */}
                <div className="overflow-hidden rounded-2xl border border-border bg-card shadow-2xs">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3">Ticket</th>
                                    <th className="px-4 py-3">Customer / Contact</th>
                                    <th className="px-4 py-3">Priority</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Channel</th>
                                    <th className="px-4 py-3">SLA Status</th>
                                    <th className="px-4 py-3">Assigned Agent</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {tickets.data.length === 0 ? (
                                    <tr>
                                        <td colSpan={8} className="px-4 py-12 text-center text-muted-foreground">
                                            No support tickets found matching your criteria.
                                        </td>
                                    </tr>
                                ) : (
                                    tickets.data.map((t) => (
                                        <tr key={t.id} className="hover:bg-muted/30 transition-colors">
                                            <td className="px-4 py-3.5">
                                                <Link
                                                    href={`/crm/tickets/${t.id}`}
                                                    className="font-medium text-foreground hover:text-primary transition-colors"
                                                >
                                                    <span className="font-mono text-xs text-primary font-bold">{t.ticket_number}</span>
                                                    <div className="truncate max-w-xs font-semibold text-sm">{t.title}</div>
                                                </Link>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                {t.customer ? (
                                                    <div>
                                                        <Link
                                                            href={`/crm/customers/${t.customer.id}`}
                                                            className="font-medium text-foreground hover:text-primary transition-colors"
                                                        >
                                                            {t.customer.name}
                                                        </Link>
                                                        {t.contact && (
                                                            <div className="text-xs text-muted-foreground">{t.contact.name}</div>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground">—</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <span
                                                    className={`inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-semibold capitalize ${
                                                        priorityStyles[t.priority] || 'bg-slate-50 text-slate-700'
                                                    }`}
                                                >
                                                    {t.priority}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <span
                                                    className={`inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-semibold ${
                                                        statusStyles[t.status] || 'bg-slate-50 text-slate-700'
                                                    }`}
                                                >
                                                    {statuses[t.status] || t.status}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <span className="inline-flex items-center rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground capitalize">
                                                    {channels[t.crm_meta?.channel ?? ''] || t.crm_meta?.channel || '—'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                {t.crm_meta ? (
                                                    <div>
                                                        {t.crm_meta.first_response_at ? (
                                                            <Badge
                                                                variant="outline"
                                                                className={
                                                                    t.crm_meta.is_sla_breached
                                                                        ? 'border-amber-300 bg-amber-50 text-amber-800'
                                                                        : 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                                                }
                                                            >
                                                                {t.crm_meta.is_sla_breached ? 'Responded (Breached)' : 'Responded'}
                                                            </Badge>
                                                        ) : t.crm_meta.is_sla_breached ? (
                                                            <Badge variant="outline" className="border-red-300 bg-red-50 text-red-800">
                                                                Breached
                                                            </Badge>
                                                        ) : (
                                                            <Badge variant="outline" className="border-blue-300 bg-blue-50 text-blue-800">
                                                                Pending Response
                                                            </Badge>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground text-xs">—</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-sm text-foreground">
                                                {t.owner?.name ?? <span className="text-muted-foreground">Unassigned</span>}
                                            </td>
                                            <td className="px-4 py-3.5 text-right">
                                                <Button asChild variant="outline" size="sm">
                                                    <Link href={`/crm/tickets/${t.id}`}>View</Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    {tickets.links && tickets.links.length > 3 && (
                        <div className="flex items-center justify-between border-t border-border px-4 py-3">
                            <div className="text-xs text-muted-foreground">
                                Showing <span className="font-medium text-foreground">{tickets.data.length}</span> of{' '}
                                <span className="font-medium text-foreground">{tickets.total}</span> tickets
                            </div>
                            <div className="flex gap-1">
                                {tickets.links.map((link, i) => (
                                    <Button
                                        key={i}
                                        asChild
                                        variant={link.active ? 'default' : 'outline'}
                                        size="sm"
                                        disabled={!link.url}
                                    >
                                        {link.url ? (
                                            <Link href={link.url} dangerouslySetInnerHTML={{ __html: link.label }} />
                                        ) : (
                                            <span dangerouslySetInnerHTML={{ __html: link.label }} />
                                        )}
                                    </Button>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

TicketsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

