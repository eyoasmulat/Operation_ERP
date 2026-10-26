import { FormEvent, type ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Archive, ArchiveRestore, ChevronRight, Eye, EyeOff, MoreHorizontal, Pencil, Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Badge as StatusBadge, Table, formatDateTime, statusTone, toIsoUtc } from '@/components/access/ui';
import EmployeeFormModal from '@/components/hr/employee-form-modal';
import EmployeeHrPanel, { type HrPanelData } from '@/components/hr/employee-hr-panel';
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
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/shadcn/dropdown-menu';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Progress } from '@/components/shadcn/progress';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/shadcn/tabs';
import AuditHistory from '@/components/audit/audit-history';

type EmployeeData = {
    id: number;
    employee_number: string;
    full_name: string;
    work_email: string | null;
    phone: string | null;
    job_title: string | null;
    employment_status: string;
    unit: string | null;
    manager: { id: number; full_name: string } | null;
    start_date: string | null;
    end_date: string | null;
    skills: string | null;
    archived: boolean;
};

type ShareRow = {
    id: number;
    grantee: string;
    permission: string;
    expires_at: string | null;
    status: string;
};

type EmployeeShowProps = {
    employee: EmployeeData;
    sensitive: { date_of_birth: string | null; home_address: string | null } | null;
    login: { exists: boolean; status: string | null };
    direct_reports: { id: number; full_name: string }[];
    memberships: { unit: string | null; is_primary: boolean }[];
    shares: ShareRow[];
    share_targets: { users: { id: number; label: string }[]; units: { id: number; label: string }[] };
    can: { update: boolean; delete: boolean; restore: boolean; manageSharing: boolean; inviteLogin: boolean };
    hr: HrPanelData;
};

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function statusVariant(status: string, archived: boolean): 'default' | 'accent' | 'muted' {
    if (archived) {
        return 'accent';
    }

    const value = status.toLowerCase();

    if (value.includes('onboard') || value.includes('offboard')) {
        return 'accent';
    }

    return value === 'active' ? 'default' : 'muted';
}

function Detail({ label, children }: { label: string; children?: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="mb-1 text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm font-semibold break-words">{children || <span className="font-normal text-muted-foreground">Not set</span>}</dd>
        </div>
    );
}

const NONE = '__none__';

