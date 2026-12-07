
import { useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    Calculator,
    RefreshCw,
    Save,
    Users,
    AlertTriangle,
    CheckCircle2,
    SkipForward,
} from 'lucide-react';

import AccessShell from '@/components/access/access-shell';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';

type PayrollTotals = {
    basic_salary: number;
    gross_salary: number;
    taxable_income: number;
    pensionable_income: number;
    total_deductions: number;
    employer_contributions: number;
    net_before_statutory: number;
    income_tax: number;
    employee_pension: number;
    employer_pension: number;
    statutory_deductions: number;
    net_salary: number;
    total_employer_cost: number;
};

type PayrollResult = {
    employee_profile_id: number;
    employee_salary_id: number;
    employee_name: string;
    employee_number: string | null;
    period_date: string;
    currency_code: string;
    lines: Array<{
        name: string;
        code: string;
        type: string;
        amount: number;
        currency_code: string;
    }>;
    totals: PayrollTotals;
    calculation_status: string;
    statutory: {
        country_code: string;
        currency_code: string;
        tax: {
            schedule_name: string;
            taxable_income: number;
            tax_rate: number;
            deductible_amount: number;
            tax_amount: number;
        };
        pension: {
            setting_name: string;
            calculation_base_name: string;
            pensionable_income: number;
            employee_rate: number;
            employee_contribution: number;
            employer_rate: number;
            employer_contribution: number;
        };
    };
};

type PayrollRow = {
    employee_salary_id: number;
    employee_profile_id: number;
    employee_number: string | null;
    employee_name: string;
    currency_code: string;
    result: PayrollResult;
};

type BatchIssue = {
    employee_profile_id?: number;
    employee_number?: string | null;
    employee_name?: string;
    reason?: string;
    message?: string;
};

type MonthlyPreview = {
    month: string;
    period_date: string;
    country_code: string;
    rows: PayrollRow[];
    errors: BatchIssue[];
    skipped: BatchIssue[];
    eligible_count: number;
    error_count: number;
    skipped_count: number;
};

type PageProps = {
    month: string;
    countryCode: string;
    preview: MonthlyPreview | null;
    errors?: Record<string, string>;
};

function money(value: number, currency: string): string {
    try {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency,
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(Number(value || 0));
    } catch {
        return `${currency} ${Number(value || 0).toFixed(2)}`;
    }
}

function Section({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="rounded-xl border bg-card p-5 shadow-sm">
            <h2 className="mb-4 text-base font-semibold">{title}</h2>
            {children}
        </section>
    );
}

function SummaryCard({
    label,
    value,
    icon,
}: {
    label: string;
    value: number | string;
    icon: React.ReactNode;
}) {
    return (
        <div className="rounded-xl border bg-card p-4">
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground">{label}</p>
                {icon}
            </div>
            <p className="mt-3 text-2xl font-bold tabular-nums">{value}</p>
        </div>
    );
}

