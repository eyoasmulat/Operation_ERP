import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarClock, CheckCircle2, CircleDot, Plus, RotateCcw, User } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';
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
import { cn } from '@/lib/utils';

type Assignment = {
    id: number;
    item_id: number;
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

type Stat = { label: string; value: number };

type PageProps = {
    stats: Stat[];
    can: { manage: boolean };
};

const conditionOptions = [
    ['new', 'New'],
    ['good', 'Good'],
    ['fair', 'Fair'],
    ['poor', 'Poor'],
    ['damaged', 'Damaged'],
] as const;

const selectCls = 'flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring';

const columns: YajraColumn[] = [
    { data: 'item_cell', title: 'Code', className: 'font-mono' },
    { data: 'item_label', title: 'Item', orderable: false, searchable: false },
    { data: 'employee_label', title: 'Assigned to', orderable: false, searchable: false },
    { data: 'assigned_cell', title: 'Issued', orderable: false, searchable: false },
    { data: 'due_cell', title: 'Due / returned', orderable: false, searchable: false },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-32' },
];

const statMeta: Record<string, { bg: string; fg: string }> = {
    Active: { bg: '#E8F1FF', fg: '#003F94' },
    Overdue: { bg: '#FEF3F2', fg: '#B42318' },
    Returned: { bg: '#ECFDF3', fg: '#067647' },
};
const statIconFor: Record<string, React.ReactNode> = {
    Active: <CircleDot className="size-4" />,
    Overdue: <CalendarClock className="size-4" />,
    Returned: <CheckCircle2 className="size-4" />,
};

function DetailRow({ label, value }: { label: string; value: React.ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-4 border-b border-border/70 py-2 last:border-0">
            <dt className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{label}</dt>
            <dd className="text-right text-[13px] font-medium text-foreground">{value ?? '—'}</dd>
        </div>
    );
}

function StatusPill({ status }: { status: string }) {
    const tone =
        status === 'overdue'
            ? 'border border-[#FECDCA] bg-[#FEF3F2] text-[#B42318]'
            : status === 'returned'
                ? 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]'
                : 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]';
    const label = status === 'active' ? 'Assigned' : status === 'overdue' ? 'Overdue' : 'Returned';
    const Icon = status === 'overdue' ? <CalendarClock className="size-3.5" /> : status === 'returned' ? <CheckCircle2 className="size-3.5" /> : <CircleDot className="size-3.5" />;

    return (
        <span className={cn('inline-flex h-[26px] items-center gap-1.5 rounded-full px-3 text-[12.5px] font-semibold whitespace-nowrap', tone)}>
            {Icon}
            {label}
        </span>
    );
}

function today(): string {
    return new Date().toISOString().slice(0, 10);
}

