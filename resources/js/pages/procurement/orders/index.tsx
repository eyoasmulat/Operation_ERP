import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import CalendarModeToggle from '@/components/finance/calendar-mode-toggle';
import FinanceExportMenu from '@/components/finance/finance-export-menu';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { useCalendarMode } from '@/lib/ethiopian-calendar';

type PageProps = {
    summary: {
        draft_count: number;
        open_po_count: number;
        open_po_total: number;
        awaiting_bill_count: number;
        billed_total: number;
    };
    status_options: { value: string; label: string }[];
    vendor_options: { id: number; label: string }[];
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'po_number', title: 'PO #' },
    { data: 'vendor_name', title: 'Vendor', orderable: false, searchable: false },
    { data: 'cost_center_label', title: 'Cost Center', orderable: false, searchable: false },
    { data: 'order_date', title: 'Order Date' },
    { data: 'expected_delivery_date', title: 'Expected Delivery' },
    { data: 'total', title: 'Total' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-20' },
];

const fmtEtb = (amount: number) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;

export default function ProcurementOrdersIndex() {
    const { summary, status_options, vendor_options, can } = usePage<PageProps>().props;
    const [statusFilter, setStatusFilter] = useState('all');
    const [vendorFilter, setVendorFilter] = useState('');
    const [calendarMode] = useCalendarMode();

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = { calendar_mode: calendarMode };
        if (statusFilter !== 'all') {
            next.status = statusFilter;
        }
        if (vendorFilter !== '') {
            next.vendor_id = vendorFilter;
        }
        return next;
    }, [statusFilter, vendorFilter, calendarMode]);

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({ format, ...params });
        window.location.href = `/procurement/orders/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="Purchase Orders"
            description="Issue purchase orders to vendors, record partial or full goods/service receipts (GRN), and convert via 3-way match to Finance Vendor Bills."
            actions={
                <div className="flex items-center gap-2">
                    <CalendarModeToggle />
                    {can.create && (
                        <Button asChild>
                            <Link href="/procurement/orders/create">
                                <Plus /> New Purchase Order
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Draft POs</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.draft_count}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Open Commitments</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">
                            {fmtEtb(summary.open_po_total)}{' '}
                            <span className="text-xs font-normal text-muted-foreground">({summary.open_po_count})</span>
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Received — Awaiting Bill</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">{summary.awaiting_bill_count}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Billed Total</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{fmtEtb(summary.billed_total)}</p>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="w-52">
                    <Select value={statusFilter} onValueChange={setStatusFilter}>
                        <SelectTrigger>
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            {status_options.map((s) => (
                                <SelectItem key={s.value} value={s.value}>
                                    {s.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="w-64">
                    <SearchableSelect
                        options={vendor_options.map((v) => ({ value: String(v.id), label: v.label }))}
                        value={vendorFilter}
                        onChange={setVendorFilter}
                        placeholder="All vendors"
                        clearable
                    />
                </div>
            </div>

            <YajraTable
                ajaxUrl="/procurement/orders/data"
                params={params}
                columns={columns}
                order={[3, 'desc']}
                pageLength={25}
                toolbar={<FinanceExportMenu onExport={handleExport} />}
                emptyMessage="No purchase orders created yet."
                searchPlaceholder="Search by PO number..."
            />
        </AccessShell>
    );
}
