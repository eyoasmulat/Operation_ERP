import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import StatCards, { type Stat } from '@/components/crm/stat-cards';
import { Badge, EmptyRow, Notice, Panel, selectClass, tdClass, thClass, tableClass, Workflow } from '@/components/inventory/ui';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
import { InventoryRequestError, inventoryFetch } from '@/lib/inventory-request';

type MaintenanceRecord = {
    id: number;
    maintenance_no: string;
    item_id: number;
    item_code: string;
    item_name: string;
    type: string;
    type_label: string;
    issue: string;
    reported_at: string | null;
    technician: string | null;
    estimated_cost: number | string | null;
    status: string;
    status_label: string;
    status_badge: string;
    work_performed: string | null;
    started_at: string | null;
    completed_at: string | null;
    action: 'start' | 'complete' | null;
};

type ItemOption = {
    id: number;
    code: string;
    name: string;
    category?: { name: string } | null;
};

type PageProps = {
    records: MaintenanceRecord[];
    items: ItemOption[];
    stats?: Stat[];
    can: { manage: boolean };
    show_create_modal?: boolean;
};

const maintenanceTones = {
    reported: 'blue',
    pending: 'amber',
    in_progress: 'amber',
    completed: 'green',
    cancelled: 'red',
} as const;

const typeOptions = [
    ['general', 'General'],
    ['preventive', 'Preventive'],
    ['corrective', 'Corrective'],
] as const;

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
    const { records: initialRecords, items, stats, can, show_create_modal: showCreateModal } = usePage<PageProps>().props;
    const [records, setRecords] = useState<MaintenanceRecord[]>(initialRecords ?? []);
    const [isCreateOpen, setIsCreateOpen] = useState(Boolean(showCreateModal));
    const [completing, setCompleting] = useState<MaintenanceRecord | null>(null);
    const [createForm, setCreateForm] = useState({
        item_id: '',
        issue: '',
        type: 'general',
        reported_at: today(),
        technician: '',
        estimated_cost: '',
    });
    const [completeForm, setCompleteForm] = useState({ work_performed: '', condition: 'good', retire: false });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const replaceRecord = (updated: MaintenanceRecord) => {
        setRecords((current) => current.map((record) => (record.id === updated.id ? updated : record)));
    };

    const openCreate = () => {
        setErrors({});
        setFailure(null);
        setCreateForm({
            item_id: '',
            issue: '',
            type: 'general',
            reported_at: today(),
            technician: '',
            estimated_cost: '',
        });
        setIsCreateOpen(true);
    };

    const create = async (event: React.FormEvent) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; record: MaintenanceRecord }>('/inventory/maintenance', 'POST', {
                item_id: Number(createForm.item_id),
                issue: createForm.issue,
                type: createForm.type,
                reported_at: createForm.reported_at,
                technician: createForm.technician || null,
                estimated_cost: createForm.estimated_cost || null,
            });
            setRecords((current) => [response.record, ...current]);
            setMessage(response.message ?? 'Maintenance record created.');
            setIsCreateOpen(false);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to create the maintenance record.');
            }
        } finally {
            setIsSaving(false);
        }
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
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="size-4" /> New Maintenance
                    </Button>
                ) : undefined
            }
        >
            <Head title="Maintenance - Inventory" />

            {stats && <StatCards stats={stats} />}
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel title="Maintenance status workflow">
                <Workflow
                    steps={[
                        { label: 'Reported', note: 'Issue recorded', state: 'done' },
                        { label: 'Pending', note: 'Waiting assignment', state: 'current' },
                        { label: 'In Progress', note: 'Being repaired' },
                        { label: 'Completed', note: 'Work finished' },
                        { label: 'Cancelled', note: 'Not proceeding' },
                    ]}
                />
                <Notice>
                    An item under maintenance cannot be assigned. When maintenance is completed, update the item's condition
                    and return it to Available only if it passes inspection.
                </Notice>
            </Panel>

            <Panel
                className="mt-4"
                title="Maintenance Register"
                subtitle="All maintenance records are managed on this page."
            >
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
                            {records.length === 0 ? (
                                <EmptyRow colSpan={7}>No maintenance records yet.</EmptyRow>
                            ) : (
                                records.map((record) => (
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

            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>New Maintenance Record</DialogTitle>
                        <DialogDescription>Report a fault or schedule maintenance for an individual item.</DialogDescription>
                    </DialogHeader>
                    <form id="maintenance-form" onSubmit={create} className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="maintenance-item">Item *</Label>
                            <select
                                id="maintenance-item"
                                className={selectClass}
                                value={createForm.item_id}
                                onChange={(event) => setCreateForm({ ...createForm, item_id: event.target.value })}
                                aria-invalid={Boolean(errors.item_id)}
                            >
                                <option value="">Select item</option>
                                {items.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name} ({item.code})
                                    </option>
                                ))}
                            </select>
                            {errors.item_id && <p className="mt-1 text-xs text-destructive">{errors.item_id}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="maintenance-issue">Issue / Work Required *</Label>
                            <Input
                                id="maintenance-issue"
                                value={createForm.issue}
                                onChange={(event) => setCreateForm({ ...createForm, issue: event.target.value })}
                                placeholder="Describe the problem"
                                aria-invalid={Boolean(errors.issue)}
                            />
                            {errors.issue && <p className="mt-1 text-xs text-destructive">{errors.issue}</p>}
                        </div>
                        <div>
                            <Label htmlFor="maintenance-type">Maintenance Type *</Label>
                            <select
                                id="maintenance-type"
                                className={selectClass}
                                value={createForm.type}
                                onChange={(event) => setCreateForm({ ...createForm, type: event.target.value })}
                            >
                                {typeOptions.map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="maintenance-reported">Reported Date *</Label>
                            <Input
                                id="maintenance-reported"
                                type="date"
                                value={createForm.reported_at}
                                onChange={(event) => setCreateForm({ ...createForm, reported_at: event.target.value })}
                                aria-invalid={Boolean(errors.reported_at)}
                            />
                            {errors.reported_at && <p className="mt-1 text-xs text-destructive">{errors.reported_at}</p>}
                        </div>
                        <div>
                            <Label htmlFor="maintenance-technician">Assigned Technician</Label>
                            <Input
                                id="maintenance-technician"
                                value={createForm.technician}
                                onChange={(event) => setCreateForm({ ...createForm, technician: event.target.value })}
                                placeholder="Technician name"
                            />
                        </div>
                        <div>
                            <Label htmlFor="maintenance-cost">Estimated Cost</Label>
                            <Input
                                id="maintenance-cost"
                                type="number"
                                min="0"
                                step="0.01"
                                value={createForm.estimated_cost}
                                onChange={(event) => setCreateForm({ ...createForm, estimated_cost: event.target.value })}
                                placeholder="Optional"
                            />
                            {errors.estimated_cost && <p className="mt-1 text-xs text-destructive">{errors.estimated_cost}</p>}
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsCreateOpen(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="maintenance-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Save Maintenance'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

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
