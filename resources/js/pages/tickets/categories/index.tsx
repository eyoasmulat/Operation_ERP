import { router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, inputClass, primaryButton } from '../../../components/access/ui';
import ModuleSubnav from '../../../components/common/module-subnav';

type CategoryRow = {
    id: number;
    code: string;
    name: string;
    color: string | null;
    sort_order: number;
    is_active: boolean;
    tickets_count: number;
};

type PageProps = {
    categories: CategoryRow[];
};

export default function TicketCategoriesIndex() {
    const { categories } = usePage<PageProps>().props;
    const [editingId, setEditingId] = useState<number | null>(null);

    const createForm = useForm({
        code: '',
        name: '',
        color: 'blue',
        sort_order: '0',
    });

    const editForm = useForm({
        name: '',
        color: 'blue',
        sort_order: '0',
    });

    function submitCreate(e: FormEvent) {
        e.preventDefault();
        createForm.post('/tickets/settings/categories', {
            preserveScroll: true,
            onSuccess: () => createForm.reset('code', 'name'),
        });
    }

    function startEdit(cat: CategoryRow) {
        setEditingId(cat.id);
        editForm.setData({
            name: cat.name,
            color: cat.color ?? 'slate',
            sort_order: String(cat.sort_order),
        });
    }

    function submitEdit(e: FormEvent, id: number) {
        e.preventDefault();
        editForm.put(`/tickets/settings/categories/${id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingId(null),
        });
    }

    return (
        <AccessShell
            variant="hero"
            title="Ticket Categories"
            description="Categories describe what a ticket is about. Create the ones your team needs; a ticket has one category, and a category can have its own SLA."
        >
            <ModuleSubnav module="tickets" />

            <div className="space-y-6">
                <Card title="Add Category">
                    <form onSubmit={submitCreate} className="grid grid-cols-1 items-end gap-3 sm:grid-cols-4">
                        <Field label="Category Name" error={createForm.errors.name}>
                            <input
                                type="text"
                                required
                                placeholder="Category Name"
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Code (optional)" error={createForm.errors.code}>
                            <input
                                type="text"
                                placeholder="Auto-generated if blank"
                                value={createForm.data.code}
                                onChange={(e) => createForm.setData('code', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Color" error={createForm.errors.color}>
                            <select
                                value={createForm.data.color}
                                onChange={(e) => createForm.setData('color', e.target.value)}
                                className={inputClass}
                            >
                                <option value="slate">Slate</option>
                                <option value="blue">Blue</option>
                                <option value="emerald">Emerald</option>
                                <option value="amber">Amber</option>
                                <option value="orange">Orange</option>
                                <option value="red">Red</option>
                                <option value="indigo">Indigo</option>
                            </select>
                        </Field>
                        <div className="flex items-end gap-2">
                            <Field label="Position" error={createForm.errors.sort_order}>
                                <input
                                    type="number"
                                    min={0}
                                    value={createForm.data.sort_order}
                                    onChange={(e) => createForm.setData('sort_order', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <button type="submit" disabled={createForm.processing} className={primaryButton}>
                                Add Category
                            </button>
                        </div>
                    </form>
                </Card>

                <Card title={`Categories (${categories.length})`}>
                    <div className="divide-y divide-border">
                        {categories.map((cat) => (
                            <div key={cat.id} className="py-3">
                                {editingId === cat.id ? (
                                    <form
                                        onSubmit={(e) => submitEdit(e, cat.id)}
                                        className="grid grid-cols-1 items-end gap-2 sm:grid-cols-4"
                                    >
                                        <Field label="Name" error={editForm.errors.name}>
                                            <input
                                                type="text"
                                                required
                                                value={editForm.data.name}
                                                onChange={(e) => editForm.setData('name', e.target.value)}
                                                className={inputClass}
                                            />
                                        </Field>
                                        <Field label="Color" error={editForm.errors.color}>
                                            <select
                                                value={editForm.data.color}
                                                onChange={(e) => editForm.setData('color', e.target.value)}
                                                className={inputClass}
                                            >
                                                <option value="slate">Slate</option>
                                                <option value="blue">Blue</option>
                                                <option value="emerald">Emerald</option>
                                                <option value="amber">Amber</option>
                                                <option value="orange">Orange</option>
                                                <option value="red">Red</option>
                                                <option value="indigo">Indigo</option>
                                            </select>
                                        </Field>
                                        <Field label="Position" error={editForm.errors.sort_order}>
                                            <input
                                                type="number"
                                                value={editForm.data.sort_order}
                                                onChange={(e) => editForm.setData('sort_order', e.target.value)}
                                                className={inputClass}
                                            />
                                        </Field>
                                        <div className="flex gap-2">
                                            <button type="submit" className={primaryButton}>
                                                Save
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setEditingId(null)}
                                                className="rounded-lg border border-border px-3 text-xs font-medium hover:bg-muted"
                                            >
                                                Cancel
                                            </button>
                                        </div>
                                    </form>
                                ) : (
                                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-mono text-xs text-muted-foreground">{cat.code}</span>
                                            <span className="font-semibold text-foreground">{cat.name}</span>
                                            <span className="text-xs text-muted-foreground">{cat.tickets_count} tickets</span>
                                            {!cat.is_active && <Badge tone="red">Inactive</Badge>}
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => startEdit(cat)}
                                                className="rounded-md border border-border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.put(
                                                        `/tickets/settings/categories/${cat.id}`,
                                                        {
                                                            name: cat.name,
                                                            color: cat.color ?? 'slate',
                                                            sort_order: cat.sort_order,
                                                            is_active: !cat.is_active,
                                                        },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                                className="rounded-md border border-border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                            >
                                                {cat.is_active ? 'Deactivate' : 'Activate'}
                                            </button>
                                        </div>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </Card>
            </div>
        </AccessShell>
    );
}
