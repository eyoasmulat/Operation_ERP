import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/shadcn/alert-dialog';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

type PageProps = {
    can: { manage: boolean };
};

type ConfirmState = {
    title: string;
    description: string;
    label: string;
    run: () => void;
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Period' },
    { data: 'fiscal_year', title: 'Fiscal Year' },
    { data: 'date_range', title: 'Date Range', orderable: false, searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'closed_info', title: 'Closed By', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function FinanceFiscalPeriodsIndex() {
    const { can } = usePage<PageProps>().props;
    const currentYear = new Date().getFullYear();

    const [reloadKey, setReloadKey] = useState(0);
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [confirm, setConfirm] = useState<ConfirmState | null>(null);

    const form = useForm({
        name: `FY ${currentYear}`,
        fiscal_year: String(currentYear),
        starts_on: `${currentYear}-01-01`,
        ends_on: `${currentYear}-12-31`,
    });

    function openCreate() {
        setEditingId(null);
        form.reset();
        form.clearErrors();
        setModalOpen(true);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                form.reset();
                setReloadKey((k) => k + 1);
            },
        };

        if (editingId !== null) {
            form.put(`/finance/fiscal-periods/${editingId}`, options);
        } else {
            form.post('/finance/fiscal-periods', options);
        }
    }

    return (
        <AccessShell
            title="Fiscal Periods"
            description="Control open and closed accounting periods to protect finalized financial records."
            actions={
                can.manage && (
                    <Button onClick={openCreate}>
                        <Plus /> Add Fiscal Period
                    </Button>
                )
            }
        >
            <YajraTable
                ajaxUrl="/finance/fiscal-periods/data"
                columns={columns}
                order={[1, 'desc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No fiscal periods configured yet."
                searchPlaceholder="Search fiscal periods..."
                onAction={(action, data) => {
                    if (action === 'edit-period') {
                        setEditingId(Number(data.id));
                        form.clearErrors();
                        form.setData({
                            name: data.name ?? '',
                            fiscal_year: data.fiscalYear ?? String(currentYear),
                            starts_on: data.startsOn ?? '',
                            ends_on: data.endsOn ?? '',
                        });
                        setModalOpen(true);
                        return;
                    }

                    if (action === 'close-period') {
                        setConfirm({
                            title: `Close "${data.name}"?`,
                            description: 'Closing this fiscal period prevents posting new invoices, payments, or journal entries within its date range.',
                            label: 'Close Period',
                            run: () =>
                                router.post(
                                    `/finance/fiscal-periods/${data.id}/close`,
                                    {},
                                    { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                                ),
                        });
                        return;
                    }

                    if (action === 'reopen-period') {
                        router.post(
                            `/finance/fiscal-periods/${data.id}/reopen`,
                            {},
                            { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                        );
                    }
                }}
            />

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{editingId !== null ? 'Edit Fiscal Period' : 'Add Fiscal Period'}</DialogTitle>
                        <DialogDescription>Fiscal period date ranges cannot overlap with existing periods.</DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="period_name">Period Name *</Label>
                                <Input
                                    id="period_name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="e.g. FY 2026 Q4"
                                />
                                {form.errors.name && <p className="text-xs text-destructive">{form.errors.name}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="period_year">Fiscal Year *</Label>
                                <Input
                                    id="period_year"
                                    type="number"
                                    min="2000"
                                    max="2100"
                                    value={form.data.fiscal_year}
                                    onChange={(e) => form.setData('fiscal_year', e.target.value)}
                                />
                                {form.errors.fiscal_year && <p className="text-xs text-destructive">{form.errors.fiscal_year}</p>}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="period_starts_on">Start Date *</Label>
                                <Input
                                    id="period_starts_on"
                                    type="date"
                                    value={form.data.starts_on}
                                    onChange={(e) => form.setData('starts_on', e.target.value)}
                                />
                                {form.errors.starts_on && <p className="text-xs text-destructive">{form.errors.starts_on}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="period_ends_on">End Date *</Label>
                                <Input
                                    id="period_ends_on"
                                    type="date"
                                    value={form.data.ends_on}
                                    onChange={(e) => form.setData('ends_on', e.target.value)}
                                />
                                {form.errors.ends_on && <p className="text-xs text-destructive">{form.errors.ends_on}</p>}
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Saving...' : editingId !== null ? 'Save Changes' : 'Create Period'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog open={confirm !== null} onOpenChange={(open) => !open && setConfirm(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{confirm?.title}</AlertDialogTitle>
                        <AlertDialogDescription>{confirm?.description}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                confirm?.run();
                                setConfirm(null);
                            }}
                        >
                            {confirm?.label}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