function IssueList({
    title,
    items,
    type,
}: {
    title: string;
    items: BatchIssue[];
    type: 'error' | 'skipped';
}) {
    if (items.length === 0) return null;

    return (
        <Section title={`${title} (${items.length})`}>
            <div className="space-y-3">
                {items.map((item, index) => (
                    <div
                        key={`${item.employee_profile_id ?? 'employee'}-${index}`}
                        className="flex flex-wrap items-start justify-between gap-3 border-b pb-3 last:border-0 last:pb-0"
                    >
                        <div>
                            <p className="font-medium">
                                {item.employee_name ?? 'Unknown employee'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {item.employee_number ?? 'No employee number'}
                            </p>
                        </div>

                        <p
                            className={
                                type === 'error'
                                    ? 'max-w-xl text-sm text-destructive'
                                    : 'max-w-xl text-sm text-muted-foreground'
                            }
                        >
                            {item.message ?? item.reason ?? (
                                type === 'error'
                                    ? 'Payroll calculation failed.'
                                    : 'Employee was skipped.'
                            )}
                        </p>
                    </div>
                ))}
            </div>
        </Section>
    );
}

export default function MonthlyPayrollIndex() {
    const {
        month: initialMonth,
        countryCode,
        preview,
    } = usePage<PageProps>().props;

    const [month, setMonth] = useState(
        preview?.month ?? initialMonth ?? new Date().toISOString().slice(0, 7)
    );

    const [country, setCountry] = useState(
        preview?.country_code ?? countryCode ?? 'ET'
    );

    const [calculating, setCalculating] = useState(false);
    const [saving, setSaving] = useState(false);

    const totalsByCurrency = useMemo(() => {
        const totals: Record<string, {
            employees: number;
            gross: number;
            tax: number;
            pension: number;
            net: number;
            employerCost: number;
        }> = {};

        for (const row of preview?.rows ?? []) {
            const currency = row.currency_code || 'ETB';

            if (!totals[currency]) {
                totals[currency] = {
                    employees: 0,
                    gross: 0,
                    tax: 0,
                    pension: 0,
                    net: 0,
                    employerCost: 0,
                };
            }

            const group = totals[currency];
            const result = row.result.totals;

            group.employees += 1;
            group.gross += Number(result.gross_salary || 0);
            group.tax += Number(result.income_tax || 0);
            group.pension += Number(result.employee_pension || 0);
            group.net += Number(result.net_salary || 0);
            group.employerCost += Number(
                result.total_employer_cost || 0
            );
        }

        return totals;
    }, [preview]);

    function calculatePayroll() {
        if (!month) return;

        setCalculating(true);

        router.post(
            '/hr/payroll/monthly/calculate',
            {
                month,
                country_code: country.trim().toUpperCase(),
            },
            {
                preserveScroll: true,
                onFinish: () => setCalculating(false),
            }
        );
    }

    function savePayrolls() {
        if (!preview || preview.eligible_count === 0) return;

        const confirmed = window.confirm(
            `Save ${preview.eligible_count} employee payroll records for ${preview.month} as drafts? This will not submit them for approval or finalize them.`
        );

        if (!confirmed) return;

        setSaving(true);

        router.post(
            '/hr/payroll/monthly/save',
            {
                month: preview.month,
                country_code: preview.country_code,
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            }
        );
    }

    return (
        <AccessShell>
            <div className="space-y-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">
                        Monthly Payroll Processing
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Calculate payroll for eligible employees, review the
                        results, and save the monthly payroll as draft records.
                    </p>
                </div>

                <Section title="Payroll period">
                    <div className="grid gap-4 md:grid-cols-3">
                        <div className="space-y-2">
                            <Label htmlFor="payroll-month">
                                Payroll month
                            </Label>
                            <Input
                                id="payroll-month"
                                type="month"
                                value={month}
                                onChange={(event) =>
                                    setMonth(event.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="country-code">
                                Country code
                            </Label>
                            <Input
                                id="country-code"
                                value={country}
                                maxLength={2}
                                onChange={(event) =>
                                    setCountry(event.target.value.toUpperCase())
                                }
                                placeholder="ET"
                            />
                        </div>

                        <div className="flex items-end">
                            <Button
                                type="button"
                                className="w-full"
                                onClick={calculatePayroll}
                                disabled={
                                    calculating ||
                                    saving ||
                                    !month ||
                                    country.trim().length !== 2
                                }
                            >
                                {calculating ? (
                                    <RefreshCw className="mr-2 h-4 w-4 animate-spin" />
                                ) : (
                                    <Calculator className="mr-2 h-4 w-4" />
                                )}
                                {calculating
                                    ? 'Calculating payroll...'
                                    : 'Calculate Monthly Payroll'}
                            </Button>
                        </div>
                    </div>

                    <p className="mt-3 text-xs text-muted-foreground">
                        Payroll calculations use the last calendar day of the
                        selected month as the calculation date.
                    </p>
                </Section>

                {!preview && (
                    <div className="rounded-xl border border-dashed p-10 text-center">
                        <Calculator className="mx-auto mb-3 h-10 w-10 text-muted-foreground" />
                        <h2 className="font-semibold">
                            No monthly calculation yet
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Select a payroll month and calculate to preview
                            eligible employees.
                        </p>
                    </div>
                )}

                {preview && (
                    <>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-lg font-semibold">
                                    Payroll preview: {preview.month}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Calculation date: {preview.period_date}
                                    {' · '}
                                    Country: {preview.country_code}
                                </p>
                            </div>
                            <span className="text-sm text-muted-foreground">
                                Review before saving
                            </span>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <SummaryCard
                                label="Eligible employees"
                                value={preview.eligible_count}
                                icon={
                                    <Users className="h-5 w-5 text-muted-foreground" />
                                }
                            />
                            <SummaryCard
                                label="Calculation errors"
                                value={preview.error_count}
                                icon={
                                    <AlertTriangle className="h-5 w-5 text-destructive" />
                                }
                            />
                            <SummaryCard
                                label="Already processed"
                                value={preview.skipped_count}
                                icon={
                                    <SkipForward className="h-5 w-5 text-muted-foreground" />
                                }
                            />
                            <SummaryCard
                                label="Ready to save"
                                value={preview.eligible_count}
                                icon={
                                    <CheckCircle2 className="h-5 w-5 text-muted-foreground" />
                                }
                            />
                        </div>

                        <IssueList
                            title="Calculation errors"
                            items={preview.errors ?? []}
                            type="error"
                        />

                        <IssueList
                            title="Skipped employees"
                            items={preview.skipped ?? []}
                            type="skipped"
                        />

                        <Section title="Employee payroll calculations">
                            {preview.rows.length === 0 ? (
                                <div className="py-8 text-center text-sm text-muted-foreground">
                                    No eligible employee payrolls were
                                    calculated for this month.
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[900px] text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-muted-foreground">
                                                <th className="px-3 py-3 font-semibold">
                                                    Employee
                                                </th>
                                                <th className="px-3 py-3 font-semibold">
                                                    Currency
                                                </th>
                                                <th className="px-3 py-3 text-right font-semibold">
                                                    Gross salary
                                                </th>
                                                <th className="px-3 py-3 text-right font-semibold">
                                                    Income tax
                                                </th>
                                                <th className="px-3 py-3 text-right font-semibold">
                                                    Employee pension
                                                </th>
                                                <th className="px-3 py-3 text-right font-semibold">
                                                    Net salary
                                                </th>
                                                <th className="px-3 py-3 font-semibold">
                                                    Status
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {preview.rows.map((row) => (
                                                <tr
                                                    key={row.employee_profile_id}
                                                    className="border-b last:border-0 hover:bg-muted/30"
                                                >
                                                    <td className="px-3 py-3">
                                                        <p className="font-medium">
                                                            {row.employee_name}
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {row.employee_number ??
                                                                'No employee number'}
                                                        </p>
                                                    </td>
                                                    <td className="px-3 py-3">
                                                        {row.currency_code}
                                                    </td>
                                                    <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                                                        {money(
                                                            row.result.totals.gross_salary,
                                                            row.currency_code
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                                                        {money(
                                                            row.result.totals.income_tax,
                                                            row.currency_code
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                                                        {money(
                                                            row.result.totals.employee_pension,
                                                            row.currency_code
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3 text-right font-semibold tabular-nums whitespace-nowrap">
                                                        {money(
                                                            row.result.totals.net_salary,
                                                            row.currency_code
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3">
                                                        <span className="font-medium capitalize">
                                                            {row.result.calculation_status ??
                                                                'calculated'}
                                                        </span>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </Section>

                        {Object.keys(totalsByCurrency).length > 0 && (
                            <Section title="Monthly payroll totals">
                                <div className="space-y-6">
                                    {Object.entries(totalsByCurrency).map(
                                        ([currency, totals]) => (
                                            <div
                                                key={currency}
                                                className="space-y-3"
                                            >
                                                <div className="flex items-center justify-between border-b pb-2">
                                                    <h3 className="font-semibold">
                                                        {currency}
                                                    </h3>
                                                    <span className="text-sm text-muted-foreground">
                                                        {totals.employees} employees
                                                    </span>
                                                </div>

                                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                                    <div className="rounded-lg bg-muted/50 p-3">
                                                        <p className="text-xs text-muted-foreground">
                                                            Gross salary
                                                        </p>
                                                        <p className="mt-1 font-semibold tabular-nums">
                                                            {money(totals.gross, currency)}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-lg bg-muted/50 p-3">
                                                        <p className="text-xs text-muted-foreground">
                                                            Income tax
                                                        </p>
                                                        <p className="mt-1 font-semibold tabular-nums">
                                                            {money(totals.tax, currency)}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-lg bg-muted/50 p-3">
                                                        <p className="text-xs text-muted-foreground">
                                                            Employee pension
                                                        </p>
                                                        <p className="mt-1 font-semibold tabular-nums">
                                                            {money(totals.pension, currency)}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-lg bg-muted/50 p-3">
                                                        <p className="text-xs text-muted-foreground">
                                                            Net salary
                                                        </p>
                                                        <p className="mt-1 text-lg font-bold tabular-nums">
                                                            {money(totals.net, currency)}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-lg bg-muted/50 p-3">
                                                        <p className="text-xs text-muted-foreground">
                                                            Total employer cost
                                                        </p>
                                                        <p className="mt-1 font-semibold tabular-nums">
                                                            {money(
                                                                totals.employerCost,
                                                                currency
                                                            )}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        )
                                    )}
                                </div>
                            </Section>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-card p-5">
                            <div>
                                <h2 className="font-semibold">
                                    Save monthly payroll drafts
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Save {preview.eligible_count} eligible
                                    employee records as drafts. Existing
                                    monthly records are skipped.
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Saving does not submit, approve, finalize,
                                    or pay payroll.
                                </p>
                            </div>

                            <Button
                                type="button"
                                onClick={savePayrolls}
                                disabled={
                                    saving ||
                                    calculating ||
                                    preview.eligible_count === 0
                                }
                            >
                                {saving ? (
                                    <RefreshCw className="mr-2 h-4 w-4 animate-spin" />
                                ) : (
                                    <Save className="mr-2 h-4 w-4" />
                                )}
                                {saving
                                    ? 'Saving drafts...'
                                    : 'Save All as Drafts'}
                            </Button>
                        </div>
                    </>
                )}
            </div>
        </AccessShell>
    );
}
