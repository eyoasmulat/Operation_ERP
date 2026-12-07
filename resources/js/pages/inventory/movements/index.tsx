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
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

type TypeOption = { value: string; label: string };

type PageProps = {
    warehouses: WarehouseOption[];
    items: InventoryCatalogOption[];
    type_options: TypeOption[];
};

export default function InventoryMovementsIndex() {
    const { warehouses, items, type_options } = usePage<PageProps>().props;
    const [direction, setDirection] = useState('all');
    const [type, setType] = useState('all');
    const [warehouseId, setWarehouseId] = useState('');
    const [itemId, setItemId] = useState('');
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {};
        if (direction !== 'all') next.direction = direction;
        if (type !== 'all') next.type = type;
        if (warehouseId !== '') next.warehouse_id = warehouseId;
        if (itemId !== '') next.item_id = itemId;
        if (dateFrom !== '') next.date_from = dateFrom;
        if (dateTo !== '') next.date_to = dateTo;
        return next;
    }, [direction, type, warehouseId, itemId, dateFrom, dateTo]);

    return (
        <AccessShell
            title="All Movements"
            description="Complete immutable audit ledger of every inventory receipt, issue, transfer, adjustment, return, and disposal."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'All Movements' }]}
        >
            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                <Select value={direction} onValueChange={setDirection}>
                    <SelectTrigger>
                        <SelectValue placeholder="Direction" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All directions</SelectItem>
                        <SelectItem value="in">Stock IN only</SelectItem>
                        <SelectItem value="out">Stock OUT only</SelectItem>
                    </SelectContent>
                </Select>

                <Select value={type} onValueChange={setType}>
                    <SelectTrigger>
                        <SelectValue placeholder="Movement type" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All types</SelectItem>
                        {type_options.map((t) => (
                            <SelectItem key={t.value} value={t.value}>
                                {t.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                <SearchableSelect
                    options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                    value={warehouseId}
                    onChange={setWarehouseId}
                    placeholder="All warehouses"
                    clearable
                />

                <SearchableSelect
                    options={items.map((i) => ({ value: String(i.id), label: i.label }))}
                    value={itemId}
                    onChange={setItemId}
                    placeholder="All items"
                    clearable
                />

                <Input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} aria-label="Date from" />
                <Input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} aria-label="Date to" />
            </div>

            <YajraTable
                ajaxUrl="/inventory/movements/data"
                params={params}
                columns={inventoryMovementColumns}
                order={[0, 'desc']}
                pageLength={25}
                emptyMessage="No stock movements recorded yet."
                searchPlaceholder="Search by movement #, reference, or reason..."
            />
        </AccessShell>
    );
}