export default function InventoryAssignmentsIndex() {
    const { stats, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [viewing, setViewing] = useState<Assignment | null>(null);
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [returning, setReturning] = useState<Assignment | null>(null);
    const [returnForm, setReturnForm] = useState({ condition_after: 'good', returned_at: today(), return_notes: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const openView = async (assignment: Assignment) => {
        setViewing(assignment);
        setIsViewOpen(true);
        try {
            const res = await inventoryFetch<{ assignment: Assignment }>(`/inventory/assignments/${assignment.id}`);
            setViewing(res.assignment);
        } catch {
            // keep the row data we already have
        }
    };

    const openReturn = (assignment: Assignment) => {
        setErrors({});
        setFailure(null);
        setReturnForm({ condition_after: 'good', returned_at: today(), return_notes: '' });
        setReturning(assignment);
    };

    const handleAction = async (action: string, dataset: DOMStringMap) => {
        const id = dataset.id;
        if (!id) return;

        // Bootstrap a minimal assignment object from the row for dialogs.
        const stub: Assignment = {
            id: Number(id),
            item_id: 0,
            item_code: String(dataset.itemCode ?? ''),
            item_name: String(dataset.itemName ?? ''),
            category: '',
            warehouse: '',
            employee: String(dataset.employee ?? ''),
            issued_by: null,
            assigned_at: null,
            expected_return_at: null,
            returned_at: null,
            condition_before: null,
            condition_after: null,
            status: String(dataset.status ?? 'active'),
            notes: null,
            return_notes: null,
        };

        if (action === 'view') {
            await openView(stub);
            return;
        }

        if (action === 'return') {
            openReturn(stub);
        }
    };

    const returnItem = async (event: React.FormEvent) => {
        event.preventDefault();
        if (!returning) return;

        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ assignment: Assignment }>(
                `/inventory/assignments/${returning.id}/return`,
                'POST',
                {
                    condition_after: returnForm.condition_after,
                    returned_at: returnForm.returned_at,
                    return_notes: returnForm.return_notes || null,
                }
            );
            setReturning(null);
            setReloadKey((k) => k + 1);
            // Refresh the open view dialog if it shows this assignment
            if (viewing?.id === response.assignment.id) {
                setViewing(response.assignment);
            }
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
            description="Assign individually managed items to employees and track returns and condition."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Assignments' }]}
            actions={can.manage ? (
                <Button size="sm" asChild>
                    <Link href="/inventory/assignments/create">
                        <Plus className="size-4" /> Assign Item
                    </Link>
                </Button>
            ) : undefined}
        >
            <Head title="Assignments - Inventory" />

            {/* Stats */}
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {(stats ?? []).map((stat) => {
                    const meta = statMeta[stat.label] ?? { bg: '#EEF3FA', fg: '#5B6B86' };
                    return (
                        <Card key={stat.label}>
                            <CardContent className="flex items-start justify-between p-4">
                                <div>
                                    <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">{stat.label}</p>
                                    <p className="mt-1 font-mono text-xl font-bold text-foreground">{stat.value}</p>
                                </div>
                                <span
                                    className="grid size-9 place-items-center rounded-lg"
                                    style={{ backgroundColor: meta.bg, color: meta.fg }}
                                >
                                    {statIconFor[stat.label] ?? <User className="size-4" />}
                                </span>
                            </CardContent>
                        </Card>
                    );
                })}
            </div>

            {failure && (
                <p className="mb-4 rounded-xl border border-[#FECDCA] bg-[#FEF3F2] px-4 py-2.5 text-sm font-semibold text-[#B42318]">
                    {failure}
                </p>
            )}

            <div className="overflow-hidden rounded-2xl border border-border bg-card">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-4">
                    <div>
                        <h2 className="text-sm font-bold text-foreground">Assignment register</h2>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            Individually tracked items issued to employees
                        </p>
                    </div>
                </div>
                <div className="p-4">
                    <YajraTable
                        ajaxUrl="/inventory/assignments/data"
                        columns={columns}
                        order={[3, 'desc']}
                        pageLength={25}
                        reloadKey={reloadKey}
                        emptyMessage="No item assignments recorded yet."
                        searchPlaceholder="Search item code..."
                        onAction={handleAction}
                    />
                </div>
            </div>

            {/* Assignment lifecycle hint */}
            <div className="mt-5 rounded-2xl border border-border bg-card p-5">
                <h3 className="text-sm font-bold text-foreground">How the assignment lifecycle works</h3>
                <div className="mt-3 flex flex-wrap items-center gap-2">
                    <span className="inline-flex h-[26px] items-center gap-1.5 rounded-full border border-[#C9DAF4] bg-[#E8F1FF] px-3 text-[12.5px] font-semibold text-[#003F94]">
                        <CircleDot className="size-3.5" /> Assigned
                    </span>
                    <span className="text-muted-foreground/60">→</span>
                    <span className="text-[12.5px] text-muted-foreground">returned on time with recorded condition</span>
                    <span className="text-muted-foreground/60">→</span>
                    <span className="inline-flex h-[26px] items-center gap-1.5 rounded-full border border-[#ABEFC6] bg-[#ECFDF3] px-3 text-[12.5px] font-semibold text-[#067647]">
                        <CheckCircle2 className="size-3.5" /> Returned
                    </span>
                    <span className="ml-2 text-[12px] text-muted-foreground">
                        Past the expected return date the assignment turns
                        <span className="mx-1 inline-flex h-5 items-center rounded-full border border-[#FECDCA] bg-[#FEF3F2] px-2 text-[11px] font-bold text-[#B42318]">Overdue</span>
                        and appears in overdue reports.
                    </span>
                </div>
            </div>

            {/* View dialog */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{viewing?.item_name || 'Assignment'}</DialogTitle>
                        <DialogDescription>
                            {viewing?.item_code} · {viewing?.employee}
                        </DialogDescription>
                    </DialogHeader>
                    <dl className="text-sm">
                        <DetailRow label="Status" value={viewing ? <StatusPill status={viewing.status} /> : '—'} />
                        <DetailRow label="Category" value={viewing?.category ?? '—'} />
                        <DetailRow label="Warehouse" value={viewing?.warehouse ?? '—'} />
                        <DetailRow label="Assigned to" value={viewing?.employee ?? '—'} />
                        <DetailRow label="Issued by" value={viewing?.issued_by ?? '—'} />
                        <DetailRow label="Assigned at" value={viewing?.assigned_at ?? '—'} />
                        <DetailRow label="Expected return" value={viewing?.expected_return_at ?? 'No due date'} />
                        <DetailRow label="Returned at" value={viewing?.returned_at ?? '—'} />
                        <DetailRow label="Condition before" value={viewing?.condition_before ?? '—'} />
                        <DetailRow label="Condition after" value={viewing?.condition_after ?? '—'} />
                        {viewing?.notes && <DetailRow label="Notes" value={viewing.notes} />}
                        {viewing?.return_notes && <DetailRow label="Return notes" value={viewing.return_notes} />}
                    </dl>
                    <DialogFooter>
                        {viewing && viewing.status !== 'returned' && can.manage && (
                            <Button
                                variant="outline"
                                onClick={() => {
                                    setIsViewOpen(false);
                                    openReturn(viewing);
                                }}
                            >
                                <RotateCcw className="size-3.5" /> Return this item
                            </Button>
                        )}
                        <Button onClick={() => setIsViewOpen(false)}>Close</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Return dialog */}
            <Dialog open={returning !== null} onOpenChange={(open) => !open && setReturning(null)}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Return Item</DialogTitle>
                        <DialogDescription>
                            {returning?.item_name || 'Item'} · {returning?.item_code} · {returning?.employee}
                        </DialogDescription>
                    </DialogHeader>
                    <form id="return-form" onSubmit={returnItem} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="return-condition">Condition After *</Label>
                            <select
                                id="return-condition"
                                className={selectCls}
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
                    {failure && <p className="text-xs font-medium text-destructive">{failure}</p>}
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
