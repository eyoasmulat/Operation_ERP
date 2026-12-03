import { Link } from '@inertiajs/react';
import { ArrowLeft, MapPin, Package, TrendingUp, User } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Badge } from '@/components/shadcn/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';

type Warehouse = {
    id: number;
    code: string;
    name: string;
    location: string | null;
    manager: string | null;
    description: string | null;
    is_active: boolean;
    allow_negative_stock: boolean;
    items_count: number;
    total_quantity: number;
    created_at: string;
};

type PageProps = {
    warehouse: Warehouse;
};

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code', orderable: false, searchable: false },
    { data: 'name', title: 'Item Name' },
    { data: 'category', title: 'Category', orderable: false, searchable: false },
    { data: 'quantity_cell', title: 'Quantity', orderable: false, searchable: false, className: 'text-right' },
    { data: 'stock_status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-24' },
];

export default function WarehouseShow({ warehouse }: PageProps) {
    return (
        <AccessShell
            title={warehouse.name}
            description={`Warehouse ${warehouse.code} — Inventory and stock details`}
            breadcrumbs={[
                { label: 'Inventory', href: '/inventory/items' },
                { label: 'Warehouses', href: '/inventory/warehouses' },
                { label: warehouse.name },
            ]}
            actions={
                <Link
                    href="/inventory/warehouses"
                    className="inline-flex items-center gap-1.5 rounded-md border border-input bg-background px-3 py-2 text-sm font-medium shadow-sm hover:bg-accent hover:text-accent-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Back to Warehouses
                </Link>
            }
        >
            {/* Warehouse Overview */}
            <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">Total Items</CardTitle>
                        <Package className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">{warehouse.items_count}</div>
                        <p className="text-xs text-muted-foreground">Unique items stored</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">Total Units</CardTitle>
                        <TrendingUp className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">{warehouse.total_quantity.toLocaleString()}</div>
                        <p className="text-xs text-muted-foreground">Combined quantity</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">Location</CardTitle>
                        <MapPin className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-sm font-semibold">{warehouse.location || 'Not specified'}</div>
                        <p className="text-xs text-muted-foreground">Physical address</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">Manager</CardTitle>
                        <User className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-sm font-semibold">{warehouse.manager || 'Not assigned'}</div>
                        <p className="text-xs text-muted-foreground">Warehouse manager</p>
                    </CardContent>
                </Card>
            </div>

            {/* Warehouse Details */}
            <Card className="mb-6">
                <CardHeader>
                    <CardTitle>Warehouse Details</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Code</p>
                        <p className="mt-1 font-mono text-sm font-semibold text-primary">{warehouse.code}</p>
                    </div>
                    <div>
                        <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Status</p>
                        <div className="mt-1">
                            <Badge variant={warehouse.is_active ? 'default' : 'secondary'}>
                                {warehouse.is_active ? 'Active' : 'Inactive'}
                            </Badge>
                        </div>
                    </div>
                    <div>
                        <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Created</p>
                        <p className="mt-1 text-sm">{warehouse.created_at}</p>
                    </div>
                    <div>
                        <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Stock Control</p>
                        <p className="mt-1 text-sm">
                            {warehouse.allow_negative_stock ? 'Negative stock allowed' : 'Negative stock blocked'}
                        </p>
                    </div>
                    {warehouse.description && (
                        <div className="sm:col-span-2">
                            <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Description</p>
                            <p className="mt-1 text-sm text-muted-foreground">{warehouse.description}</p>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Items in this Warehouse */}
            <Card>
                <CardHeader>
                    <CardTitle>Items in Warehouse</CardTitle>
                </CardHeader>
                <CardContent>
                    <YajraTable
                        ajaxUrl={`/inventory/warehouses/${warehouse.id}/items/data`}
                        columns={columns}
                        order={[1, 'asc']}
                        pageLength={25}
                        emptyMessage="No items in this warehouse yet."
                        searchPlaceholder="Search items by name or code..."
                    />
                </CardContent>
            </Card>
        </AccessShell>
    );
}
