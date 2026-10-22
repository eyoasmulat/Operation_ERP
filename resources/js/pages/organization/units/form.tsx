import { FormEvent, type ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Archive, ArchiveRestore, Building2, ChevronRight, Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { formatDateTime, toIsoUtc } from '@/components/access/ui';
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
import { Avatar, AvatarFallback } from '@/components/shadcn/avatar';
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

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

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

function DataTable({ head, children }: { head: ReactNode; children: ReactNode }) {
    return (
        <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
                <thead className="bg-background text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">{head}</thead>
                <tbody className="divide-y divide-border">{children}</tbody>
            </table>
        </div>
    );
}

export default function UnitForm() {
    const { unit, parents, types, lead_options, unit_roles, role_options, members, hidden_members_count, candidates, can } = usePage<UnitFormProps>().props;

    const [tab, setTab] = useState('details');
    const [addPersonOpen, setAddPersonOpen] = useState(false);
    const [giveRoleOpen, setGiveRoleOpen] = useState(false);
    const [confirm, setConfirm] = useState<Confirm | null>(null);

    const details = useUnitForm(unit);
    const member = useForm({ employee_profile_id: '', primary: false });
    const unitRole = useForm({ role_id: '', reason: '', include_descendants: false, starts_at: '', expires_at: '' });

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
                    setAddPersonOpen(false);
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
                            <UnitFields form={details} parents={parents} types={types} lead_options={lead_options} disabled={!can.update} idPrefix="page_unit" />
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
                    Organizational Units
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
                                <UnitFields form={details} parents={parents} types={types} lead_options={lead_options} disabled={!can.update} idPrefix="page_unit" />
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
                                <CardDescription>Ending a membership keeps the history. A person&apos;s primary unit is the one record-level access is based on.</CardDescription>
                            </div>
                            {can.update && unit.is_active && (
                                <Button onClick={() => setAddPersonOpen(true)}>
                                    <Plus /> Add person
                                </Button>
                            )}
                        </CardHeader>

                        <DataTable
                            head={
                                <tr>
                                    <th className="px-6 py-3">Name</th>
                                    <th className="px-6 py-3">Number</th>
                                    <th className="px-6 py-3">Primary</th>
                                    <th className="px-6 py-3" />
                                </tr>
                            }
                        >
                            {members.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="px-6 py-10 text-center text-muted-foreground">
                                        No one you can see is in this unit.
                                    </td>
                                </tr>
                            )}
                            {members.map((person) => (
                                <tr key={person.id}>
                                    <td className="px-6 py-3.5">
                                        <div className="flex items-center gap-3">
                                            <Avatar>
                                                <AvatarFallback>{initials(person.full_name)}</AvatarFallback>
                                            </Avatar>
                                            <span className="font-semibold">{person.full_name}</span>
                                        </div>
                                    </td>
                                    <td className="px-6 py-3.5 font-mono text-xs text-muted-foreground">{person.employee_number}</td>
                                    <td className="px-6 py-3.5">{person.is_primary ? <Badge>Primary</Badge> : <span className="text-muted-foreground">No</span>}</td>
                                    <td className="px-6 py-3.5 text-right">
                                        {can.update && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    setConfirm({
                                                        title: `End ${person.full_name}'s membership?`,
                                                        description: 'They stop belonging to this unit. The history is kept.',
                                                        label: 'End membership',
                                                        run: () => router.post(`/organization/units/${unit.id}/members/${person.id}/end`, {}, { preserveScroll: true }),
                                                    })
                                                }
                                            >
                                                End membership
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </DataTable>

                        {hidden_members_count > 0 && (
                            <p className="border-t border-border px-6 py-3.5 text-sm text-muted-foreground">
                                {hidden_members_count} more {hidden_members_count === 1 ? 'person is' : 'people are'} in this unit but outside what you may see.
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
                                        Everyone who belongs to this unit gets these roles for as long as they belong to it and the grant is in force. It works like assigning the
                                        role to each person, with the role&apos;s own data scope.
                                    </CardDescription>
                                </div>
                                {can.assignRoles && role_options.length > 0 && (
                                    <Button onClick={() => setGiveRoleOpen(true)}>
                                        <Plus /> Give role
                                    </Button>
                                )}
                            </CardHeader>

                            <DataTable
                                head={
                                    <tr>
                                        <th className="px-6 py-3">Role</th>
                                        <th className="px-6 py-3">Reaches</th>
                                        <th className="px-6 py-3">Expires</th>
                                        <th className="px-6 py-3">Status</th>
                                        <th className="px-6 py-3">Reason</th>
                                        <th className="px-6 py-3" />
                                    </tr>
                                }
                            >
                                {unit_roles.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-6 py-10 text-center text-muted-foreground">
                                            No roles are given through this unit.
                                        </td>
                                    </tr>
                                )}
                                {unit_roles.map((grant) => (
                                    <tr key={grant.id} className="align-top">
                                        <td className="px-6 py-3.5 font-semibold">{grant.role}</td>
                                        <td className="px-6 py-3.5 text-muted-foreground">{grant.include_descendants ? 'This unit and the units below' : 'This unit only'}</td>
                                        <td className="px-6 py-3.5 text-muted-foreground">{formatDateTime(grant.expires_at)}</td>
                                        <td className="px-6 py-3.5">
                                            <Badge variant={statusVariant(grant.status)} className="capitalize">
                                                {grant.status}
                                            </Badge>
                                        </td>
                                        <td className="px-6 py-3.5 text-muted-foreground">{grant.reason}</td>
                                        <td className="px-6 py-3.5 text-right">
                                            {can.assignRoles && (grant.status === 'active' || grant.status === 'scheduled') && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setConfirm({
                                                            title: `Revoke ${grant.role}?`,
                                                            description: 'People in this unit lose this role unless they have it another way.',
                                                            label: 'Revoke',
                                                            run: () => router.post(`/organization/units/${unit.id}/roles/${grant.id}/revoke`, {}, { preserveScroll: true }),
                                                        })
                                                    }
                                                >
                                                    Revoke
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </DataTable>
                        </Card>
                    </TabsContent>
                )}
            </Tabs>

            <Dialog open={addPersonOpen} onOpenChange={setAddPersonOpen}>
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

            <Dialog open={giveRoleOpen} onOpenChange={setGiveRoleOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Give {unit.name} a role</DialogTitle>
                        <DialogDescription>Everyone in the unit gets this role while the grant is in force.</DialogDescription>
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
