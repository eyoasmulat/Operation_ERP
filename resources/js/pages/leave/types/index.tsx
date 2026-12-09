
import { Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import LeaveTypeFormModal, {
    type LeaveTypeRow,
} from '@/components/hr/leave-type-form-modal';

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

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';

type TypesProps = {
    stats: {
        total: number;
        active: number;
        needs_approval: number;
        requires_document: number;
        paid: number;
        unpaid: number;
    };
};

type DeactivatingType = {
    id: number;
    name: string;
} | null;

const ALL = '__all__';

const columns: YajraColumn[] = [
    { data: 'type', title: 'Type' },
    { data: 'annual_days', title: 'Days / yr', searchable: false },
    { data: 'counting', title: 'Counting', searchable: false },
    { data: 'rules', title: 'Rules', orderable: false, searchable: false },
    { data: 'requests_count', title: 'Requests', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right',
    },
];

export default function LeaveTypesIndex() {
    const { stats } = usePage<TypesProps>().props;

    const [status, setStatus] = useState('');
    const [counting, setCounting] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    const [form, setForm] = useState<{
        editing: LeaveTypeRow | null;
    } | null>(null);

    const [deactivating, setDeactivating] =
        useState<DeactivatingType>(null);

    const reload = () => {
        setReloadKey((key) => key + 1);
    };

    function setActive(id: number, active: boolean) {
        router.post(
            `/leave/types/${id}/${active ? 'activate' : 'deactivate'}`,
            {},
            {
                preserveScroll: true,
                onSuccess: reload,
            },
        );
    }

    function onAction(action: string, data: DOMStringMap) {
        const id = Number(data.id);

        if (!id) {
            return;
        }

        const name = data.name ?? '';

        if (action === 'leave-type-edit') {
            const editing: LeaveTypeRow = {
                id,
                name,
                code: data.code ?? '',
                description: data.description ?? '',
                annualDays: data.annualDays ?? '',
                dayCounting: data.dayCounting ?? 'working_days',
                isPaid: data.isPaid !== '0',
                requiresApproval: data.approval === '1',
                allowsHalfDay: data.halfDay === '1',
                requiresDocument: data.document === '1',
            };

            setForm({ editing });
            return;
        }

        if (action === 'leave-type-view-requests') {
            router.visit(`/leave?leave_type=${id}`);
            return;
        }

        if (action === 'leave-type-deactivate') {
            setDeactivating({ id, name });
            return;
        }

        if (action === 'leave-type-activate') {
            setActive(id, true);
        }
    }

    const statCards = [
        { value: stats.total, label: 'Leave types' },
        { value: stats.active, label: 'Active' },
        { value: stats.paid, label: 'Paid types' },
        { value: stats.unpaid, label: 'Unpaid types' },
        { value: stats.needs_approval, label: 'Need approval' },
        { value: stats.requires_document, label: 'Require a document' },
    ];

    return (
        <AccessShell
            title="Leave types"
            description="Configure paid and unpaid leave, annual allowances and request rules."
            breadcrumbs={[
                { label: 'HR' },
                { label: 'Leave', href: '/leave' },
                { label: 'Leave types' },
            ]}
            actions={
                <>
                    <Button variant="outline" asChild>
                        <Link href="/leave/holidays">
                            Company holidays
                        </Link>
                    </Button>

                    <Button onClick={() => setForm({ editing: null })}>
                        <Plus />
                        New leave type
                    </Button>
                </>
            }
        >
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {statCards.map((card) => (
                    <div
                        key={card.label}
                        className="rounded-2xl border border-border bg-card px-7 py-5"
                    >
                        <p className="text-[32px] leading-none font-bold tracking-tight text-foreground">
                            {card.value}
                        </p>

                        <p className="mt-2 text-lg text-muted-foreground">
                            {card.label}
                        </p>
                    </div>
                ))}
            </div>

            <YajraTable
                ajaxUrl="/leave/types/data"
                columns={columns}
                order={[0, 'asc']}
                variant="table"
                pageLength={15}
                params={{ status, counting }}
                reloadKey={reloadKey}
                onAction={onAction}
                emptyMessage="No leave types match."
                searchPlaceholder="Search leave types"
                toolbar={
                    <div className="flex flex-wrap items-center gap-2">
                        <Select
                            value={status || ALL}
                            onValueChange={(value) =>
                                setStatus(value === ALL ? '' : value)
                            }
                        >
                            <SelectTrigger
                                size="sm"
                                aria-label="Status"
                                className="h-9 w-auto min-w-32 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)"
                            >
                                <SelectValue />
                            </SelectTrigger>

                            <SelectContent>
                                <SelectItem value={ALL}>
                                    Status: All
                                </SelectItem>
                                <SelectItem value="active">
                                    Status: Active
                                </SelectItem>
                                <SelectItem value="inactive">
                                    Status: Inactive
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        <Select
                            value={counting || ALL}
                            onValueChange={(value) =>
                                setCounting(value === ALL ? '' : value)
                            }
                        >
                            <SelectTrigger
                                size="sm"
                                aria-label="Counting"
                                className="h-9 w-auto min-w-36 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)"
                            >
                                <SelectValue />
                            </SelectTrigger>

                            <SelectContent>
                                <SelectItem value={ALL}>
                                    Counting: All
                                </SelectItem>
                                <SelectItem value="working_days">
                                    Counting: Working days
                                </SelectItem>
                                <SelectItem value="calendar_days">
                                    Counting: Calendar days
                                </SelectItem>
                            </SelectContent>
                        </Select>

                        {(status || counting) && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    setStatus('');
                                    setCounting('');
                                }}
                                className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground"
                            >
                                Clear
                            </Button>
                        )}
                    </div>
                }
            />

            <LeaveTypeFormModal
                open={form !== null}
                onOpenChange={(open) => !open && setForm(null)}
                editing={form?.editing ?? null}
                onSaved={reload}
            />

            <AlertDialog
                open={deactivating !== null}
                onOpenChange={(open) => !open && setDeactivating(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Deactivate {deactivating?.name}?
                        </AlertDialogTitle>

                        <AlertDialogDescription>
                            It can no longer be requested. Existing requests
                            are unchanged, and you can activate it again at
                            any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            Cancel
                        </AlertDialogCancel>

                        <AlertDialogAction
                            onClick={() => {
                                if (deactivating) {
                                    setActive(deactivating.id, false);
                                }

                                setDeactivating(null);
                            }}
                        >
                            Deactivate
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
