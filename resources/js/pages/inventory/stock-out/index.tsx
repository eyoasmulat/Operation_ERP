import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable from '@/components/common/yajra-table';
import { inventoryMovementColumns, type WarehouseOption } from '@/components/inventory/movement-columns';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';

type PageProps = {
    summary: {
        total_documents: number;
        this_month_documents: number;
        total_units: number;
    };
    warehouses: WarehouseOption[];
    can: { create: boolean };
};

export default function InventoryStockOutIndex() {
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
            title="Stock Out"
            description="Every outbound stock issue, write-off, return to supplier, or negative adjustment."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Stock Out' }]}
            actions={
                can.create ? (
                    <Button
                        size="sm"
                        className="gap-2 bg-red-600 text-white hover:bg-blue-700 shadow-sm"
                        asChild
                    >
                        <Link href="/inventory/stock-out/create">
                            <Plus className="size-4" />
                            New Stock Out
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Issues</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.total_documents}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">This Month</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{summary.this_month_documents}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Units Out</p>
                        <p className="mt-1 font-mono text-xl font-bold text-rose-700">{summary.total_units}</p>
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
                ajaxUrl="/inventory/stock-out/data"
                params={params}
                columns={inventoryMovementColumns}
                order={[0, 'desc']}
                pageLength={25}
                emptyMessage="No outbound stock movements recorded yet."
                searchPlaceholder="Search by movement #, reference, or notes..."
            />
        </AccessShell>
    );
}
