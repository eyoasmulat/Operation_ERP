
import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronRight, Pencil, Plus, Power, PowerOff } from 'lucide-react';

import AccessShell from '../../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import FormField from '@/components/ui/form-field';

import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '../../../components/shadcn/alert-dialog';
import { Button } from '../../../components/shadcn/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '../../../components/shadcn/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '../../../components/shadcn/dropdown-menu';
import { Input } from '../../../components/shadcn/input';

type TypeRow = {
    id: number;
    label: string;
    isActive: boolean;
    rect: DOMRect;
};

type TypesPageProps = {
    can: { update: boolean };
};

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'label', title: 'Name' },
    { data: 'key', title: 'Key' },
    { data: 'units_count', title: 'Units', searchable: false },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-16' },
];

export default function UnitTypesIndex() {
    const { can } = usePage<TypesPageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [menu, setMenu] = useState<TypeRow | null>(null);
    const [addOpen, setAddOpen] = useState(false);
    const [renaming, setRenaming] = useState<{ id: number; label: string } | null>(null);
    const [switchOff, setSwitchOff] = useState<{ id: number; label: string } | null>(null);

    const create = useForm({ label: '' });
    const rename = useForm({ label: '' });

    function add(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        create.post('/organization/types', {
            preserveScroll: true,
            onSuccess: () => {
                create.reset();
                setAddOpen(false);
                setReloadKey((key) => key + 1);
            },
        });
    }

    function startRename(type: { id: number; label: string }) {
        rename.setData('label', type.label);
        rename.clearErrors();
        setRenaming(type);
    }

    function saveName(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (renaming) {
            rename.put(`/organization/types/${renaming.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setRenaming(null);
                    setReloadKey((key) => key + 1);
                },
            });
        }
    }

    return (
        <AccessShell
            title="Unit types"
            description="The kinds of organizational unit your company uses, such as departments, branches, teams or projects."
            actions={
                can.update && (
                    <Button onClick={() => setAddOpen(true)}>
                        <Plus /> Add type
                    </Button>
                )
            }
        >
            <nav
                aria-label="Breadcrumb"
                className="-mt-2 flex items-center gap-1.5 text-sm text-muted-foreground"
            >
                <Link
                    href="/organization/units"
                    className="font-medium hover:text-primary"
                >
                    Organizational Units
                </Link>

                <ChevronRight className="size-4" aria-hidden />

                <span className="font-semibold text-foreground">
                    Unit types
                </span>
            </nav>

            <div className="grid items-start gap-5 xl:grid-cols-[1fr_320px]">
                <YajraTable
                    ajaxUrl="/organization/types/data"
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={10}
                    reloadKey={reloadKey}
                    emptyMessage="No unit types yet."
                    searchPlaceholder="Search unit types"
                    onAction={(action, data, element) => {
                        if (action === 'row-menu') {
                            setMenu({
                                id: Number(data.id),
                                label: data.label ?? '',
                                isActive: data.isActive === '1',
                                rect: element.getBoundingClientRect(),
                            });
                        }
                    }}
                />

                {menu && (
                    <DropdownMenu
                        open
                        onOpenChange={(open) => !open && setMenu(null)}
                    >
                        <DropdownMenuTrigger asChild>
                            <span
                                aria-hidden
                                style={{
                                    position: 'fixed',
                                    left: menu.rect.left,
                                    top: menu.rect.top,
                                    width: menu.rect.width,
                                    height: menu.rect.height,
                                    pointerEvents: 'none',
                                }}
                            />
                        </DropdownMenuTrigger>

                        <DropdownMenuContent align="end" className="w-48">
                            <DropdownMenuItem onSelect={() => startRename(menu)}>
                                <Pencil /> Rename
                            </DropdownMenuItem>

                            {menu.isActive ? (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        setSwitchOff({
                                            id: menu.id,
                                            label: menu.label,
                                        })
                                    }
                                >
                                    <PowerOff /> Switch off
                                </DropdownMenuItem>
                            ) : (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        router.post(
                                            `/organization/types/${menu.id}/activate`,
                                            {},
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    setReloadKey((key) => key + 1),
                                            },
                                        )
                                    }
                                >
                                    <Power /> Switch on
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>About unit types</CardTitle>
                        <CardDescription>
                            Types label your units; they do not change what anyone can do.
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-3 text-sm leading-relaxed text-muted-foreground">
                        <p>
                            The key is made from the name and never changes, so renaming a type later is safe.
                        </p>

                        <p>
                            A type that is switched off stays on the units that already use it.
                        </p>
                    </CardContent>
                </Card>
            </div>

            {/* Add unit type dialog */}
            <Dialog open={addOpen} onOpenChange={setAddOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add a unit type</DialogTitle>

                        <DialogDescription>
                            For example Department, Branch, Team or Project.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={add} noValidate className="space-y-4">
                        <FormField
                            label="Name"
                            htmlFor="type_label"
                            required
                            error={
                                create.errors.label ??
                                (create.errors as Record<string, string>).key
                            }
                        >
                            <Input
                                id="type_label"
                                value={create.data.label}
                                onChange={(event) =>
                                    create.setData('label', event.target.value)
                                }
                                autoFocus
                                aria-invalid={Boolean(
                                    create.errors.label ??
                                    (create.errors as Record<string, string>).key
                                )}
                            />
                        </FormField>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setAddOpen(false)}
                            >
                                Cancel
                            </Button>

                            <Button type="submit" disabled={create.processing}>
                                {create.processing ? 'Saving...' : 'Add type'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Rename unit type dialog */}
            <Dialog
                open={renaming !== null}
                onOpenChange={(open) => !open && setRenaming(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Rename type</DialogTitle>

                        <DialogDescription>
                            The key stays the same, so existing units keep this type.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={saveName} noValidate className="space-y-4">
                        <FormField
                            label="Name"
                            htmlFor="rename_label"
                            required
                            error={rename.errors.label}
                        >
                            <Input
                                id="rename_label"
                                value={rename.data.label}
                                onChange={(event) =>
                                    rename.setData('label', event.target.value)
                                }
                                autoFocus
                                aria-invalid={Boolean(rename.errors.label)}
                            />
                        </FormField>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setRenaming(null)}
                            >
                                Cancel
                            </Button>

                            <Button type="submit" disabled={rename.processing}>
                                {rename.processing ? 'Saving...' : 'Save'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Switch off confirmation */}
            <AlertDialog
                open={switchOff !== null}
                onOpenChange={(open) => !open && setSwitchOff(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Switch off {switchOff?.label}?
                        </AlertDialogTitle>

                        <AlertDialogDescription>
                            It stays on the units that already use it. You can switch it on again at any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            Cancel
                        </AlertDialogCancel>

                        <AlertDialogAction
                            onClick={() => {
                                if (switchOff) {
                                    router.post(
                                        `/organization/types/${switchOff.id}/deactivate`,
                                        {},
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                setReloadKey((key) => key + 1),
                                        },
                                    );
                                }

                                setSwitchOff(null);
                            }}
                        >
                            Switch off
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
