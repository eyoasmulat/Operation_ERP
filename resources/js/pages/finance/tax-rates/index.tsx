import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';

type PageProps = {
    tax_types: { value: string; label: string }[];
    account_options: { id: number; label: string }[];
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code' },
    { data: 'name', title: 'Name' },
    { data: 'type', title: 'Type' },
    { data: 'rate', title: 'Rate' },
    { data: 'account_name', title: 'Tax Account', orderable: false, searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function FinanceTaxRatesIndex() {
    const { tax_types, account_options, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    const form = useForm({
        code: '',
        name: '',
        rate: '15',
        type: 'vat',
        is_inclusive: false,
        is_default: false,
        tax_account_id: '',
        description: '',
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
            form.put(`/finance/tax-rates/${editingId}`, options);
        } else {
            form.post('/finance/tax-rates', options);
        }
    }

    return (
        <AccessShell
            title="Tax Rates"
            description="Configure VAT, withholding tax, and other rates applied on invoices and expenses."
            actions={
                can.manage && (
                    <Button onClick={openCreate}>
                        <Plus /> Add Tax Rate
                    </Button>
                )
            }
        >
            <YajraTable
                ajaxUrl="/finance/tax-rates/data"
                columns={columns}
                order={[0, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No tax rates configured yet."
                searchPlaceholder="Search tax rates..."
                onAction={(action, data) => {
                    if (action === 'edit-tax-rate') {
                        setEditingId(Number(data.id));
                        form.clearErrors();
                        form.setData({
                            code: data.code ?? '',
                            name: data.name ?? '',
                            rate: data.rate ?? '0',
                            type: data.type ?? 'vat',
                            is_inclusive: data.isInclusive === '1',
                            is_default: data.isDefault === '1',
                            tax_account_id: data.taxAccountId ?? '',
                            description: data.description ?? '',
                        });
                        setModalOpen(true);
                        return;
                    }

                    if (action === 'deactivate-tax-rate') {
                        router.post(
                            `/finance/tax-rates/${data.id}/deactivate`,
                            {},
                            { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                        );
                        return;
                    }

                    if (action === 'activate-tax-rate') {
                        router.post(
                            `/finance/tax-rates/${data.id}/activate`,
                            {},
                            { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                        );
                    }
                }}
            />

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingId !== null ? 'Edit Tax Rate' : 'Add Tax Rate'}</DialogTitle>
                        <DialogDescription>Set the percentage rate, tax type, and linked ledger account.</DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="tax_code">Code *</Label>
                                <Input
                                    id="tax_code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    placeholder="e.g. VAT15"
                                />
                                {form.errors.code && <p className="text-xs text-destructive">{form.errors.code}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="tax_rate">Rate (%) *</Label>
                                <Input
                                    id="tax_rate"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    max="100"
                                    value={form.data.rate}
                                    onChange={(e) => form.setData('rate', e.target.value)}
                                />
                                {form.errors.rate && <p className="text-xs text-destructive">{form.errors.rate}</p>}
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="tax_name">Name *</Label>
                            <Input
                                id="tax_name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="e.g. Standard VAT (15%)"
                            />
                            {form.errors.name && <p className="text-xs text-destructive">{form.errors.name}</p>}
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="tax_type">Type *</Label>
                                <Select value={form.data.type} onValueChange={(value) => form.setData('type', value)}>
                                    <SelectTrigger id="tax_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {tax_types.map((t) => (
                                            <SelectItem key={t.value} value={t.value}>
                                                {t.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="tax_account">Tax Account</Label>
                                <Select
                                    value={form.data.tax_account_id || 'none'}
                                    onValueChange={(value) => form.setData('tax_account_id', value === 'none' ? '' : value)}
                                >
                                    <SelectTrigger id="tax_account">
                                        <SelectValue placeholder="None" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">None</SelectItem>
                                        {account_options.map((a) => (
                                            <SelectItem key={a.id} value={String(a.id)}>
                                                {a.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="flex flex-wrap gap-6">
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="tax_default"
                                    checked={form.data.is_default}
                                    onCheckedChange={(checked) => form.setData('is_default', checked === true)}
                                />
                                <label htmlFor="tax_default" className="text-sm select-none">
                                    Default for this tax type
                                </label>
                            </div>

                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="tax_inclusive"
                                    checked={form.data.is_inclusive}
                                    onCheckedChange={(checked) => form.setData('is_inclusive', checked === true)}
                                />
                                <label htmlFor="tax_inclusive" className="text-sm select-none">
                                    Tax-inclusive pricing
                                </label>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="tax_description">Description</Label>
                            <Textarea
                                id="tax_description"
                                rows={2}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Saving...' : editingId !== null ? 'Save Changes' : 'Create Tax Rate'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
