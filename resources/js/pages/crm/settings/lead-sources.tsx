
import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';

import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import AppLayout from '../../../layouts/app-layout';

type LeadSource = {
    id: number;
    name: string;
    is_active: boolean;
    leads_count: number;
};

type Props = {
    sources: LeadSource[];
    canManage: boolean;
};

const BASE_URL = '/crm/leads/resources';

export default function LeadSources({ sources, canManage }: Props) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const [sourceToDeactivate, setSourceToDeactivate] =
        useState<LeadSource | null>(null);
    const [statusProcessing, setStatusProcessing] = useState(false);

    const createForm = useForm({
        name: '',
    });

    const editForm = useForm({
        name: '',
    });

    function createSource(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        createForm.post(BASE_URL, {
            preserveScroll: true,
            onSuccess: () => createForm.reset(),
        });
    }

    function startEditing(source: LeadSource) {
        setEditingId(source.id);
        editForm.setData('name', source.name);
        editForm.clearErrors();
    }

    function cancelEditing() {
        setEditingId(null);
        editForm.reset();
        editForm.clearErrors();
    }

    function updateSource(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (editingId === null) {
            return;
        }

        editForm.put(`${BASE_URL}/${editingId}`, {
            preserveScroll: true,
            onSuccess: () => {
                cancelEditing();
            },
        });
    }

    function toggleStatus(source: LeadSource) {
        if (source.is_active) {
            setSourceToDeactivate(source);
            return;
        }

        setStatusProcessing(true);

        router.patch(
            `${BASE_URL}/${source.id}/status`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setStatusProcessing(false),
            },
        );
    }

    function confirmDeactivate() {
        if (!sourceToDeactivate || statusProcessing) {
            return;
        }

        setStatusProcessing(true);

        router.patch(
            `${BASE_URL}/${sourceToDeactivate.id}/status`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setSourceToDeactivate(null),
                onFinish: () => setStatusProcessing(false),
            },
        );
    }

    return (
        <>
            <Head title="Manage Lead Sources" />

            <PageHeader
                breadcrumbs={[
                    { label: 'CRM' },
                    { label: 'Leads', href: '/crm/leads' },
                    { label: 'Manage Sources' },
                ]}
                title="Manage Lead Sources"
                description="Create, edit, activate, and deactivate the channels through which your business receives leads."
            />

            <FlashMessage />

            <div className="space-y-6">
                {/* Lead source list */}
                <section className="overflow-hidden rounded-xl border border-border bg-card">
                    <div className="border-b border-border px-5 py-4">
                        <h2 className="font-semibold text-foreground">
                            All Lead Sources
                        </h2>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage your available lead acquisition channels.
                        </p>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-border text-sm">
                            <thead className="bg-background text-left text-muted-foreground">
                                <tr>
                                    <th className="px-5 py-3 font-medium">
                                        Source Name
                                    </th>

                                    <th className="px-5 py-3 font-medium">
                                        Total Leads
                                    </th>

                                    <th className="px-5 py-3 font-medium">
                                        Status
                                    </th>

                                    {canManage && (
                                        <th className="px-5 py-3 text-right font-medium">
                                            Actions
                                        </th>
                                    )}
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-border">
                                {sources.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={canManage ? 4 : 3}
                                            className="px-5 py-8 text-center text-muted-foreground"
                                        >
                                            No lead sources found. Add your first source below.
                                        </td>
                                    </tr>
                                )}

                                {sources.map((source) => (
                                    <tr key={source.id}>
                                        <td className="px-5 py-4 font-medium text-foreground">
                                            {source.name}
                                        </td>

                                        <td className="px-5 py-4">
                                            {source.leads_count}
                                        </td>

                                        <td className="px-5 py-4">
                                            <span
                                                className={
                                                    source.is_active
                                                        ? 'rounded-full bg-green-100 px-3 py-1 text-xs font-medium text-green-700'
                                                        : 'rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-600'
                                                }
                                            >
                                                {source.is_active ? 'Active' : 'Inactive'}
                                            </span>
                                        </td>

                                        {canManage && (
                                            <td className="px-5 py-4">
                                                <div className="flex justify-end gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={() => startEditing(source)}
                                                        className="rounded-lg border border-input bg-card px-4 py-2 text-sm font-semibold text-foreground hover:bg-secondary"
                                                    >
                                                        Edit
                                                    </button>

                                                    <button
                                                        type="button"
                                                        onClick={() => toggleStatus(source)}
                                                        disabled={statusProcessing}
                                                        className="rounded-lg border border-input bg-card px-4 py-2 text-sm font-semibold text-foreground hover:bg-secondary disabled:cursor-not-allowed disabled:opacity-50"
                                                    >
                                                        {source.is_active
                                                            ? 'Deactivate'
                                                            : 'Activate'}
                                                    </button>
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {/* Create source */}
                {canManage && (
                    <section className="rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 font-semibold text-foreground">
                            Add New Lead Source
                        </h2>

                        <form onSubmit={createSource} className="space-y-4">
                            <FormField
                                label="Source Name"
                                htmlFor="new_source_name"
                                required
                                error={createForm.errors.name}
                            >
                                <Input
                                    id="new_source_name"
                                    placeholder="e.g. Website, Referral, Facebook"
                                    value={createForm.data.name}
                                    onChange={(event) =>
                                        createForm.setData('name', event.target.value)
                                    }
                                />
                            </FormField>

                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    loading={createForm.processing}
                                >
                                    Create Source
                                </Button>
                            </div>
                        </form>
                    </section>
                )}

                {/* Edit source */}
                {canManage && editingId !== null && (
                    <section className="rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 font-semibold text-foreground">
                            Edit Lead Source
                        </h2>

                        <form onSubmit={updateSource} className="space-y-4">
                            <FormField
                                label="Source Name"
                                htmlFor="edit_source_name"
                                required
                                error={editForm.errors.name}
                            >
                                <Input
                                    id="edit_source_name"
                                    value={editForm.data.name}
                                    onChange={(event) =>
                                        editForm.setData('name', event.target.value)
                                    }
                                />
                            </FormField>

                            <div className="flex justify-end gap-2">
                                <button
                                    type="button"
                                    onClick={cancelEditing}
                                    className="rounded-lg border border-input bg-card px-4 py-2 text-sm font-semibold text-foreground hover:bg-secondary"
                                >
                                    Cancel
                                </button>

                                <Button
                                    type="submit"
                                    loading={editForm.processing}
                                >
                                    Save Changes
                                </Button>
                            </div>
                        </form>
                    </section>
                )}
            </div>

            {/* Small deactivate confirmation modal */}
            {sourceToDeactivate && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
                    role="presentation"
                >
                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="deactivate-title"
                        className="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl"
                    >
                        <h2
                            id="deactivate-title"
                            className="text-lg font-bold text-slate-900"
                        >
                            Deactivate {sourceToDeactivate.name}?
                        </h2>

                        <p className="mt-2 text-sm leading-6 text-slate-500">
                            This lead source will no longer be available when
                            creating new leads. Existing leads will not be
                            deleted, and you can activate this source again
                            at any time.
                        </p>

                        <div className="mt-5 flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setSourceToDeactivate(null)}
                                disabled={statusProcessing}
                                className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                            >
                                Cancel
                            </button>

                            <button
                                type="button"
                                onClick={confirmDeactivate}
                                disabled={statusProcessing}
                                className="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {statusProcessing ? 'Deactivating...' : 'Deactivate'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}

LeadSources.layout = (page: ReactNode) => (
    <AppLayout>{page}</AppLayout>
);
