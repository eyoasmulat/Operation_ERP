
import { useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';

import AccessShell from '@/components/access/access-shell';
import YajraTable, {
    type YajraColumn,
} from '@/components/common/yajra-table';

import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';

type ComponentName = {
    id: number;
    name: string;
    code: string;
    description: string | null;
    is_active: boolean;
};

type Props = {
    can: {
        manage: boolean;
    };
};

type FormData = {
    name: string;
    code: string;
    description: string;
};

const initialForm: FormData = {
    name: '',
    code: '',
    description: '',
};

function RequiredMark() {
    return <span className="text-destructive">*</span>;
}

export default function Index({ can }: Props) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    const [statusFilter, setStatusFilter] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    const form = useForm<FormData>(initialForm);

    const columns: YajraColumn[] = [
        {
            data: 'name',
            name: 'name',
            title: 'Component Name',
        },
        {
            data: 'code',
            name: 'code',
            title: 'Component Code',
        },
        {
            data: 'description',
            name: 'description',
            title: 'Description',
        },
        {
            data: 'is_active',
            name: 'is_active',
            title: 'Status',
        },
        ...(can.manage
            ? [
                  {
                      data: 'actions',
                      name: 'actions',
                      title: 'Actions',
                      orderable: false,
                      searchable: false,
                      className: 'text-right',
                  } as YajraColumn,
              ]
            : []),
    ];

    // Match the Employee Salaries status-filter toolbar.
    const tableToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <Select
                value={statusFilter || 'all'}
                onValueChange={(value) =>
                    setStatusFilter(value === 'all' ? '' : value)
                }
            >
                <SelectTrigger className="w-[160px]">
                    <SelectValue placeholder="All statuses" />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value="all">All statuses</SelectItem>
                    <SelectItem value="active">Active</SelectItem>
                    <SelectItem value="inactive">Inactive</SelectItem>
                </SelectContent>
            </Select>
        </div>
    );

    function openCreate() {
        setEditingId(null);
        form.reset();
        form.clearErrors();
        setModalOpen(true);
    }

    function openEdit(component: ComponentName) {
        setEditingId(component.id);

        form.setData({
            name: component.name ?? '',
            code: component.code ?? '',
            description: component.description ?? '',
        });

        form.clearErrors();
        setModalOpen(true);
    }

    function closeModal() {
        if (form.processing) {
            return;
        }

        setModalOpen(false);
        setEditingId(null);
        form.reset();
        form.clearErrors();
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                setEditingId(null);
                form.reset();
                form.clearErrors();
                setReloadKey((current) => current + 1);
            },
        };

        if (editingId !== null) {
            form.put(
                `/hr/payroll/component-names/${editingId}`,
                options,
            );
        } else {
            form.post('/hr/payroll/component-names', options);
        }
    }

    function handleAction(
        action: string,
        data: Record<string, string>,
    ) {
        const id = Number(data.id);

        if (!id) {
            return;
        }

        if (action === 'component-name-edit') {
            openEdit({
                id,
                name: data.name ?? '',
                code: data.code ?? '',
                description: data.description ?? '',
                is_active:
                    data.isActive === '1' ||
                    data.isActive === 'true',
            });

            return;
        }

        if (action === 'component-name-toggle') {
            const active =
                data.active === '1' ||
                data.active === 'true';

            const actionText = active ? 'deactivate' : 'activate';

            if (
                !window.confirm(
                    `Are you sure you want to ${actionText} this component name?`,
                )
            ) {
                return;
            }

            form.patch(
                `/hr/payroll/component-names/${id}/toggle`,
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setReloadKey((current) => current + 1);
                    },
                },
            );
        }
    }

    return (
        <AccessShell>
            <div className="space-y-6">
                {/* Page heading */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Component Names & Codes
                        </h1>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage reusable payroll component names and
                            codes used when configuring salary components.
                        </p>
                    </div>

                    {can.manage && (
                        <Button onClick={openCreate}>
                            <Plus className="mr-2 h-4 w-4" />
                            Add Component Name
                        </Button>
                    )}
                </div>

                {/* Table section */}
                <section className="overflow-hidden rounded-xl border bg-card">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b p-5">
                        <div>
                            <h2 className="font-semibold">
                                Component Name Register
                            </h2>

                            <p className="text-sm text-muted-foreground">
                                Search, filter and manage payroll component
                                names and their unique codes.
                            </p>
                        </div>
                    </div>

                    <div className="p-4">
                        <YajraTable
                            ajaxUrl="/hr/payroll/component-names/data"
                            columns={columns}
                            order={null}
                            variant="table"
                            pageLength={15}
                            params={{
                                status: statusFilter,
                            }}
                            toolbar={tableToolbar}
                            reloadKey={reloadKey}
                            onAction={handleAction}
                            emptyMessage="No component names found."
                            searchPlaceholder="Search component name or code..."
                        />
                    </div>
                </section>

                {/* Create / Edit modal */}
                {modalOpen && can.manage && (
                    <div className="fixed inset-0 z-50 overflow-y-auto bg-black/50 p-4">
                        <div className="mx-auto my-8 w-full max-w-2xl rounded-xl border bg-card shadow-xl">
                            {/* Modal header */}
                            <div className="flex items-center justify-between border-b p-5">
                                <div>
                                    <h2 className="text-lg font-semibold">
                                        {editingId !== null
                                            ? 'Edit Component Name'
                                            : 'Add Component Name'}
                                    </h2>

                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Register a reusable payroll
                                        component name and code.
                                    </p>
                                </div>

                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    onClick={closeModal}
                                    disabled={form.processing}
                                    title="Close"
                                >
                                    <X className="h-4 w-4" />
                                </Button>
                            </div>

                            {/* Modal form */}
                            <form
                                onSubmit={submit}
                                className="space-y-5 p-5"
                            >
                                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    {/* Component name */}
                                    <div className="space-y-2">
                                        <Label htmlFor="component-name">
                                            Component Name{' '}
                                            <RequiredMark />
                                        </Label>

                                        <Input
                                            id="component-name"
                                            value={form.data.name}
                                            onChange={(event) =>
                                                form.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="e.g. Housing Allowance"
                                            required
                                            maxLength={150}
                                            autoFocus
                                        />

                                        {form.errors.name && (
                                            <p className="text-sm text-destructive">
                                                {form.errors.name}
                                            </p>
                                        )}
                                    </div>

                                    {/* Component code */}
                                    <div className="space-y-2">
                                        <Label htmlFor="component-code">
                                            Component Code{' '}
                                            <RequiredMark />
                                        </Label>

                                        <Input
                                            id="component-code"
                                            value={form.data.code}
                                            onChange={(event) =>
                                                form.setData(
                                                    'code',
                                                    event.target.value
                                                        .toUpperCase()
                                                        .replace(/\s+/g, '_'),
                                                )
                                            }
                                            placeholder="e.g. HOUSING"
                                            required
                                            maxLength={50}
                                        />

                                        <p className="text-xs text-muted-foreground">
                                            Use unique letters, numbers,
                                            underscores or hyphens.
                                        </p>

                                        {form.errors.code && (
                                            <p className="text-sm text-destructive">
                                                {form.errors.code}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                {/* Description */}
                                <div className="space-y-2">
                                    <Label htmlFor="component-description">
                                        Description
                                    </Label>

                                    <Textarea
                                        id="component-description"
                                        value={form.data.description}
                                        onChange={(event) =>
                                            form.setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Enter component description"
                                        rows={3}
                                    />

                                    {form.errors.description && (
                                        <p className="text-sm text-destructive">
                                            {form.errors.description}
                                        </p>
                                    )}
                                </div>

                                {/* Form footer */}
                                <div className="flex justify-end gap-2 border-t pt-4">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={closeModal}
                                        disabled={form.processing}
                                    >
                                        Cancel
                                    </Button>

                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {form.processing
                                            ? 'Saving...'
                                            : editingId !== null
                                              ? 'Update Component Name'
                                              : 'Save Component Name'}
                                    </Button>
                                </div>
                            </form>
                        </div>
                    </div>
                )}
            </div>
        </AccessShell>
    );
}
