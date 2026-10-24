import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronRight, Pencil, Plus, Power, PowerOff, MoreHorizontal } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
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
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/shadcn/dropdown-menu';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

type TypeRow = { id: number; key: string; label: string; is_active: boolean; units_count: number };

type TypesPageProps = {
    types: TypeRow[];
    can: { update: boolean };
};

export default function UnitTypesIndex() {
    const { types, can } = usePage<TypesPageProps>().props;
    const [addOpen, setAddOpen] = useState(false);
    const [renaming, setRenaming] = useState<TypeRow | null>(null);
    const [switchOff, setSwitchOff] = useState<TypeRow | null>(null);

    const create = useForm({ label: '' });
    const rename = useForm({ label: '' });

    function add(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        create.post('/organization/types', {
            preserveScroll: true,
            onSuccess: () => {
                create.reset();
                setAddOpen(false);
            },
        });
    }

    function startRename(type: TypeRow) {
        rename.setData('label', type.label);
        rename.clearErrors();
        setRenaming(type);
    }

    function saveName(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (renaming) {
            rename.put(`/organization/types/${renaming.id}`, { preserveScroll: true, onSuccess: () => setRenaming(null) });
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
            <nav aria-label="Breadcrumb" className="-mt-2 flex items-center gap-1.5 text-sm text-muted-foreground">
                <Link href="/organization/units" className="font-medium hover:text-primary">
                    Organizational Units
                </Link>
                <ChevronRight className="size-4" aria-hidden />
                <span className="font-semibold text-foreground">Unit types</span>
            </nav>

            <div className="grid items-start gap-5 xl:grid-cols-[1fr_320px]">
                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="bg-background text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-6 py-3">Name</th>
                                    <th className="px-6 py-3">Key</th>
                                    <th className="px-6 py-3">Units</th>
                                    <th className="px-6 py-3">Status</th>
                                    <th className="w-16 px-6 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {types.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="px-6 py-10 text-center text-muted-foreground">
                                            No unit types yet.
                                        </td>
                                    </tr>
                                )}
                                {types.map((type) => (
                                    <tr key={type.id} className="hover:bg-secondary/40">
                                        <td className="px-6 py-4 font-semibold">{type.label}</td>
                                        <td className="px-6 py-4 font-mono text-xs text-muted-foreground">{type.key}</td>
                                        <td className="px-6 py-4 text-muted-foreground">{type.units_count}</td>
                                        <td className="px-6 py-4">
                                            <Badge variant={type.is_active ? 'default' : 'muted'}>{type.is_active ? 'Active' : 'Off'}</Badge>
                                        </td>
                                        <td className="px-6 py-4 text-right">
                                            {can.update && (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" className="size-8 text-muted-foreground" aria-label={`Actions for ${type.label}`}>
                                                            <MoreHorizontal />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem onSelect={() => startRename(type)}>
                                                            <Pencil /> Rename
                                                        </DropdownMenuItem>
                                                        {type.is_active ? (
                                                            <DropdownMenuItem onSelect={() => setSwitchOff(type)}>
                                                                <PowerOff /> Switch off
                                                            </DropdownMenuItem>
                                                        ) : (
                                                            <DropdownMenuItem onSelect={() => router.post(`/organization/types/${type.id}/activate`, {}, { preserveScroll: true })}>
                                                                <Power /> Switch on
                                                            </DropdownMenuItem>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>About unit types</CardTitle>
                        <CardDescription>Types label your units; they do not change what anyone can do.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm leading-relaxed text-muted-foreground">
                        <p>The key is made from the name and never changes, so renaming a type later is safe.</p>
                        <p>A type that is switched off stays on the units that already use it.</p>
                    </CardContent>
                </Card>
            </div>

            <Dialog open={addOpen} onOpenChange={setAddOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add a unit type</DialogTitle>
                        <DialogDescription>For example Department, Branch, Team or Project.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={add} noValidate className="space-y-4">
                        <div>
                            <Label htmlFor="type_label">Name</Label>
                            <Input id="type_label" value={create.data.label} onChange={(event) => create.setData('label', event.target.value)} autoFocus aria-invalid={Boolean(create.errors.label)} />
                            {(create.errors.label ?? (create.errors as Record<string, string>).key) && (
                                <p role="alert" className="mt-1.5 text-sm text-destructive">
                                    {create.errors.label ?? (create.errors as Record<string, string>).key}
                                </p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setAddOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={create.processing}>
                                {create.processing ? 'Saving...' : 'Add type'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={renaming !== null} onOpenChange={(open) => !open && setRenaming(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Rename type</DialogTitle>
                        <DialogDescription>The key stays the same, so existing units keep this type.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={saveName} noValidate className="space-y-4">
                        <div>
                            <Label htmlFor="rename_label">Name</Label>
                            <Input id="rename_label" value={rename.data.label} onChange={(event) => rename.setData('label', event.target.value)} autoFocus aria-invalid={Boolean(rename.errors.label)} />
                            {rename.errors.label && (
                                <p role="alert" className="mt-1.5 text-sm text-destructive">
                                    {rename.errors.label}
                                </p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setRenaming(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={rename.processing}>
                                {rename.processing ? 'Saving...' : 'Save'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog open={switchOff !== null} onOpenChange={(open) => !open && setSwitchOff(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Switch off {switchOff?.label}?</AlertDialogTitle>
                        <AlertDialogDescription>It stays on the units that already use it. You can switch it on again at any time.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (switchOff) {
                                    router.post(`/organization/types/${switchOff.id}/deactivate`, {}, { preserveScroll: true });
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
