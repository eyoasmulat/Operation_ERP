
import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { IconPlus } from '../../components/ui/icons';

type DocumentTypeOption = {
    id: number;
    name: string;
    slug: string;
    is_active?: boolean;
};

type DocumentCategoryOption = {
    id: number;
    name: string;
    slug: string;
    is_active?: boolean;
};

type PageProps = {
    types: DocumentTypeOption[];
    categories: DocumentCategoryOption[];
    owners: { id: number; name: string }[];
    filters: {
        type: string;
        category: string;
        owner: string;
        archived_only: boolean;
    };
    can: {
        upload: boolean;
        update: boolean;
        delete: boolean;
        download: boolean;
    };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

const primaryButtonClass =
    'inline-flex h-10 shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-brand-teal px-4 text-sm font-semibold text-white transition-colors hover:bg-brand-teal-hover disabled:cursor-not-allowed disabled:opacity-50';

const secondaryButtonClass =
    'inline-flex h-10 shrink-0 items-center justify-center whitespace-nowrap rounded-xl border border-border bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted';

const columns: YajraColumn[] = [
    { data: 'title', title: 'Document' },
    {
        data: 'file',
        title: 'File',
        orderable: false,
        searchable: false,
    },
    {
        data: 'document_type',
        title: 'Type',
        searchable: false,
    },
    {
        data: 'category',
        title: 'Category',
        searchable: false,
    },
    {
        data: 'owner',
        title: 'Owner',
        orderable: false,
        searchable: false,
    },
    {
        data: 'created_at',
        title: 'Uploaded',
        searchable: false,
    },
    {
        data: 'actions',
        title: '',
        orderable: false,
        searchable: false,
    },
];

export default function DocumentsIndex() {
    const { types, categories, owners, filters, can } =
        usePage().props as unknown as PageProps;

    const [type, setType] = useState(filters.type ?? '');
    const [category, setCategory] = useState(filters.category ?? '');
    const [owner, setOwner] = useState(filters.owner ?? '');
    const [archivedOnly, setArchivedOnly] = useState(
        filters.archived_only ?? false,
    );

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
        document_type: types[0]?.slug ?? 'other',
        category: categories[0]?.name ?? 'General',
        owner_id: '',
        tags: '',
        file: null,
    });

    const edit = useForm<{
        title: string;
        description: string;
        document_type: string;
        category: string;
        owner_id: string;
    }>({
        title: '',
        description: '',
        document_type: types[0]?.slug ?? 'other',
        category: categories[0]?.name ?? 'General',
        owner_id: '',
    });

    function closeUpload() {
        setUploadOpen(false);
        upload.clearErrors();
    }

    function closeEdit() {
        setEditId(null);
        edit.clearErrors();
    }

    function onAction(action: string, data: DOMStringMap) {
        if (action === 'edit' && data.id && can.update) {
            edit.clearErrors();

            edit.setData({
                title: data.title ?? '',
                description: data.description ?? '',
                document_type: data.type ?? types[0]?.slug ?? 'other',
                category: data.category ?? categories[0]?.name ?? 'General',
                owner_id: data.owner ?? '',
            });

            setEditId(data.id);
        }

        if (
            action === 'delete' &&
            data.id &&
            can.delete &&
            window.confirm('Archive this document? The file is retained.')
        ) {
            router.delete(`/documents/${data.id}`, {
                preserveScroll: true,
                onSuccess: () => setReloadKey((n) => n + 1),
            });
        }
    }

    return (
        <AccessShell
            title="Documents"
            description="Central library of business documents. Files are private and downloads are authorized."
        >
            <div className="space-y-4">
                {/* Filters on the left and actions fixed to the right */}
                <div className="flex w-full flex-wrap items-center justify-between gap-3">
                    <div className="flex min-w-0 flex-wrap items-center gap-2">
                        <select
                            aria-label="Filter by document type"
                            className={filterClass}
                            value={type}
                            onChange={(e) => setType(e.target.value)}
                        >
                            <option value="">Type: All</option>
                            {types.map((item) => (
                                <option key={item.id} value={item.slug}>
                                    {item.name}
                                </option>
                            ))}
                        </select>

                        <select
                            aria-label="Filter by category"
                            className={filterClass}
                            value={category}
                            onChange={(e) => setCategory(e.target.value)}
                        >
                            <option value="">Category: All</option>
                            {categories.map((item) => (
                                <option key={item.id} value={item.name}>
                                    {item.name}
                                </option>
                            ))}
                        </select>

                        {can.update && (
                            <select
                                aria-label="Filter by owner"
                                className={filterClass}
                                value={owner}
                                onChange={(e) => setOwner(e.target.value)}
                            >
                                <option value="">Owner: All</option>
                                {owners.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        )}

                        <label className="inline-flex cursor-pointer items-center gap-2 whitespace-nowrap text-sm text-slate-700">
                            <input
                                type="checkbox"
                                checked={archivedOnly}
                                onChange={(e) =>
                                    setArchivedOnly(e.target.checked)
                                }
                                className="size-4 rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                            />
                            <span>Archived only</span>
                        </label>
                    </div>

                    {/* Keep both action buttons at the far right */}
                    <div className="ml-auto flex shrink-0 flex-wrap items-center justify-end gap-2">
                        {can.update && (
                            <a
                                href="/documents/taxonomy"
                                className={secondaryButtonClass}
                            >
                                Manage types &amp; categories
                            </a>
                        )}

                        {can.upload && !archivedOnly && (
                            <button
                                type="button"
                                onClick={() => setUploadOpen(true)}
                                className={primaryButtonClass}
                            >
                                <IconPlus className="size-4" />
                                Upload document
                            </button>
                        )}
                    </div>
                </div>

                {/* Documents table */}
                <YajraTable
                    ajaxUrl="/documents/data"
                    columns={columns}
                    order={null}
                    params={{
                        type,
                        category,
                        owner,
                        archived_only: archivedOnly ? '1' : '0',
                    }}
                    reloadKey={reloadKey}
                    onAction={onAction}
                    emptyMessage={
                        archivedOnly
                            ? 'No archived documents found.'
                            : 'No documents to show.'
                    }
                    searchPlaceholder="Search by title or file name"
                />
            </div>

            {/* Edit document dialog */}
            {editId && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/50 p-4"
                    onMouseDown={(e) => {
                        if (e.target === e.currentTarget) {
                            closeEdit();
                        }
                    }}
                >
                    <section
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="edit-document-title"
                        className="my-auto w-full max-w-2xl rounded-2xl border border-border bg-card p-6 shadow-xl"
                    >
                        <h2
                            id="edit-document-title"
                            className="mb-4 text-xl font-semibold text-foreground"
                        >
                            Edit document
                        </h2>

                        <form
                            className="grid grid-cols-1 gap-4 md:grid-cols-2"
                            onSubmit={(e) => {
                                e.preventDefault();

                                edit.put(`/documents/${editId}`, {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        closeEdit();
                                        setReloadKey((n) => n + 1);
                                    },
                                });
                            }}
                        >
                            <label className="space-y-1.5 text-sm font-medium md:col-span-2">
                                Title *
                                <input
                                    className={filterClass + ' block w-full'}
                                    value={edit.data.title}
                                    onChange={(e) =>
                                        edit.setData('title', e.target.value)
                                    }
                                    required
                                />
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Type
                                <select
                                    className={filterClass + ' block w-full'}
                                    value={edit.data.document_type}
                                    onChange={(e) =>
                                        edit.setData(
                                            'document_type',
                                            e.target.value,
                                        )
                                    }
                                    required
                                >
                                    {types.map((item) => (
                                        <option key={item.id} value={item.slug}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Category
                                <select
                                    className={filterClass + ' block w-full'}
                                    value={edit.data.category}
                                    onChange={(e) =>
                                        edit.setData('category', e.target.value)
                                    }
                                    required
                                >
                                    {categories.map((item) => (
                                        <option key={item.id} value={item.name}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium md:col-span-2">
                                Owner
                                <select
                                    className={filterClass + ' block w-full'}
                                    value={edit.data.owner_id}
                                    onChange={(e) =>
                                        edit.setData('owner_id', e.target.value)
                                    }
                                    required
                                >
                                    {owners.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium md:col-span-2">
                                Description
                                <textarea
                                    className={filterClass + ' block w-full'}
                                    rows={3}
                                    value={edit.data.description}
                                    onChange={(e) =>
                                        edit.setData(
                                            'description',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>

                            {Object.values(edit.errors).length > 0 && (
                                <p className="text-sm text-destructive md:col-span-2">
                                    {Object.values(edit.errors).join(' ')}
                                </p>
                            )}

                            <div className="flex justify-end gap-3 md:col-span-2">
                                <button
                                    type="button"
                                    onClick={closeEdit}
                                    className={secondaryButtonClass}
                                >
                                    Cancel
                                </button>

                                <button
                                    type="submit"
                                    disabled={edit.processing}
                                    className={primaryButtonClass}
                                >
                                    {edit.processing
                                        ? 'Saving...'
                                        : 'Save changes'}
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            )}

            {/* Upload document dialog */}
            {can.upload && uploadOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-900/50 p-4"
                    onMouseDown={(e) => {
                        if (e.target === e.currentTarget) {
                            closeUpload();
                        }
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
                                <h2
                                    id="upload-document-title"
                                    className="text-xl font-semibold text-foreground"
                                >
                                    Upload Document
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Enter the document details and select a
                                    file to upload.
                                </p>
                            </div>

                            <button
                                type="button"
                                onClick={closeUpload}
                                className="rounded-lg px-3 py-1 text-sm text-muted-foreground hover:bg-muted"
                            >
                                Close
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
                                        closeUpload();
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
                                    onChange={(e) =>
                                        upload.setData('title', e.target.value)
                                    }
                                    required
                                />
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Document Type
                                <select
                                    className={filterClass + ' block w-full'}
                                    value={upload.data.document_type}
                                    onChange={(e) =>
                                        upload.setData(
                                            'document_type',
                                            e.target.value,
                                        )
                                    }
                                    required
                                >
                                    {types.map((item) => (
                                        <option key={item.id} value={item.slug}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Category
                                <select
                                    className={filterClass + ' block w-full'}
                                    value={upload.data.category}
                                    onChange={(e) =>
                                        upload.setData(
                                            'category',
                                            e.target.value,
                                        )
                                    }
                                    required
                                >
                                    {categories.map((item) => (
                                        <option key={item.id} value={item.name}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            {can.update && (
                                <label className="space-y-1.5 text-sm font-medium">
                                    Owner
                                    <select
                                        className={filterClass + ' block w-full'}
                                        value={upload.data.owner_id}
                                        onChange={(e) =>
                                            upload.setData(
                                                'owner_id',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">Owner: me</option>
                                        {owners.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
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
                                    onChange={(e) =>
                                        upload.setData('tags', e.target.value)
                                    }
                                />
                            </label>

                            <label className="space-y-1.5 text-sm font-medium">
                                Select File *
                                <input
                                    className={filterClass + ' block w-full'}
                                    type="file"
                                    accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.ppt,.pptx,.txt,.rtf,.odt,.ods,.odp,.jpg,.jpeg,.png,.gif,.webp,.svg"
                                    onChange={(e) =>
                                        upload.setData(
                                            'file',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                    required
                                />
                                <span className="block text-xs font-normal text-muted-foreground">
                                    Maximum file size: 20 MB.
                                </span>
                            </label>

                            <label className="space-y-1.5 text-sm font-medium md:col-span-2">
                                Description
                                <textarea
                                    className={filterClass + ' block w-full'}
                                    rows={3}
                                    placeholder="Enter an optional description"
                                    value={upload.data.description}
                                    onChange={(e) =>
                                        upload.setData(
                                            'description',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>

                            {Object.values(upload.errors).length > 0 && (
                                <p className="text-sm text-destructive md:col-span-2">
                                    {Object.values(upload.errors).join(' ')}
                                </p>
                            )}

                            <div className="flex justify-end gap-3 md:col-span-2">
                                <button
                                    type="button"
                                    onClick={closeUpload}
                                    className={secondaryButtonClass}
                                >
                                    Cancel
                                </button>

                                <button
                                    type="submit"
                                    disabled={upload.processing}
                                    className={primaryButtonClass}
                                >
                                    {upload.processing
                                        ? 'Uploading...'
                                        : 'Save Document'}
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            )}
        </AccessShell>
    );
}
