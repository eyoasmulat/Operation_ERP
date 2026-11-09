import { Link, router, usePage } from '@inertiajs/react';
import { Copy, Pencil, Plus, Power, PowerOff } from 'lucide-react';
import { FormEvent, useState } from 'react';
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

type RolesPageProps = {
    can: { create: boolean; update: boolean };
    errors: Record<string, string>;
};

type RowMenu = {
    id: number;
    name: string;
    canDuplicate: boolean;
    canActivate: boolean;
    canDeactivate: boolean;
    rect: DOMRect;
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Role' },
    { data: 'data_scope_label', title: 'Reach', searchable: false },
    { data: 'permissions_count', title: 'Permissions', searchable: false },
    { data: 'users_count', title: 'People', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-16' },
];

export default function RolesIndex() {
    const { can, errors } = usePage<RolesPageProps>().props;
    const [menu, setMenu] = useState<RowMenu | null>(null);
    const [duplicating, setDuplicating] = useState<{ id: number; name: string } | null>(null);
    const [copyName, setCopyName] = useState('');
    const [deactivateTarget, setDeactivateTarget] = useState<{ id: number; name: string } | null>(null);
    const [reloadKey, setReloadKey] = useState(0);

    function onAction(action: string, data: DOMStringMap, element: HTMLElement) {
        if (action !== 'row-menu') {
            return;
        }

        setMenu({
            id: Number(data.id),
            name: data.name ?? '',
            canDuplicate: data.canDuplicate === '1',
            canActivate: data.canActivate === '1',
            canDeactivate: data.canDeactivate === '1',
            rect: element.getBoundingClientRect(),
        });
    }

    function openDuplicate(id: number, name: string) {
        setDuplicating({ id, name });
        setCopyName(`${name} copy`);
    }

    function closeDuplicate() {
        setDuplicating(null);
        setCopyName('');
    }

    function submitDuplicate(event?: FormEvent) {
        event?.preventDefault();
        if (!duplicating || copyName.trim() === '') {
            return;
        }

        router.post(
            `/access/roles/${duplicating.id}/duplicate`,
            { name: copyName },
            {
                preserveScroll: true,
                onSuccess: () => {
                    closeDuplicate();
                    setReloadKey((key) => key + 1);
                },
            },
        );
    }

    function confirmDeactivate() {
        if (!deactivateTarget) {
            return;
        }

        router.post(`/access/roles/${deactivateTarget.id}/deactivate`, {}, {
            preserveScroll: true,
            onSuccess: () => setReloadKey((key) => key + 1),
        });
        setDeactivateTarget(null);
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/access/roles/export?${params.toString()}`;
    }

    const toolbar = (
        <div className="flex items-center gap-2">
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
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuLabel className="text-xs font-semibold">Direct Download</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')} className="cursor-pointer text-xs">
                        Download CSV (.csv)
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')} className="cursor-pointer text-xs">
                        Download Excel (.xlsx)
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title="Access Roles"
            description="Named roles bundling permissions with a visibility ceiling. Assign them to people, to entire departments, or use them as templates."
            actions={
                can.create && (
                    <Button asChild>
                        <Link href="/access/roles/create">
                            <Plus /> New role
                        </Link>
                    </Button>
                )
            }
        >
            <YajraTable
                ajaxUrl="/access/roles/data"
                columns={columns}
                order={[0, 'asc']}
                pageLength={20}
                variant="table"
                toolbar={toolbar}
                reloadKey={reloadKey}
                onAction={onAction}
                emptyMessage="No roles yet."
                searchPlaceholder="Search roles…"
            />

            {menu && (
                <DropdownMenu open onOpenChange={(open) => !open && setMenu(null)}>
                    <DropdownMenuTrigger asChild>
                        <span
                            aria-hidden
                            style={{ position: 'fixed', left: menu.rect.left, top: menu.rect.top, width: menu.rect.width, height: menu.rect.height, pointerEvents: 'none' }}
                        />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-48">
                        <DropdownMenuItem onSelect={() => router.visit(`/access/roles/${menu.id}/edit`)}>
                            <Pencil /> Edit
                        </DropdownMenuItem>
                        {menu.canDuplicate && (
                            <DropdownMenuItem onSelect={() => openDuplicate(menu.id, menu.name)}>
                                <Copy /> Duplicate
                            </DropdownMenuItem>
                        )}
                        {(menu.canActivate || menu.canDeactivate) && <DropdownMenuSeparator />}
                        {menu.canActivate && (
                            <DropdownMenuItem
                                onSelect={() =>
                                    router.post(`/access/roles/${menu.id}/activate`, {}, {
                                        preserveScroll: true,
                                        onSuccess: () => setReloadKey((key) => key + 1),
                                    })
                                }
                            >
                                <Power /> Activate
                            </DropdownMenuItem>
                        )}
                        {menu.canDeactivate && (
                            <DropdownMenuItem
                                onSelect={() => setDeactivateTarget({ id: menu.id, name: menu.name })}
                                className="text-destructive focus:text-destructive"
                            >
                                <PowerOff /> Deactivate
                            </DropdownMenuItem>
                        )}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}

            <Dialog open={duplicating !== null} onOpenChange={(open) => !open && closeDuplicate()}>
                <DialogContent>
                    <form onSubmit={submitDuplicate} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>Duplicate {duplicating?.name}</DialogTitle>
                            <DialogDescription>
                                Creates an inactive copy with the same permissions and scope ceiling. People assigned to the original are not copied.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label htmlFor="dup-name">Name for the copy</Label>
                            <Input
                                id="dup-name"
                                value={copyName}
                                onChange={(e) => setCopyName(e.target.value)}
                                placeholder="e.g. Sales Lead — West"
                                required
                            />
                            {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={closeDuplicate}>
                                Cancel
                            </Button>
                            <Button type="submit">Duplicate role</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog open={deactivateTarget !== null} onOpenChange={(open) => !open && setDeactivateTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Deactivate {deactivateTarget?.name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            People currently assigned this role will immediately lose the permissions it gives. You can reactivate the role at any
                            time.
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
