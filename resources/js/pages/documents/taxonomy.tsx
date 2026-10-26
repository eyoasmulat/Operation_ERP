
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';

type TaxonomyItem = {
    id: number;
    name: string;
    slug: string;
    is_active: boolean;
};

type PageProps = {
    types: TaxonomyItem[];
    categories: TaxonomyItem[];
};

type TaxonomyKind = 'types' | 'categories';

function AddItemForm({ kind }: { kind: TaxonomyKind }) {
    const form = useForm<{ name: string }>({ name: '' });

    const label = kind === 'types' ? 'document type' : 'document category';

    return (
        <form
            className="mb-5 flex flex-col gap-3 sm:flex-row"
            onSubmit={(event) => {
                event.preventDefault();

                form.post(`/documents/taxonomy/${kind}`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <div className="min-w-0 flex-1">
                <input
                    className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    placeholder={`Enter ${label} name`}
                    maxLength={100}
                    required
                />

                {form.errors.name && (
                    <p className="mt-1 text-sm text-destructive">
                        {form.errors.name}
                    </p>
                )}
            </div>

            <button
                type="submit"
                disabled={form.processing || !form.data.name.trim()}
                className="rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover disabled:opacity-50"
            >
                {form.processing
                    ? 'Adding...'
                    : `Add ${kind === 'types' ? 'type' : 'category'}`}
            </button>
        </form>
    );
}

function TaxonomyRow({
    item,
    kind,
}: {
    item: TaxonomyItem;
    kind: TaxonomyKind;
}) {
    const form = useForm<{ name: string; is_active: boolean }>({
        name: item.name,
        is_active: item.is_active,
    });

    return (
        <form
            className="grid grid-cols-1 items-center gap-3 border-t border-border py-3 md:grid-cols-[minmax(0,1fr)_auto_auto]"
            onSubmit={(event) => {
                event.preventDefault();

                form.put(`/documents/taxonomy/${kind}/${item.id}`, {
                    preserveScroll: true,
                });
            }}
        >
            <div>
                <input
                    className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={100}
                    required
                    aria-label={`${item.name} name`}
                />

                {form.errors.name && (
                    <p className="mt-1 text-sm text-destructive">
                        {form.errors.name}
                    </p>
                )}

                <p className="mt-1 text-xs text-muted-foreground">
                    Key: {item.slug}
                </p>
            </div>

            <label className="flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={form.data.is_active}
                    onChange={(event) =>
                        form.setData('is_active', event.target.checked)
                    }
                />
                Active
            </label>

            <button
                type="submit"
                disabled={form.processing || !form.data.name.trim()}
                className="rounded-xl border border-border px-4 py-2.5 text-sm font-semibold hover:bg-muted disabled:opacity-50"
            >
                {form.processing ? 'Saving...' : 'Save'}
            </button>
        </form>
    );
}

function TaxonomySection({
    title,
    kind,
    items,
}: {
    title: string;
    kind: TaxonomyKind;
    items: TaxonomyItem[];
}) {
    return (
        <section className="rounded-2xl border border-border bg-card p-5">
            <h2 className="mb-1 text-lg font-semibold text-foreground">
                {title}
            </h2>

            <p className="mb-4 text-sm text-muted-foreground">
                Add entries or edit their names. Inactive entries are hidden
                from new uploads.
            </p>

            <AddItemForm kind={kind} />

            {items.length === 0 ? (
                <p className="py-4 text-sm text-muted-foreground">
                    No {kind} have been added yet.
                </p>
            ) : (
                items.map((item) => (
                    <TaxonomyRow
                        key={item.id}
                        item={item}
                        kind={kind}
                    />
                ))
            )}
        </section>
    );
}

export default function DocumentTaxonomy() {
    const { types, categories } = usePage().props as unknown as PageProps;

    return (
        <AccessShell
            title="Document Types & Categories"
            description="Manage the document type and category options used by the document library."
        >
            <div className="mb-5">
                <a
                    href="/documents"
                    className="text-sm font-semibold text-primary underline"
                >
                    ← Back to documents
                </a>
            </div>

            <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                <TaxonomySection
                    title="Document Types"
                    kind="types"
                    items={types}
                />

                <TaxonomySection
                    title="Document Categories"
                    kind="categories"
                    items={categories}
                />
            </div>
        </AccessShell>
    );
}
