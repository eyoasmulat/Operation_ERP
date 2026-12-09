
import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Eye } from 'lucide-react';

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

type PayrollHistoryPageProps = {
    filters: {
        period: string;
        currency_code: string;
        status: string;
    };
    currencies: string[];
    statuses: string[];
};

type PayrollHistoryActionData = {
    id?: string | number;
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
        data: 'other_deductions',
        title: 'Other deductions',
        searchable: false,
    },
    {
        data: 'total_deductions',
        title: 'Total deductions',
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
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right',
    },
];

export default function PayrollHistoryIndex() {
    const { filters, currencies, statuses } =
        usePage<PayrollHistoryPageProps>().props;

    const [periodFilter, setPeriodFilter] = useState(
        filters.period ?? '',
    );

    const [currencyFilter, setCurrencyFilter] = useState(
        filters.currency_code ?? '',
    );

    const [statusFilter, setStatusFilter] = useState(
        filters.status ?? '',
    );

    function handleTableAction(
        action: string,
        data: PayrollHistoryActionData,
    ) {
        if (action !== 'payroll-history-view') {
            return;
        }

        const recordId = Number(data.id);

        if (!Number.isInteger(recordId) || recordId <= 0) {
            return;
        }

        router.visit(`/hr/payroll/history/${recordId}`);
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
                    setCurrencyFilter(value === 'all' ? '' : value)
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
                        <SelectItem key={currency} value={currency}>
                            {currency}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Select
                value={statusFilter || 'all'}
                onValueChange={(value) =>
                    setStatusFilter(value === 'all' ? '' : value)
                }
            >
                <SelectTrigger
                    size="sm"
                    className="w-[150px]"
                    aria-label="Filter payroll by status"
                >
                    <SelectValue placeholder="All statuses" />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value="all">
                        All statuses
                    </SelectItem>

                    {statuses.map((status) => (
                        <SelectItem key={status} value={status}>
                            {status.charAt(0).toUpperCase() +
                                status.slice(1)}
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
                        Payroll History
                    </h1>

                    <p className="mt-1 text-sm text-muted-foreground">
                        Review previously saved payroll calculations,
                        employee deductions and net salaries.
                    </p>
                </div>

                <section className="overflow-hidden rounded-xl border bg-card">
                    <div className="border-b p-4">
                        <div className="flex flex-col gap-1">
                            <h2 className="font-semibold">
                                Saved payroll records
                            </h2>

                            <p className="text-sm text-muted-foreground">
                                Historical payroll values are displayed
                                from their saved calculation snapshots.
                            </p>
                        </div>
                    </div>

                    <YajraTable
                        ajaxUrl="/hr/payroll/history/data"
                        columns={columns}
                        order={null}
                        pageLength={15}
                        params={{
                            period: periodFilter,
                            currency_code: currencyFilter,
                            status: statusFilter,
                        }}
                        toolbar={tableToolbar}
                        emptyMessage="No saved payroll records found."
                        searchPlaceholder="Search employee name or number"
                        onAction={handleTableAction}
                    />
                </section>
            </div>
        </AccessShell>
    );
}
