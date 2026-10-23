import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { IconPlus } from '../../components/ui/icons';
import { humanize } from '../../lib/projects';

type PageProps = {
    types: string[];
    categories: string[];
    owners: { id: number; name: string }[];
    filters: { type: string; category: string; owner: string };
    can: { upload: boolean; update: boolean; delete: boolean; download: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

const columns: YajraColumn[] = [
    { data: 'title', title: 'Document' },
    { data: 'file', title: 'File', orderable: false, searchable: false },
    { data: 'document_type', title: 'Type', searchable: false },
    { data: 'category', title: 'Category', searchable: false },
    { data: 'owner', title: 'Owner', orderable: false, searchable: false },
    { data: 'created_at', title: 'Uploaded', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false },
];

export default function DocumentsIndex() {
    const { types, categories, owners, filters, can } = usePage().props as unknown as PageProps;

    const [type, setType] = useState(filters.type);
    const [category, setCategory] = useState(filters.category);
    const [owner, setOwner] = useState(filters.owner);
    const [reloadKey, setReloadKey] = useState(0);
    const [uploadOpen, setUploadOpen] = useState(false);
    const [editId, setEditId] = useState<string | null>(null);

    const upload = useForm<{
        title: string;
        description: string;
        document_type: string;
        category: string;
        owner_id: string;
        tags: string;
        file: File | null;
    }>({
        title: '',
        description: '',
        document_type: types[0] ?? 'other',
        category: categories[0] ?? 'General',
        owner_id: '',
        tags: '',
        file: null,
    });

    const edit = useForm({
        title: '',
        description: '',
        document_type: 'other',
        category: 'General',
        owner_id: '',
    });

    function onAction(action: string, data: DOMStringMap) {
        if (action === 'edit' && data.id) {
            edit.setData({
                title: data.title ?? '',
                description: data.description ?? '',
                document_type: data.type ?? 'other',
                category: data.category ?? 'General',
                owner_id: data.owner ?? '',
            });
            setEditId(data.id);
        }

        if (action === 'delete' && data.id && window.confirm('Archive this document? The file is retained.')) {
            router.delete(`/documents/${data.id}`, {
                preserveScroll: true,
                onSuccess: () => setReloadKey((n) => n + 1),
            });
        }
    }

    return (
        <AccessShell title="Documents" description="Central library of business documents. Files are private and downloads are authorized.">
            {/* Filters + upload button */}
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-3">
                    <select aria-label="Type" className={filterClass} value={type} onChange={(e) => setType(e.target.value)}>
                        <option value="">Type: All</option>
                        {types.map((item) => (
                            <option key={item} value={item}>
                                {humanize(item)}
                            </option>
                        ))}
                    </select>

                    <select aria-label="Category" className={filterClass} value={category} onChange={(e) => setCategory(e.target.value)}>
                        <option value="">Category: All</option>
                        {categories.map((item) => (
                            <option key={item} value={item}>
                                {item}
                            </option>
                        ))}
                    </select>

                    {can.update && (
                        <select aria-label="Owner" className={filterClass} value={owner} onChange={(e) => setOwner(e.target.value)}>
                            <option value="">Owner: All</option>
                            {owners.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    )}
                </div>

                {can.upload && (
                    <button
                        type="button"
                        onClick={() => setUploadOpen(true)}
                        className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                    >
                        <IconPlus className="size-4" />
                        Upload document
                    </button>
                )}
            </div>

            {/* Table */}
            <YajraTable
                ajaxUrl="/documents/data"
                columns={columns}
                order={null}
                params={{ type, category, owner }}
                reloadKey={reloadKey}
                onAction={onAction}
                emptyMessage="No documents to show."
                searchPlaceholder="Search by title or file name"
            />

            {/* Edit dialog */}
            {editId && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/50 p-4"
                    onMouseDown={(e) => {
                        if (e.target === e.currentTarget) setEditId(null);
                    }}
                >
                    <section role="dialog" aria-modal="true" className="my-auto w-full max-w-2xl rounded-2xl border border-border bg-card p-6 shadow-xl">
                        <h2 className="mb-4 text-xl font-semibold text-foreground">Edit document</h2>

                        <form
                            className="grid grid-cols-1 gap-4 md:grid-cols-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                edit.put(`/documents/${editId}`, {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        setEditId(null);
                                        setReloadKey((n) => n + 1);
                                    },
                                });
                            }}
                        >
                            <label className="space-y-1.5 text-sm font-medium md:col-span-2">
                                Title *
                                <input className={filterClass + ' block w-full'} value={edit.data.title} onChange={(e) => edit.setData('title', e.target.value)} required />
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Type
                                <select className={filterClass + ' block w-full'} value={edit.data.document_type} onChange={(e) => edit.setData('document_type', e.target.value)}>
                                    {types.map((item) => (
                                        <option key={item} value={item}>
                                            {humanize(item)}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Category
                                <select className={filterClass + ' block w-full'} value={edit.data.category} onChange={(e) => edit.setData('category', e.target.value)}>
                                    {categories.map((item) => (
                                        <option key={item} value={item}>
                                            {item}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium md:col-span-2">
                                Owner
                                <select className={filterClass + ' block w-full'} value={edit.data.owner_id} onChange={(e) => edit.setData('owner_id', e.target.value)} required>
                                    {owners.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium md:col-span-2">
                                Description
                                <textarea className={filterClass + ' block w-full'} rows={3} value={edit.data.description} onChange={(e) => edit.setData('description', e.target.value)} />
                            </label>

                            {Object.values(edit.errors).length > 0 && (
                                <p className="text-sm text-destructive md:col-span-2">{Object.values(edit.errors).join(' ')}</p>
                            )}

                            <div className="flex justify-end gap-3 md:col-span-2">
                                <button type="button" onClick={() => setEditId(null)} className="rounded-xl border border-border px-4 py-2.5 text-sm font-semibold hover:bg-muted">
                                    Cancel
                                </button>
                                <button type="submit" disabled={edit.processing} className="rounded-xl bg-brand-teal px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover disabled:opacity-50">
                                    {edit.processing ? 'Saving...' : 'Save changes'}
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            )}

            {/* Upload dialog */}
            {can.upload && uploadOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/50 p-4"
                    onMouseDown={(e) => {
                        if (e.target === e.currentTarget) setUploadOpen(false);
                    }}
                >
                    <section
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="upload-document-title"
                        className="my-auto w-full max-w-3xl rounded-2xl border border-border bg-card p-6 shadow-xl"
                    >
                        <div className="mb-5 flex items-start justify-between gap-4">
                            <div>
                                <h2 id="upload-document-title" className="text-xl font-semibold text-foreground">
                                    Upload Document
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">Enter the document details and select a file to upload.</p>
                            </div>
                            <button type="button" onClick={() => setUploadOpen(false)} className="rounded-lg px-3 py-1 text-sm text-muted-foreground hover:bg-muted">
                                Cancel
                            </button>
                        </div>

                        <form
                            className="grid grid-cols-1 gap-4 md:grid-cols-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                upload.post('/documents', {
                                    forceFormData: true,
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        upload.reset();
                                        setUploadOpen(false);
                                        setReloadKey((n) => n + 1);
                                    },
                                });
                            }}
                        >
                            <label className="space-y-1.5 text-sm font-medium">
                                Document Title *
                                <input
                                    className={filterClass + ' block w-full'}
                                    placeholder="Enter document title"
                                    value={upload.data.title}
                                    onChange={(e) => upload.setData('title', e.target.value)}
                                    required
                                />
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Document Type
                                <select className={filterClass + ' block w-full'} value={upload.data.document_type} onChange={(e) => upload.setData('document_type', e.target.value)}>
                                    {types.map((item) => (
                                        <option key={item} value={item}>
                                            {humanize(item)}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Category
                                <select className={filterClass + ' block w-full'} value={upload.data.category} onChange={(e) => upload.setData('category', e.target.value)}>
                                    {categories.map((item) => (
                                        <option key={item} value={item}>
                                            {item}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            {can.update && (
                                <label className="space-y-1.5 text-sm font-medium">
                                    Owner
                                    <select className={filterClass + ' block w-full'} value={upload.data.owner_id} onChange={(e) => upload.setData('owner_id', e.target.value)}>
                                        <option value="">Owner: me</option>
                                        {owners.map((item) => (
                                            <option key={item.id} value={item.id}>
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}

                            <label className="space-y-1.5 text-sm font-medium">
                                Tags
                                <input
                                    className={filterClass + ' block w-full'}
                                    placeholder="Separate tags with commas"
                                    value={upload.data.tags}
                                    onChange={(e) => upload.setData('tags', e.target.value)}
                                />
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Select File *
                                <input
                                    className={filterClass + ' block w-full'}
                                    type="file"
                                    accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.ppt,.pptx,.txt,.rtf,.odt,.ods,.odp,.jpg,.jpeg,.png,.gif,.webp,.svg"
                                    onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                    required
                                />
                                <span className="block text-xs font-normal text-muted-foreground">Maximum file size: 20 MB.</span>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium md:col-span-2">
                                Description
                                <textarea
                                    className={filterClass + ' block w-full'}
                                    rows={3}
                                    placeholder="Enter an optional description"
                                    value={upload.data.description}
                                    onChange={(e) => upload.setData('description', e.target.value)}
                                />
                            </label>

                            {Object.values(upload.errors).length > 0 && (
                                <p className="text-sm text-destructive md:col-span-2">{Object.values(upload.errors).join(' ')}</p>
                            )}

                            <div className="flex justify-end gap-3 md:col-span-2">
                                <button type="button" onClick={() => setUploadOpen(false)} className="rounded-xl border border-border px-4 py-2.5 text-sm font-semibold hover:bg-muted">
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={upload.processing}
                                    className="rounded-xl bg-brand-teal px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover disabled:opacity-50"
                                >
                                    {upload.processing ? 'Uploading...' : 'Save Document'}
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            )}
        </AccessShell>
    );
}