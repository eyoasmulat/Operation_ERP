
import { FormEvent, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, Pencil, Plus, Power, PowerOff } from 'lucide-react';

import AccessShell from '../../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';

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

import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '../../../components/shadcn/dialog';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';

import { Input } from '../../../components/shadcn/input';
import { Label } from '../../../components/shadcn/label';

type JobTitleRow = {
    id: number;
    name: string;
    description: string;
    isActive: boolean;
    rect: DOMRect;
};

type StatusConfirmation = {
    id: number;
    name: string;
    isActive: boolean;
};

const columns: YajraColumn[] = [
    {
        data: 'name',
        title: 'Job Title',
    },
    {
        data: 'description',
        title: 'Description',
        defaultContent: '-',
    },
    {
        data: 'status',
        title: 'Status',
        orderable: false,
        searchable: false,
    },
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right w-16',
    },
];

export default function JobTitlesIndex() {
    const [reloadKey, setReloadKey] = useState(0);
    const [menu, setMenu] = useState<JobTitleRow | null>(null);
    const [addOpen, setAddOpen] = useState(false);
    const [editing, setEditing] = useState<{
        id: number;
        name: string;
    } | null>(null);

    const [statusConfirmation, setStatusConfirmation] =
        useState<StatusConfirmation | null>(null);

    const form = useForm({
        name: '',
        description: '',
    });

    function openAddDialog() {
        form.reset();
        form.clearErrors();
        setAddOpen(true);
    }

    function startEdit(title: {
        id: number;
        name: string;
        description: string;
    }) {
        form.setData({
            name: title.name,
            description: title.description ?? '',
        });

        form.clearErrors();

        setEditing({
            id: title.id,
            name: title.name,
        });
    }

    function closeEditDialog() {
        setEditing(null);
        form.reset();
        form.clearErrors();
    }

    function createJobTitle(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.post('/hr/job-titles', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setAddOpen(false);
                setReloadKey((key) => key + 1);
            },
        });
    }

    function updateJobTitle(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!editing) {
            return;
        }

        form.put(`/hr/job-titles/${editing.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                closeEditDialog();
                setReloadKey((key) => key + 1);
            },
        });
    }

    function changeStatus() {
        if (!statusConfirmation) {
            return;
        }

        router.patch(
            `/hr/job-titles/${statusConfirmation.id}/status`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setStatusConfirmation(null);
                    setReloadKey((key) => key + 1);
                },
            },
        );
    }

    return (
        <AccessShell
            title="Job Titles"
            description="Manage the job titles used in your organization."
            actions={
                <Button onClick={openAddDialog}>
                    <Plus />
                    Add Job Title
                </Button>
            }
        >
            <nav
                aria-label="Breadcrumb"
                className="-mt-2 flex items-center gap-1.5 text-sm text-muted-foreground"
            >
                <Link
                    href="/hr"
                    className="font-medium hover:text-primary"
                >
                    HR
                </Link>

                <ChevronRight className="size-4" aria-hidden />

                <span className="font-semibold text-foreground">
                    Job Titles
                </span>
            </nav>

            <div className="w-full">
                <YajraTable
                    ajaxUrl="/hr/job-titles/data"
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={10}
                    reloadKey={reloadKey}
                    emptyMessage="No job titles found."
                    searchPlaceholder="Search job titles"
                    onAction={(action, data, element) => {
                        if (action === 'row-menu') {
                            setMenu({
                                id: Number(data.id),
                                name: data.name ?? '',
                                description: data.description ?? '',
                                isActive:
                                    data.isActive === '1' ||
                                    data.isActive === 'true',
                                rect: element.getBoundingClientRect(),
                            });
                        }
                    }}
                />
            </div>

            {/* Row Actions Menu */}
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
                        <DropdownMenuItem
                            onSelect={() => {
                                startEdit(menu);
                                setMenu(null);
                            }}
                        >
                            <Pencil />
                            Edit
                        </DropdownMenuItem>

                        <DropdownMenuItem
                            onSelect={() => {
                                setStatusConfirmation({
                                    id: menu.id,
                                    name: menu.name,
                                    isActive: menu.isActive,
                                });
                                setMenu(null);
                            }}
                        >
                            {menu.isActive ? (
                                <>
                                    <PowerOff />
                                    Deactivate
                                </>
                            ) : (
                                <>
                                    <Power />
                                    Activate
                                </>
                            )}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            )}

            {/* Create Job Title Dialog */}
            <Dialog open={addOpen} onOpenChange={setAddOpen}>
                <DialogContent>
                    <form onSubmit={createJobTitle}>
                        <DialogHeader>
                            <DialogTitle>
                                Add Job Title
                            </DialogTitle>

                            <DialogDescription>
                                Enter the details of the new job title.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4 py-5">
                            <div className="space-y-2">
                                <Label htmlFor="create-name">
                                    Job Title Name
                                </Label>

                                <Input
                                    id="create-name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    placeholder="Example: Finance Manager"
                                    required
                                />

                                {form.errors.name && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.name}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="create-description">
                                    Description
                                </Label>

                                <textarea
                                    id="create-description"
                                    value={form.data.description}
                                    onChange={(event) =>
                                        form.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Enter job title description"
                                    rows={4}
                                    className="flex min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                />

                                {form.errors.description && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.description}
                                    </p>
                                )}
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setAddOpen(false)}
                            >
                                Cancel
                            </Button>

                            <Button
                                type="submit"
                                disabled={form.processing}
                            >
                                {form.processing
                                    ? 'Saving...'
                                    : 'Create Job Title'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Job Title Dialog */}
            <Dialog
                open={editing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        closeEditDialog();
                    }
                }}
            >
                <DialogContent>
                    <form onSubmit={updateJobTitle}>
                        <DialogHeader>
                            <DialogTitle>
                                Edit Job Title
                            </DialogTitle>

                            <DialogDescription>
                                Update the job title information.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4 py-5">
                            <div className="space-y-2">
                                <Label htmlFor="edit-name">
                                    Job Title Name
                                </Label>

                                <Input
                                    id="edit-name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    required
                                />

                                {form.errors.name && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.name}
                                    </p>
                                )}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="edit-description">
                                    Description
                                </Label>

                                <textarea
                                    id="edit-description"
                                    value={form.data.description}
                                    onChange={(event) =>
                                        form.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    rows={4}
                                    className="flex min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                />

                                {form.errors.description && (
                                    <p className="text-sm text-destructive">
                                        {form.errors.description}
                                    </p>
                                )}
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closeEditDialog}
                            >
                                Cancel
                            </Button>

                            <Button
                                type="submit"
                                disabled={form.processing}
                            >
                                {form.processing
                                    ? 'Updating...'
                                    : 'Update Job Title'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Activate / Deactivate Confirmation */}
            <AlertDialog
                open={statusConfirmation !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setStatusConfirmation(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {statusConfirmation?.isActive
                                ? 'Deactivate Job Title?'
                                : 'Activate Job Title?'}
                        </AlertDialogTitle>

                        <AlertDialogDescription>
                            Are you sure you want to{' '}
                            {statusConfirmation?.isActive
                                ? 'deactivate'
                                : 'activate'}{' '}
                            <strong>{statusConfirmation?.name}</strong>?
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            Cancel
                        </AlertDialogCancel>

                        <AlertDialogAction onClick={changeStatus}>
                            Confirm
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
