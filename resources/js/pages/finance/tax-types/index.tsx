import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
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

type PageProps = {
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code' },
    { data: 'name', title: 'Tax Type' },
    { data: 'rates_count', title: 'Rates', orderable: false, searchable: false, className: 'text-center w-24' },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function FinanceTaxTypesIndex() {
    const { can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    const form = useForm({
        code: '',
        name: '',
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
            form.put(`/finance/tax-types/${editingId}`, options);
        } else {
            form.post('/finance/tax-types', options);
        }
    }

    return (
        <AccessShell
            title="Tax Types"
            description="Manage dynamic tax classifications (e.g., VAT, Withholding, Turnover Tax) used on Tax Rates."
            actions={
                can.manage && (
                    <Button type="button" onClick={openCreate}>
                        <Plus /> Add Tax Type
                    </Button>
                )
            }
        >
            <YajraTable
                ajaxUrl="/finance/tax-types/data"
                columns={columns}
                order={[0, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No tax types configured yet."
                searchPlaceholder="Search tax types..."
                onAction={(action, dataset) => {
                    if (action === 'edit-tax-type') {
                        const raw = dataset.row;
                        if (!raw) {
                            return;
                        }
                        const row = JSON.parse(raw) as {
                            id: number;
                            code: string;
                            name: string;
                            description: string;
                        };
                        setEditingId(row.id);
                        form.clearErrors();
                        form.setData({
                            code: row.code,
                            name: row.name,
                            description: row.description ?? '',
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
                            `/finance/tax-types/${id}/${action}`,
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
                        <DialogTitle>{editingId !== null ? 'Edit Tax Type' : 'Add Tax Type'}</DialogTitle>
                        <DialogDescription>
                            Create custom tax classifications (e.g., VAT, Withholding, Turnover Tax, Municipality Tax).
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <FormField label="Code" htmlFor="tt_code" required error={form.errors.code}>
                                <Input
                                    id="tt_code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                                    placeholder="e.g. TOT"
                                />
                            </FormField>
                            <div className="sm:col-span-2">
                                <FormField label="Name" htmlFor="tt_name" required error={form.errors.name}>
                                    <Input
                                        id="tt_name"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                        placeholder="e.g. Turnover Tax (TOT)"
                                    />
                                </FormField>
                            </div>
                        </div>

                        <FormField label="Description" htmlFor="tt_description" error={form.errors.description}>
                            <Textarea
                                id="tt_description"
                                rows={2}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                placeholder="When this tax type applies..."
                            />
                        </FormField>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Saving...' : editingId !== null ? 'Save Changes' : 'Create Tax Type'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
