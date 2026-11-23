import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';

type Option = { id: number; label: string };

type PageProps = {
    unit_options: Option[];
    project_options: Option[];
    manager_options: Option[];
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code' },
    { data: 'name', title: 'Cost Center' },
    { data: 'scope_label', title: 'Unit / Project', orderable: false, searchable: false },
    { data: 'manager_name', title: 'Manager', orderable: false, searchable: false },
    { data: 'budget', title: 'Annual Budget', orderable: false, searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function FinanceCostCentersIndex() {
    const { unit_options, project_options, manager_options, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    const form = useForm({
        code: '',
        name: '',
        organizational_unit_id: '',
        project_id: '',
        manager_user_id: '',
        annual_budget: '',
        currency: 'ETB',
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
            form.put(`/finance/cost-centers/${editingId}`, options);
        } else {
            form.post('/finance/cost-centers', options);
        }
    }

    return (
        <AccessShell
            title="Cost Centers"
            description="Track budgets and expenses by organizational unit or project."
            actions={
                can.manage && (
                    <Button onClick={openCreate}>
                        <Plus /> Add Cost Center
                    </Button>
                )
            }
        >
            <YajraTable
                ajaxUrl="/finance/cost-centers/data"
                columns={columns}
                order={[0, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No cost centers configured yet."
                searchPlaceholder="Search cost centers..."
                onAction={(action, data) => {
                    if (action === 'edit-cost-center') {
                        setEditingId(Number(data.id));
                        form.clearErrors();
                        form.setData({
                            code: data.code ?? '',
                            name: data.name ?? '',
                            organizational_unit_id: data.organizationalUnitId ?? '',
                            project_id: data.projectId ?? '',
                            manager_user_id: data.managerUserId ?? '',
                            annual_budget: data.annualBudget ?? '',
                            currency: data.currency ?? 'ETB',
                            description: data.description ?? '',
                        });
                        setModalOpen(true);
                        return;
                    }

                    if (action === 'deactivate-cost-center') {
                        router.post(
                            `/finance/cost-centers/${data.id}/deactivate`,
                            {},
                            { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                        );
                        return;
                    }

                    if (action === 'activate-cost-center') {
                        router.post(
                            `/finance/cost-centers/${data.id}/activate`,
                            {},
                            { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                        );
                    }
                }}
            />

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingId !== null ? 'Edit Cost Center' : 'Add Cost Center'}</DialogTitle>
                        <DialogDescription>Link this cost center to an organizational unit, project, and budget owner.</DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="cc_code">Code *</Label>
                                <Input
                                    id="cc_code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    placeholder="e.g. CC-ENG"
                                />
                                {form.errors.code && <p className="text-xs text-destructive">{form.errors.code}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="cc_currency">Currency</Label>
                                <Input
                                    id="cc_currency"
                                    maxLength={3}
                                    value={form.data.currency}
                                    onChange={(e) => form.setData('currency', e.target.value.toUpperCase())}
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="cc_name">Name *</Label>
                            <Input
                                id="cc_name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="e.g. Engineering Operations"
                            />
                            {form.errors.name && <p className="text-xs text-destructive">{form.errors.name}</p>}
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="cc_unit">Organizational Unit</Label>
                                <Select
                                    value={form.data.organizational_unit_id || 'none'}
                                    onValueChange={(value) => form.setData('organizational_unit_id', value === 'none' ? '' : value)}
                                >
                                    <SelectTrigger id="cc_unit">
                                        <SelectValue placeholder="None" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">None</SelectItem>
                                        {unit_options.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="cc_project">Project</Label>
                                <Select
                                    value={form.data.project_id || 'none'}
                                    onValueChange={(value) => form.setData('project_id', value === 'none' ? '' : value)}
                                >
                                    <SelectTrigger id="cc_project">
                                        <SelectValue placeholder="None" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">None</SelectItem>
                                        {project_options.map((p) => (
                                            <SelectItem key={p.id} value={String(p.id)}>
                                                {p.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="cc_manager">Budget Manager</Label>
                                <Select
                                    value={form.data.manager_user_id || 'none'}
                                    onValueChange={(value) => form.setData('manager_user_id', value === 'none' ? '' : value)}
                                >
                                    <SelectTrigger id="cc_manager">
                                        <SelectValue placeholder="None" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">None</SelectItem>
                                        {manager_options.map((m) => (
                                            <SelectItem key={m.id} value={String(m.id)}>
                                                {m.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="cc_budget">Annual Budget</Label>
                                <Input
                                    id="cc_budget"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={form.data.annual_budget}
                                    onChange={(e) => form.setData('annual_budget', e.target.value)}
                                    placeholder="e.g. 250000"
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="cc_description">Description</Label>
                            <Textarea
                                id="cc_description"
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
                                {form.processing ? 'Saving...' : editingId !== null ? 'Save Changes' : 'Create Cost Center'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
