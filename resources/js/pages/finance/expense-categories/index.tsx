import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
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
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code' },
    { data: 'name', title: 'Category' },
    { data: 'default_account_label', title: 'Default GL Account', orderable: false, searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function FinanceExpenseCategoriesIndex() {
    const { expense_accounts, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    const form = useForm({
        code: '',
        name: '',
        default_account_id: '',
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
            form.put(`/finance/expense-categories/${editingId}`, options);
        } else {
            form.post('/finance/expense-categories', options);
        }
    }

    return (
        <AccessShell
            title="Expense Categories"
            description="Manage dynamic expense categories and map each category to its default GL expense account."
            actions={
                can.manage && (
                    <Button type="button" onClick={openCreate}>
                        <Plus /> New Category
                    </Button>
                )
            }
        >
            <YajraTable
                ajaxUrl="/finance/expense-categories/data"
                columns={columns}
                order={[0, 'asc']}
                reloadKey={reloadKey}
                pageLength={25}
                emptyMessage="No expense categories configured yet."
                searchPlaceholder="Search by code or name..."
                onAction={(action, dataset) => {
                    if (action === 'edit') {
                        const raw = dataset.row;
                        if (!raw) {
                            return;
                        }
                        const row = JSON.parse(raw) as {
                            id: number;
                            code: string;
                            name: string;
                            default_account_id: number | null;
                            description: string;
                        };
                        setEditingId(row.id);
                        form.setData({
                            code: row.code,
                            name: row.name,
                            default_account_id: row.default_account_id ? String(row.default_account_id) : '',
                            description: row.description ?? '',
                        });
                        form.clearErrors();
                        setModalOpen(true);
                    } else if (action === 'deactivate' || action === 'activate') {
                        const id = dataset.id;
                        if (!id) {
                            return;
                        }
                        router.post(
                            `/finance/expense-categories/${id}/${action}`,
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
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingId !== null ? 'Edit Expense Category' : 'New Expense Category'}</DialogTitle>
                        <DialogDescription>
                            Categories appear in the employee expense claim form and can pre-select a default GL expense account.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <FormField label="Code" htmlFor="cat_code" required error={form.errors.code}>
                                <Input
                                    id="cat_code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                                    placeholder="e.g. FUEL"
                                />
                            </FormField>
                            <div className="sm:col-span-2">
                                <FormField label="Name" htmlFor="cat_name" required error={form.errors.name}>
                                    <Input
                                        id="cat_name"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                        placeholder="e.g. Fleet Fuel & Maintenance"
                                    />
                                </FormField>
                            </div>
                        </div>

                        <FormField
                            label="Default GL Expense Account"
                            htmlFor="cat_account"
                            error={form.errors.default_account_id}
                            hint="Optional. Automatically selected on new expense claims using this category."
                        >
                            <SearchableSelect
                                id="cat_account"
                                value={form.data.default_account_id}
                                onChange={(val) => form.setData('default_account_id', val)}
                                options={[
                                    { value: '', label: '5000 — Operating Expenses (Default)' },
                                    ...expense_accounts.map((a) => ({ value: String(a.id), label: a.label })),
                                ]}
                                placeholder="Select expense account..."
                                searchPlaceholder="Search accounts..."
                            />
                        </FormField>

                        <FormField label="Description" htmlFor="cat_description" error={form.errors.description}>
                            <Textarea
                                id="cat_description"
                                rows={3}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                placeholder="Guidelines on what expenses belong in this category..."
                            />
                        </FormField>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {editingId !== null ? 'Save Changes' : 'Create Category'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
