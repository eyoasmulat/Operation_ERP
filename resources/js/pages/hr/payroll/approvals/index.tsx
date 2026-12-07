
import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Check, X } from 'lucide-react';

import AccessShell from '@/components/access/access-shell';
import YajraTable, {
    type YajraColumn,
} from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';

type PayrollApprovalPageProps = {
    filters: {
        period: string;
        currency_code: string;
        status: string;
    };
    currencies: string[];
    statuses: string[];
};

type PayrollApprovalActionData = {
    id?: string;
};

const columns: YajraColumn[] = [
    {
        data: 'employee',
        title: 'Employee',
        searchable: true,
    },
    {
        data: 'period_date',
        title: 'Payroll period',
        searchable: false,
    },
    {
        data: 'currency_code',
        title: 'Currency',
        searchable: false,
    },
    {
        data: 'basic_salary',
        title: 'Basic salary',
        searchable: false,
    },
    {
        data: 'gross_salary',
        title: 'Gross salary',
        searchable: false,
    },
    {
        data: 'income_tax',
        title: 'Income tax',
        searchable: false,
    },
    {
        data: 'employee_pension',
        title: 'Employee pension',
        searchable: false,
    },
    {
        data: 'net_salary',
        title: 'Net salary',
        searchable: false,
    },
    {
        data: 'status',
        title: 'Status',
        searchable: false,
    },
    {
        data: 'submitted_at',
        title: 'Submitted at',
        searchable: false,
    },
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right',
    },
];

export default function PayrollApprovalsIndex() {
    const { filters, currencies, statuses } =
        usePage<PayrollApprovalPageProps>().props;

    const [periodFilter, setPeriodFilter] = useState(
        filters.period ?? '',
    );

    const [currencyFilter, setCurrencyFilter] = useState(
        filters.currency_code ?? '',
    );

    const [statusFilter, setStatusFilter] = useState(
        filters.status ?? '',
    );

    const [reloadKey, setReloadKey] = useState(0);

    function handleTableAction(
        action: string,
        data: PayrollApprovalActionData,
    ) {
        const recordId = Number(data.id);

        if (!Number.isInteger(recordId) || recordId <= 0) {
            return;
        }

        if (action === 'payroll-approval-approve') {
            if (
                !window.confirm(
                    'Approve this payroll record?',
                )
            ) {
                return;
            }

            router.post(
                `/hr/payroll/approvals/${recordId}/approve`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setReloadKey((value) => value + 1);
                    },
                },
            );

            return;
        }

        if (action === 'payroll-approval-reject') {
            const reason = window.prompt(
                'Enter the reason for rejecting this payroll record:',
            );

            if (reason === null) {
                return;
            }

            if (reason.trim().length < 5) {
                window.alert(
                    'Please enter a rejection reason of at least 5 characters.',
                );
                return;
            }

            router.post(
                `/hr/payroll/approvals/${recordId}/reject`,
                {
                    rejection_reason: reason.trim(),
                },
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setReloadKey((value) => value + 1);
                    },
                },
            );

            return;
        }

        if (action === 'payroll-approval-finalize') {
            if (
                !window.confirm(
                    'Finalize this approved payroll record? This action completes the approval workflow.',
                )
            ) {
                return;
            }

            router.post(
                `/hr/payroll/approvals/${recordId}/finalize`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setReloadKey((value) => value + 1);
                    },
                },
            );
        }
    }

    const tableToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <Input
                type="month"
                value={periodFilter}
                onChange={(event) =>
                    setPeriodFilter(event.target.value)
                }
                className="w-[170px]"
                aria-label="Filter payroll by month"
            />

            <Select
                value={currencyFilter || 'all'}
                onValueChange={(value) =>
                    setCurrencyFilter(
                        value === 'all' ? '' : value,
                    )
                }
            >
                <SelectTrigger
                    size="sm"
                    className="w-[140px]"
                    aria-label="Filter payroll by currency"
                >
                    <SelectValue placeholder="All currencies" />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value="all">
                        All currencies
                    </SelectItem>

                    {currencies.map((currency) => (
                        <SelectItem
                            key={currency}
                            value={currency}
                        >
                            {currency}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Select
                value={statusFilter || 'all'}
                onValueChange={(value) =>
                    setStatusFilter(
                        value === 'all' ? '' : value,
                    )
                }
            >
                <SelectTrigger
                    size="sm"
                    className="w-[180px]"
                    aria-label="Filter payroll by status"
                >
                    <SelectValue placeholder="All statuses" />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value="all">
                        All statuses
                    </SelectItem>

                    {statuses.map((status) => (
                        <SelectItem
                            key={status}
                            value={status}
                        >
                            {status === 'pending_approval'
                                ? 'Pending Approval'
                                : 'Approved'}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => {
                    setPeriodFilter('');
                    setCurrencyFilter('');
                    setStatusFilter('');
                }}
            >
                Clear filters
            </Button>
        </div>
    );

    return (
        <AccessShell>
            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">
                        Payroll Approvals
                    </h1>

                    <p className="mt-1 text-sm text-muted-foreground">
                        Review submitted payroll calculations,
                        approve or reject pending records, and
                        finalize approved payroll.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="rounded-xl border bg-card p-4">
                        <div className="flex items-center gap-2">
                            <Check className="h-5 w-5 text-muted-foreground" />
                            <h2 className="font-semibold">
                                Pending Approval
                            </h2>
                        </div>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Records waiting for an independent
                            approver.
                        </p>
                    </div>

                    <div className="rounded-xl border bg-card p-4">
                        <div className="flex items-center gap-2">
                            <Check className="h-5 w-5 text-muted-foreground" />
                            <h2 className="font-semibold">
                                Approved
                            </h2>
                        </div>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Records waiting for finalization.
                        </p>
                    </div>
                </div>

                <section className="overflow-hidden rounded-xl border bg-card">
                    <div className="border-b p-4">
                        <div className="flex flex-col gap-1">
                            <h2 className="font-semibold">
                                Payroll approval queue
                            </h2>

                            <p className="text-sm text-muted-foreground">
                                Only submitted and approved payroll
                                records appear here. Draft and
                                rejected records remain in Payroll
                                Preview.
                            </p>
                        </div>
                    </div>

                    <YajraTable
                        ajaxUrl="/hr/payroll/approvals/data"
                        columns={columns}
                        order={null}
                        pageLength={15}
                        params={{
                            period: periodFilter,
                            currency_code: currencyFilter,
                            status: statusFilter,
                        }}
                        reloadKey={reloadKey}
                        toolbar={tableToolbar}
                        emptyMessage="No payroll records are awaiting approval or finalization."
                        searchPlaceholder="Search employee name or number"
                        onAction={handleTableAction}
                    />
                </section>
            </div>
        </AccessShell>
    );
}
