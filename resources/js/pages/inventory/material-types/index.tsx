import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';

type PageProps = {
    summary: {
        total: number;
        active: number;
    };
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Material Type' },
    { data: 'description', title: 'Description', orderable: false },
    { data: 'items_count', title: 'Items Using', className: 'text-right' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function InventoryMaterialTypesIndex() {
    const { summary, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);

    function handleAction(action: string, id: number) {
        if (action === 'delete') {
            if (!window.confirm('Delete this material type?')) return;
            router.delete(`/inventory/material-types/${id}`, {
                onSuccess: () => setReloadKey((k) => k + 1),
            });
        }
    }

    return (
        <AccessShell
            title="Material Types"
            description="Classify items as Consumable, Fixed Asset, Spare Part, Raw Material, or Service."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Material Types' }]}
            actions={
                can.manage ? (
                    <Button size="sm" asChild>
                        <Link href="/inventory/material-types/create">
                            <Plus className="size-4" /> Add Material Type
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Types</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.total}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Active</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{summary.active}</p>
                    </CardContent>
                </Card>
            </div>

            <YajraTable
                ajaxUrl="/inventory/material-types/data"
                columns={columns}
                order={[0, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No material types defined yet."
                searchPlaceholder="Search by name or description..."
                onAction={handleAction}
            />
        </AccessShell>
    );
}
