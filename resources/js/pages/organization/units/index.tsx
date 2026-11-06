import { Link, router, usePage } from '@inertiajs/react';
import { Archive, ArchiveRestore, ExternalLink, Pencil, Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import RowActionMenu from '@/components/common/row-action-menu';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import UnitFormModal from '@/components/organization/unit-form-modal';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/shadcn/alert-dialog';
import { Button } from '@/components/shadcn/button';
import { DropdownMenuItem, DropdownMenuSeparator } from '@/components/shadcn/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

type UnitsPageProps = {
    types: { key: string; label: string }[];
    can: { create: boolean; update: boolean; deactivate: boolean; manageTypes: boolean };
};

type RowMenu = { id: number; name: string; canEdit: boolean; canToggle: boolean; isActive: boolean; rect: DOMRect };

const ALL = '__all__';

const STATUSES = [
    { value: 'active', label: 'Active' },
    { value: 'scheduled', label: 'Scheduled' },
    { value: 'ended', label: 'Ended' },
    { value: 'inactive', label: 'Inactive' },
];

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'name', title: 'Unit' },
    { data: 'code', title: 'Code' },
    { data: 'type_label', title: 'Type', searchable: false },
    { data: 'lead', title: 'Lead', searchable: false },
    { data: 'runs', title: 'Runs', orderable: false, searchable: false },
    { data: 'parent', title: 'Parent' },
    { data: 'members_count', title: 'People', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-16' },
];

export default function UnitsIndex() {
    const { types, can } = usePage<UnitsPageProps>().props;
    const [type, setType] = useState('');
    const [status, setStatus] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    const [menu, setMenu] = useState<RowMenu | null>(null);
    const [form, setForm] = useState<{ mode: 'create' | 'edit'; id: number | null } | null>(null);
    const [deactivateTarget, setDeactivateTarget] = useState<{ id: number; name: string } | null>(null);

    function onAction(action: string, data: DOMStringMap, element: HTMLElement) {
        if (action !== 'row-menu') {
            return;
        }

        setMenu({
            id: Number(data.id),
            name: data.name ?? '',
            canEdit: data.canEdit === '1',
            canToggle: data.canToggle === '1',
            isActive: data.isActive === '1',
            rect: element.getBoundingClientRect(),
        });
    }

    function reload() {
        setReloadKey((key) => key + 1);
    }

    function confirmDeactivate() {
        if (!deactivateTarget) {
            return;
        }

        router.post(`/organization/units/${deactivateTarget.id}/deactivate`, {}, { preserveScroll: true, onSuccess: reload });
        setDeactivateTarget(null);
    }

    return (
        <AccessShell
            title="Organizational Units"
            description="Departments, teams, projects and temporary working groups, and how they fit together."
            actions={
                <>
                    <Button variant="outline" asChild>
                        <Link href="/organization/types">
                            <Tags /> Unit types
                        </Link>
                    </Button>
                    {can.create && (
                        <Button onClick={() => setForm({ mode: 'create', id: null })}>
                            <Plus /> Add unit
                        </Button>
                    )}
                </>
            }
        >
            <div className="filter-panel flex flex-wrap items-center gap-3">
                <Select value={type || ALL} onValueChange={(value) => setType(value === ALL ? '' : value)}>
                    <SelectTrigger size="sm" aria-label="Type" className="w-auto min-w-40 bg-(--ait-card-header-well)">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>Type: All</SelectItem>
                        {types.map((option) => (
                            <SelectItem key={option.key} value={option.key}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                <Select value={status || ALL} onValueChange={(value) => setStatus(value === ALL ? '' : value)}>
                    <SelectTrigger size="sm" aria-label="Status" className="w-auto min-w-40 bg-(--ait-card-header-well)">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>Status: All</SelectItem>
                        {STATUSES.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            {/* order={null}: keep the server's hierarchy order until the user picks a column to sort by. */}
            <YajraTable
                ajaxUrl="/organization/units/data"
                columns={columns}
                order={null}
                pageLength={25}
                params={{ type, status }}
                reloadKey={reloadKey}
                onAction={onAction}
                emptyMessage="No units yet."
                searchPlaceholder="Search by unit name, code or parent"
            />

            {menu && (
                <RowActionMenu rect={menu.rect} onClose={() => setMenu(null)}>
                    <DropdownMenuItem onSelect={() => router.visit(`/organization/units/${menu.id}/edit`)}>
                        <ExternalLink /> Open unit
                    </DropdownMenuItem>
                    {menu.canEdit && (
                        <DropdownMenuItem onSelect={() => setForm({ mode: 'edit', id: menu.id })}>
                            <Pencil /> Edit details
                        </DropdownMenuItem>
                    )}
                    {menu.canToggle && <DropdownMenuSeparator />}
                    {menu.canToggle && menu.isActive && (
                        <DropdownMenuItem onSelect={() => setDeactivateTarget({ id: menu.id, name: menu.name })}>
                            <Archive /> Deactivate
                        </DropdownMenuItem>
                    )}
                    {menu.canToggle && !menu.isActive && (
                        <DropdownMenuItem onSelect={() => router.post(`/organization/units/${menu.id}/activate`, {}, { preserveScroll: true, onSuccess: reload })}>
                            <ArchiveRestore /> Activate
                        </DropdownMenuItem>
                    )}
                </RowActionMenu>
            )}

            <UnitFormModal
                open={form !== null}
                onOpenChange={(open) => !open && setForm(null)}
                mode={form?.mode ?? 'create'}
                unitId={form?.id}
                onSaved={reload}
            />

            <AlertDialog open={deactivateTarget !== null} onOpenChange={(open) => !open && setDeactivateTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Deactivate {deactivateTarget?.name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            The unit no longer gives its members access to anything. Nothing is deleted, and you can activate it again at any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={confirmDeactivate}>Deactivate</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
