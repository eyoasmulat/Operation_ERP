import { useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import type { WarehouseOption } from '@/components/inventory/movement-columns';
import { Card, CardContent } from '@/components/shadcn/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

type CategoryOption = {
    id: number;
    name: string;
    code: string;
};

type PageProps = {
    summary: {
        total_records: number;
        total_on_hand: number;
        low_stock: number;
        out_of_stock: number;
    };
    warehouses: WarehouseOption[];
    categories: CategoryOption[];
};

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code' },
    { data: 'name', title: 'Item / Category' },
    { data: 'warehouse_name', title: 'Warehouse', orderable: false, searchable: false },
    { data: 'quantity', title: 'On Hand', className: 'text-right' },
    { data: 'reserved_quantity', title: 'Reserved', className: 'text-right' },
    { data: 'available_quantity', title: 'Available', orderable: false, searchable: false, className: 'text-right' },
    { data: 'reorder_level', title: 'Reorder Level', className: 'text-right' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-14' },
];

export default function InventoryStockLevelsIndex() {
    const { summary, warehouses, categories } = usePage<PageProps>().props;
    const [warehouseId, setWarehouseId] = useState('');
    const [categoryId, setCategoryId] = useState('');
    const [stockStatus, setStockStatus] = useState('all');

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {};
        if (warehouseId !== '') next.warehouse_id = warehouseId;
        if (categoryId !== '') next.category_id = categoryId;
        if (stockStatus !== 'all') next.stock_status = stockStatus;
        return next;
    }, [warehouseId, categoryId, stockStatus]);

    return (
        <AccessShell
            title="Stock Levels"
            description="Warehouse-by-warehouse balance = total Stock IN minus total Stock OUT, showing reserved and available stock."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Stock Levels' }]}
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Stock Records</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.total_records}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total On Hand</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{summary.total_on_hand}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Low Stock</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-600">{summary.low_stock}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Out of Stock</p>
                        <p className="mt-1 font-mono text-xl font-bold text-rose-700">{summary.out_of_stock}</p>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="w-60">
                    <SearchableSelect
                        options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                        value={warehouseId}
                        onChange={setWarehouseId}
                        placeholder="All warehouses"
                        clearable
                    />
                </div>
                <div className="w-56">
                    <SearchableSelect
                        options={categories.map((c) => ({ value: String(c.id), label: `${c.name} (${c.code})` }))}
                        value={categoryId}
                        onChange={setCategoryId}
                        placeholder="All categories"
                        clearable
                    />
                </div>
                <div className="w-44">
                    <Select value={stockStatus} onValueChange={setStockStatus}>
                        <SelectTrigger>
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="in_stock">In Stock</SelectItem>
                            <SelectItem value="low_stock">Low Stock</SelectItem>
                            <SelectItem value="out_of_stock">Out of Stock</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </div>

            <YajraTable
                ajaxUrl="/inventory/stock-levels/data"
                params={params}
                columns={columns}
                order={[1, 'asc']}
                pageLength={25}
                emptyMessage="No inventory stock records found."
                searchPlaceholder="Search by item code or name..."
            />
        </AccessShell>
    );
}
