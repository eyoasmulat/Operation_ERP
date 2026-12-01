import { type FormEvent, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

type UnitRow = {
    id: number;
    name: string;
    symbol: string;
    unit_type: string;
    items_count: number;
    is_active: boolean;
};

type ReasonRow = {
    id: number;
    name: string;
    is_system: boolean;
};

type CategoryRow = {
    id: number;
    code: string;
    name: string;
    track_individually: boolean;
    items_count: number;
};

type PageProps = {
    units: UnitRow[];
    unit_types: string[];
    categories: CategoryRow[];
    reasons_in: ReasonRow[];
    reasons_out: ReasonRow[];
    can: { manage: boolean };
};

// ─── Shared table styles ─────────────────────────────────────────────────────
const thCls = 'px-3 py-2 text-left text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase bg-muted/50 border-b border-border';
const tdCls = 'px-3 py-2.5 text-sm border-b border-border last:border-0';

export default function InventoryConfigurationIndex() {
    const { units, unit_types, categories, reasons_in, reasons_out, can } = usePage<PageProps>().props;

    // Unit modal
    const [unitOpen, setUnitOpen] = useState(false);
    const [unitName, setUnitName] = useState('');
    const [unitSymbol, setUnitSymbol] = useState('');
    const [unitType, setUnitType] = useState(unit_types[0] ?? 'Count');
    const [unitProcessing, setUnitProcessing] = useState(false);

    // Reason modal
    const [reasonOpen, setReasonOpen] = useState(false);
    const [reasonDir, setReasonDir] = useState<'in' | 'out'>('in');
    const [reasonName, setReasonName] = useState('');
    const [reasonProcessing, setReasonProcessing] = useState(false);

    function openAddUnit() {
        setUnitName('');
        setUnitSymbol('');
        setUnitType(unit_types[0] ?? 'Count');
        setUnitOpen(true);
    }

    function openAddReason(dir: 'in' | 'out') {
        setReasonDir(dir);
        setReasonName('');
        setReasonOpen(true);
    }

    function saveUnit(e: FormEvent) {
        e.preventDefault();
        setUnitProcessing(true);
        router.post(
            '/inventory/configuration/units',
            { name: unitName, symbol: unitSymbol || unitName, unit_type: unitType },
            {
                preserveScroll: true,
                onFinish: () => {
                    setUnitProcessing(false);
                    setUnitOpen(false);
                },
            },
        );
    }

    function deleteUnit(id: number) {
        if (!window.confirm('Delete this unit?')) return;
        router.delete(`/inventory/configuration/units/${id}`, { preserveScroll: true });
    }

    function saveReason(e: FormEvent) {
        e.preventDefault();
        setReasonProcessing(true);
        router.post(
            '/inventory/configuration/reasons',
            { direction: reasonDir, name: reasonName },
            {
                preserveScroll: true,
                onFinish: () => {
                    setReasonProcessing(false);
                    setReasonOpen(false);
                },
            },
        );
    }

    function deleteReason(id: number) {
        if (!window.confirm('Delete this reason?')) return;
        router.delete(`/inventory/configuration/reasons/${id}`, { preserveScroll: true });
    }

    return (
        <AccessShell
            title="Inventory Configuration"
            description="Manage units of measure, item categories, and stock movement reasons."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Configuration' }]}
        >
            <div className="grid gap-6 lg:grid-cols-2">

                {/* ── Units of Measure ─────────────────────────────────────── */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle className="text-sm font-semibold">Units of Measure</CardTitle>
                        {can.manage && (
                            <Button size="sm" variant="outline" onClick={openAddUnit}>
                                <Plus className="size-3.5" /> Add Unit
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto rounded-b-lg">
                            <table className="w-full border-collapse">
                                <thead>
                                    <tr>
                                        <th className={thCls}>Unit</th>
                                        <th className={thCls}>Symbol</th>
                                        <th className={thCls}>Type</th>
                                        <th className={`${thCls} text-right`}>Items</th>
                                        {can.manage && <th className={`${thCls} w-10`} />}
                                    </tr>
                                </thead>
                                <tbody>
                                    {units.length === 0 ? (
                                        <tr>
                                            <td colSpan={5} className="px-3 py-6 text-center text-sm text-muted-foreground">
                                                No units configured yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        units.map((u) => (
                                            <tr key={u.id} className="hover:bg-muted/30">
                                                <td className={tdCls}>
                                                    <span className="font-medium text-foreground">{u.name}</span>
                                                </td>
                                                <td className={tdCls}>
                                                    <span className="font-mono text-xs text-muted-foreground">{u.symbol}</span>
                                                </td>
                                                <td className={tdCls}>
                                                    <span className="text-xs text-muted-foreground">{u.unit_type}</span>
                                                </td>
                                                <td className={`${tdCls} text-right`}>
                                                    <span className="font-mono text-xs">{u.items_count}</span>
                                                </td>
                                                {can.manage && (
                                                    <td className={tdCls}>
                                                        <button
                                                            type="button"
                                                            onClick={() => deleteUnit(u.id)}
                                                            disabled={u.items_count > 0}
                                                            title={u.items_count > 0 ? 'Cannot delete — in use by items' : 'Delete unit'}
                                                            className="rounded p-1 text-muted-foreground hover:text-destructive disabled:cursor-not-allowed disabled:opacity-30"
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                {/* ── Item Categories ───────────────────────────────────────── */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle className="text-sm font-semibold">Item Categories</CardTitle>
                        <Button size="sm" variant="outline" asChild>
                            <a href="/inventory/categories">Manage →</a>
                        </Button>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto rounded-b-lg">
                            <table className="w-full border-collapse">
                                <thead>
                                    <tr>
                                        <th className={thCls}>Code</th>
                                        <th className={thCls}>Category</th>
                                        <th className={thCls}>Tracking</th>
                                        <th className={`${thCls} text-right`}>Items</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {categories.length === 0 ? (
                                        <tr>
                                            <td colSpan={4} className="px-3 py-6 text-center text-sm text-muted-foreground">
                                                No categories yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        categories.map((c) => (
                                            <tr key={c.id} className="hover:bg-muted/30">
                                                <td className={tdCls}>
                                                    <span className="font-mono text-xs font-semibold text-primary">{c.code}</span>
                                                </td>
                                                <td className={tdCls}>
                                                    <span className="font-medium text-foreground">{c.name}</span>
                                                </td>
                                                <td className={tdCls}>
                                                    <span className={`inline-flex items-center rounded px-1.5 py-0.5 text-[11px] font-semibold ${c.track_individually ? 'bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300' : 'bg-muted text-muted-foreground'}`}>
                                                        {c.track_individually ? 'Individual' : 'Quantity'}
                                                    </span>
                                                </td>
                                                <td className={`${tdCls} text-right`}>
                                                    <span className="font-mono text-xs">{c.items_count}</span>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                {/* ── Stock IN Reasons ──────────────────────────────────────── */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle className="text-sm font-semibold">Stock IN Reasons</CardTitle>
                        {can.manage && (
                            <Button size="sm" variant="outline" onClick={() => openAddReason('in')}>
                                <Plus className="size-3.5" /> Add Reason
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="p-0">
                        <ReasonTable reasons={reasons_in} canManage={can.manage} onDelete={deleteReason} tdCls={tdCls} thCls={thCls} />
                    </CardContent>
                </Card>

                {/* ── Stock OUT Reasons ─────────────────────────────────────── */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle className="text-sm font-semibold">Stock OUT Reasons</CardTitle>
                        {can.manage && (
                            <Button size="sm" variant="outline" onClick={() => openAddReason('out')}>
                                <Plus className="size-3.5" /> Add Reason
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="p-0">
                        <ReasonTable reasons={reasons_out} canManage={can.manage} onDelete={deleteReason} tdCls={tdCls} thCls={thCls} />
                    </CardContent>
                </Card>

                {/* ── Stock Control Notes ───────────────────────────────────── */}
                <Card className="lg:col-span-2">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-sm font-semibold">Stock Control Rules</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul className="space-y-1.5 text-sm text-muted-foreground">
                            <li>• Negative stock is blocked by stock movement validation.</li>
                            <li>• Reservations reduce available quantity, not on-hand quantity.</li>
                            <li>• Replenishment uses reorder point and target maximum stock.</li>
                            <li>• Posted stock movements remain in the audit history and cannot be deleted.</li>
                            <li>• Stock IN / OUT reason values are managed in the panels above.</li>
                        </ul>
                    </CardContent>
                </Card>
            </div>

            {/* ── Add Unit Modal ───────────────────────────────────────────── */}
            <Dialog open={unitOpen} onOpenChange={setUnitOpen}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>Add Unit of Measure</DialogTitle>
                    </DialogHeader>
                    <form id="unit-form" onSubmit={saveUnit} className="grid gap-4">
                        <div className="grid gap-1.5">
                            <Label htmlFor="unit-name">Unit Name <span className="text-destructive">*</span></Label>
                            <Input
                                id="unit-name"
                                required
                                value={unitName}
                                onChange={(e) => setUnitName(e.target.value)}
                                placeholder="e.g. Kilogram, Piece, Box"
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="unit-symbol">Symbol</Label>
                            <Input
                                id="unit-symbol"
                                value={unitSymbol}
                                onChange={(e) => setUnitSymbol(e.target.value)}
                                placeholder="e.g. kg, pcs, box (defaults to name)"
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="unit-type">Unit Type <span className="text-destructive">*</span></Label>
                            <Select value={unitType} onValueChange={setUnitType}>
                                <SelectTrigger id="unit-type">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {unit_types.map((t) => (
                                        <SelectItem key={t} value={t}>{t}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setUnitOpen(false)}>Cancel</Button>
                        <Button type="submit" form="unit-form" disabled={unitProcessing}>
                            {unitProcessing ? 'Saving…' : 'Save Unit'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* ── Add Reason Modal ─────────────────────────────────────────── */}
            <Dialog open={reasonOpen} onOpenChange={setReasonOpen}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>Add Stock {reasonDir === 'in' ? 'IN' : 'OUT'} Reason</DialogTitle>
                    </DialogHeader>
                    <form id="reason-form" onSubmit={saveReason} className="grid gap-4">
                        <div className="grid gap-1.5">
                            <Label htmlFor="reason-name">Reason <span className="text-destructive">*</span></Label>
                            <Input
                                id="reason-name"
                                required
                                value={reasonName}
                                onChange={(e) => setReasonName(e.target.value)}
                                placeholder={reasonDir === 'in' ? 'e.g. Donation, Return from Dept' : 'e.g. Damage / Write-off'}
                            />
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setReasonOpen(false)}>Cancel</Button>
                        <Button type="submit" form="reason-form" disabled={reasonProcessing}>
                            {reasonProcessing ? 'Saving…' : 'Save Reason'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}

function ReasonTable({
    reasons,
    canManage,
    onDelete,
    tdCls,
    thCls,
}: {
    reasons: { id: number; name: string; is_system: boolean }[];
    canManage: boolean;
    onDelete: (id: number) => void;
    tdCls: string;
    thCls: string;
}) {
    return (
        <div className="overflow-x-auto rounded-b-lg">
            <table className="w-full border-collapse">
                <thead>
                    <tr>
                        <th className={thCls}>Reason</th>
                        <th className={`${thCls} w-16 text-center`}>System</th>
                        {canManage && <th className={`${thCls} w-10`} />}
                    </tr>
                </thead>
                <tbody>
                    {reasons.length === 0 ? (
                        <tr>
                            <td colSpan={3} className="px-3 py-6 text-center text-sm text-muted-foreground">
                                No reasons configured.
                            </td>
                        </tr>
                    ) : (
                        reasons.map((r) => (
                            <tr key={r.id} className="hover:bg-muted/30">
                                <td className={tdCls}>
                                    <span className="font-medium text-foreground">{r.name}</span>
                                </td>
                                <td className={`${tdCls} text-center`}>
                                    {r.is_system && (
                                        <span className="inline-flex items-center rounded px-1.5 py-0.5 text-[11px] font-semibold bg-muted text-muted-foreground">
                                            System
                                        </span>
                                    )}
                                </td>
                                {canManage && (
                                    <td className={tdCls}>
                                        <button
                                            type="button"
                                            onClick={() => onDelete(r.id)}
                                            disabled={r.is_system}
                                            title={r.is_system ? 'System reasons cannot be deleted' : 'Delete reason'}
                                            className="rounded p-1 text-muted-foreground hover:text-destructive disabled:cursor-not-allowed disabled:opacity-30"
                                        >
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    </td>
                                )}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}
