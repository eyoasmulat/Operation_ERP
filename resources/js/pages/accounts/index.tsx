import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Mail, Plus, UserCheck, UserX } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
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
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/shadcn/dropdown-menu';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

type AccountsPageProps = {
    can: { create: boolean; deactivate: boolean };
    errors: Record<string, string>;
};

type RowMenu = {
    id: number;
    name: string;
    email: string;
    canResend: boolean;
    canDeactivate: boolean;
    canReactivate: boolean;
    rect: DOMRect;
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Name' },
    { data: 'email', title: 'Email' },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-16' },
];

export default function AccountsIndex() {
    const { can, errors } = usePage<AccountsPageProps>().props;
    const [inviteOpen, setInviteOpen] = useState(false);
    const [menu, setMenu] = useState<RowMenu | null>(null);
    const [deactivateTarget, setDeactivateTarget] = useState<{ id: number; name: string; email: string } | null>(null);
    const [reloadKey, setReloadKey] = useState(0);
    const form = useForm({ name: '', email: '' });

    function onAction(action: string, data: DOMStringMap, element: HTMLElement) {
        if (action !== 'row-menu') {
            return;
        }

        setMenu({
            id: Number(data.id),
            name: data.name ?? '',
            email: data.email ?? '',
            canResend: data.canResend === '1',
            canDeactivate: data.canDeactivate === '1',
            canReactivate: data.canReactivate === '1',
            rect: element.getBoundingClientRect(),
        });
    }

    function submitInvite(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/accounts', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setInviteOpen(false);
                setReloadKey((key) => key + 1);
            },
        });
    }

    function confirmDeactivate() {
        if (!deactivateTarget) {
            return;
        }

        router.post(`/accounts/${deactivateTarget.id}/deactivate`, {}, {
            preserveScroll: true,
            onSuccess: () => setReloadKey((key) => key + 1),
        });
        setDeactivateTarget(null);
    }

    return (
        <AccessShell
            variant="hero"
            title="User Accounts"
            description="Invite people and manage login account status. Access roles are configured separately."
            actions={
                can.create && (
                    <Button onClick={() => setInviteOpen(true)}>
                        <Plus /> Invite person
                    </Button>
                )
            }
        >
            {errors.account && (
                <p role="alert" className="rounded-xl bg-brand-amber-soft px-4 py-3 text-sm font-medium text-brand-amber-ink">
                    {errors.account}
                </p>
            )}

            <YajraTable
                ajaxUrl="/accounts/data"
                columns={columns}
                order={[0, 'asc']}
                pageLength={20}
                reloadKey={reloadKey}
                onAction={onAction}
                emptyMessage="No accounts yet."
                searchPlaceholder="Search by name or email"
            />

            {menu && (
                <DropdownMenu open onOpenChange={(open) => !open && setMenu(null)}>
                    <DropdownMenuTrigger asChild>
                        <span
                            aria-hidden
                            style={{ position: 'fixed', left: menu.rect.left, top: menu.rect.top, width: menu.rect.width, height: menu.rect.height, pointerEvents: 'none' }}
                        />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-52">
                        {menu.canResend && (
                            <DropdownMenuItem
                                onSelect={() =>
                                    router.post(`/accounts/${menu.id}/resend-invitation`, {}, {
                                        preserveScroll: true,
                                        onSuccess: () => setReloadKey((key) => key + 1),
                                    })
                                }
                            >
                                <Mail /> Resend invitation
                            </DropdownMenuItem>
                        )}
                        {menu.canDeactivate && (
                            <DropdownMenuItem onSelect={() => setDeactivateTarget({ id: menu.id, name: menu.name, email: menu.email })}>
                                <UserX /> Deactivate
                            </DropdownMenuItem>
                        )}
                        {menu.canReactivate && (
                            <DropdownMenuItem
                                onSelect={() =>
                                    router.post(`/accounts/${menu.id}/reactivate`, {}, {
                                        preserveScroll: true,
                                        onSuccess: () => setReloadKey((key) => key + 1),
                                    })
                                }
                            >
                                <UserCheck /> Reactivate
                            </DropdownMenuItem>
                        )}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}

            <Dialog
                open={inviteOpen}
                onOpenChange={(open) => {
                    setInviteOpen(open);
                    if (!open) {
                        form.reset();
                        form.clearErrors();
                    }
                }}
            >
                <DialogContent>
                    <form onSubmit={submitInvite} noValidate>
                        <DialogHeader>
                            <DialogTitle>Invite a person</DialogTitle>
                            <DialogDescription>They receive a link to choose their own password. Access is configured separately under User access.</DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="invite_name">Full name</Label>
                                <Input id="invite_name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} autoFocus />
                                {form.errors.name && <p className="text-sm text-destructive">{form.errors.name}</p>}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="invite_email">Email</Label>
                                <Input id="invite_email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} />
                                {form.errors.email && <p className="text-sm text-destructive">{form.errors.email}</p>}
                            </div>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setInviteOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Sending…' : 'Send invitation'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog open={deactivateTarget !== null} onOpenChange={(open) => !open && setDeactivateTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Deactivate {deactivateTarget?.name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {deactivateTarget?.email} will no longer be able to sign in. You can reactivate the account later.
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
