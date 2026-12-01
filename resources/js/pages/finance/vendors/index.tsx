import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FinanceExportMenu from '@/components/finance/finance-export-menu';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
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
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type Option = { id: number; label: string };

type PageProps = {
    expense_accounts: Option[];
    can: { create: boolean; update: boolean };
};

const columns: YajraColumn[] = [
    { data: 'vendor_number', title: 'Vendor #' },
    { data: 'name', title: 'Vendor' },
    { data: 'contact_info', title: 'Contact', orderable: false, searchable: false },
    { data: 'default_account_label', title: 'Default Expense Account', orderable: false, searchable: false },
    { data: 'terms', title: 'Terms', orderable: false, searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function FinanceVendorsIndex() {
    const { expense_accounts, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    const form = useForm({
        name: '',
        tax_id: '',
        email: '',
        phone: '',
        address: '',
        default_expense_account_id: '',
        payment_terms_days: '30',
        currency: 'ETB',
        notes: '',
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
            form.put(`/finance/vendors/${editingId}`, options);
        } else {
            form.post('/finance/vendors', options);
        }
    }

    function handleExport(format: 'csv' | 'xlsx') {
        window.location.href = `/finance/vendors/export?format=${format}`;
    }

    return (
        <AccessShell
            title="Vendors"
            description="Manage suppliers, cloud providers, landlords, and contractors for Accounts Payable."
            actions={
                can.create && (
                    <Button type="button" onClick={openCreate}>
                        <Plus /> Add Vendor
                    </Button>
                )
            }
        >
            <YajraTable
                ajaxUrl="/finance/vendors/data"
                columns={columns}
                order={[1, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                toolbar={<FinanceExportMenu onExport={handleExport} />}
                emptyMessage="No vendors added yet."
                searchPlaceholder="Search vendors by name, number, or TIN..."
                onAction={(action, dataset) => {
                    if (action === 'edit-vendor') {
                        const raw = dataset.row;
                        if (!raw) {
                            return;
                        }
                        const row = JSON.parse(raw) as {
                            id: number;
                            name: string;
                            tax_id: string;
                            email: string;
                            phone: string;
                            address: string;
                            default_expense_account_id: number | null;
                            payment_terms_days: number;
                            currency: string;
                            notes: string;
                        };
                        setEditingId(row.id);
                        form.clearErrors();
                        form.setData({
                            name: row.name,
                            tax_id: row.tax_id ?? '',
                            email: row.email ?? '',
                            phone: row.phone ?? '',
                            address: row.address ?? '',
                            default_expense_account_id: row.default_expense_account_id ? String(row.default_expense_account_id) : '',
                            payment_terms_days: String(row.payment_terms_days ?? 30),
                            currency: row.currency || 'ETB',
                            notes: row.notes ?? '',
                        });
                        setModalOpen(true);
                        return;
                    }

                    if (action === 'deactivate' || action === 'activate') {
                        const id = dataset.id;
                        if (!id) {
                            return;
                        }
                        router.post(
                            `/finance/vendors/${id}/${action}`,
                            {},
                            {
                                preserveScroll: true,
                                onSuccess: () => setReloadKey((k) => k + 1),
                            },
                        );
                    }
                }}
            />

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{editingId !== null ? 'Edit Vendor' : 'Add Vendor'}</DialogTitle>
                        <DialogDescription>
                            Store vendor contact details, TIN for WHT reporting, and default expense account.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                                <FormField label="Vendor Name" htmlFor="vnd_name" required error={form.errors.name}>
                                    <Input
                                        id="vnd_name"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                        placeholder="e.g. Ethio Telecom / AWS"
                                    />
                                </FormField>
                            </div>
                            <FormField label="TIN / Tax ID" htmlFor="vnd_tin" error={form.errors.tax_id}>
                                <Input
                                    id="vnd_tin"
                                    value={form.data.tax_id}
                                    onChange={(e) => form.setData('tax_id', e.target.value)}
                                    placeholder="0012345678"
                                />
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField label="Email" htmlFor="vnd_email" error={form.errors.email}>
                                <Input
                                    id="vnd_email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                    placeholder="billing@vendor.com"
                                />
                            </FormField>
                            <FormField label="Phone" htmlFor="vnd_phone" error={form.errors.phone}>
                                <Input
                                    id="vnd_phone"
                                    value={form.data.phone}
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                    placeholder="+251 ..."
                                />
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                                <FormField
                                    label="Default Expense Account"
                                    htmlFor="vnd_account"
                                    error={form.errors.default_expense_account_id}
                                >
                                    <SearchableSelect
                                        id="vnd_account"
                                        value={form.data.default_expense_account_id}
                                        onChange={(val) => form.setData('default_expense_account_id', val)}
                                        options={[
                                            { value: '', label: '5000 — Operating Expenses (Default)' },
                                            ...expense_accounts.map((a) => ({ value: String(a.id), label: a.label })),
                                        ]}
                                        placeholder="Select expense account..."
                                        searchPlaceholder="Search accounts..."
                                    />
                                </FormField>
                            </div>
                            <FormField label="Terms (Days)" htmlFor="vnd_terms" error={form.errors.payment_terms_days}>
                                <Input
                                    id="vnd_terms"
                                    type="number"
                                    min="0"
                                    max="365"
                                    value={form.data.payment_terms_days}
                                    onChange={(e) => form.setData('payment_terms_days', e.target.value)}
                                />
                            </FormField>
                        </div>

                        <FormField label="Address" htmlFor="vnd_address" error={form.errors.address}>
                            <Input
                                id="vnd_address"
                                value={form.data.address}
                                onChange={(e) => form.setData('address', e.target.value)}
                                placeholder="Addis Ababa, Ethiopia"
                            />
                        </FormField>

                        <FormField label="Notes" htmlFor="vnd_notes" error={form.errors.notes}>
                            <Textarea
                                id="vnd_notes"
                                rows={2}
                                value={form.data.notes}
                                onChange={(e) => form.setData('notes', e.target.value)}
                            />
                        </FormField>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Saving...' : editingId !== null ? 'Save Changes' : 'Create Vendor'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
