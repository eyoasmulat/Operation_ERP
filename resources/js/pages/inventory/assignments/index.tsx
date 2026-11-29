import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Plus, RotateCcw } from 'lucide-react';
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

type Assignment = {
    id: number;
    item_code: string;
    item_name: string;
    category: string;
    warehouse: string;
    employee: string;
    issued_by: string | null;
    assigned_at: string | null;
    expected_return_at: string | null;
    returned_at: string | null;
    condition_before: string | null;
    condition_after: string | null;
    status: string;
    notes: string | null;
    return_notes: string | null;
};

type AvailableItem = {
    id: number;
    code: string;
    name: string;
    category: string;
    warehouse: string;
};

type PageProps = {
    assignments: Assignment[];
    employees: Array<{ id: number; name: string }>;
    available_items: AvailableItem[];
    stats?: Stat[];
    can: { manage: boolean };
};

const conditionOptions = [
    ['new', 'New'],
    ['good', 'Good'],
    ['fair', 'Fair'],
    ['poor', 'Poor'],
    ['damaged', 'Damaged'],
] as const;

const assignmentTones = {
    active: 'blue',
    overdue: 'red',
    returned: 'green',
} as const;

function today(): string {
    return new Date().toISOString().slice(0, 10);
}

export default function InventoryAssignmentsIndex() {
    const { assignments: initialAssignments, employees, available_items: availableItems, stats, can } =
        usePage<PageProps>().props;
    const [assignments, setAssignments] = useState<Assignment[]>(initialAssignments ?? []);
    const [isAssignOpen, setIsAssignOpen] = useState(false);
    const [returning, setReturning] = useState<Assignment | null>(null);
    const [assignForm, setAssignForm] = useState({
        item_id: '',
        employee_id: '',
        assigned_at: today(),
        expected_return_at: '',
        notes: '',
    });
    const [returnForm, setReturnForm] = useState({ condition_after: 'good', returned_at: today(), return_notes: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const selectedItem = availableItems.find((item) => String(item.id) === assignForm.item_id) ?? null;

    const replaceAssignment = (updated: Assignment) => {
        setAssignments((current) => current.map((assignment) => (assignment.id === updated.id ? updated : assignment)));
    };

    const openAssign = () => {
        setErrors({});
        setFailure(null);
        setAssignForm({ item_id: '', employee_id: '', assigned_at: today(), expected_return_at: '', notes: '' });
        setIsAssignOpen(true);
    };

    const assign = async (event: React.FormEvent) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; assignment: Assignment }>('/inventory/assignments', 'POST', {
                item_id: Number(assignForm.item_id),
                employee_id: Number(assignForm.employee_id),
                assigned_at: assignForm.assigned_at,
                expected_return_at: assignForm.expected_return_at || null,
                notes: assignForm.notes || null,
            });
            setAssignments((current) => [response.assignment, ...current]);
            setMessage(response.message ?? 'Item assigned.');
            setIsAssignOpen(false);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to assign the item.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    const openReturn = (assignment: Assignment) => {
        setErrors({});
        setFailure(null);
        setReturnForm({ condition_after: 'good', returned_at: today(), return_notes: '' });
        setReturning(assignment);
    };

    const returnItem = async (event: React.FormEvent) => {
        event.preventDefault();
        if (!returning) {
            return;
        }

        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; assignment: Assignment }>(
                `/inventory/assignments/${returning.id}/return`,
                'POST',
                {
                    condition_after: returnForm.condition_after,
                    returned_at: returnForm.returned_at,
                    return_notes: returnForm.return_notes || null,
                }
            );
            replaceAssignment(response.assignment);
            setMessage(response.message ?? 'Item returned.');
            setReturning(null);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to return the item.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <AccessShell
            title="Assignments"
            description="Assign individually managed items to employees and track returns."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Assignments' }]}
            actions={
                can.manage ? (
                    <Button size="sm" onClick={openAssign}>
                        <Plus className="size-4" /> Assign Item
                    </Button>
                ) : undefined
            }
        >
            <Head title="Assignments - Inventory" />

            {stats && <StatCards stats={stats} />}
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel title="Item status lifecycle">
                <Workflow
                    steps={[
                        { label: 'Available', note: 'Ready to use', state: 'done' },
                        { label: 'Assigned', note: 'With employee', state: 'current' },
                        { label: 'Returned', note: 'Inspect' },
                        { label: 'Maintenance', note: 'Repair' },
                        { label: 'Available', note: 'After repair' },
                        { label: 'Retired / Disposed', note: 'Final lifecycle' },
                    ]}
                />
                <div className="flex flex-wrap gap-2">
                    <Badge tone="green">Available</Badge>
                    <Badge tone="blue">Assigned</Badge>
                    <Badge tone="amber">Under Maintenance</Badge>
                    <Badge tone="red">Damaged</Badge>
                    <Badge>Lost</Badge>
                    <Badge tone="purple">Retired</Badge>
                    <Badge>Disposed</Badge>
                </div>
                <Notice>Only individually managed items can be assigned. Returned items require a condition inspection.</Notice>
            </Panel>

            <Panel className="mt-4" title="Current assignments" subtitle="Individually tracked items issued to employees.">
                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className={tableClass}>
                        <thead>
                            <tr>
                                <th className={thClass}>Item code</th>
                                <th className={thClass}>Item</th>
                                <th className={thClass}>Assigned to</th>
                                <th className={thClass}>Date</th>
                                <th className={thClass}>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {assignments.length === 0 ? (
                                <EmptyRow colSpan={5}>No item assignments recorded yet.</EmptyRow>
                            ) : (
                                assignments.map((assignment) => (
                                    <tr key={assignment.id}>
                                        <td className={`${tdClass} font-mono text-xs font-bold`}>{assignment.item_code}</td>
                                        <td className={tdClass}>
                                            <span className="block font-semibold text-foreground">{assignment.item_name}</span>
                                            <span className="text-[11px] text-muted-foreground">
                                                {assignment.category} · {assignment.warehouse}
                                            </span>
                                        </td>
                                        <td className={tdClass}>{assignment.employee}</td>
                                        <td className={tdClass}>
                                            <span className="block">{assignment.assigned_at ?? '—'}</span>
                                            {assignment.expected_return_at && (
                                                <span className="text-[11px] text-muted-foreground">
                                                    Due {assignment.expected_return_at}
                                                </span>
                                            )}
                                        </td>
                                        <td className={tdClass}>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge tone={assignmentTones[assignment.status as keyof typeof assignmentTones] ?? 'neutral'}>
                                                    {assignment.status === 'active'
                                                        ? 'Assigned'
                                                        : assignment.status === 'overdue'
                                                            ? 'Overdue'
                                                            : 'Returned'}
                                                </Badge>
                                                {can.manage && assignment.status !== 'returned' && (
                                                    <Button size="sm" variant="outline" onClick={() => openReturn(assignment)}>
                                                        <RotateCcw className="size-3.5" /> Return
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </Panel>

            <Dialog open={isAssignOpen} onOpenChange={setIsAssignOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Assign Item</DialogTitle>
                        <DialogDescription>Assign an available individually managed item to an employee.</DialogDescription>
                    </DialogHeader>
                    <form id="assignment-form" onSubmit={assign} className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="assignment-item">Item *</Label>
                            <select
                                id="assignment-item"
                                className={selectClass}
                                value={assignForm.item_id}
                                onChange={(event) => setAssignForm({ ...assignForm, item_id: event.target.value })}
                                aria-invalid={Boolean(errors.item_id)}
                            >
                                <option value="">Select item</option>
                                {availableItems.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name} ({item.code})
                                    </option>
                                ))}
                            </select>
                            {errors.item_id && <p className="mt-1 text-xs text-destructive">{errors.item_id}</p>}
                            {selectedItem && (
                                <p className="mt-1 text-[10px] text-muted-foreground">
                                    {selectedItem.category} · {selectedItem.warehouse}
                                </p>
                            )}
                        </div>
                        <div>
                            <Label htmlFor="assignment-employee">Employee *</Label>
                            <select
                                id="assignment-employee"
                                className={selectClass}
                                value={assignForm.employee_id}
                                onChange={(event) => setAssignForm({ ...assignForm, employee_id: event.target.value })}
                                aria-invalid={Boolean(errors.employee_id)}
                            >
                                <option value="">Select employee</option>
                                {employees.map((employee) => (
                                    <option key={employee.id} value={employee.id}>
                                        {employee.name}
                                    </option>
                                ))}
                            </select>
                            {errors.employee_id && <p className="mt-1 text-xs text-destructive">{errors.employee_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="assignment-date">Assignment Date *</Label>
                            <Input
                                id="assignment-date"
                                type="date"
                                value={assignForm.assigned_at}
                                onChange={(event) => setAssignForm({ ...assignForm, assigned_at: event.target.value })}
                                aria-invalid={Boolean(errors.assigned_at)}
                            />
                            {errors.assigned_at && <p className="mt-1 text-xs text-destructive">{errors.assigned_at}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="assignment-return-date">Expected Return Date</Label>
                            <Input
                                id="assignment-return-date"
                                type="date"
                                value={assignForm.expected_return_at}
                                onChange={(event) =>
                                    setAssignForm({ ...assignForm, expected_return_at: event.target.value })
                                }
                                aria-invalid={Boolean(errors.expected_return_at)}
                            />
                            {errors.expected_return_at && (
                                <p className="mt-1 text-xs text-destructive">{errors.expected_return_at}</p>
                            )}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="assignment-notes">Notes</Label>
                            <Textarea
                                id="assignment-notes"
                                rows={2}
                                value={assignForm.notes}
                                onChange={(event) => setAssignForm({ ...assignForm, notes: event.target.value })}
                                placeholder="Optional"
                            />
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsAssignOpen(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="assignment-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Assign Item'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={returning !== null} onOpenChange={(open) => !open && setReturning(null)}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Return Item</DialogTitle>
                        <DialogDescription>
                            {returning?.item_name ?? 'Item'} · {returning?.item_code ?? ''}
                        </DialogDescription>
                    </DialogHeader>
                    <form id="return-form" onSubmit={returnItem} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="return-condition">Condition After *</Label>
                            <select
                                id="return-condition"
                                className={selectClass}
                                value={returnForm.condition_after}
                                onChange={(event) => setReturnForm({ ...returnForm, condition_after: event.target.value })}
                                aria-invalid={Boolean(errors.condition_after)}
                            >
                                {conditionOptions.map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            {errors.condition_after && (
                                <p className="mt-1 text-xs text-destructive">{errors.condition_after}</p>
                            )}
                        </div>
                        <div>
                            <Label htmlFor="return-date">Return Date</Label>
                            <Input
                                id="return-date"
                                type="date"
                                value={returnForm.returned_at}
                                onChange={(event) => setReturnForm({ ...returnForm, returned_at: event.target.value })}
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="return-notes">Return Notes</Label>
                            <Textarea
                                id="return-notes"
                                rows={2}
                                value={returnForm.return_notes}
                                onChange={(event) => setReturnForm({ ...returnForm, return_notes: event.target.value })}
                                placeholder="Optional inspection notes"
                            />
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setReturning(null)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="return-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Confirm Return'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
