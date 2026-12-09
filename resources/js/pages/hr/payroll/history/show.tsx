
import { router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

import AccessShell from '@/components/access/access-shell';
import { Button } from '@/components/shadcn/button';

type PayrollHistoryRecord = {
    id: number;
    employee_salary_id: number;
    employee_profile_id: number;
    employee_number: string | null;
    employee_name: string | null;
    period_date: string | null;
    country_code: string | null;
    currency_code: string | null;

    basic_salary: number;
    gross_salary: number;
    taxable_income: number;
    pensionable_income: number;

    income_tax: number;
    employee_pension: number;
    employer_pension: number;
    other_deductions: number;
    statutory_deductions: number;
    total_deductions: number;

    net_before_statutory: number;
    net_salary: number;
    total_employer_cost: number;

    status: string;
    calculation_status: string | null;
    saved_at: string | null;
    calculation_data: Record<string, unknown> | unknown[] | null;
};

type PayrollHistoryShowProps = {
    record: PayrollHistoryRecord;
};

function formatMoney(value: number, currency: string | null): string {
    const amount = Number(value ?? 0).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

    return `${currency || ''} ${amount}`.trim();
}

function DetailRow({
    label,
    value,
    strong = false,
}: {
    label: string;
    value: string;
    strong?: boolean;
}) {
    return (
        <div className="flex items-start justify-between gap-4 border-b py-3 last:border-b-0">
            <span className="text-sm text-muted-foreground">{label}</span>
            <span
                className={`text-right text-sm ${
                    strong ? 'font-semibold text-foreground' : 'font-medium'
                }`}
            >
                {value}
            </span>
        </div>
    );
}

function DetailSection({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="rounded-xl border bg-card">
            <div className="border-b px-5 py-4">
                <h2 className="font-semibold">{title}</h2>
            </div>
            <div className="px-5 py-2">{children}</div>
        </section>
    );
}

export default function PayrollHistoryShow() {
    const { record } = usePage<PayrollHistoryShowProps>().props;

    const currency = record.currency_code || 'ETB';

    return (
        <AccessShell>
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-start gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={() =>
                                router.visit('/hr/payroll/history')
                            }
                            aria-label="Back to payroll history"
                        >
                            <ArrowLeft className="size-4" />
                        </Button>

                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">
                                Payroll Record Details
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Saved payroll calculation #{record.id}
                            </p>
                        </div>
                    </div>

                    <div className="rounded-lg border px-3 py-2 text-sm">
                        <span className="text-muted-foreground">Status: </span>
                        <span className="font-semibold capitalize">
                            {record.status || 'Unknown'}
                        </span>
                    </div>
                </div>

                <section className="rounded-xl border bg-card p-5">
                    <h2 className="mb-4 font-semibold">
                        Employee and payroll information
                    </h2>

                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <p className="text-xs text-muted-foreground">
                                Employee
                            </p>
                            <p className="mt-1 font-medium">
                                {record.employee_name || 'Employee unavailable'}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs text-muted-foreground">
                                Employee number
                            </p>
                            <p className="mt-1 font-medium">
                                {record.employee_number || '—'}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs text-muted-foreground">
                                Payroll period
                            </p>
                            <p className="mt-1 font-medium">
                                {record.period_date || '—'}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs text-muted-foreground">
                                Currency
                            </p>
                            <p className="mt-1 font-medium">{currency}</p>
                        </div>

                        <div>
                            <p className="text-xs text-muted-foreground">
                                Country
                            </p>
                            <p className="mt-1 font-medium">
                                {record.country_code || '—'}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs text-muted-foreground">
                                Saved at
                            </p>
                            <p className="mt-1 font-medium">
                                {record.saved_at || '—'}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs text-muted-foreground">
                                Calculation status
                            </p>
                            <p className="mt-1 font-medium capitalize">
                                {record.calculation_status || '—'}
                            </p>
                        </div>

                        <div>
                            <p className="text-xs text-muted-foreground">
                                Salary profile ID
                            </p>
                            <p className="mt-1 font-medium">
                                {record.employee_salary_id}
                            </p>
                        </div>
                    </div>
                </section>

                <div className="grid gap-5 lg:grid-cols-2">
                    <DetailSection title="Salary and income">
                        <DetailRow
                            label="Basic salary"
                            value={formatMoney(record.basic_salary, currency)}
                        />
                        <DetailRow
                            label="Gross salary"
                            value={formatMoney(record.gross_salary, currency)}
                            strong
                        />
                        <DetailRow
                            label="Taxable income"
                            value={formatMoney(record.taxable_income, currency)}
                        />
                        <DetailRow
                            label="Pensionable income"
                            value={formatMoney(record.pensionable_income, currency)}
                        />
                    </DetailSection>

                    <DetailSection title="Employee deductions">
                        <DetailRow
                            label="Income tax"
                            value={formatMoney(record.income_tax, currency)}
                        />
                        <DetailRow
                            label="Employee pension"
                            value={formatMoney(record.employee_pension, currency)}
                        />
                        <DetailRow
                            label="Other deductions"
                            value={formatMoney(record.other_deductions, currency)}
                        />
                        <DetailRow
                            label="Statutory deductions"
                            value={formatMoney(record.statutory_deductions, currency)}
                        />
                        <DetailRow
                            label="Total deductions"
                            value={formatMoney(record.total_deductions, currency)}
                            strong
                        />
                    </DetailSection>

                    <DetailSection title="Net salary">
                        <DetailRow
                            label="Net before statutory deductions"
                            value={formatMoney(record.net_before_statutory, currency)}
                        />
                        <DetailRow
                            label="Net salary"
                            value={formatMoney(record.net_salary, currency)}
                            strong
                        />
                    </DetailSection>

                    <DetailSection title="Employer costs">
                        <DetailRow
                            label="Employer pension"
                            value={formatMoney(record.employer_pension, currency)}
                        />
                        <DetailRow
                            label="Total employer cost"
                            value={formatMoney(record.total_employer_cost, currency)}
                            strong
                        />
                    </DetailSection>
                </div>

                {record.calculation_data && (
                    <section className="rounded-xl border bg-card">
                        <div className="border-b px-5 py-4">
                            <h2 className="font-semibold">
                                Calculation snapshot
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Original calculation data saved with this record.
                            </p>
                        </div>
                        <div className="overflow-x-auto p-5">
                            <pre className="whitespace-pre-wrap break-words text-xs">
                                {JSON.stringify(
                                    record.calculation_data,
                                    null,
                                    2,
                                )}
                            </pre>
                        </div>
                    </section>
                )}

                <div className="flex justify-start">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            router.visit('/hr/payroll/history')
                        }
                    >
                        <ArrowLeft className="mr-2 size-4" />
                        Back to Payroll History
                    </Button>
                </div>
            </div>
        </AccessShell>
    );
}
