import { useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable from '@/components/common/yajra-table';
import {
    inventoryMovementColumns,
    type InventoryCatalogOption,
    type WarehouseOption,
} from '@/components/inventory/movement-columns';
import { Card, CardContent } from '@/components/shadcn/card';
import { Input } from '@/components/shadcn/input';

type StockSummary = {
    total_in: number;
    total_out: number;
    current_balance: number;
    reserved: number;
    available: number;
};

type PageProps = {
    items: InventoryCatalogOption[];
    warehouses: WarehouseOption[];
    selected_item_id: string;
    selected_warehouse_id: string;
    summary: StockSummary;
};

export default function InventoryStockCardIndex() {
    const { items, warehouses, selected_item_id, selected_warehouse_id, summary: initialSummary } =
        usePage<PageProps>().props;
    const [itemId, setItemId] = useState(selected_item_id ?? '');
    const [warehouseId, setWarehouseId] = useState(selected_warehouse_id ?? '');
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');

    const selectedItem = items.find((i) => String(i.id) === itemId) ?? null;

    const computedSummary = useMemo((): StockSummary => {
        if (!selectedItem) {
            return initialSummary;
        }
        const matching = items.filter((i) =>
            warehouseId !== ''
                ? String(i.id) === itemId && String(i.warehouse_id) === warehouseId
                : i.name === selectedItem.name && i.unit === selectedItem.unit,
        );
        if (matching.length === 0) {
            return initialSummary;
        }
        const current_balance = matching.reduce((acc, row) => acc + row.quantity, 0);
        const reserved = matching.reduce((acc, row) => acc + row.reserved_quantity, 0);
        return {
            ...initialSummary,
            current_balance,
            reserved,
            available: current_balance - reserved,
        };
    }, [items, itemId, warehouseId, selectedItem, initialSummary]);

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {};
        if (itemId !== '') next.item_id = itemId;
        if (warehouseId !== '') next.warehouse_id = warehouseId;
        if (dateFrom !== '') next.date_from = dateFrom;
        if (dateTo !== '') next.date_to = dateTo;
        return next;
    }, [itemId, warehouseId, dateFrom, dateTo]);

    return (
        <AccessShell
            title="Stock Card"
            description="Running ledger for an inventory item: every Stock IN, Stock OUT, and warehouse balance after each transaction."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Stock Card' }]}
        >
            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <SearchableSelect
                    options={items.map((i) => ({
                        value: String(i.id),
                        label: i.label,
                        sublabel: `${i.warehouse_name} · Bal ${i.quantity} ${i.unit}`,
                    }))}
                    value={itemId}
                    onChange={(val) => {
                        setItemId(val);
                        const picked = items.find((i) => String(i.id) === val);
                        if (picked) {
                            setWarehouseId(String(picked.warehouse_id));
                        }
                    }}
                    placeholder="Select inventory item..."
                />
                <SearchableSelect
                    options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                    value={warehouseId}
                    onChange={setWarehouseId}
                    placeholder="All warehouses"
                    clearable
                />
                <Input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} aria-label="Date from" />
                <Input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} aria-label="Date to" />
            </div>

            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Current Balance</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">
                            {computedSummary.current_balance} {selectedItem?.unit ?? ''}
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Reserved</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-600">{computedSummary.reserved}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Available</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{computedSummary.available}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Selected Item</p>
                        <p className="mt-1 truncate font-mono text-xs font-semibold text-foreground">
                            {selectedItem ? selectedItem.label : 'None selected'}
                        </p>
                    </CardContent>
                </Card>
            </div>

            <YajraTable
                ajaxUrl="/inventory/stock-card/data"
                params={params}
                columns={inventoryMovementColumns}
                order={[0, 'desc']}
                pageLength={25}
                emptyMessage="No stock movements found for the selected item and warehouse."
                searchPlaceholder="Search by reference or notes..."
            />
        </AccessShell>
    );
}
