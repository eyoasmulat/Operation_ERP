
import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Archive, ArchiveRestore, Building2, ChevronRight, ChevronsUpDown, Plus } from 'lucide-react';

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
import { Popover, PopoverContent, PopoverTrigger } from '@/components/shadcn/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/shadcn/tabs';

type Confirm = {
    title: string;
    description: string;
    label: string;
    run: () => void;
};

type IndividualRoleOption = {
    id: number;
    name: string;
    description: string | null;
};

type UnitFormPageProps = UnitFormProps & {
    individual_role_options: IndividualRoleOption[];
};

function statusVariant(status: string): 'default' | 'accent' | 'muted' {
    return status === 'active'
        ? 'default'
        : status === 'scheduled' || status === 'pending'
          ? 'accent'
          : 'muted';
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
    const {
        unit,
        parents,
        types,
        lead_options,
        role_options,
        individual_role_options,
        members,
        hidden_members_count,
        candidates,
        can,
    } = usePage<UnitFormPageProps>().props;

    const [tab, setTab] = useState('details');
    const [addPersonOpen, setAddPersonOpen] = useState(false);
    const [giveRoleOpen, setGiveRoleOpen] = useState(false);
    const [confirm, setConfirm] = useState<Confirm | null>(null);
    const [peopleReload, setPeopleReload] = useState(0);
    const [rolesReload, setRolesReload] = useState(0);

    const [roleSearch, setRoleSearch] = useState('');
    const [rolePickerOpen, setRolePickerOpen] = useState(false);

    const details = useUnitForm(unit);

    const member = useForm({
        employee_profile_id: '',
        primary: false,
        role_ids: [] as number[],
    });

    const unitRole = useForm({
        role_id: '',
        reason: '',
        include_descendants: false,
        starts_at: '',
        expires_at: '',
    });

    const selectedCandidate = candidates.find(
        (candidate) => String(candidate.id) === member.data.employee_profile_id,
    );

    // Individual roles are limited to active roles granted to this unit.
    const filteredRoles = individual_role_options.filter((role) => {
        const search = roleSearch.trim().toLowerCase();

        return (
            role.name.toLowerCase().includes(search) ||
            (role.description ?? '').toLowerCase().includes(search)
        );
    });

    function resetMemberForm() {
        member.reset();
        member.clearErrors();
        setRoleSearch('');
        setRolePickerOpen(false);
    }

    function closeAddPersonDialog(open: boolean) {
        setAddPersonOpen(open);

        if (!open) {
            resetMemberForm();
        }
    }

    function toggleRole(roleId: number, checked: boolean) {
        const currentRoles = member.data.role_ids;

        if (checked) {
            if (!currentRoles.includes(roleId)) {
                member.setData('role_ids', [...currentRoles, roleId]);
            }
        } else {
            member.setData(
                'role_ids',
                currentRoles.filter((id) => id !== roleId),
            );
        }
    }

    // Select or clear every role granted to this unit.
    function toggleAllRoles(checked: boolean) {
        member.setData(
            'role_ids',
            checked ? individual_role_options.map((role) => role.id) : [],
        );
    }

    function saveDetails(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit === null) {
            details.post('/organization/units');
        } else {
            details.put(`/organization/units/${unit.id}`, {
                preserveScroll: true,
            });
        }
    }

    function addMember(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit !== null) {
            member.post(`/organization/units/${unit.id}/members`, {
                preserveScroll: true,
                onSuccess: () => {
                    resetMemberForm();
                    setAddPersonOpen(false);
                    setPeopleReload((key) => key + 1);
                },
            });
        }
    }

    function giveRole(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit !== null) {
            unitRole.transform((data) => ({
                ...data,
                starts_at: toIsoUtc(data.starts_at),
                expires_at: toIsoUtc(data.expires_at),
            }));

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
            <AccessShell
                title="New unit"
                description="Create the unit first; you can add people and roles from its page."
            >
                <Card>
                    <CardContent>
                        <form onSubmit={saveDetails} noValidate className="space-y-6">
                            <UnitFields
                                form={details}
                                parents={parents}
                                types={types}
                                lead_options={lead_options}
                                disabled={!can.update}
                                idPrefix="page_unit"
                            />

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

    const parentLabel = parents
        .find((parent) => parent.id === unit.parent_id)
        ?.label.replace(/^(— )+/, '');

    const subtitle = [
        unit.code,
        typeLabel,
        parentLabel ? `Part of ${parentLabel}` : 'Top level',
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <AccessShell title={unit.name} hideHeader>
            <nav
                aria-label="Breadcrumb"
                className="flex items-center gap-1.5 text-sm text-muted-foreground"
            >
                <Link
                    href="/organization/units"
                    className="font-medium hover:text-primary"
                >
                    Organizational Units
                </Link>

                <ChevronRight className="size-4" aria-hidden />

                <span className="font-semibold text-foreground">
                    {unit.name}
                </span>
            </nav>

            <Tabs value={tab} onValueChange={setTab}>
                <Card className="px-7 pt-6 pb-0">
                    <div className="flex flex-wrap items-center gap-5 pb-5">
                        <div className="grid size-14 shrink-0 place-items-center rounded-2xl bg-secondary text-primary">
                            <Building2 className="size-7" strokeWidth={1.7} />
                        </div>

                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-2xl font-bold tracking-tight">
                                    {unit.name}
                                </h1>

                                <Badge
                                    variant={statusVariant(unit.status)}
                                    className="capitalize"
                                >
                                    {unit.status}
                                </Badge>
                            </div>

                            <p className="mt-1.5 text-sm text-muted-foreground">
                                {subtitle}
                            </p>
                        </div>

                        {can.deactivate && unit.is_active && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setConfirm({
                                        title: `Deactivate ${unit.name}?`,
                                        description:
                                            'The unit no longer gives its members access to anything. Nothing is deleted, and you can activate it again at any time.',
                                        label: 'Deactivate',
                                        run: () =>
                                            router.post(
                                                `/organization/units/${unit.id}/deactivate`,
                                                {},
                                                { preserveScroll: true },
                                            ),
                                    })
                                }
                            >
                                <Archive /> Deactivate
                            </Button>
                        )}

                        {can.deactivate && !unit.is_active && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        `/organization/units/${unit.id}/activate`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <ArchiveRestore /> Activate
                            </Button>
                        )}
                    </div>

                    <TabsList aria-label="Unit sections">
                        <TabsTrigger value="details">Details</TabsTrigger>

                        <TabsTrigger value="people">
                            People
                            <span className="ml-1.5 rounded-full bg-muted px-1.5 text-xs text-muted-foreground">
                                {members.length}
                            </span>
                        </TabsTrigger>

                        {can.viewRoles && (
                            <TabsTrigger value="roles">Roles</TabsTrigger>
                        )}
                    </TabsList>
                </Card>

                <TabsContent value="details">
                    <Card>
                        <CardContent>
                            <form
                                onSubmit={saveDetails}
                                noValidate
                                className="space-y-6"
                            >
                                <UnitFields
                                    form={details}
                                    parents={parents}
                                    types={types}
                                    lead_options={lead_options}
                                    disabled={!can.update}
                                    idPrefix="page_unit"
                                />

                                {can.update && (
                                    <Button
                                        type="submit"
                                        disabled={details.processing}
                                    >
                                        {details.processing
                                            ? 'Saving...'
                                            : 'Save details'}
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

                                <CardDescription>
                                    Ending a membership keeps the history. A person&apos;s
                                    primary unit is the one record-level access is based on.
                                </CardDescription>
                            </div>

                            {can.update && unit.is_active && (
                                <Button onClick={() => setAddPersonOpen(true)}>
                                    <Plus /> Add person
                                </Button>
                            )}
                        </CardHeader>

                        <YajraTable
                            ajaxUrl={`/organization/units/${unit.id}/members/data`}
                            columns={peopleColumns}
                            order={[0, 'asc']}
                            pageLength={10}
                            reloadKey={peopleReload}
                            emptyMessage="No one you can see is in this unit."
                            searchPlaceholder="Search people"
                            onAction={(action, data) => {
                                if (action !== 'end-membership') {
                                    return;
                                }

                                setConfirm({
                                    title: `End ${data.name}'s membership?`,
                                    description:
                                        'They stop belonging to this unit. The history is kept.',
                                    label: 'End membership',
                                    run: () =>
                                        router.post(
                                            `/organization/units/${unit.id}/members/${data.id}/end`,
                                            {},
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    setPeopleReload((key) => key + 1),
                                            },
                                        ),
                                });
                            }}
                        />

                        {hidden_members_count > 0 && (
                            <p className="border-t border-border px-6 py-3.5 text-sm text-muted-foreground">
                                {hidden_members_count} more{' '}
                                {hidden_members_count === 1
                                    ? 'person is'
                                    : 'people are'}{' '}
                                in this unit but outside what you may see.
                            </p>
                        )}
                    </Card>
                </TabsContent>

                {can.viewRoles && (
                    <TabsContent value="roles">
                        <Card className="overflow-hidden">
                            <CardHeader className="flex-row items-start justify-between gap-4 pb-5">
                                <div className="flex max-w-2xl flex-col gap-1">
                                    <CardTitle>Roles given to this unit</CardTitle>

                                    <CardDescription>
                                        Everyone who belongs to this unit gets these roles
                                        for as long as they belong to it and the grant is in
                                        force. It works like assigning the role to each
                                        person, with the role&apos;s own data scope.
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
                                        description:
                                            'People in this unit lose this role unless they have it another way.',
                                        label: 'Revoke',
                                        run: () =>
                                            router.post(
                                                `/organization/units/${unit.id}/roles/${data.id}/revoke`,
                                                {},
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () =>
                                                        setRolesReload((key) => key + 1),
                                                },
                                            ),
                                    });
                                }}
                            />
                        </Card>
                    </TabsContent>
                )}
            </Tabs>

            {/* Add person dialog */}
            <Dialog
                open={addPersonOpen}
                onOpenChange={closeAddPersonDialog}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add a person</DialogTitle>

                        <DialogDescription>
                            Add someone to {unit.name}. You can also assign individual
                            roles to their user account.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={addMember}
                        className="space-y-4"
                        noValidate
                    >
                        <div>
                            <Label htmlFor="employee_profile_id">
                                Person
                            </Label>

                            <Select
                                value={member.data.employee_profile_id || undefined}
                                onValueChange={(value) => {
                                    member.setData('employee_profile_id', value);
                                    member.setData('role_ids', []);
                                    member.clearErrors('role_ids');
                                    setRoleSearch('');
                                    setRolePickerOpen(false);
                                }}
                            >
                                <SelectTrigger
                                    id="employee_profile_id"
                                    aria-invalid={Boolean(
                                        member.errors.employee_profile_id,
                                    )}
                                >
                                    <SelectValue placeholder="Choose a person" />
                                </SelectTrigger>

                                <SelectContent>
                                    {candidates.map((candidate) => (
                                        <SelectItem
                                            key={candidate.id}
                                            value={String(candidate.id)}
                                        >
                                            {candidate.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Err>{member.errors.employee_profile_id}</Err>
                        </div>

                        {/* Individual roles appear only after an employee is selected. */}
                        {selectedCandidate && can.assignRoles && (
                            <div className="space-y-2">
                                <Label>Individual roles</Label>

                                {selectedCandidate.has_user_account ? (
                                    individual_role_options.length > 0 ? (
                                        <>
                                            <Popover
                                                open={rolePickerOpen}
                                                onOpenChange={setRolePickerOpen}
                                            >
                                                <PopoverTrigger asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        role="combobox"
                                                        aria-expanded={rolePickerOpen}
                                                        className="w-full justify-between font-normal"
                                                    >
                                                        <span className="truncate">
                                                            {member.data.role_ids.length === 0
                                                                ? 'Choose roles'
                                                                : `${member.data.role_ids.length} role${member.data.role_ids.length === 1 ? '' : 's'} selected`}
                                                        </span>

                                                        <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                                    </Button>
                                                </PopoverTrigger>

                                                <PopoverContent
                                                    align="start"
                                                    className="w-[var(--radix-popover-trigger-width)] p-2"
                                                >
                                                    <Input
                                                        placeholder="Search roles..."
                                                        value={roleSearch}
                                                        onChange={(event) =>
                                                            setRoleSearch(event.target.value)
                                                        }
                                                        className="mb-2"
                                                    />

                                                    {/* Select all roles granted to this unit. */}
                                                    <label
                                                        htmlFor="person-all-roles"
                                                        className="flex cursor-pointer items-center gap-2 rounded-md border-b p-2 hover:bg-accent"
                                                    >
                                                        <Checkbox
                                                            id="person-all-roles"
                                                            checked={
                                                                individual_role_options.length > 0 &&
                                                                individual_role_options.every((role) =>
                                                                    member.data.role_ids.includes(role.id)
                                                                )
                                                            }
                                                            onCheckedChange={(value) =>
                                                                toggleAllRoles(value === true)
                                                            }
                                                        />

                                                        <span className="text-sm font-semibold">
                                                            All Roles
                                                        </span>
                                                    </label>

                                                    <div className="max-h-60 space-y-1 overflow-y-auto">
                                                        {filteredRoles.length > 0 ? (
                                                            filteredRoles.map((role) => {
                                                                const checked =
                                                                    member.data.role_ids.includes(
                                                                        role.id,
                                                                    );

                                                                return (
                                                                    <label
                                                                        key={role.id}
                                                                        htmlFor={`person-role-${role.id}`}
                                                                        className="flex cursor-pointer items-start gap-2 rounded-md p-2 hover:bg-accent"
                                                                    >
                                                                        <Checkbox
                                                                            id={`person-role-${role.id}`}
                                                                            checked={checked}
                                                                            onCheckedChange={(value) =>
                                                                                toggleRole(
                                                                                    role.id,
                                                                                    value === true,
                                                                                )
                                                                            }
                                                                        />

                                                                        <span className="min-w-0 flex-1">
                                                                            <span className="block text-sm font-medium">
                                                                                {role.name}
                                                                            </span>

                                                                            {role.description && (
                                                                                <span className="mt-0.5 block text-xs text-muted-foreground">
                                                                                    {role.description}
                                                                                </span>
                                                                            )}
                                                                        </span>
                                                                    </label>
                                                                );
                                                            })
                                                        ) : (
                                                            <p className="py-4 text-center text-sm text-muted-foreground">
                                                                No roles found.
                                                            </p>
                                                        )}
                                                    </div>
                                                </PopoverContent>
                                            </Popover>

                                            <p className="text-xs text-muted-foreground">
                                                Only roles currently granted to this unit are
                                                listed. Existing roles assigned to this person
                                                will be preserved.
                                            </p>
                                        </>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            No active roles are currently granted to this unit.
                                        </p>
                                    )
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        This employee does not have a linked user account.
                                        Individual roles cannot be assigned.
                                    </p>
                                )}

                                <Err>{member.errors.role_ids}</Err>
                            </div>
                        )}

                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="member_primary"
                                checked={member.data.primary}
                                onCheckedChange={(checked) =>
                                    member.setData('primary', checked === true)
                                }
                            />

                            <label
                                htmlFor="member_primary"
                                className="cursor-pointer text-sm select-none"
                            >
                                Make this their primary unit
                            </label>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => closeAddPersonDialog(false)}
                            >
                                Cancel
                            </Button>

                            <Button
                                type="submit"
                                disabled={
                                    member.processing ||
                                    !member.data.employee_profile_id
                                }
                            >
                                {member.processing ? 'Adding...' : 'Add to unit'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Existing unit-wide role assignment dialog - unchanged */}
            <Dialog open={giveRoleOpen} onOpenChange={setGiveRoleOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Give {unit.name} a role</DialogTitle>

                        <DialogDescription>
                            Everyone in the unit gets this role while the grant is in force.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={giveRole} className="space-y-4" noValidate>
                        <div>
                            <Label htmlFor="unit_role_id">Role</Label>

                            <Select
                                value={unitRole.data.role_id || undefined}
                                onValueChange={(value) =>
                                    unitRole.setData('role_id', value)
                                }
                            >
                                <SelectTrigger
                                    id="unit_role_id"
                                    aria-invalid={Boolean(unitRole.errors.role_id)}
                                >
                                    <SelectValue placeholder="Choose a role" />
                                </SelectTrigger>

                                <SelectContent>
                                    {role_options.map((role) => (
                                        <SelectItem
                                            key={role.id}
                                            value={String(role.id)}
                                        >
                                            {role.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Err>{unitRole.errors.role_id}</Err>
                        </div>

                        <div>
                            <Label htmlFor="unit_role_reason">Reason</Label>

                            <Input
                                id="unit_role_reason"
                                value={unitRole.data.reason}
                                onChange={(event) =>
                                    unitRole.setData('reason', event.target.value)
                                }
                                aria-invalid={Boolean(unitRole.errors.reason)}
                            />

                            <Err>{unitRole.errors.reason}</Err>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="unit_role_starts_at">
                                    Starts (optional)
                                </Label>

                                <Input
                                    id="unit_role_starts_at"
                                    type="datetime-local"
                                    value={unitRole.data.starts_at}
                                    onChange={(event) =>
                                        unitRole.setData(
                                            'starts_at',
                                            event.target.value,
                                        )
                                    }
                                />

                                <Err>{unitRole.errors.starts_at}</Err>
                            </div>

                            <div>
                                <Label htmlFor="unit_role_expires_at">
                                    Expires (optional)
                                </Label>

                                <Input
                                    id="unit_role_expires_at"
                                    type="datetime-local"
                                    value={unitRole.data.expires_at}
                                    onChange={(event) =>
                                        unitRole.setData(
                                            'expires_at',
                                            event.target.value,
                                        )
                                    }
                                />

                                <Err>{unitRole.errors.expires_at}</Err>
                            </div>
                        </div>

                        <p className="text-xs text-muted-foreground">
                            Times use your browser&apos;s time zone. Leave empty for no expiry.
                        </p>

                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="unit_role_desc"
                                checked={unitRole.data.include_descendants}
                                onCheckedChange={(checked) =>
                                    unitRole.setData(
                                        'include_descendants',
                                        checked === true,
                                    )
                                }
                            />

                            <label
                                htmlFor="unit_role_desc"
                                className="cursor-pointer text-sm select-none"
                            >
                                Also give it to people in the units below this one
                            </label>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setGiveRoleOpen(false)}
                            >
                                Cancel
                            </Button>

                            <Button
                                type="submit"
                                disabled={unitRole.processing}
                            >
                                {unitRole.processing ? 'Saving...' : 'Give role to unit'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {confirm?.title}
                        </AlertDialogTitle>

                        <AlertDialogDescription>
                            {confirm?.description}
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            Cancel
                        </AlertDialogCancel>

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
