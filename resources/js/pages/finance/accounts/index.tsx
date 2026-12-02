import { FormEvent, useMemo, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import { SearchableSelect } from '../../../components/common/searchable-select';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import FinanceSetupBanner from '../../../components/finance/setup-banner';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '../../../components/shadcn/alert-dialog';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import { Textarea } from '../../../components/shadcn/textarea';
import FormField from '../../../components/ui/form-field';

type AccountTypeOption = {
    value: string;
    label: string;
    normal_balance: string;
};

type ParentOption = {
    id: number;
    label: string;
    type: string;
};

type PageProps = {
    account_types: AccountTypeOption[];
    parent_options: ParentOption[];
    system_role_options: { value: string; label: string }[];
    can: { create: boolean; update: boolean; deactivate: boolean };
};

type ConfirmState = {
    title: string;
    description: string;
    label: string;
    run: () => void;
};

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code' },
    { data: 'name', title: 'Account Name' },
    { data: 'type', title: 'Type' },
    { data: 'parent_name', title: 'Parent Account', orderable: false, searchable: false },
    { data: 'normal_balance', title: 'Normal', searchable: false },
    { data: 'currency', title: 'Currency' },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function FinanceAccountsIndex() {
    const { account_types, parent_options, system_role_options, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [typeFilter, setTypeFilter] = useState('all');
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editingIsSystem, setEditingIsSystem] = useState(false);
    const [confirm, setConfirm] = useState<ConfirmState | null>(null);

    const form = useForm({
        code: '',
        name: '',
        type: 'expense',
        parent_id: '',
        currency: 'ETB',
        is_cash_account: false,
        system_role: '',
        description: '',
    });

    const filteredParents = useMemo(
        () => parent_options.filter((p) => p.type === form.data.type && p.id !== editingId),
        [parent_options, form.data.type, editingId],
    );

    const params = useMemo(() => {
        const p: Record<string, string> = {};
        if (typeFilter !== 'all') {
            p.type = typeFilter;
        }
        return p;
    }, [typeFilter]);

    function openCreate() {
        setEditingId(null);
        setEditingIsSystem(false);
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
            form.put(`/finance/accounts/${editingId}`, options);
        } else {
            form.post('/finance/accounts', options);
        }
    }

    return (
        <AccessShell
            title="Chart of Accounts"
            description="Manage asset, liability, equity, revenue, and expense accounts used across Finance."
            actions={
                can.create && (
                    <Button onClick={openCreate}>
                        <Plus /> Add Account
                    </Button>
                )
            }
        >
            <FinanceSetupBanner />

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="w-52">
                    <Select value={typeFilter} onValueChange={setTypeFilter}>
                        <SelectTrigger>
                            <SelectValue placeholder="All account types" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All account types</SelectItem>
                            {account_types.map((t) => (
                                <SelectItem key={t.value} value={t.value}>
                                    {t.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>

            <YajraTable
                ajaxUrl="/finance/accounts/data"
                params={params}
                columns={columns}
                order={[0, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No finance accounts configured yet."
                searchPlaceholder="Search accounts by code or name..."
                onAction={(action, data) => {
                    if (action === 'edit-account') {
                        setEditingId(Number(data.id));
                        setEditingIsSystem(data.isSystem === '1');
                        form.clearErrors();
                        form.setData({
                            code: data.code ?? '',
                            name: data.name ?? '',
                            type: data.type ?? 'expense',
                            parent_id: data.parentId ?? '',
                            currency: data.currency ?? 'ETB',
                            is_cash_account: data.isCashAccount === '1',
                            system_role: data.systemRole ?? '',
                            description: data.description ?? '',
                        });
                        setModalOpen(true);
                        return;
                    }

                    if (action === 'deactivate-account') {
                        setConfirm({
                            title: `Deactivate "${data.name}"?`,
                            description: 'Inactive accounts cannot be selected for new transactions, while historical entries remain intact.',
                            label: 'Deactivate',
                            run: () =>
                                router.post(
                                    `/finance/accounts/${data.id}/deactivate`,
                                    {},
                                    { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                                ),
                        });
                        return;
                    }

                    if (action === 'activate-account') {
                        router.post(
                            `/finance/accounts/${data.id}/activate`,
                            {},
                            { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                        );
                    }
                }}
            />

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingId !== null ? 'Edit Account' : 'Add Account'}</DialogTitle>
                        <DialogDescription>
                            Define the account code, classification, and optional parent account.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField label="Account Code" htmlFor="account_code" required error={form.errors.code}>
                                <Input
                                    id="account_code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    placeholder="e.g. 5100"
                                />
                            </FormField>

                            <FormField label="Account Type" htmlFor="account_type" required error={form.errors.type}>
                                <Select
                                    value={form.data.type}
                                    disabled={editingIsSystem}
                                    onValueChange={(value) => {
                                        form.setData((prev) => ({
                                            ...prev,
                                            type: value,
                                            parent_id: '',
                                            is_cash_account: value === 'asset' ? prev.is_cash_account : false,
                                        }));
                                    }}
                                >
                                    <SelectTrigger id="account_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {account_types.map((t) => (
                                            <SelectItem key={t.value} value={t.value}>
                                                {t.label} ({t.normal_balance})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        </div>

                        <FormField label="Account Name" htmlFor="account_name" required error={form.errors.name}>
                            <Input
                                id="account_name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="e.g. Office Supplies Expense"
                            />
                        </FormField>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField label="Parent Account" htmlFor="account_parent" error={form.errors.parent_id}>
                                <SearchableSelect
                                    id="account_parent"
                                    value={form.data.parent_id}
                                    onChange={(value) => form.setData('parent_id', value)}
                                    options={filteredParents.map((p) => ({ value: String(p.id), label: p.label }))}
                                    placeholder="None (Top-level)"
                                    searchPlaceholder="Search parent accounts..."
                                    clearable
                                    hasError={Boolean(form.errors.parent_id)}
                                />
                            </FormField>

                            <FormField label="Currency" htmlFor="account_currency" error={form.errors.currency}>
                                <Input
                                    id="account_currency"
                                    maxLength={3}
                                    value={form.data.currency}
                                    onChange={(e) => form.setData('currency', e.target.value.toUpperCase())}
                                />
                            </FormField>
                        </div>

                        {form.data.type === 'asset' && (
                            <label className="flex items-start gap-2.5 rounded-xl border border-border bg-muted/30 p-3 text-sm">
                                <input
                                    type="checkbox"
                                    disabled={editingIsSystem}
                                    checked={form.data.is_cash_account}
                                    onChange={(e) => form.setData('is_cash_account', e.target.checked)}
                                    className="mt-0.5 size-4 rounded border-input"
                                />
                                <span>
                                    <span className="block font-semibold text-foreground">Cash / Bank Account</span>
                                    <span className="block text-xs text-muted-foreground">
                                        Enable for bank or petty cash accounts usable for customer deposits, vendor/expense payments, bank reconciliation, and cash flow reporting. Leave unchecked for receivables, tax, or fixed assets.
                                    </span>
                                </span>
                            </label>
                        )}

                        <FormField label="Description" htmlFor="account_description" error={form.errors.description}>
                            <Textarea
                                id="account_description"
                                rows={3}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                placeholder="Optional notes about how this account is used"
                            />
                        </FormField>

                        {!editingIsSystem && system_role_options.length > 0 && (
                            <FormField
                                label="Tax Report Role"
                                htmlFor="account_system_role"
                                error={form.errors.system_role}
                                hint="Optional. Tag a custom VAT/WHT account so it is included in tax summaries."
                            >
                                <Select
                                    value={form.data.system_role || 'none'}
                                    onValueChange={(value) => form.setData('system_role', value === 'none' ? '' : value)}
                                >
                                    <SelectTrigger id="account_system_role">
                                        <SelectValue placeholder="None" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">None (not in tax reports)</SelectItem>
                                        {system_role_options.map((option) => (
                                            <SelectItem key={option.value} value={option.value}>
                                                {option.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        )}

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Saving...' : editingId !== null ? 'Save Changes' : 'Create Account'}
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
