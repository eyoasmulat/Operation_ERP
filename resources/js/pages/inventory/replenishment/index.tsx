import { useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import type { WarehouseOption } from '@/components/inventory/movement-columns';
import { Card, CardContent } from '@/components/shadcn/card';

type PageProps = {
    summary: {
        items_to_replenish: number;
        out_of_stock: number;
        suggested_units: number;
    };
    warehouses: WarehouseOption[];
};

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code' },
    { data: 'name', title: 'Item / Category' },
    { data: 'warehouse_name', title: 'Warehouse', orderable: false, searchable: false },
    { data: 'quantity', title: 'On Hand', className: 'text-right' },
    { data: 'reserved_quantity', title: 'Reserved', className: 'text-right' },
    { data: 'available_quantity', title: 'Available', orderable: false, searchable: false, className: 'text-right' },
    { data: 'reorder_level', title: 'Reorder Point', className: 'text-right' },
    { data: 'max_stock_level', title: 'Max Stock', className: 'text-right' },
    { data: 'suggested_qty', title: 'Suggested Qty', orderable: false, searchable: false, className: 'text-right' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Procurement', orderable: false, searchable: false, className: 'text-right' },
];

export default function InventoryReplenishmentIndex() {
    const { summary, warehouses } = usePage<PageProps>().props;
    const [warehouseId, setWarehouseId] = useState('');

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {};
        if (warehouseId !== '') next.warehouse_id = warehouseId;
        return next;
    }, [warehouseId]);

    return (
        <AccessShell
            title="Replenishment"
            description="Items at or below their reorder point. Click Create PR to start a Purchase Requisition linked to that item."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Replenishment' }]}
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Items to Replenish</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-600">{summary.items_to_replenish}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Out of Stock</p>
                        <p className="mt-1 font-mono text-xl font-bold text-rose-700">{summary.out_of_stock}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Suggested Purchase Units</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{summary.suggested_units}</p>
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
                ajaxUrl="/inventory/replenishment/data"
                params={params}
                columns={columns}
                order={[3, 'asc']}
                pageLength={25}
                emptyMessage="All items are above their reorder point."
                searchPlaceholder="Search by item code or name..."
            />
        </AccessShell>
    );
}
