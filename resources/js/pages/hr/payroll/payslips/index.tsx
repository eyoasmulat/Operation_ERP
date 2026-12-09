import { Head, Link } from '@inertiajs/react';

import AccessShell from '@/components/access/access-shell';

type Payslip = {
    id: number;
    period_date: string;
    currency_code: string;
    basic_salary: string | number;
    gross_salary: string | number;
    total_deductions: string | number;
    net_salary: string | number;
    finalized_at: string | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Props = {
    employee: {
        employee_number: string;
        full_name: string;
    };
    payslips: {
        data: Payslip[];
        links: PaginationLink[];
        current_page: number;
        last_page: number;
        total: number;
    };
};

function money(value: string | number, currency: string): string {
    return new Intl.NumberFormat('en', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(Number(value ?? 0));
}

function periodLabel(value: string): string {
    const date = new Date(`${value.slice(0, 10)}T00:00:00`);

    return new Intl.DateTimeFormat('en', {
        month: 'long',
        year: 'numeric',
    }).format(date);
}

export default function EmployeePayslipsIndex({ employee, payslips }: Props) {
    return (
        <AccessShell>
            <Head title="My Payslips" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        My Payslips
                    </h1>

                    <p className="mt-1 text-sm text-muted-foreground">
                        View and print your finalized payroll records.
                    </p>
                </div>

                <div className="rounded-lg border bg-card p-5">
                    <h2 className="font-semibold">{employee.full_name}</h2>

                    <p className="mt-1 text-sm text-muted-foreground">
                        Employee number: {employee.employee_number}
                    </p>
                </div>

                <div className="overflow-hidden rounded-lg border bg-card">
                    <div className="border-b px-5 py-4">
                        <h2 className="font-semibold">Finalized Payslips</h2>

                        <p className="mt-1 text-sm text-muted-foreground">
                            {payslips.total} payslip(s) available
                        </p>
                    </div>

                    {payslips.data.length === 0 ? (
                        <div className="px-5 py-12 text-center">
                            <h3 className="font-medium">No payslips available</h3>

                            <p className="mt-2 text-sm text-muted-foreground">
                                Your finalized payslips will appear here after
                                payroll has been completed.
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left">
                                        <tr>
                                            <th className="px-5 py-3 font-medium">
                                                Payroll Period
                                            </th>
                                            <th className="px-5 py-3 text-right font-medium">
                                                Basic Salary
                                            </th>
                                            <th className="px-5 py-3 text-right font-medium">
                                                Gross Salary
                                            </th>
                                            <th className="px-5 py-3 text-right font-medium">
                                                Deductions
                                            </th>
                                            <th className="px-5 py-3 text-right font-medium">
                                                Net Salary
                                            </th>
                                            <th className="px-5 py-3 text-right font-medium">
                                                Action
                                            </th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {payslips.data.map((payslip) => (
                                            <tr
                                                key={payslip.id}
                                                className="border-t"
                                            >
                                                <td className="px-5 py-4 font-medium">
                                                    {periodLabel(payslip.period_date)}
                                                </td>

                                                <td className="px-5 py-4 text-right tabular-nums">
                                                    {money(
                                                        payslip.basic_salary,
                                                        payslip.currency_code,
                                                    )}
                                                </td>

                                                <td className="px-5 py-4 text-right tabular-nums">
                                                    {money(
                                                        payslip.gross_salary,
                                                        payslip.currency_code,
                                                    )}
                                                </td>

                                                <td className="px-5 py-4 text-right tabular-nums">
                                                    {money(
                                                        payslip.total_deductions,
                                                        payslip.currency_code,
                                                    )}
                                                </td>

                                                <td className="px-5 py-4 text-right font-semibold tabular-nums">
                                                    {money(
                                                        payslip.net_salary,
                                                        payslip.currency_code,
                                                    )}
                                                </td>

                                                <td className="px-5 py-4 text-right">
                                                    <Link
                                                        href={`/my/payslips/${payslip.id}`}
                                                        className="font-medium text-primary hover:underline"
                                                    >
                                                        View payslip
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t px-5 py-4">
                                <p className="text-sm text-muted-foreground">
                                    Page {payslips.current_page} of{' '}
                                    {payslips.last_page}
                                </p>

                                <div className="flex flex-wrap gap-1">
                                    {payslips.links.map((link, index) => (
                                        <Link
                                            key={`${index}-${link.label}`}
                                            href={link.url ?? '#'}
                                            preserveScroll
                                            className={`rounded-md border px-3 py-1.5 text-sm ${
                                                link.active
                                                    ? 'bg-primary text-primary-foreground'
                                                    : 'hover:bg-muted'
                                            } ${
                                                !link.url
                                                    ? 'pointer-events-none opacity-40'
                                                    : ''
                                            }`}
                                            dangerouslySetInnerHTML={{
                                                __html: link.label,
                                            }}
                                        />
                                    ))}
                                </div>
                            </div>
                        </>
                    )}
                </div>
            </div>
        </AccessShell>
    );
}