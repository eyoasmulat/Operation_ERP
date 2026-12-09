import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';

import AccessShell from '@/components/access/access-shell';
import { Button } from '@/components/shadcn/button';

type PayrollRecord = {
    id: number;
    period_date: string;
    country_code: string | null;
    currency_code: string;
    employee_number: string;
    employee_name: string;
    basic_salary: string | number;
    gross_salary: string | number;
    taxable_income: string | number;
    pensionable_income: string | number;
    income_tax: string | number;
    employee_pension: string | number;
    employer_pension: string | number;
    other_deductions: string | number;
    statutory_deductions: string | number;
    total_deductions: string | number;
    net_before_statutory: string | number;
    net_salary: string | number;
    total_employer_cost: string | number;
    finalized_at: string | null;
};

type Props = {
    employee: {
        employee_number: string;
        full_name: string;
    };
    record: PayrollRecord;
};

function money(value: string | number, currency: string): string {
    return new Intl.NumberFormat('en', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(Number(value ?? 0));
}

function dateLabel(value: string): string {
    const date = new Date(`${value.slice(0, 10)}T00:00:00`);

    return new Intl.DateTimeFormat('en', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(date);
}

function periodLabel(value: string): string {
    const date = new Date(`${value.slice(0, 10)}T00:00:00`);

    return new Intl.DateTimeFormat('en', {
        month: 'long',
        year: 'numeric',
    }).format(date);
}

function AmountRow({
    label,
    value,
    currency,
    emphasized = false,
}: {
    label: string;
    value: string | number;
    currency: string;
    emphasized?: boolean;
}) {
    return (
        <div
            className={`flex items-center justify-between gap-4 border-b py-3 last:border-b-0 ${
                emphasized ? 'font-semibold' : ''
            }`}
        >
            <span>{label}</span>

            <span className="text-right tabular-nums">
                {money(value, currency)}
            </span>
        </div>
    );
}

export default function EmployeePayslipShow({ employee, record }: Props) {
    const currency = record.currency_code;

    return (
        <AccessShell>
            <Head title={`Payslip - ${periodLabel(record.period_date)}`} />

            <style>{`
                @media print {
                    body * {
                        visibility: hidden !important;
                    }

                    .payslip-print,
                    .payslip-print * {
                        visibility: visible !important;
                    }

                    .payslip-print {
                        position: absolute !important;
                        inset: 0 !important;
                        width: 100% !important;
                        margin: 0 !important;
                        padding: 24px !important;
                        border: 0 !important;
                        box-shadow: none !important;
                        background: white !important;
                        color: black !important;
                    }

                    .payslip-print .no-print {
                        display: none !important;
                    }
                }
            `}</style>

            <div className="space-y-6">
                <div className="no-print flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Payslip
                        </h1>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Payroll period: {periodLabel(record.period_date)}
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/my/payslips">
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Back to My Payslips
                            </Link>
                        </Button>

                        <Button onClick={() => window.print()}>
                            <Printer className="mr-2 h-4 w-4" />
                            Print Payslip
                        </Button>
                    </div>
                </div>

                <div className="payslip-print mx-auto max-w-3xl rounded-lg border bg-white p-6 text-black shadow-sm sm:p-10">
                    <div className="border-b pb-6 text-center">
                        <h2 className="text-2xl font-bold tracking-wide">
                            PAYSLIP
                        </h2>

                        <p className="mt-2 text-lg font-medium">
                            {periodLabel(record.period_date)}
                        </p>

                        <p className="mt-1 text-sm text-gray-600">
                            Finalized payroll statement
                        </p>
                    </div>

                    <div className="grid gap-4 border-b py-6 sm:grid-cols-2">
                        <div>
                            <p className="text-xs uppercase tracking-wide text-gray-500">
                                Employee Name
                            </p>

                            <p className="mt-1 font-semibold">
                                {employee.full_name}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs uppercase tracking-wide text-gray-500">
                                Employee Number
                            </p>

                            <p className="mt-1 font-semibold">
                                {employee.employee_number}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs uppercase tracking-wide text-gray-500">
                                Payroll Period
                            </p>

                            <p className="mt-1 font-semibold">
                                {periodLabel(record.period_date)}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs uppercase tracking-wide text-gray-500">
                                Currency
                            </p>

                            <p className="mt-1 font-semibold">
                                {currency}
                            </p>
                        </div>
                    </div>

                    <div className="grid gap-8 py-6 sm:grid-cols-2">
                        <section>
                            <h3 className="mb-3 border-b pb-2 font-semibold">
                                Earnings
                            </h3>

                            <AmountRow
                                label="Basic Salary"
                                value={record.basic_salary}
                                currency={currency}
                            />

                            <AmountRow
                                label="Gross Salary"
                                value={record.gross_salary}
                                currency={currency}
                                emphasized
                            />

                            <div className="mt-4 space-y-2 text-sm text-gray-600">
                                <p>
                                    Taxable Income:{' '}
                                    {money(record.taxable_income, currency)}
                                </p>

                                <p>
                                    Pensionable Income:{' '}
                                    {money(record.pensionable_income, currency)}
                                </p>
                            </div>
                        </section>

                        <section>
                            <h3 className="mb-3 border-b pb-2 font-semibold">
                                Deductions
                            </h3>

                            <AmountRow
                                label="Income Tax"
                                value={record.income_tax}
                                currency={currency}
                            />

                            <AmountRow
                                label="Employee Pension"
                                value={record.employee_pension}
                                currency={currency}
                            />

                            <AmountRow
                                label="Other Deductions"
                                value={record.other_deductions}
                                currency={currency}
                            />

                            <AmountRow
                                label="Statutory Deductions"
                                value={record.statutory_deductions}
                                currency={currency}
                            />

                            <AmountRow
                                label="Total Deductions"
                                value={record.total_deductions}
                                currency={currency}
                                emphasized
                            />
                        </section>
                    </div>

                    <div className="rounded-lg border-2 border-black p-5">
                        <p className="text-sm font-medium uppercase tracking-wide">
                            Net Salary Payable
                        </p>

                        <p className="mt-2 text-3xl font-bold tabular-nums">
                            {money(record.net_salary, currency)}
                        </p>
                    </div>

                    <div className="mt-6 border-t pt-5 text-sm">
                        <div className="flex justify-between gap-4">
                            <span className="text-gray-600">
                                Net Before Statutory
                            </span>

                            <span className="font-medium tabular-nums">
                                {money(record.net_before_statutory, currency)}
                            </span>
                        </div>

                        <div className="mt-3 flex justify-between gap-4">
                            <span className="text-gray-600">
                                Employer Pension
                            </span>

                            <span className="font-medium tabular-nums">
                                {money(record.employer_pension, currency)}
                            </span>
                        </div>

                        <div className="mt-3 flex justify-between gap-4">
                            <span className="text-gray-600">
                                Total Employer Cost
                            </span>

                            <span className="font-medium tabular-nums">
                                {money(record.total_employer_cost, currency)}
                            </span>
                        </div>
                    </div>

                    <div className="mt-8 border-t pt-4 text-center text-xs text-gray-500">
                        <p>
                            This payslip was generated from a finalized payroll
                            record.
                        </p>

                        {record.finalized_at && (
                            <p className="mt-1">
                                Finalized on: {dateLabel(record.finalized_at)}
                            </p>
                        )}
                    </div>
                </div>
            </div>
        </AccessShell>
    );
}