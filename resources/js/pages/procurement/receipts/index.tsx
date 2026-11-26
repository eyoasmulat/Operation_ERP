import { useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import CalendarModeToggle from '@/components/finance/calendar-mode-toggle';
import FinanceExportMenu from '@/components/finance/finance-export-menu';
import { Card, CardContent } from '@/components/shadcn/card';
import { useCalendarMode } from '@/lib/ethiopian-calendar';

type PageProps = {
    summary: {
        total_receipts: number;
        this_month_receipts: number;
        total_units_received: number;
        unique_pos_received: number;
    };
    vendor_options: { id: number; label: string }[];
};

const columns: YajraColumn[] = [
    { data: 'receipt_number', title: 'GRN #' },
    { data: 'po_number', title: 'PO #', orderable: false, searchable: false },
    { data: 'vendor_name', title: 'Vendor', orderable: false, searchable: false },
    { data: 'received_date', title: 'Received Date' },
    { data: 'delivery_note_reference', title: 'Delivery Note #' },
    { data: 'receiver_name', title: 'Received By', orderable: false, searchable: false },
    { data: 'items_summary', title: 'Delivered', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-14' },
];

export default function ProcurementReceiptsIndex() {
    const { summary, vendor_options } = usePage<PageProps>().props;
    const [vendorFilter, setVendorFilter] = useState('');
    const [calendarMode] = useCalendarMode();

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = { calendar_mode: calendarMode };
        if (vendorFilter !== '') {
            next.vendor_id = vendorFilter;
        }
        return next;
    }, [vendorFilter, calendarMode]);

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({ format, ...params });
        window.location.href = `/procurement/receipts/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="Goods & Service Receipts (GRN)"
            description="Central register of all deliveries recorded against Purchase Orders."
            actions={<CalendarModeToggle />}
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total GRNs</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.total_receipts}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">This Month</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{summary.this_month_receipts}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Units Received</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{summary.total_units_received}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">POs Fulfilled / Partial</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.unique_pos_received}</p>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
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
                ajaxUrl="/procurement/receipts/data"
                params={params}
                columns={columns}
                order={[3, 'desc']}
                pageLength={25}
                toolbar={<FinanceExportMenu onExport={handleExport} />}
                emptyMessage="No goods or service receipts recorded yet."
                searchPlaceholder="Search by GRN number or delivery note..."
            />
        </AccessShell>
    );
}
