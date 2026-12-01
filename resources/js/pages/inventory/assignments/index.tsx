import { useMemo, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { Plus, RotateCcw } from 'lucide-react';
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
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
import { InventoryRequestError, inventoryFetch } from '@/lib/inventory-request';

type Assignment = {
    id: number;
    created_at?: string | null;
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

type PageProps = {
    assignments: Assignment[];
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
    const { assignments: initialAssignments, can } = usePage<PageProps>().props;
    const [assignments, setAssignments] = useState<Assignment[]>(initialAssignments ?? []);
    const [filters, setFilters] = useState<InventoryFilters>(emptyInventoryFilters);
    const [returning, setReturning] = useState<Assignment | null>(null);
    const [returnForm, setReturnForm] = useState({ condition_after: 'good', returned_at: today(), return_notes: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const visibleAssignments = useMemo(
        () =>
            assignments.filter((assignment) =>
                matchesInventoryFilters(filters, assignment.created_at, [
                    assignment.item_code,
                    assignment.item_name,
                    assignment.category,
                    assignment.warehouse,
                    assignment.employee,
                    assignment.issued_by,
                    assignment.status,
                ])
            ),
        [assignments, filters]
    );

    const replaceAssignment = (updated: Assignment) => {
        setAssignments((current) => current.map((assignment) => (assignment.id === updated.id ? updated : assignment)));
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
                    <Button size="sm" asChild>
                        <Link href="/inventory/assignments/create">
                            <Plus className="size-4" /> Assign Item
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <Head title="Assignments - Inventory" />

            <InventoryFilterBar
                filters={filters}
                onChange={setFilters}
                contentPlaceholder="Search item, code, employee or status..."
            />
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel title="Current assignments" subtitle="Individually tracked items issued to employees.">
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
                            {visibleAssignments.length === 0 ? (
                                <EmptyRow colSpan={5}>
                                    {assignments.length === 0
                                        ? 'No item assignments recorded yet.'
                                        : 'No assignments match the current filters.'}
                                </EmptyRow>
                            ) : (
                                visibleAssignments.map((assignment) => (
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
