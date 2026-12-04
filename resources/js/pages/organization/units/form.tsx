import { FormEvent, useMemo, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Archive, ArchiveRestore, ArrowRight, Building2, ChevronRight, Plus, Search } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { toIsoUtc } from '@/components/access/ui';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import UnitFields, { type UnitFormProps, useUnitForm } from '@/components/organization/unit-fields';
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
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/shadcn/card';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/shadcn/tabs';

type Confirm = { title: string; description: string; label: string; run: () => void };

function statusVariant(status: string): 'default' | 'accent' | 'muted' {
    return status === 'active' ? 'default' : status === 'scheduled' || status === 'pending' ? 'accent' : 'muted';
}

function Err({ children }: { children?: string }) {
    return children ? (
        <p role="alert" className="mt-1.5 text-sm text-destructive">
            {children}
        </p>
    ) : null;
}

// Stable module-level constants: the tables read their columns once when they are created.
const peopleColumns: YajraColumn[] = [
    { data: 'full_name', title: 'Name' },
    { data: 'employee_number', title: 'Number' },
    { data: 'unit', title: 'Unit' },
    { data: 'roles', title: 'Roles', orderable: false, searchable: false },
    { data: 'primary', title: 'Primary', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-40' },
];

const roleColumns: YajraColumn[] = [
    { data: 'role', title: 'Role' },
    { data: 'reaches', title: 'Reaches', searchable: false },
    { data: 'expires_at', title: 'Expires', searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'reason', title: 'Reason' },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function UnitForm() {
    const { unit, default_parent_id, parents, types, lead_options, unit_roles, unit_assigned_roles, unit_assigned_roles_by_unit, role_options, members, hidden_members_count, candidates, parent_members, is_unit_lead, can } = usePage<UnitFormProps>().props;

    const [tab, setTab] = useState('details');
    const [addPersonOpen, setAddPersonOpen] = useState(false);
    const [transferOpen, setTransferOpen] = useState(false);
    const [giveRoleOpen, setGiveRoleOpen] = useState(false);
    const [confirm, setConfirm] = useState<Confirm | null>(null);
    const [peopleReload, setPeopleReload] = useState(0);
    const [rolesReload, setRolesReload] = useState(0);
    const [roleSearch, setRoleSearch] = useState('');
    const [editingMember, setEditingMember] = useState<{ id: number; name: string; unitId: number; unitName: string } | null>(null);
    const [movingMember, setMovingMember] = useState<{ id: number; name: string } | null>(null);
    const [editRoleSearch, setEditRoleSearch] = useState('');

    const details = useUnitForm(unit, default_parent_id);
    const member = useForm<{
        employee_profile_id: string;
        primary: boolean;
        role_ids: number[];
    }>({ employee_profile_id: '', primary: false, role_ids: [] });
    const editMemberRoles = useForm<{ role_ids: number[] }>({ role_ids: [] });
    const transferForm = useForm<{ role_ids: number[] }>({ role_ids: [] });
    const unitRole = useForm({ role_id: '', reason: '', include_descendants: false, starts_at: '', expires_at: '' });

    const filteredUnitRoles = useMemo(() => {
        if (!unit_assigned_roles) {
            return [];
        }
        const query = roleSearch.trim().toLowerCase();
        if (!query) {
            return unit_assigned_roles;
        }
        return unit_assigned_roles.filter(
            (r) =>
                r.name.toLowerCase().includes(query) ||
                (r.description && r.description.toLowerCase().includes(query)),
        );
    }, [unit_assigned_roles, roleSearch]);

    const allSelected =
        filteredUnitRoles.length > 0 &&
        filteredUnitRoles.every((r) => member.data.role_ids.includes(r.id));
    const someSelected =
        filteredUnitRoles.some((r) => member.data.role_ids.includes(r.id)) && !allSelected;

    function handleToggleSelectAll() {
        if (allSelected) {
            const filteredIds = new Set(filteredUnitRoles.map((r) => r.id));
            member.setData(
                'role_ids',
                member.data.role_ids.filter((id) => !filteredIds.has(id)),
            );
        } else {
            const newIds = new Set([
                ...member.data.role_ids,
                ...filteredUnitRoles.map((r) => r.id),
            ]);
            member.setData('role_ids', Array.from(newIds));
        }
    }

    const editingUnitRoles = editingMember
        ? unit_assigned_roles_by_unit?.[editingMember.unitId] ?? []
        : [];
    const filteredEditUnitRoles = useMemo(() => {
        const query = editRoleSearch.trim().toLowerCase();
        if (!query) {
            return editingUnitRoles;
        }
        return editingUnitRoles.filter(
            (r) =>
                r.name.toLowerCase().includes(query) ||
                (r.description && r.description.toLowerCase().includes(query)),
        );
    }, [editingUnitRoles, editRoleSearch]);

    const editAllSelected =
        filteredEditUnitRoles.length > 0 &&
        filteredEditUnitRoles.every((r) => editMemberRoles.data.role_ids.includes(r.id));
    const editSomeSelected =
        filteredEditUnitRoles.some((r) => editMemberRoles.data.role_ids.includes(r.id)) && !editAllSelected;

    function handleToggleEditSelectAll() {
        if (editAllSelected) {
            const filteredIds = new Set(filteredEditUnitRoles.map((r) => r.id));
            editMemberRoles.setData(
                'role_ids',
                editMemberRoles.data.role_ids.filter((id) => !filteredIds.has(id)),
            );
        } else {
            const newIds = new Set([
                ...editMemberRoles.data.role_ids,
                ...filteredEditUnitRoles.map((r) => r.id),
            ]);
            editMemberRoles.setData('role_ids', Array.from(newIds));
        }
    }

    function saveMemberRoles(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (editingMember !== null) {
            editMemberRoles.put(`/organization/units/${editingMember.unitId}/members/${editingMember.id}/roles`, {
                preserveScroll: true,
                onSuccess: () => {
                    setEditingMember(null);
                    setEditRoleSearch('');
                    setPeopleReload((key) => key + 1);
                },
            });
        }
    }

    function saveDetails(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit === null) {
            details.post('/organization/units');
        } else {
            details.put(`/organization/units/${unit.id}`, { preserveScroll: true });
        }
    }

    function addMember(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit !== null) {
            member.post(`/organization/units/${unit.id}/members`, {
                preserveScroll: true,
                onSuccess: () => {
                    member.reset();
                    setRoleSearch('');
                    setAddPersonOpen(false);
                    setPeopleReload((key) => key + 1);
                },
            });
        }
    }

    function transferMember(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit !== null && movingMember !== null) {
            transferForm.post(`/organization/units/${unit.id}/members/${movingMember.id}/transfer`, {
                preserveScroll: true,
                onSuccess: () => {
                    transferForm.reset();
                    setMovingMember(null);
                    setTransferOpen(false);
                    setPeopleReload((key) => key + 1);
                },
            });
        }
    }

    function giveRole(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit !== null) {
            unitRole.transform((data) => ({ ...data, starts_at: toIsoUtc(data.starts_at), expires_at: toIsoUtc(data.expires_at) }));
            unitRole.post(`/organization/units/${unit.id}/roles`, {
                preserveScroll: true,
                onSuccess: () => {
                    unitRole.reset();
                    setGiveRoleOpen(false);
                    setRolesReload((key) => key + 1);
                },
            });
        }
    }

    // A new unit made through the full page (the list normally uses a dialog): just the form.
    if (unit === null) {
        return (
            <AccessShell title="New unit" description="Create the unit first; you can add people and roles from its page.">
                <Card>
                    <CardContent>
                        <form onSubmit={saveDetails} noValidate className="space-y-6">
                            <UnitFields form={details} parents={parents} types={types} lead_options={lead_options} disabled={!can.update} idPrefix="page_unit" isUnitLead={is_unit_lead} />
                            <div className="flex gap-2">
                                {can.update && (
                                    <Button type="submit" disabled={details.processing}>
                                        {details.processing ? 'Saving...' : 'Create unit'}
                                    </Button>
                                )}
                                <Button variant="outline" asChild>
                                    <Link href="/organization/units">Cancel</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </AccessShell>
        );
    }

    const typeLabel = types.find((type) => type.key === unit.type)?.label ?? unit.type;
    const parentLabel = parents.find((parent) => parent.id === unit.parent_id)?.label.replace(/^(— )+/, '');
    const subtitle = [unit.code, typeLabel, parentLabel ? `Part of ${parentLabel}` : 'Top level'].filter(Boolean).join(' · ');

    return (
        <AccessShell title={unit.name} hideHeader>
            <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-sm text-muted-foreground">
                <Link href="/organization/units" className="font-medium hover:text-primary">
                    {is_unit_lead ? 'Unit Management' : 'Organizational Units'}
                </Link>
                <ChevronRight className="size-4" aria-hidden />
                <span className="font-semibold text-foreground">{unit.name}</span>
            </nav>

            <Tabs value={tab} onValueChange={setTab}>
                <Card className="px-7 pt-6 pb-0">
                    <div className="flex flex-wrap items-center gap-5 pb-5">
                        <div className="grid size-14 shrink-0 place-items-center rounded-2xl bg-secondary text-primary">
                            <Building2 className="size-7" strokeWidth={1.7} />
                        </div>

                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-2xl font-bold tracking-tight">{unit.name}</h1>
                                <Badge variant={statusVariant(unit.status)} className="capitalize">
                                    {unit.status}
                                </Badge>
                            </div>
                            <p className="mt-1.5 text-sm text-muted-foreground">{subtitle}</p>
                        </div>

                        {can.deactivate && unit.is_active && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setConfirm({
                                        title: `Deactivate ${unit.name}?`,
                                        description: 'The unit no longer gives its members access to anything. Nothing is deleted, and you can activate it again at any time.',
                                        label: 'Deactivate',
                                        run: () => router.post(`/organization/units/${unit.id}/deactivate`, {}, { preserveScroll: true }),
                                    })
                                }
                            >
                                <Archive /> Deactivate
                            </Button>
                        )}
                        {can.deactivate && !unit.is_active && (
                            <Button variant="outline" onClick={() => router.post(`/organization/units/${unit.id}/activate`, {}, { preserveScroll: true })}>
                                <ArchiveRestore /> Activate
                            </Button>
                        )}
                    </div>

                    <TabsList aria-label="Unit sections">
                        <TabsTrigger value="details">Details</TabsTrigger>
                        <TabsTrigger value="people">
                            People <span className="ml-1.5 rounded-full bg-muted px-1.5 text-xs text-muted-foreground">{members.length}</span>
                        </TabsTrigger>
                        {can.viewRoles && <TabsTrigger value="roles">Roles</TabsTrigger>}
                    </TabsList>
                </Card>

                <TabsContent value="details">
                    <Card>
                        <CardContent>
                            <form onSubmit={saveDetails} noValidate className="space-y-6">
                                <UnitFields form={details} parents={parents} types={types} lead_options={lead_options} disabled={!can.update} idPrefix="page_unit" unitId={unit.id} isUnitLead={is_unit_lead} />
                                {can.update && (
                                    <Button type="submit" disabled={details.processing}>
                                        {details.processing ? 'Saving...' : 'Save details'}
                                    </Button>
                                )}
                            </form>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="people">
                    <Card className="overflow-hidden">
                        <CardHeader className="flex-row items-start justify-between gap-4 pb-5">
                            <div className="flex flex-col gap-1">
                                <CardTitle>People</CardTitle>
                                <CardDescription>Members of this unit and its child units are listed with their assigned unit. Ending a membership keeps the history.</CardDescription>
                            </div>
                            {can.addMembers && unit.is_active && (
                                <Button onClick={() => setAddPersonOpen(true)}>
                                    <Plus /> Add person
                                </Button>
                            )}
                            {can.moveMembers && (
                                <Button
                                    variant="outline"
                                    disabled={parent_members.length === 0}
                                    onClick={() => {
                                        transferForm.reset();
                                        setMovingMember(null);
                                        setTransferOpen(true);
                                    }}
                                >
                                    <ArrowRight /> Move from parent
                                </Button>
                            )}
                        </CardHeader>

                        <YajraTable
                            ajaxUrl={`/organization/units/${unit.id}/members/data`}
                            columns={peopleColumns}
                            order={[0, 'asc']}
                            pageLength={10}
                            reloadKey={peopleReload}
                            emptyMessage="No one you can see is in this unit or its child units."
                            searchPlaceholder="Search people"
                            onAction={(action, data) => {
                                if (action === 'edit-member-roles') {
                                    const currentIds = (data.roleIds ?? '')
                                        .split(',')
                                        .map((v) => Number(v))
                                        .filter((n) => Number.isInteger(n) && n > 0);
                                    editMemberRoles.clearErrors();
                                    editMemberRoles.setData('role_ids', currentIds);
                                    setEditRoleSearch('');
                                    setEditingMember({
                                        id: Number(data.id),
                                        name: data.name ?? '',
                                        unitId: Number(data.unitId),
                                        unitName: data.unitName ?? '',
                                    });
                                    return;
                                }

                                if (action !== 'end-membership') {
                                    return;
                                }

                                setConfirm({
                                    title: `End ${data.name}'s membership?`,
                                    description: 'They stop belonging to this unit. The history is kept.',
                                    label: 'End membership',
                                    run: () =>
                                        router.post(`/organization/units/${data.unitId}/members/${data.id}/end`, {}, { preserveScroll: true, onSuccess: () => setPeopleReload((key) => key + 1) }),
                                });
                            }}
                        />

                        {hidden_members_count > 0 && (
                            <p className="border-t border-border px-6 py-3.5 text-sm text-muted-foreground">
                                {hidden_members_count} more {hidden_members_count === 1 ? 'person is' : 'people are'} in this unit or its child units but outside what you may see.
                            </p>
                        )}
                    </Card>
                </TabsContent>

                {can.viewRoles && (
                    <TabsContent value="roles">
                        <Card className="overflow-hidden">
                            <CardHeader className="flex-row items-start justify-between gap-4 pb-5">
                                <div className="flex max-w-2xl flex-col gap-1">
                                    <CardTitle>Roles assigned to this unit</CardTitle>
                                    <CardDescription>
                                        Roles assigned to this unit define the roles and permissions available within this unit that can be granted to its members.
                                    </CardDescription>
                                </div>
                                {can.assignRoles && role_options.length > 0 && (
                                    <Button onClick={() => setGiveRoleOpen(true)}>
                                        <Plus /> Give role
                                    </Button>
                                )}
                            </CardHeader>

                            <YajraTable
                                ajaxUrl={`/organization/units/${unit.id}/roles/data`}
                                columns={roleColumns}
                                order={[0, 'asc']}
                                pageLength={10}
                                reloadKey={rolesReload}
                                emptyMessage="No roles are given through this unit."
                                searchPlaceholder="Search roles"
                                onAction={(action, data) => {
                                    if (action !== 'revoke-role') {
                                        return;
                                    }

                                    setConfirm({
                                        title: `Revoke ${data.role}?`,
                                        description: 'People in this unit lose this role unless they have it another way.',
                                        label: 'Revoke',
                                        run: () =>
                                            router.post(`/organization/units/${unit.id}/roles/${data.id}/revoke`, {}, { preserveScroll: true, onSuccess: () => setRolesReload((key) => key + 1) }),
                                    });
                                }}
                            />
                        </Card>
                    </TabsContent>
                )}
            </Tabs>

            <Dialog
                open={transferOpen}
                onOpenChange={(open) => {
                    setTransferOpen(open);
                    if (!open) {
                        transferForm.reset();
                        setMovingMember(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Move a parent member to {unit.name}</DialogTitle>
                        <DialogDescription>
                            The person will leave the parent unit and become a member of this unit. Their primary-unit status will be preserved.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={transferMember} className="space-y-4" noValidate>
                        <div>
                            <Label htmlFor="parent_member">Parent unit member</Label>
                            <Select
                                value={movingMember === null ? undefined : String(movingMember.id)}
                                onValueChange={(value) => {
                                    const selected = parent_members.find((person) => person.id === Number(value));
                                    setMovingMember(selected ? { id: selected.id, name: selected.full_name } : null);
                                }}
                            >
                                <SelectTrigger id="parent_member">
                                    <SelectValue placeholder="Choose a parent member" />
                                </SelectTrigger>
                                <SelectContent>
                                    {parent_members.map((person) => (
                                        <SelectItem key={person.id} value={String(person.id)}>
                                            {person.full_name} ({person.employee_number})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        {unit_assigned_roles && unit_assigned_roles.length > 0 ? (
                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium">Roles for this unit</legend>
                                <p className="text-xs text-muted-foreground">
                                    Parent-unit roles are removed when the person moves. Select the roles they should receive here.
                                </p>
                                <div className="max-h-48 space-y-2 overflow-y-auto rounded-md border border-input p-3">
                                    {unit_assigned_roles.map((role) => (
                                        <div key={role.id} className="flex items-start gap-2">
                                            <Checkbox
                                                id={`transfer_role_${role.id}`}
                                                checked={transferForm.data.role_ids.includes(role.id)}
                                                onCheckedChange={(checked) => {
                                                    transferForm.setData(
                                                        'role_ids',
                                                        checked === true
                                                            ? [...transferForm.data.role_ids, role.id]
                                                            : transferForm.data.role_ids.filter((id) => id !== role.id),
                                                    );
                                                }}
                                            />
                                            <label htmlFor={`transfer_role_${role.id}`} className="cursor-pointer text-sm">
                                                {role.name}
                                            </label>
                                        </div>
                                    ))}
                                </div>
                                <Err>{transferForm.errors.role_ids}</Err>
                            </fieldset>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No assignable roles are available for this unit. The person will move without a unit role.
                            </p>
                        )}

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setTransferOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={transferForm.processing || movingMember === null}>
                                {transferForm.processing ? 'Moving...' : 'Move to unit'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={addPersonOpen}
                onOpenChange={(open) => {
                    setAddPersonOpen(open);
                    setRoleSearch('');
                    if (open) {
                        member.reset();
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add a person</DialogTitle>
                        <DialogDescription>Add someone to {unit.name}.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={addMember} className="space-y-4" noValidate>
                        <div>
                            <Label htmlFor="employee_profile_id">Person</Label>
                            <Select value={member.data.employee_profile_id || undefined} onValueChange={(value) => member.setData('employee_profile_id', value)}>
                                <SelectTrigger id="employee_profile_id" aria-invalid={Boolean(member.errors.employee_profile_id)}>
                                    <SelectValue placeholder="Choose a person" />
                                </SelectTrigger>
                                <SelectContent>
                                    {candidates.map((candidate) => (
                                        <SelectItem key={candidate.id} value={String(candidate.id)}>
                                            {candidate.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Err>{member.errors.employee_profile_id}</Err>
                        </div>

                        {unit_assigned_roles && unit_assigned_roles.length > 0 && (
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <Label>Roles in this unit (optional)</Label>
                                    {member.data.role_ids.length > 0 && (
                                        <span className="text-xs font-medium text-muted-foreground">
                                            {member.data.role_ids.length} selected
                                        </span>
                                    )}
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Select which of this unit&apos;s assigned roles should be granted to this person.
                                </p>

                                <div className="relative">
                                    <Search className="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                                    <Input
                                        type="text"
                                        placeholder="Search roles..."
                                        value={roleSearch}
                                        onChange={(e) => setRoleSearch(e.target.value)}
                                        className="h-9 pl-8 text-sm"
                                    />
                                </div>

                                <div className="rounded-md border border-input p-3">
                                    <div className="mb-2 flex items-center justify-between border-b border-border pb-2">
                                        <div className="flex items-center space-x-2">
                                            <Checkbox
                                                id="select_all_unit_roles"
                                                checked={allSelected ? true : someSelected ? 'indeterminate' : false}
                                                onCheckedChange={handleToggleSelectAll}
                                                disabled={filteredUnitRoles.length === 0}
                                            />
                                            <label
                                                htmlFor="select_all_unit_roles"
                                                className="cursor-pointer text-xs font-semibold select-none"
                                            >
                                                Select all{' '}
                                                {filteredUnitRoles.length < unit_assigned_roles.length
                                                    ? `(${filteredUnitRoles.length} of ${unit_assigned_roles.length})`
                                                    : `(${unit_assigned_roles.length})`}
                                            </label>
                                        </div>
                                        {allSelected ? (
                                            <button
                                                type="button"
                                                onClick={handleToggleSelectAll}
                                                className="cursor-pointer text-xs text-muted-foreground hover:text-foreground"
                                            >
                                                Deselect all
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={handleToggleSelectAll}
                                                className="cursor-pointer text-xs text-primary hover:underline"
                                                disabled={filteredUnitRoles.length === 0}
                                            >
                                                Select all
                                            </button>
                                        )}
                                    </div>

                                    <div className="max-h-48 space-y-2 overflow-y-auto pr-1">
                                        {filteredUnitRoles.length === 0 ? (
                                            <p className="py-4 text-center text-xs text-muted-foreground">
                                                No roles match &ldquo;{roleSearch}&rdquo;
                                            </p>
                                        ) : (
                                            filteredUnitRoles.map((r) => {
                                                const isChecked = member.data.role_ids.includes(r.id);
                                                return (
                                                    <div
                                                        key={r.id}
                                                        className="flex items-start space-x-2 rounded p-1 transition-colors hover:bg-muted/50"
                                                    >
                                                        <Checkbox
                                                            id={`member_role_${r.id}`}
                                                            checked={isChecked}
                                                            onCheckedChange={(checked) => {
                                                                if (checked === true) {
                                                                    member.setData('role_ids', [
                                                                        ...member.data.role_ids,
                                                                        r.id,
                                                                    ]);
                                                                } else {
                                                                    member.setData(
                                                                        'role_ids',
                                                                        member.data.role_ids.filter((id) => id !== r.id),
                                                                    );
                                                                }
                                                            }}
                                                        />
                                                        <div className="grid gap-0.5 leading-none">
                                                            <label
                                                                htmlFor={`member_role_${r.id}`}
                                                                className="cursor-pointer text-sm font-medium"
                                                            >
                                                                {r.name}
                                                            </label>
                                                            {r.description && (
                                                                <p className="text-xs text-muted-foreground">
                                                                    {r.description}
                                                                </p>
                                                            )}
                                                        </div>
                                                    </div>
                                                );
                                            })
                                        )}
                                    </div>
                                </div>
                                <Err>{member.errors.role_ids}</Err>
                            </div>
                        )}

                        <div className="flex items-center gap-2">
                            <Checkbox id="member_primary" checked={member.data.primary} onCheckedChange={(checked) => member.setData('primary', checked === true)} />
                            <label htmlFor="member_primary" className="text-sm select-none">
                                Make this their primary unit
                            </label>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setAddPersonOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={member.processing}>
                                {member.processing ? 'Adding...' : 'Add to unit'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={editingMember !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEditingMember(null);
                        setEditRoleSearch('');
                    }
                }}
            >
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Edit roles for {editingMember?.name}</DialogTitle>
                        <DialogDescription>
                            Add or remove roles from &ldquo;{editingMember?.unitName}&rdquo; for this member. Unchecking all roles removes their unit roles.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={saveMemberRoles} noValidate className="space-y-4">
                        {editingUnitRoles.length > 0 ? (
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <Label>Roles in this unit</Label>
                                    <span className="text-xs font-medium text-muted-foreground">
                                        {editMemberRoles.data.role_ids.length} selected
                                    </span>
                                </div>

                                <div className="relative">
                                    <Search className="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                                    <Input
                                        type="text"
                                        placeholder="Search roles..."
                                        value={editRoleSearch}
                                        onChange={(e) => setEditRoleSearch(e.target.value)}
                                        className="h-9 pl-8 text-sm"
                                    />
                                </div>

                                <div className="rounded-md border border-input p-3">
                                    <div className="mb-2 flex items-center justify-between border-b border-border pb-2">
                                        <div className="flex items-center space-x-2">
                                            <Checkbox
                                                id="select_all_edit_member_roles"
                                                checked={editAllSelected ? true : editSomeSelected ? 'indeterminate' : false}
                                                onCheckedChange={handleToggleEditSelectAll}
                                                disabled={filteredEditUnitRoles.length === 0}
                                            />
                                            <label
                                                htmlFor="select_all_edit_member_roles"
                                                className="cursor-pointer text-xs font-semibold select-none"
                                            >
                                                Select all{' '}
                                                {filteredEditUnitRoles.length < editingUnitRoles.length
                                                    ? `(${filteredEditUnitRoles.length} of ${editingUnitRoles.length})`
                                                    : `(${editingUnitRoles.length})`}
                                            </label>
                                        </div>
                                        {editAllSelected ? (
                                            <button
                                                type="button"
                                                onClick={handleToggleEditSelectAll}
                                                className="cursor-pointer text-xs text-muted-foreground hover:text-foreground"
                                            >
                                                Deselect all
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={handleToggleEditSelectAll}
                                                className="cursor-pointer text-xs text-primary hover:underline"
                                                disabled={filteredEditUnitRoles.length === 0}
                                            >
                                                Select all
                                            </button>
                                        )}
                                    </div>

                                    <div className="max-h-56 space-y-2 overflow-y-auto pr-1">
                                        {filteredEditUnitRoles.length === 0 ? (
                                            <p className="py-4 text-center text-xs text-muted-foreground">
                                                No roles match &ldquo;{editRoleSearch}&rdquo;
                                            </p>
                                        ) : (
                                            filteredEditUnitRoles.map((r) => {
                                                const isChecked = editMemberRoles.data.role_ids.includes(r.id);
                                                return (
                                                    <div
                                                        key={r.id}
                                                        className="flex items-start space-x-2 rounded p-1 transition-colors hover:bg-muted/50"
                                                    >
                                                        <Checkbox
                                                            id={`edit_member_role_${r.id}`}
                                                            checked={isChecked}
                                                            onCheckedChange={(checked) => {
                                                                if (checked === true) {
                                                                    editMemberRoles.setData('role_ids', [
                                                                        ...editMemberRoles.data.role_ids,
                                                                        r.id,
                                                                    ]);
                                                                } else {
                                                                    editMemberRoles.setData(
                                                                        'role_ids',
                                                                        editMemberRoles.data.role_ids.filter((id) => id !== r.id),
                                                                    );
                                                                }
                                                            }}
                                                        />
                                                        <div className="grid gap-0.5 leading-none">
                                                            <label
                                                                htmlFor={`edit_member_role_${r.id}`}
                                                                className="cursor-pointer text-sm font-medium"
                                                            >
                                                                {r.name}
                                                            </label>
                                                            {r.description && (
                                                                <p className="text-xs text-muted-foreground">
                                                                    {r.description}
                                                                </p>
                                                            )}
                                                        </div>
                                                    </div>
                                                );
                                            })
                                        )}
                                    </div>
                                </div>
                                <Err>{editMemberRoles.errors.role_ids}</Err>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No active roles are assigned to this unit yet. Assign roles under the Roles tab first.
                            </p>
                        )}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setEditingMember(null);
                                    setEditRoleSearch('');
                                }}
                            >
                                Cancel
                            </Button>
                            {unit_assigned_roles && unit_assigned_roles.length > 0 && (
                                <Button type="submit" disabled={editMemberRoles.processing}>
                                    {editMemberRoles.processing ? 'Saving...' : 'Save roles'}
                                </Button>
                            )}
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={giveRoleOpen} onOpenChange={setGiveRoleOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Assign a role to {unit.name}</DialogTitle>
                        <DialogDescription>Assign a role to this unit so it can be granted to its members while the grant is in force.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={giveRole} className="space-y-4" noValidate>
                        <div>
                            <Label htmlFor="unit_role_id">Role</Label>
                            <Select value={unitRole.data.role_id || undefined} onValueChange={(value) => unitRole.setData('role_id', value)}>
                                <SelectTrigger id="unit_role_id" aria-invalid={Boolean(unitRole.errors.role_id)}>
                                    <SelectValue placeholder="Choose a role" />
                                </SelectTrigger>
                                <SelectContent>
                                    {role_options.map((role) => (
                                        <SelectItem key={role.id} value={String(role.id)}>
                                            {role.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Err>{unitRole.errors.role_id}</Err>
                        </div>
                        <div>
                            <Label htmlFor="unit_role_reason">Reason</Label>
                            <Input id="unit_role_reason" value={unitRole.data.reason} onChange={(event) => unitRole.setData('reason', event.target.value)} aria-invalid={Boolean(unitRole.errors.reason)} />
                            <Err>{unitRole.errors.reason}</Err>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="unit_role_starts_at">Starts (optional)</Label>
                                <Input id="unit_role_starts_at" type="datetime-local" value={unitRole.data.starts_at} onChange={(event) => unitRole.setData('starts_at', event.target.value)} />
                                <Err>{unitRole.errors.starts_at}</Err>
                            </div>
                            <div>
                                <Label htmlFor="unit_role_expires_at">Expires (optional)</Label>
                                <Input id="unit_role_expires_at" type="datetime-local" value={unitRole.data.expires_at} onChange={(event) => unitRole.setData('expires_at', event.target.value)} />
                                <Err>{unitRole.errors.expires_at}</Err>
                            </div>
                        </div>
                        <p className="text-xs text-muted-foreground">Times use your browser&apos;s time zone. Leave empty for no expiry.</p>
                        <div className="flex items-center gap-2">
                            <Checkbox id="unit_role_desc" checked={unitRole.data.include_descendants} onCheckedChange={(checked) => unitRole.setData('include_descendants', checked === true)} />
                            <label htmlFor="unit_role_desc" className="text-sm select-none">
                                Also give it to people in the units below this one
                            </label>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setGiveRoleOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={unitRole.processing}>
                                {unitRole.processing ? 'Saving...' : 'Give role to unit'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog open={confirm !== null} onOpenChange={(open) => !open && setConfirm(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{confirm?.title}</AlertDialogTitle>
                        <AlertDialogDescription>{confirm?.description}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                confirm?.run();
                                setConfirm(null);
                            }}
                        >
                            {confirm?.label}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
