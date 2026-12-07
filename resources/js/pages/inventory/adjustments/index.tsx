import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import type { WarehouseOption } from '@/components/inventory/movement-columns';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';

type PageProps = {
    summary: {
        total: number;
        positive: number;
        negative: number;
    };
    warehouses: WarehouseOption[];
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'adjustment_no', title: 'Adjustment #' },
    { data: 'adjusted_at', title: 'Date' },
    { data: 'item_label', title: 'Item', orderable: false, searchable: false },
    { data: 'warehouse_name', title: 'Warehouse', orderable: false, searchable: false },
    { data: 'system_quantity', title: 'System Qty', className: 'text-right' },
    { data: 'counted_quantity', title: 'Counted Qty', className: 'text-right' },
    { data: 'difference', title: 'Difference', className: 'text-right' },
    { data: 'reason', title: 'Reason & Notes', orderable: false },
    { data: 'adjuster_name', title: 'Recorded By', orderable: false, searchable: false },
];

export default function InventoryAdjustmentsIndex() {
    const { summary, warehouses, can } = usePage<PageProps>().props;
    const [warehouseId, setWarehouseId] = useState('');

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {};
        if (warehouseId !== '') {
            next.warehouse_id = warehouseId;
        }
        return next;
    }, [warehouseId]);

    return (
        <AccessShell
            title="Stock Adjustments"
            description="Reconcile system stock after physical counts, damage, loss, or entry corrections."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Stock Adjustments' }]}
            actions={
                can.create ? (
                    <Button size="sm" asChild>
                        <Link href="/inventory/adjustments/create">
                            <Plus className="size-4" /> New Stock Adjustment
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Adjustments</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.total}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Positive Gains</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{summary.positive}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Negative Losses</p>
                        <p className="mt-1 font-mono text-xl font-bold text-rose-700">{summary.negative}</p>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="w-64">
                    <SearchableSelect
                        options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                        value={warehouseId}
                        onChange={setWarehouseId}
                        placeholder="All warehouses"
                        clearable
                    />
                </div>
            </div>

            <YajraTable
                ajaxUrl="/inventory/adjustments/data"
                params={params}
                columns={columns}
                order={[1, 'desc']}
                pageLength={25}
                emptyMessage="No stock adjustments recorded yet."
                searchPlaceholder="Search by adjustment #, reason, or notes..."
            />
        </AccessShell>
    );
}