export default function EmployeeShow() {
    const { employee, sensitive, login, direct_reports, memberships, shares, share_targets, can, hr } = usePage<EmployeeShowProps>().props;

    const [tab, setTab] = useState('overview');
    const [editOpen, setEditOpen] = useState(false);
    const [archiveOpen, setArchiveOpen] = useState(false);
    const [inviteOpen, setInviteOpen] = useState(false);
    const [shareOpen, setShareOpen] = useState(false);
    const [revealed, setRevealed] = useState(false);
    const [granteeType, setGranteeType] = useState<'user' | 'organizational_unit'>('user');

    const invite = useForm({ name: employee.full_name, email: employee.work_email ?? '', employee_profile_id: employee.id });
    const share = useForm({ grantee_type: 'user', grantee_id: '', permission: 'employees.view', expires_at: '' });

    function sendInvite(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        invite.post('/accounts', { preserveScroll: true, onSuccess: () => setInviteOpen(false) });
    }

    function addShare(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        share.transform((data) => ({ ...data, grantee_type: granteeType, expires_at: toIsoUtc(data.expires_at) }));
        share.post(`/employees/${employee.id}/shares`, {
            preserveScroll: true,
            onSuccess: () => {
                share.reset();
                setShareOpen(false);
            },
        });
    }

    const targets = granteeType === 'user' ? share_targets.users : share_targets.units;
    const openCase = hr.cases.find((item) => item.status === 'open');
    const progress = openCase && openCase.progress.required_total > 0 ? Math.round((openCase.progress.required_done / openCase.progress.required_total) * 100) : 0;
    const subtitle = [employee.job_title, employee.unit, employee.employee_number].filter(Boolean).join(' · ');

    return (
        <AccessShell title={employee.full_name} hideHeader>
            <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-sm text-muted-foreground">
                <Link href="/employees" className="font-medium hover:text-primary">
                    Employees
                </Link>
                <ChevronRight className="size-4" aria-hidden />
                <span className="font-semibold text-foreground">{employee.full_name}</span>
            </nav>

            {login.exists && login.status === 'active' && employee.archived && (
                <p className="rounded-xl bg-brand-amber-soft px-4 py-3 text-sm font-medium text-brand-amber-ink">
                    This record is archived but the person still has an active login. Deactivate the account separately under Accounts.
                </p>
            )}

            <Tabs value={tab} onValueChange={setTab}>
                <Card className="px-7 pt-6 pb-0">
                    <div className="flex flex-wrap items-center gap-5 pb-5">
                        <Avatar className="size-16">
                            <AvatarFallback className="text-xl">{initials(employee.full_name)}</AvatarFallback>
                        </Avatar>

                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-2xl font-bold tracking-tight">{employee.full_name}</h1>
                                <Badge variant={statusVariant(employee.employment_status, employee.archived)}>
                                    {employee.archived ? 'Archived' : employee.employment_status}
                                </Badge>
                            </div>
                            {subtitle && <p className="mt-1.5 text-sm text-muted-foreground">{subtitle}</p>}
                        </div>

                        <div className="flex items-center gap-2">
                            {can.update && (
                                <Button variant="outline" onClick={() => setEditOpen(true)}>
                                    <Pencil /> Edit
                                </Button>
                            )}
                            {(can.delete || can.restore) && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="outline" size="icon" aria-label="More actions">
                                            <MoreHorizontal />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="w-48">
                                        {can.delete && (
                                            <DropdownMenuItem onSelect={() => setArchiveOpen(true)}>
                                                <Archive /> Archive
                                            </DropdownMenuItem>
                                        )}
                                        {can.restore && (
                                            <DropdownMenuItem onSelect={() => router.post(`/employees/${employee.id}/restore`)}>
                                                <ArchiveRestore /> Restore
                                            </DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </div>
                    </div>

                    <TabsList aria-label="Employee sections">
                        <TabsTrigger value="overview">Overview</TabsTrigger>
                        <TabsTrigger value="onboarding">Onboarding</TabsTrigger>
                        {hr.documents !== null && <TabsTrigger value="documents">Documents</TabsTrigger>}
                        <TabsTrigger value="training">Training</TabsTrigger>
                        {can.manageSharing && <TabsTrigger value="access">Access and sharing</TabsTrigger>}
                        {hr.history.length > 0 && <TabsTrigger value="history">History</TabsTrigger>}
                    </TabsList>
                </Card>

                <TabsContent value="overview">
                    <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                        <div className="flex flex-col gap-5">
                            <Card>
                                <CardHeader>
                                    <CardTitle>Details</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <dl className="grid gap-x-6 gap-y-5 sm:grid-cols-3">
                                        <Detail label="Work email">{employee.work_email}</Detail>
                                        <Detail label="Phone">{employee.phone}</Detail>
                                        <Detail label="Job title">{employee.job_title}</Detail>
                                        <Detail label="Primary unit">{employee.unit}</Detail>
                                        <Detail label="Start date">{employee.start_date}</Detail>
                                        <Detail label="End date">{employee.end_date}</Detail>
                                        <div className="sm:col-span-3">
                                            <Detail label="Units">
                                                {memberships.map((m) => `${m.unit ?? ''}${m.is_primary ? ' (primary)' : ''}`).join(', ')}
                                            </Detail>
                                        </div>
                                        <div className="sm:col-span-3">
                                            <Detail label="Skills and qualifications">{employee.skills}</Detail>
                                        </div>
                                    </dl>
                                </CardContent>
                            </Card>

                            {sensitive !== null && (
                                <Card>
                                    <CardHeader className="flex-row items-start justify-between gap-4">
                                        <div className="flex flex-col gap-1">
                                            <CardTitle>Sensitive HR information</CardTitle>
                                            <CardDescription>Visible only because you hold the sensitive-fields permission for this record.</CardDescription>
                                        </div>
                                        <Button variant="outline" size="sm" onClick={() => setRevealed((value) => !value)}>
                                            {revealed ? <EyeOff /> : <Eye />} {revealed ? 'Hide' : 'Reveal'}
                                        </Button>
                                    </CardHeader>
                                    <CardContent>
                                        {revealed ? (
                                            <dl className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                                                <Detail label="Date of birth">{sensitive.date_of_birth}</Detail>
                                                <Detail label="Home address">{sensitive.home_address}</Detail>
                                            </dl>
                                        ) : (
                                            <p className="text-sm text-muted-foreground">Hidden until you choose to reveal it.</p>
                                        )}
                                    </CardContent>
                                </Card>
                            )}
                        </div>

                        <div className="flex flex-col gap-5">
                            <Card>
                                <CardHeader>
                                    <CardTitle>Reports to</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {employee.manager ? (
                                        <Link href={`/employees/${employee.manager.id}`} className="flex items-center gap-3 rounded-lg hover:text-primary">
                                            <Avatar>
                                                <AvatarFallback>{initials(employee.manager.full_name)}</AvatarFallback>
                                            </Avatar>
                                            <span className="text-sm font-semibold">{employee.manager.full_name}</span>
                                        </Link>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">No manager set.</p>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>Login</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {login.exists ? (
                                        <StatusBadge tone={statusTone(login.status ?? '')}>{login.status ?? 'has a login'}</StatusBadge>
                                    ) : (
                                        <p className="text-sm leading-relaxed text-muted-foreground">
                                            No login yet. They receive a link to choose their own password; access is assigned separately under User access.
                                        </p>
                                    )}
                                    {can.inviteLogin && (
                                        <Button className="w-full" onClick={() => setInviteOpen(true)}>
                                            Send invitation
                                        </Button>
                                    )}
                                </CardContent>
                            </Card>

                            {openCase && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="capitalize">{openCase.type}</CardTitle>
                                        <CardDescription>
                                            {openCase.progress.required_done} of {openCase.progress.required_total} required steps complete
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <Progress value={progress} aria-label={`${openCase.type} progress`} />
                                        <Button variant="secondary" size="sm" onClick={() => setTab('onboarding')}>
                                            View checklist
                                        </Button>
                                    </CardContent>
                                </Card>
                            )}

                            {direct_reports.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle>Direct reports</CardTitle>
                                        <CardDescription>Only people you may see are listed.</CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        <ul className="space-y-3">
                                            {direct_reports.map((person) => (
                                                <li key={person.id}>
                                                    <Link href={`/employees/${person.id}`} className="flex items-center gap-3 hover:text-primary">
                                                        <Avatar className="size-8">
                                                            <AvatarFallback>{initials(person.full_name)}</AvatarFallback>
                                                        </Avatar>
                                                        <span className="text-sm font-semibold">{person.full_name}</span>
                                                    </Link>
                                                </li>
                                            ))}
                                        </ul>
                                    </CardContent>
                                </Card>
                            )}
                        </div>
                    </div>
                </TabsContent>

                <TabsContent value="onboarding">
                    <EmployeeHrPanel employeeId={employee.id} hr={hr} section="onboarding" />
                </TabsContent>

                <TabsContent value="training">
                    <EmployeeHrPanel employeeId={employee.id} hr={hr} section="training" />
                </TabsContent>

                {hr.documents !== null && (
                    <TabsContent value="documents">
                        <EmployeeHrPanel employeeId={employee.id} hr={hr} section="documents" />
                    </TabsContent>
                )}

                {hr.history.length > 0 && (
                    <TabsContent value="history">
                        <EmployeeHrPanel employeeId={employee.id} hr={hr} section="history" />
                    </TabsContent>
                )}

                {can.manageSharing && (
                    <TabsContent value="access">
                        <Card>
                            <CardHeader className="flex-row items-start justify-between gap-4">
                                <div className="flex flex-col gap-1">
                                    <CardTitle>Sharing</CardTitle>
                                    <CardDescription>
                                        Give one person or one unit access to this record only. You can only share what you can do yourself.
                                    </CardDescription>
                                </div>
                                <Button onClick={() => setShareOpen(true)}>
                                    <Plus /> Share record
                                </Button>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <thead className="bg-background text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-4 py-3">Shared with</th>
                                            <th className="px-4 py-3">Permission</th>
                                            <th className="px-4 py-3">Expires</th>
                                            <th className="px-4 py-3">Status</th>
                                            <th className="px-4 py-3" />
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {shares.length === 0 && (
                                            <tr>
                                                <td colSpan={5} className="px-4 py-8 text-center text-muted-foreground">
                                                    Not shared with anyone.
                                                </td>
                                            </tr>
                                        )}
                                        {shares.map((row) => (
                                            <tr key={row.id}>
                                                <td className="px-4 py-3 font-semibold">{row.grantee}</td>
                                                <td className="px-4 py-3 font-mono text-xs text-muted-foreground">{row.permission}</td>
                                                <td className="px-4 py-3 text-muted-foreground">{formatDateTime(row.expires_at)}</td>
                                                <td className="px-4 py-3">
                                                    <StatusBadge tone={statusTone(row.status)}>{row.status}</StatusBadge>
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    {(row.status === 'active' || row.status === 'scheduled') && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() => router.post(`/employees/${employee.id}/shares/${row.id}/revoke`, {}, { preserveScroll: true })}
                                                        >
                                                            Revoke
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>
                )}
            </Tabs>

            <EmployeeFormModal open={editOpen} onOpenChange={setEditOpen} mode="edit" employeeId={employee.id} />

            <AlertDialog open={archiveOpen} onOpenChange={setArchiveOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Archive {employee.full_name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            The record is hidden from the list but nothing is deleted, and any login account is unchanged. You can restore it at any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={() => router.delete(`/employees/${employee.id}`)}>Archive</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <Dialog open={inviteOpen} onOpenChange={setInviteOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Give {employee.full_name} a login</DialogTitle>
                        <DialogDescription>They receive a link to choose their own password. No access is assigned; configure that under User access.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={sendInvite} className="space-y-4" noValidate>
                        <div>
                            <Label htmlFor="invite_name">Name</Label>
                            <Input id="invite_name" value={invite.data.name} onChange={(event) => invite.setData('name', event.target.value)} aria-invalid={Boolean(invite.errors.name)} />
                            {invite.errors.name && <p role="alert" className="mt-1.5 text-sm text-destructive">{invite.errors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="invite_email">Email</Label>
                            <Input id="invite_email" type="email" value={invite.data.email} onChange={(event) => invite.setData('email', event.target.value)} aria-invalid={Boolean(invite.errors.email)} />
                            {(invite.errors.email ?? invite.errors.employee_profile_id) && (
                                <p role="alert" className="mt-1.5 text-sm text-destructive">{invite.errors.email ?? invite.errors.employee_profile_id}</p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setInviteOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={invite.processing}>
                                {invite.processing ? 'Sending...' : 'Send invitation'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={shareOpen} onOpenChange={setShareOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Share this record</DialogTitle>
                        <DialogDescription>Access applies to {employee.full_name} only.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={addShare} className="space-y-4" noValidate>
                        <div>
                            <Label htmlFor="grantee_type">Share with</Label>
                            <Select
                                value={granteeType}
                                onValueChange={(value) => {
                                    setGranteeType(value as 'user' | 'organizational_unit');
                                    share.setData('grantee_id', '');
                                }}
                            >
                                <SelectTrigger id="grantee_type">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="user">A person</SelectItem>
                                    <SelectItem value="organizational_unit">A unit</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label htmlFor="grantee_id">{granteeType === 'user' ? 'Person' : 'Unit'}</Label>
                            <Select value={share.data.grantee_id || undefined} onValueChange={(value) => share.setData('grantee_id', value === NONE ? '' : value)}>
                                <SelectTrigger id="grantee_id" aria-invalid={Boolean(share.errors.grantee_id)}>
                                    <SelectValue placeholder="Choose" />
                                </SelectTrigger>
                                <SelectContent>
                                    {targets.map((target) => (
                                        <SelectItem key={target.id} value={String(target.id)}>
                                            {target.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {share.errors.grantee_id && <p role="alert" className="mt-1.5 text-sm text-destructive">{share.errors.grantee_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="permission">Allow</Label>
                            <Select value={share.data.permission} onValueChange={(value) => share.setData('permission', value)}>
                                <SelectTrigger id="permission">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="employees.view">View this record</SelectItem>
                                    <SelectItem value="employees.update">View and edit this record</SelectItem>
                                </SelectContent>
                            </Select>
                            {share.errors.permission && <p role="alert" className="mt-1.5 text-sm text-destructive">{share.errors.permission}</p>}
                        </div>
                        <div>
                            <Label htmlFor="share_expires_at">Expires (optional)</Label>
                            <Input id="share_expires_at" type="datetime-local" value={share.data.expires_at} onChange={(event) => share.setData('expires_at', event.target.value)} />
                            {share.errors.expires_at ? (
                                <p role="alert" className="mt-1.5 text-sm text-destructive">{share.errors.expires_at}</p>
                            ) : (
                                <p className="mt-1.5 text-xs text-muted-foreground">Uses your browser's time zone. Leave empty for no expiry.</p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setShareOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={share.processing}>
                                {share.processing ? 'Sharing...' : 'Share record'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        <AuditHistory type="employee" id={employee.id} />
        </AccessShell>
    );
}
