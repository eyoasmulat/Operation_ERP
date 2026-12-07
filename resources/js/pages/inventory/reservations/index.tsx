import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';

type Warehouse = {
    id: number;
    code: string;
    name: string;
};

type PageProps = {
    summary: {
        active_count: number;
        reserved_units: number;
        released_count: number;
    };
    warehouses: Warehouse[];
    can: {
        manage: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'reservation_no', title: 'Reservation #', orderable: false, searchable: true },
    { data: 'reserved_at', title: 'Date', orderable: false, searchable: false },
    { data: 'item_label', title: 'Item', orderable: false, searchable: false },
    { data: 'warehouse_name', title: 'Warehouse', orderable: false, searchable: false },
    { data: 'quantity', title: 'Quantity', orderable: false, searchable: false, className: 'text-right' },
    { data: 'demand_reference', title: 'Demand / Notes', orderable: false, searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

const selectCls = 'flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring';

export default function InventoryReservationsIndex() {
    const { summary, warehouses, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [status, setStatus] = useState('');
    const [warehouseId, setWarehouseId] = useState('');

    const params = useMemo((): Record<string, string> => {
        const p: Record<string, string> = {};
        if (status) p.status = status;
        if (warehouseId) p.warehouse_id = warehouseId;
        return p;
    }, [status, warehouseId]);

    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = dataset.releaseId;
        if (!id) return;

        if (action === 'release') {
            if (!window.confirm('Release this reservation? The stock will become available again.')) return;
            router.post(
                `/inventory/reservations/${id}/release`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => setReloadKey((k) => k + 1),
                }
            );
        }
    };

    return (
        <AccessShell
            title="Reservations"
            description="Reserve stock for specific demands and release when fulfilled."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Reservations' }]}
            actions={
                can.manage && (
                    <Button size="sm" asChild>
                        <Link href="/inventory/reservations/create">
                            <Plus className="size-4" /> New Reservation
                        </Link>
                    </Button>
                )
            }
        >
            {/* Stats */}
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Active Reservations</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.active_count}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Reserved Units</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.reserved_units}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Released</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.released_count}</p>
                    </CardContent>
                </Card>
            </div>

            {/* Filters */}
            <div className="mb-4 flex flex-wrap gap-3">
                <div className="w-44">
                    <select value={status} onChange={(e) => setStatus(e.target.value)} className={selectCls}>
                        <option value="">All statuses</option>
                        <option value="reserved">Reserved</option>
                        <option value="released">Released</option>
                    </select>
                </div>
                <div className="w-52">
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
                ajaxUrl="/inventory/reservations/data"
                params={params}
                columns={columns}
                order={[0, 'desc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No reservations found."
                searchPlaceholder="Search by reservation number..."
                onAction={handleAction}
            />
        </AccessShell>
    );
}
