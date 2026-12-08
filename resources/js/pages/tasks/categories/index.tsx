import { Head, router, useForm } from '@inertiajs/react';
import { Check, Info, Pencil, Plus, Power, Trash2, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import FlashMessage from '@/components/common/flash-message';
import ModuleSubnav from '@/components/common/module-subnav';
import PageHeader from '@/components/common/page-header';
import { Button } from '@/components/shadcn/button';

type CategoryRow = {
    id: number;
    name: string;
    weight: number;
    is_active: boolean;
    sort_order: number;
    tasks_count: number;
};

type Props = {
    categories: CategoryRow[];
};

export default function TaskCategoriesIndex({ categories }: Props) {
    const createForm = useForm({
        name: '',
        weight: '10',
        sort_order: '0',
        is_active: true,
    });

    const [editingId, setEditingId] = useState<number | null>(null);
    const editForm = useForm({
        name: '',
        weight: '1',
        sort_order: '0',
        is_active: true,
    });

    function submitCreate(e: FormEvent) {
        e.preventDefault();
        createForm.post('/tasks/categories', {
            preserveScroll: true,
            onSuccess: () => createForm.reset('name'),
        });
    }

    function startEdit(cat: CategoryRow) {
        setEditingId(cat.id);
        editForm.clearErrors();
        editForm.setData({
            name: cat.name,
            weight: String(cat.weight),
            sort_order: String(cat.sort_order),
            is_active: cat.is_active,
        });
    }

    function submitEdit(e: FormEvent, id: number) {
        e.preventDefault();
        editForm.put(`/tasks/categories/${id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingId(null),
        });
    }

    function toggleActive(cat: CategoryRow) {
        router.put(
            `/tasks/categories/${cat.id}`,
            {
                name: cat.name,
                weight: cat.weight,
                sort_order: cat.sort_order,
                is_active: !cat.is_active,
            },
            { preserveScroll: true },
        );
    }

    function removeCategory(cat: CategoryRow) {
        if (cat.tasks_count > 0) {
            return;
        }
        router.delete(`/tasks/categories/${cat.id}`, { preserveScroll: true });
    }

    return (
        <>
            <Head title="Task Categories & Weights" />

            <div className="space-y-5">
                <ModuleSubnav module="tasks" />

                <PageHeader
                    title="Task Categories & Standard Weights"
                    description="Define standard task categories and their default weights (1–100). Selecting a category on a task freezes its weight as a snapshot so future edits here never rewrite past project progress."
                />

                <FlashMessage />

                <div className="flex items-start gap-2.5 rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3 text-xs text-blue-800">
                    <Info className="mt-0.5 size-4 shrink-0 text-blue-600" aria-hidden />
                    <p>
                        <strong>Snapshot rule:</strong> When a reviewer picks a category for a leaf task, the category’s weight (1–100) is copied onto
                        the task immediately. Changing a category’s weight below applies to <strong>future selections only</strong>.
                    </p>
                </div>

                {/* Add Category Form */}
                <form onSubmit={submitCreate} className="rounded-2xl border border-border bg-card p-5 shadow-xs">
                    <h2 className="text-sm font-bold text-foreground">Add task category</h2>
                    <div className="mt-3 grid gap-3 sm:grid-cols-12 sm:items-end">
                        <div className="sm:col-span-5">
                            <label htmlFor="cat-name" className="block text-xs font-semibold text-muted-foreground">
                                Category name
                            </label>
                            <input
                                id="cat-name"
                                type="text"
                                required
                                maxLength={120}
                                placeholder="e.g. Major Feature, Bug Fix, Documentation"
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                className="mt-1 h-9 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground"
                            />
                            {createForm.errors.name && <p className="mt-1 text-xs text-rose-600">{createForm.errors.name}</p>}
                        </div>

                        <div className="sm:col-span-3">
                            <label htmlFor="cat-weight" className="block text-xs font-semibold text-muted-foreground">
                                Weight (1–100)
                            </label>
                            <input
                                id="cat-weight"
                                type="number"
                                required
                                min={1}
                                max={100}
                                step={1}
                                value={createForm.data.weight}
                                onChange={(e) => createForm.setData('weight', e.target.value)}
                                className="mt-1 h-9 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground"
                            />
                            {createForm.errors.weight && <p className="mt-1 text-xs text-rose-600">{createForm.errors.weight}</p>}
                        </div>

                        <div className="sm:col-span-2">
                            <label htmlFor="cat-sort" className="block text-xs font-semibold text-muted-foreground">
                                Sort order
                            </label>
                            <input
                                id="cat-sort"
                                type="number"
                                min={0}
                                max={9999}
                                step={1}
                                value={createForm.data.sort_order}
                                onChange={(e) => createForm.setData('sort_order', e.target.value)}
                                className="mt-1 h-9 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <Button type="submit" disabled={createForm.processing} className="h-9 w-full">
                                <Plus className="size-4" />
                                Add
                            </Button>
                        </div>
                    </div>
                </form>

                {/* Categories Table */}
                <div className="overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                    {categories.length === 0 ? (
                        <p className="px-5 py-10 text-center text-sm text-muted-foreground">
                            No task categories defined yet. Add your first category above.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border bg-muted/40 text-xs font-semibold text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-3">Category</th>
                                        <th className="px-4 py-3">Default Weight</th>
                                        <th className="px-4 py-3">Sort</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3">Tasks Linked</th>
                                        <th className="px-4 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {categories.map((cat) => {
                                        const isEditing = editingId === cat.id;

                                        if (isEditing) {
                                            return (
                                                <tr key={cat.id} className="bg-blue-50/30">
                                                    <td className="px-4 py-2.5">
                                                        <input
                                                            type="text"
                                                            aria-label="Edit category name"
                                                            value={editForm.data.name}
                                                            onChange={(e) => editForm.setData('name', e.target.value)}
                                                            className="h-8 w-full rounded border border-border bg-white px-2 text-sm"
                                                        />
                                                        {editForm.errors.name && (
                                                            <p className="mt-0.5 text-xs text-rose-600">{editForm.errors.name}</p>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2.5">
                                                        <input
                                                            type="number"
                                                            aria-label="Edit category weight"
                                                            min={1}
                                                            max={100}
                                                            step={1}
                                                            value={editForm.data.weight}
                                                            onChange={(e) => editForm.setData('weight', e.target.value)}
                                                            className="h-8 w-24 rounded border border-border bg-white px-2 text-sm tabular-nums"
                                                        />
                                                        {editForm.errors.weight && (
                                                            <p className="mt-0.5 text-xs text-rose-600">{editForm.errors.weight}</p>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2.5">
                                                        <input
                                                            type="number"
                                                            aria-label="Edit sort order"
                                                            min={0}
                                                            max={9999}
                                                            value={editForm.data.sort_order}
                                                            onChange={(e) => editForm.setData('sort_order', e.target.value)}
                                                            className="h-8 w-20 rounded border border-border bg-white px-2 text-sm tabular-nums"
                                                        />
                                                    </td>
                                                    <td className="px-4 py-2.5">
                                                        <label className="inline-flex items-center gap-1.5 text-xs font-medium">
                                                            <input
                                                                type="checkbox"
                                                                checked={editForm.data.is_active}
                                                                onChange={(e) => editForm.setData('is_active', e.target.checked)}
                                                            />
                                                            Active
                                                        </label>
                                                    </td>
                                                    <td className="px-4 py-2.5 tabular-nums text-xs text-muted-foreground">{cat.tasks_count}</td>
                                                    <td className="px-4 py-2.5 text-right">
                                                        <div className="inline-flex items-center gap-1.5">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                className="h-7 px-2.5 text-xs"
                                                                disabled={editForm.processing}
                                                                onClick={(e) => submitEdit(e, cat.id)}
                                                            >
                                                                <Check className="size-3.5" /> Save
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7 px-2 text-xs"
                                                                onClick={() => setEditingId(null)}
                                                            >
                                                                <X className="size-3.5" />
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        }

                                        return (
                                            <tr key={cat.id} className="hover:bg-muted/20">
                                                <td className="px-4 py-3 font-semibold text-foreground">{cat.name}</td>
                                                <td className="px-4 py-3">
                                                    <span className="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-bold tabular-nums text-blue-700 ring-1 ring-blue-200">
                                                        {cat.weight} / 100
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 tabular-nums text-xs text-muted-foreground">{cat.sort_order}</td>
                                                <td className="px-4 py-3">
                                                    <span
                                                        className={
                                                            cat.is_active
                                                                ? 'inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200'
                                                                : 'inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-slate-200'
                                                        }
                                                    >
                                                        {cat.is_active ? 'Active' : 'Inactive'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 tabular-nums text-xs text-muted-foreground">{cat.tasks_count}</td>
                                                <td className="px-4 py-3 text-right">
                                                    <div className="inline-flex items-center gap-1">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            className="h-7 px-2 text-xs"
                                                            onClick={() => startEdit(cat)}
                                                        >
                                                            <Pencil className="size-3.5" /> Edit
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            className="h-7 px-2 text-xs"
                                                            onClick={() => toggleActive(cat)}
                                                        >
                                                            <Power className="size-3.5" /> {cat.is_active ? 'Deactivate' : 'Activate'}
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            disabled={cat.tasks_count > 0}
                                                            title={
                                                                cat.tasks_count > 0
                                                                    ? 'Linked to existing tasks — deactivate instead to preserve provenance'
                                                                    : 'Delete category'
                                                            }
                                                            className="h-7 px-2 text-xs text-rose-600 hover:text-rose-700 disabled:opacity-30"
                                                            onClick={() => removeCategory(cat)}
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

