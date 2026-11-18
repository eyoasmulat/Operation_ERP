
import { type FormEvent, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';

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

import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '../../../components/shadcn/dialog';

import { Input } from '../../../components/shadcn/input';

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
        className: 'text-right w-24',
    },
];

export default function JobTitlesIndex() {
    const [reloadKey, setReloadKey] = useState(0);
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
                    onAction={(action, data) => {
                        const id = Number(data.id);
                        const name = String(data.name ?? '');
                        const description = String(data.description ?? '');

                        if (!id) {
                            return;
                        }

                        const isActive =
                            data.isActive === '1' ||
                            data.isActive === 1 ||
                            data.isActive === true ||
                            data.isActive === 'true';

                        if (action === 'job-title-edit') {
                            startEdit({
                                id,
                                name,
                                description,
                            });
                        }

                        if (
                            action === 'job-title-deactivate' ||
                            action === 'job-title-activate'
                        ) {
                            setStatusConfirmation({
                                id,
                                name,
                                isActive,
                            });
                        }
                    }}
                />
            </div>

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
                            <FormField
                                label="Job Title Name"
                                htmlFor="create-name"
                                required
                                error={form.errors.name}
                            >
                                <Input
                                    id="create-name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    placeholder="Example: Finance Manager"
                                    required
                                />
                            </FormField>

                            <FormField
                                label="Description"
                                htmlFor="create-description"
                                error={form.errors.description}
                            >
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
                            </FormField>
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
                            <FormField
                                label="Job Title Name"
                                htmlFor="edit-name"
                                required
                                error={form.errors.name}
                            >
                                <Input
                                    id="edit-name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    required
                                />
                            </FormField>

                            <FormField
                                label="Description"
                                htmlFor="edit-description"
                                error={form.errors.description}
                            >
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
                            </FormField>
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
                                ? 'Deactivate job title?'
                                : 'Activate job title?'}
                        </AlertDialogTitle>

                        <AlertDialogDescription>
                            Are you sure you want to{' '}
                            {statusConfirmation?.isActive
                                ? 'deactivate'
                                : 'activate'}{' '}
                            <strong>{statusConfirmation?.name}</strong>?
                            {statusConfirmation?.isActive &&
                                ' It will no longer be available for new assignments.'}
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            Cancel
                        </AlertDialogCancel>

                        <AlertDialogAction
                            onClick={changeStatus}
                            className={
                                statusConfirmation?.isActive
                                    ? 'bg-destructive text-destructive-foreground hover:bg-destructive/90'
                                    : ''
                            }
                        >
                            {statusConfirmation?.isActive
                                ? 'Deactivate'
                                : 'Activate'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
