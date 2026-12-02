import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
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
    can: {
        manage: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Name', orderable: true, searchable: true },
    { data: 'description', title: 'Description', orderable: false, searchable: false },
    { data: 'items_count', title: 'Items', orderable: false, searchable: false, className: 'text-right' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function InventoryMaterialTypesIndex() {
    const { summary, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);

    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = dataset.deleteId;
        if (!id) return;

        if (action === 'delete') {
            if (!window.confirm('Delete this material type? Items using it will keep their assignment.')) return;
            router.delete(`/inventory/material-types/${id}`, {
                preserveScroll: true,
                onSuccess: () => setReloadKey((k) => k + 1),
            });
        }
    };

    return (
        <AccessShell
            title="Material Types"
            description="Classify inventory items by material type (e.g., consumables, fixed assets, spare parts)."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Material Types' }]}
            actions={
                can.manage && (
                    <Button size="sm" onClick={() => router.visit('/inventory/material-types/create')}>
                        <Plus className="size-4" /> New Material Type
                    </Button>
                )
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
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.active}</p>
                    </CardContent>
                </Card>
            </div>

            <YajraTable
                ajaxUrl="/inventory/material-types/data"
                columns={columns}
                order={[0, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No material types found."
                searchPlaceholder="Search material types..."
                onAction={handleAction}
            />
        </AccessShell>
    );
}
