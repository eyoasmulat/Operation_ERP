import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import { dangerButton, inputClass, linkButton } from '../../../components/access/ui';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { IconPlus } from '../../../components/ui/icons';

type RolesPageProps = {
    can: { create: boolean; update: boolean };
    errors: Record<string, string>;
};

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'name', title: 'Role' },
    { data: 'data_scope_label', title: 'Reach', searchable: false },
    { data: 'permissions_count', title: 'Permissions', searchable: false },
    { data: 'users_count', title: 'People', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function RolesIndex() {
    const { can, errors } = usePage<RolesPageProps>().props;
    const [duplicating, setDuplicating] = useState<{ id: string; name: string } | null>(null);
    const [copyName, setCopyName] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    function onAction(action: string, data: DOMStringMap) {
        if (action === 'duplicate' && data.id) {
            setDuplicating({ id: data.id, name: data.name ?? '' });
            setCopyName(`${data.name ?? ''} copy`);
        }
    }

    function close() {
        setDuplicating(null);
        setCopyName('');
    }

    function duplicate() {
        if (!duplicating) {
            return;
        }

        router.post(
            `/access/roles/${duplicating.id}/duplicate`,
            { name: copyName },
            {
                preserveScroll: true,
                onSuccess: () => {
                    close();
                    setReloadKey((key) => key + 1);
                },
            },
        );
    }

    return (
        <AccessShell
            title="Roles & Permissions"
            description="Roles are configuration, not code. Create the roles your company needs, choose what each one can do, and assign them to people."
        >
            {can.create && (
                <div className="flex justify-end">
                    <Link
                        href="/access/roles/create"
                        className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                    >
                        <IconPlus className="size-4" />
                        New role
                    </Link>
                </div>
            )}

            <YajraTable
                ajaxUrl="/access/roles/data"
                columns={columns}
                emptyMessage="No roles yet."
                searchPlaceholder="Search roles…"
                reloadKey={reloadKey}
                onAction={onAction}
            />

            {duplicating && (
                <div
                    className="fixed inset-0 z-50 grid place-items-center bg-slate-900/40 p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-label={`Duplicate ${duplicating.name}`}
                    onKeyDown={(event) => event.key === 'Escape' && close()}
                >
                    <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                        <h2 className="text-base font-semibold text-slate-900">Duplicate “{duplicating.name}”</h2>
                        <p className="mt-1 text-sm text-slate-600">The copy keeps the same permissions and reach. Give it a new name.</p>
                        <input
                            autoFocus
                            aria-label={`Name for the copy of ${duplicating.name}`}
                            className={`${inputClass} mt-4`}
                            value={copyName}
                            onChange={(event) => setCopyName(event.target.value)}
                            onKeyDown={(event) => event.key === 'Enter' && duplicate()}
                            placeholder="Name for the copy"
                        />
                        {errors.name && (
                            <p role="alert" className="mt-1 text-sm text-red-600">
                                {errors.name}
                            </p>
                        )}
                        <div className="mt-5 flex items-center justify-end gap-4">
                            <button type="button" className={dangerButton} onClick={close}>
                                Cancel
                            </button>
                            <button type="button" className={linkButton} onClick={duplicate}>
                                Save
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AccessShell>
    );
}
