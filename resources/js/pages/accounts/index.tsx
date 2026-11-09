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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/shadcn/dropdown-menu';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { IconDownload } from '@/components/ui/icons';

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
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-16' },
];

export default function AccountsIndex() {
    const { can, errors } = usePage<AccountsPageProps>().props;
    const [status, setStatus] = useState('');
    const [inviteOpen, setInviteOpen] = useState(false);
    const [menu, setMenu] = useState<RowMenu | null>(null);
    const [deactivateTarget, setDeactivateTarget] = useState<{ id: number; name: string; email: string } | null>(null);
    const [reloadKey, setReloadKey] = useState(0);
    const form = useForm({ name: '', email: '' });

    const hasActiveFilters = Boolean(status);

    function handleClearFilters() {
        setStatus('');
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleExport(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/accounts/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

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

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Status Filter */}
            <select
                aria-label="Filter by Status"
                value={status}
                onChange={(e) => setStatus(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All</option>
                <option value="active">Status: Active</option>
                <option value="pending">Status: Pending</option>
                <option value="deactivated">Status: Deactivated</option>
            </select>

            {/* Clear Filters */}
            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 px-2 text-xs font-medium text-muted-foreground hover:text-foreground underline underline-offset-4"
                >
                    Clear filters
                </button>
            )}

            {/* Export Dropdown */}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-10 gap-2 rounded-[10px] border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/15"
                    >
                        <IconDownload className="size-3.5 text-muted-foreground" />
                        <span>Export</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel className="text-xs font-semibold">Direct Download</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')} className="cursor-pointer text-xs">
                        Download CSV (.csv)
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')} className="cursor-pointer text-xs">
                        Download Excel (.xlsx)
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-xs font-semibold">Background Export (&gt;500 rows)</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv', true)} className="cursor-pointer text-xs">
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx', true)} className="cursor-pointer text-xs">
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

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
                toolbar={toolbar}
                params={status ? { status } : {}}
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
                            <DropdownMenuItem
                                onSelect={() => setDeactivateTarget({ id: menu.id, name: menu.name, email: menu.email })}
                                className="text-destructive focus:text-destructive"
                            >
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

            <Dialog open={inviteOpen} onOpenChange={setInviteOpen}>
                <DialogContent>
                    <form onSubmit={submitInvite} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>Invite a new user</DialogTitle>
                            <DialogDescription>They will receive an email invitation to set their password.</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label htmlFor="invite-name">Full name</Label>
                            <Input
                                id="invite-name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="e.g. Jane Doe"
                                required
                            />
                            {form.errors.name && <p className="text-xs text-destructive">{form.errors.name}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="invite-email">Work email</Label>
                            <Input
                                id="invite-email"
                                type="email"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                                placeholder="jane@company.com"
                                required
                            />
                            {form.errors.email && <p className="text-xs text-destructive">{form.errors.email}</p>}
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setInviteOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                Send invitation
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog open={deactivateTarget !== null} onOpenChange={(open) => !open && setDeactivateTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Deactivate account?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {deactivateTarget?.name} ({deactivateTarget?.email}) will no longer be able to log in. You can reactivate their
                            account at any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={confirmDeactivate} className="bg-destructive text-destructive-foreground hover:bg-destructive/90">
                            Deactivate
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
