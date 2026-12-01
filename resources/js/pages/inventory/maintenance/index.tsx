import { useMemo, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import InventoryFilterBar, {
    emptyInventoryFilters,
    matchesInventoryFilters,
    type InventoryFilters,
} from '@/components/inventory/filters';
import { Badge, EmptyRow, Panel, selectClass, tdClass, thClass, tableClass } from '@/components/inventory/ui';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
import { InventoryRequestError, inventoryFetch } from '@/lib/inventory-request';

type MaintenanceRecord = {
    id: number;
    created_at?: string | null;
    maintenance_no: string;
    item_id: number;
    item_code: string;
    item_name: string;
    type: string;
    type_label: string;
    issue: string;
    reported_at: string | null;
    technician: string | null;
    technician_email: string | null;
    estimated_cost: number | string | null;
    status: string;
    status_label: string;
    status_badge: string;
    work_performed: string | null;
    started_at: string | null;
    completed_at: string | null;
    action: 'start' | 'complete' | null;
};

type PageProps = {
    records: MaintenanceRecord[];
    can: { manage: boolean };
};

const maintenanceTones = {
    reported: 'blue',
    pending: 'amber',
    in_progress: 'amber',
    completed: 'green',
    cancelled: 'red',
} as const;

const conditionOptions = [
    ['new', 'New'],
    ['good', 'Good'],
    ['fair', 'Fair'],
    ['poor', 'Poor'],
    ['damaged', 'Damaged'],
] as const;

function today(): string {
    return new Date().toISOString().slice(0, 10);
}

export default function InventoryMaintenanceIndex() {
    const { records: initialRecords, can } = usePage<PageProps>().props;
    const [records, setRecords] = useState<MaintenanceRecord[]>(initialRecords ?? []);
    const [filters, setFilters] = useState<InventoryFilters>(emptyInventoryFilters);
    const [completing, setCompleting] = useState<MaintenanceRecord | null>(null);
    const [completeForm, setCompleteForm] = useState({ work_performed: '', condition: 'good', retire: false });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const visibleRecords = useMemo(
        () =>
            records.filter((record) =>
                matchesInventoryFilters(filters, record.created_at, [
                    record.maintenance_no,
                    record.item_code,
                    record.item_name,
                    record.issue,
                    record.type_label,
                    record.technician,
                    record.technician_email,
                    record.status_label,
                ])
            ),
        [filters, records]
    );

    const replaceRecord = (updated: MaintenanceRecord) => {
        setRecords((current) => current.map((record) => (record.id === updated.id ? updated : record)));
    };

    const start = async (record: MaintenanceRecord) => {
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; record: MaintenanceRecord }>(
                `/inventory/maintenance/${record.id}`,
                'PUT',
                { action: 'start' }
            );
            replaceRecord(response.record);
            setMessage(response.message ?? 'Maintenance started.');
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to start the maintenance.');
        }
    };

    const openComplete = (record: MaintenanceRecord) => {
        setErrors({});
        setFailure(null);
        setCompleteForm({ work_performed: '', condition: 'good', retire: false });
        setCompleting(record);
    };

    const complete = async (event: React.FormEvent) => {
        event.preventDefault();
        if (!completing) {
            return;
        }

        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; record: MaintenanceRecord }>(
                `/inventory/maintenance/${completing.id}`,
                'PUT',
                {
                    action: 'complete',
                    work_performed: completeForm.work_performed || null,
                    condition: completeForm.condition,
                    retire: completeForm.retire,
                }
            );
            replaceRecord(response.record);
            setMessage(response.message ?? 'Maintenance completed.');
            setCompleting(null);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to complete the maintenance.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    const cancel = async (record: MaintenanceRecord) => {
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; record: MaintenanceRecord }>(
                `/inventory/maintenance/${record.id}`,
                'PUT',
                { action: 'cancel' }
            );
            replaceRecord(response.record);
            setMessage(response.message ?? 'Maintenance cancelled.');
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to cancel the maintenance.');
        }
    };

    return (
        <AccessShell
            title="Maintenance"
            description="Create and manage repair, preventive maintenance, and service records."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Maintenance' }]}
            actions={
                can.manage ? (
                    <Button size="sm" asChild>
                        <Link href="/inventory/maintenance/create">
                            <Plus className="size-4" /> New Maintenance
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <Head title="Maintenance - Inventory" />

            <InventoryFilterBar
                filters={filters}
                onChange={setFilters}
                contentPlaceholder="Search maintenance no., item, issue or status..."
            />
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel title="Maintenance Register" subtitle="All maintenance records are managed on this page.">
                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className={tableClass}>
                        <thead>
                            <tr>
                                <th className={thClass}>Maintenance No.</th>
                                <th className={thClass}>Item</th>
                                <th className={thClass}>Issue</th>
                                <th className={thClass}>Reported Date</th>
                                <th className={thClass}>Technician</th>
                                <th className={thClass}>Status</th>
                                <th className={thClass}>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {visibleRecords.length === 0 ? (
                                <EmptyRow colSpan={7}>
                                    {records.length === 0
                                        ? 'No maintenance records yet.'
                                        : 'No maintenance records match the current filters.'}
                                </EmptyRow>
                            ) : (
                                visibleRecords.map((record) => (
                                    <tr key={record.id}>
                                        <td className={`${tdClass} font-mono text-xs font-bold`}>{record.maintenance_no}</td>
                                        <td className={tdClass}>
                                            <span className="block font-semibold text-foreground">{record.item_name}</span>
                                            <span className="font-mono text-[11px] text-muted-foreground">{record.item_code}</span>
                                        </td>
                                        <td className={tdClass}>{record.issue}</td>
                                        <td className={tdClass}>{record.reported_at ?? '—'}</td>
                                        <td className={tdClass}>{record.technician ?? '—'}</td>
                                        <td className={tdClass}>
                                            <Badge tone={maintenanceTones[record.status as keyof typeof maintenanceTones] ?? 'neutral'}>
                                                {record.status_label}
                                            </Badge>
                                        </td>
                                        <td className={tdClass}>
                                            {can.manage && (
                                                <div className="flex flex-wrap gap-1">
                                                    {record.action === 'start' && (
                                                        <Button size="sm" variant="secondary" onClick={() => start(record)}>
                                                            Start
                                                        </Button>
                                                    )}
                                                    {record.action === 'complete' && (
                                                        <Button size="sm" variant="secondary" onClick={() => openComplete(record)}>
                                                            Complete
                                                        </Button>
                                                    )}
                                                    {record.action !== null && (
                                                        <Button size="sm" variant="ghost" onClick={() => cancel(record)}>
                                                            Cancel
                                                        </Button>
                                                    )}
                                                    {record.action === null && <span className="text-xs text-muted-foreground">—</span>}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </Panel>

            <Dialog open={completing !== null} onOpenChange={(open) => !open && setCompleting(null)}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Complete Maintenance</DialogTitle>
                        <DialogDescription>
                            {completing?.maintenance_no ?? ''} · {completing?.item_name ?? ''}
                        </DialogDescription>
                    </DialogHeader>
                    <form id="complete-form" onSubmit={complete} className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="complete-work">Work Performed</Label>
                            <Textarea
                                id="complete-work"
                                rows={2}
                                value={completeForm.work_performed}
                                onChange={(event) => setCompleteForm({ ...completeForm, work_performed: event.target.value })}
                                placeholder="Describe the work completed"
                            />
                        </div>
                        <div>
                            <Label htmlFor="complete-condition">Condition After Repair</Label>
                            <select
                                id="complete-condition"
                                className={selectClass}
                                value={completeForm.condition}
                                onChange={(event) => setCompleteForm({ ...completeForm, condition: event.target.value })}
                            >
                                {conditionOptions.map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            {errors.condition && <p className="mt-1 text-xs text-destructive">{errors.condition}</p>}
                        </div>
                        <label className="flex items-center gap-2 self-end text-xs font-semibold text-foreground">
                            <input
                                type="checkbox"
                                checked={completeForm.retire}
                                onChange={(event) => setCompleteForm({ ...completeForm, retire: event.target.checked })}
                                className="size-4 rounded border-input"
                            />
                            Retire the item instead of returning it to Available
                        </label>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCompleting(null)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="complete-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Complete Maintenance'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
