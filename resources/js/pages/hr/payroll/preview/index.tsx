
import { useState, type ReactNode } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    Calculator,
    RefreshCw,
    Save,
    Search,
} from 'lucide-react';

import AccessShell from '@/components/access/access-shell';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';

type SalaryOption = {
    id: number;
    employee_profile_id: number;
    employee_number: string | null;
    employee_name: string;
    job_title: string | null;
    basic_salary: number;
    currency_code: string;
    effective_from: string | null;
    effective_to: string | null;
};

type PayrollLine = {
    source: string;
    salary_component_id: number | null;
    name: string;
    code: string;
    type: string;
    calculation_type: string;
    calculation_base?: string | null;
    base_amount?: number | null;
    percentage?: number | null;
    amount: number;
    currency_code: string;
    is_taxable: boolean;
    is_pensionable: boolean;
};

type PayrollResult = {
    employee_profile_id: number;
    employee_salary_id: number;
    employee_name: string;
    employee_number: string;
    period_date: string;
    currency_code: string;
    lines: PayrollLine[];
    totals: {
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
    calculation_status: string;
    statutory: {
        country_code: string;
        currency_code: string;
        tax: {
            schedule_name: string;
            minimum_income: number;
            maximum_income: number | null;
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

type SavedPayrollRecord = {
    id: number;
    employee_salary_id: number;
    employee_number: string | null;
    employee_name: string;
    period_date: string;
    country_code: string;
    currency_code: string;
    gross_salary: number;
    income_tax: number;
    employee_pension: number;
    net_salary: number;
    status: string;
    saved_at: string | null;
};

type PageProps = {
    salaries: SalaryOption[];
    periodDate: string;
    countryCode: string;
    selectedSalaryId: number | null;
    result: PayrollResult | null;
    savedRecords: SavedPayrollRecord[];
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

function Amount({
    label,
    value,
    currency,
    emphasis = false,
}: {
    label: string;
    value: number;
    currency: string;
    emphasis?: boolean;
}) {
    return (
        <div className="flex items-center justify-between gap-4 border-b py-3 last:border-b-0">
            <span className={emphasis ? 'font-semibold' : 'text-muted-foreground'}>
                {label}
            </span>

            <span
                className={
                    emphasis
                        ? 'text-lg font-bold tabular-nums'
                        : 'font-medium tabular-nums'
                }
            >
                {money(value, currency)}
            </span>
        </div>
    );
}

function Section({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-xl border bg-card p-5 shadow-sm">
            <h2 className="mb-4 text-base font-semibold">{title}</h2>
            {children}
        </section>
    );
}

/**
 * Display payroll status as readable text.
 */
function StatusBadge({ status }: { status: string }) {
    const labels: Record<string, string> = {
        pending_approval: 'Pending Approval',
    };

    const label =
        labels[status] ??
        status.replaceAll('_', ' ');

    return (
        <span className="text-sm font-medium capitalize text-foreground">
            {label}
        </span>
    );
}

export default function PayrollPreviewIndex() {
    const {
        salaries = [],
        periodDate,
        countryCode,
        selectedSalaryId,
        result,
        savedRecords = [],
    } = usePage<PageProps>().props;

    const [salaryId, setSalaryId] = useState(
        selectedSalaryId ? String(selectedSalaryId) : ''
    );

    const [date, setDate] = useState(periodDate || '');
    const [country, setCountry] = useState(countryCode || 'ET');

    const [processing, setProcessing] = useState(false);
    const [saving, setSaving] = useState(false);
    const [submittingRecordId, setSubmittingRecordId] = useState<number | null>(
        null
    );

    const [requestError, setRequestError] = useState<string | null>(null);

    const [recordSearch, setRecordSearch] = useState('');
    const [recordStatus, setRecordStatus] = useState('all');

    const selectedSalary = salaries.find(
        (salary) => String(salary.id) === salaryId
    );

    const currency =
        result?.currency_code ??
        selectedSalary?.currency_code ??
        'ETB';

    const filteredRecords = savedRecords.filter((record) => {
        const search = recordSearch.trim().toLowerCase();

        const matchesSearch =
            !search ||
            record.employee_name.toLowerCase().includes(search) ||
            (record.employee_number ?? '').toLowerCase().includes(search) ||
            record.period_date.toLowerCase().includes(search) ||
            String(record.id).includes(search);

        const matchesStatus =
            recordStatus === 'all' ||
            record.status.toLowerCase() === recordStatus;

        return matchesSearch && matchesStatus;
    });

    /**
     * Calculate payroll.
     */
    const submit = () => {
        if (
            !salaryId ||
            !date ||
            country.trim().length !== 2 ||
            processing ||
            saving ||
            submittingRecordId !== null
        ) {
            setRequestError(
                'Please select an employee, payroll date and valid country code.'
            );
            return;
        }

        setProcessing(true);
        setRequestError(null);

        router.post(
            '/hr/payroll/preview/calculate',
            {
                employee_salary_id: Number(salaryId),
                period_date: date,
                country_code: country.trim().toUpperCase(),
            },
            {
                preserveScroll: true,

                onError: (validationErrors) => {
                    const messages = Object.values(validationErrors);

                    setRequestError(
                        messages.length > 0
                            ? String(messages[0])
                            : 'Payroll calculation failed. Please check your configuration.'
                    );
                },

                onException: (error) => {
                    setRequestError(
                        error.message ||
                            'An unexpected error occurred while calculating payroll.'
                    );
                },

                onFinish: () => {
                    setProcessing(false);
                },
            }
        );
    };

    /**
     * Save calculated payroll as a draft.
     * The backend recalculates payroll before saving.
     */
    const savePayroll = () => {
        if (
            !result ||
            !salaryId ||
            !date ||
            country.trim().length !== 2 ||
            saving ||
            processing ||
            submittingRecordId !== null
        ) {
            setRequestError(
                'Calculate payroll first and make sure the employee, date and country are valid.'
            );
            return;
        }

        if (
            Number(salaryId) !== result.employee_salary_id ||
            date !== result.period_date ||
            country.trim().toUpperCase() !== result.statutory.country_code
        ) {
            setRequestError(
                'Your payroll details have changed. Calculate payroll again before saving.'
            );
            return;
        }

        setSaving(true);
        setRequestError(null);

        router.post(
            '/hr/payroll/preview/save',
            {
                employee_salary_id: Number(salaryId),
                period_date: date,
                country_code: country.trim().toUpperCase(),
            },
            {
                preserveScroll: true,

                onError: (validationErrors) => {
                    const messages = Object.values(validationErrors);

                    setRequestError(
                        messages.length > 0
                            ? String(messages[0])
                            : 'Unable to save payroll. Please check the calculation.'
                    );
                },

                onException: (error) => {
                    setRequestError(
                        error.message ||
                            'An unexpected error occurred while saving payroll.'
                    );
                },

                onFinish: () => {
                    setSaving(false);
                },
            }
        );
    };

    /**
     * Submit a saved draft or rejected payroll record for approval.
     */
    const submitForApproval = (record: SavedPayrollRecord) => {
        if (
            submittingRecordId !== null ||
            record.status !== 'draft' && record.status !== 'rejected'
        ) {
            return;
        }

        const actionLabel =
            record.status === 'rejected'
                ? 'Resubmit'
                : 'Submit';

        if (
            !window.confirm(
                `${actionLabel} payroll for ${record.employee_name} (${record.period_date}) for approval?`
            )
        ) {
            return;
        }

        setSubmittingRecordId(record.id);
        setRequestError(null);

        router.post(
            `/hr/payroll/approvals/${record.id}/submit`,
            {},
            {
                preserveScroll: true,

                onError: (validationErrors) => {
                    const messages = Object.values(validationErrors);

                    setRequestError(
                        messages.length > 0
                            ? String(messages[0])
                            : 'Unable to submit payroll for approval.'
                    );
                },

                onException: (error) => {
                    setRequestError(
                        error.message ||
                            'An unexpected error occurred while submitting payroll.'
                    );
                },

                onFinish: () => {
                    setSubmittingRecordId(null);
                },
            }
        );
    };

    /**
     * Reset the calculation form.
     */
    const reset = () => {
        setSalaryId('');
        setDate(periodDate || '');
        setCountry(countryCode || 'ET');
        setRequestError(null);
    };

    const summaryCards: { label: string; amount: number }[] = result
        ? [
              {
                  label: 'Gross salary',
                  amount: result.totals.gross_salary,
              },
              {
                  label: 'Income tax',
                  amount: result.totals.income_tax,
              },
              {
                  label: 'Employee pension',
                  amount: result.totals.employee_pension,
              },
              {
                  label: 'Net salary',
                  amount: result.totals.net_salary,
              },
          ]
        : [];

    return (
        <AccessShell>
            <div className="space-y-6 p-4 md:p-6">
                {/* Page heading */}
                <div>
                    <div className="flex items-center gap-2">
                        <Calculator className="h-6 w-6 text-primary" />

                        <h1 className="text-2xl font-bold tracking-tight">
                            Payroll Preview
                        </h1>
                    </div>

                    <p className="mt-1 text-sm text-muted-foreground">
                        Calculate employee earnings, statutory deductions,
                        pension contributions and estimated net salary.
                    </p>
                </div>

                {/* Calculation form */}
                <Section title="Payroll calculation details">
                    <div className="grid gap-4 md:grid-cols-3">
                        <div className="space-y-2">
                            <Label>
                                Employee salary profile{' '}
                                <span className="text-red-500">*</span>
                            </Label>

                            <Select
                                value={salaryId}
                                onValueChange={(value) => {
                                    setSalaryId(value);
                                    setRequestError(null);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select employee" />
                                </SelectTrigger>

                                <SelectContent>
                                    {salaries.map((salary) => (
                                        <SelectItem
                                            key={salary.id}
                                            value={String(salary.id)}
                                        >
                                            {salary.employee_number ?? 'No number'} —{' '}
                                            {salary.employee_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-2">
                            <Label>
                                Payroll date{' '}
                                <span className="text-red-500">*</span>
                            </Label>

                            <Input
                                type="date"
                                value={date}
                                onChange={(event) => {
                                    setDate(event.target.value);
                                    setRequestError(null);
                                }}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label>
                                Country code{' '}
                                <span className="text-red-500">*</span>
                            </Label>

                            <Input
                                value={country}
                                maxLength={2}
                                onChange={(event) => {
                                    setCountry(event.target.value.toUpperCase());
                                    setRequestError(null);
                                }}
                                placeholder="ET"
                            />
                        </div>
                    </div>

                    {selectedSalary && (
                        <div className="mt-4 rounded-lg bg-muted/50 p-4 text-sm">
                            <div className="grid gap-2 sm:grid-cols-3">
                                <div>
                                    <span className="text-muted-foreground">
                                        Employee
                                    </span>

                                    <p className="font-medium">
                                        {selectedSalary.employee_name}
                                    </p>
                                </div>

                                <div>
                                    <span className="text-muted-foreground">
                                        Basic salary
                                    </span>

                                    <p className="font-medium">
                                        {money(
                                            selectedSalary.basic_salary,
                                            selectedSalary.currency_code
                                        )}
                                    </p>
                                </div>

                                <div>
                                    <span className="text-muted-foreground">
                                        Currency
                                    </span>

                                    <p className="font-medium">
                                        {selectedSalary.currency_code}
                                    </p>
                                </div>
                            </div>
                        </div>
                    )}

                    {requestError && (
                        <div
                            role="alert"
                            className="mt-4 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
                        >
                            {requestError}
                        </div>
                    )}

                    <div className="mt-5 flex flex-wrap gap-2">
                        <Button
                            type="button"
                            onClick={submit}
                            disabled={
                                !salaryId ||
                                !date ||
                                country.trim().length !== 2 ||
                                processing ||
                                saving ||
                                submittingRecordId !== null
                            }
                        >
                            {processing ? (
                                <RefreshCw className="mr-2 h-4 w-4 animate-spin" />
                            ) : (
                                <Calculator className="mr-2 h-4 w-4" />
                            )}

                            {processing
                                ? 'Calculating payroll...'
                                : 'Calculate payroll'}
                        </Button>

                        <Button
                            type="button"
                            variant="outline"
                            onClick={reset}
                            disabled={
                                processing ||
                                saving ||
                                submittingRecordId !== null
                            }
                        >
                            <RefreshCw className="mr-2 h-4 w-4" />
                            Reset
                        </Button>
                    </div>
                </Section>

                {/* Saved payroll records table */}
                <Section title="Saved payroll records">
                    <div className="mb-4 flex flex-col gap-3 sm:flex-row">
                        <div className="relative flex-1">
                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />

                            <Input
                                value={recordSearch}
                                onChange={(event) =>
                                    setRecordSearch(event.target.value)
                                }
                                placeholder="Search employee, number, period or record ID..."
                                className="pl-9"
                            />
                        </div>

                        <div className="w-full sm:w-48">
                            <Select
                                value={recordStatus}
                                onValueChange={setRecordStatus}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Filter status" />
                                </SelectTrigger>

                                <SelectContent>
                                    <SelectItem value="all">
                                        All statuses
                                    </SelectItem>
                                    <SelectItem value="draft">
                                        Draft
                                    </SelectItem>
                                    <SelectItem value="pending_approval">
                                        Pending Approval
                                    </SelectItem>
                                    <SelectItem value="approved">
                                        Approved
                                    </SelectItem>
                                    <SelectItem value="rejected">
                                        Rejected
                                    </SelectItem>
                                    <SelectItem value="finalized">
                                        Finalized
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div className="mb-3 flex items-center justify-between text-sm text-muted-foreground">
                        <span>
                            Showing {filteredRecords.length} of {savedRecords.length} records
                        </span>

                        <span>Latest 50 records</span>
                    </div>

                    {requestError && (
                        <div
                            role="alert"
                            className="mb-4 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
                        >
                            {requestError}
                        </div>
                    )}

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full min-w-[1200px] text-sm">
                            <thead className="bg-muted/50">
                                <tr className="border-b text-left">
                                    <th className="px-4 py-3 font-semibold">
                                        Employee
                                    </th>
                                    <th className="px-4 py-3 font-semibold">
                                        Payroll period
                                    </th>
                                    <th className="px-4 py-3 text-right font-semibold">
                                        Gross salary
                                    </th>
                                    <th className="px-4 py-3 text-right font-semibold">
                                        Income tax
                                    </th>
                                    <th className="px-4 py-3 text-right font-semibold">
                                        Employee pension
                                    </th>
                                    <th className="px-4 py-3 text-right font-semibold">
                                        Net salary
                                    </th>
                                    <th className="px-4 py-3 font-semibold">
                                        Status
                                    </th>
                                    <th className="px-4 py-3 font-semibold">
                                        Saved at
                                    </th>
                                    <th className="px-4 py-3 font-semibold">
                                        Actions
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                {filteredRecords.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={9}
                                            className="px-4 py-10 text-center text-muted-foreground"
                                        >
                                            {savedRecords.length === 0
                                                ? 'No saved payroll records found.'
                                                : 'No records match your search or status filter.'}
                                        </td>
                                    </tr>
                                ) : (
                                    filteredRecords.map((record) => (
                                        <tr
                                            key={record.id}
                                            className="border-b last:border-0 hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3">
                                                <p className="font-medium">
                                                    {record.employee_name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {record.employee_number ??
                                                        'No employee number'}
                                                </p>
                                            </td>

                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {record.period_date}
                                                <p className="text-xs text-muted-foreground">
                                                    {record.country_code}
                                                </p>
                                            </td>

                                            <td className="px-4 py-3 text-right tabular-nums whitespace-nowrap">
                                                {money(
                                                    record.gross_salary,
                                                    record.currency_code
                                                )}
                                            </td>

                                            <td className="px-4 py-3 text-right tabular-nums whitespace-nowrap">
                                                {money(
                                                    record.income_tax,
                                                    record.currency_code
                                                )}
                                            </td>

                                            <td className="px-4 py-3 text-right tabular-nums whitespace-nowrap">
                                                {money(
                                                    record.employee_pension,
                                                    record.currency_code
                                                )}
                                            </td>

                                            <td className="px-4 py-3 text-right font-semibold tabular-nums whitespace-nowrap">
                                                {money(
                                                    record.net_salary,
                                                    record.currency_code
                                                )}
                                            </td>

                                            <td className="px-4 py-3">
                                                <StatusBadge
                                                    status={record.status}
                                                />
                                            </td>

                                            <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                                {record.saved_at ?? '—'}
                                            </td>

                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {(record.status === 'draft' ||
                                                    record.status === 'rejected') && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            submittingRecordId !== null
                                                        }
                                                        onClick={() =>
                                                            submitForApproval(record)
                                                        }
                                                    >
                                                        {submittingRecordId ===
                                                        record.id
                                                            ? 'Submitting...'
                                                            : record.status ===
                                                                'rejected'
                                                              ? 'Resubmit'
                                                              : 'Submit for Approval'}
                                                    </Button>
                                                )}

                                                {record.status ===
                                                    'pending_approval' && (
                                                    <span className="text-xs text-muted-foreground">
                                                        Awaiting approval
                                                    </span>
                                                )}

                                                {record.status ===
                                                    'approved' && (
                                                    <span className="text-xs text-muted-foreground">
                                                        Awaiting finalization
                                                    </span>
                                                )}

                                                {record.status ===
                                                    'finalized' && (
                                                    <span className="text-xs text-muted-foreground">
                                                        Completed
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </Section>

                {/* Empty calculation state */}
                {!result && (
                    <div className="rounded-xl border border-dashed p-10 text-center">
                        <Calculator className="mx-auto mb-3 h-10 w-10 text-muted-foreground" />

                        <h2 className="font-semibold">No calculation yet</h2>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Select an employee salary profile and payroll date,
                            then calculate to see the payroll breakdown.
                        </p>
                    </div>
                )}

                {/* Calculation result */}
                {result && (
                    <>
                        {/* Employee and calculation overview */}
                        <div className="rounded-xl border bg-card p-5">
                            <div className="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <h2 className="text-lg font-semibold">
                                        {result.employee_name}
                                    </h2>

                                    <p className="text-sm text-muted-foreground">
                                        {result.employee_number} · {result.period_date}
                                    </p>
                                </div>

                                <span className="text-sm font-medium capitalize text-foreground">
                                    {result.calculation_status}
                                </span>
                            </div>

                            <div className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                {summaryCards.map((item) => (
                                    <div
                                        key={item.label}
                                        className="rounded-lg bg-muted/50 p-4"
                                    >
                                        <p className="text-sm text-muted-foreground">
                                            {item.label}
                                        </p>

                                        <p className="mt-1 text-xl font-bold tabular-nums">
                                            {money(item.amount, currency)}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </div>

                        {/* Earnings and statutory breakdown */}
                        <div className="grid gap-6 xl:grid-cols-2">
                            <Section title="Earnings and salary components">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-muted-foreground">
                                                <th className="pb-3 font-medium">
                                                    Component
                                                </th>

                                                <th className="pb-3 font-medium">
                                                    Type
                                                </th>

                                                <th className="pb-3 text-right font-medium">
                                                    Amount
                                                </th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {result.lines.map((line, index) => (
                                                <tr
                                                    key={`${line.code}-${index}`}
                                                    className="border-b last:border-0"
                                                >
                                                    <td className="py-3">
                                                        <p className="font-medium">
                                                            {line.name}
                                                        </p>

                                                        <p className="text-xs text-muted-foreground">
                                                            {line.code}
                                                        </p>
                                                    </td>

                                                    <td className="py-3 capitalize">
                                                        {line.type}
                                                    </td>

                                                    <td className="py-3 text-right font-medium tabular-nums">
                                                        {money(
                                                            line.amount,
                                                            line.currency_code
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                <Amount
                                    label="Gross salary"
                                    value={result.totals.gross_salary}
                                    currency={currency}
                                    emphasis
                                />

                                <Amount
                                    label="Taxable income"
                                    value={result.totals.taxable_income}
                                    currency={currency}
                                />

                                <Amount
                                    label="Pensionable income"
                                    value={result.totals.pensionable_income}
                                    currency={currency}
                                />
                            </Section>

                            <Section title="Statutory deductions and contributions">
                                <Amount
                                    label={`Income tax (${result.statutory.tax.tax_rate}%)`}
                                    value={result.statutory.tax.tax_amount}
                                    currency={currency}
                                />

                                <Amount
                                    label={`Employee pension (${result.statutory.pension.employee_rate}%)`}
                                    value={result.statutory.pension.employee_contribution}
                                    currency={currency}
                                />

                                <Amount
                                    label={`Employer pension (${result.statutory.pension.employer_rate}%)`}
                                    value={result.statutory.pension.employer_contribution}
                                    currency={currency}
                                />

                                <div className="mt-4 rounded-lg bg-muted/50 p-4">
                                    <p className="text-sm font-medium">
                                        Tax configuration
                                    </p>

                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {result.statutory.tax.schedule_name}
                                    </p>

                                    <p className="mt-2 text-sm">
                                        Taxable income:{' '}
                                        {money(
                                            result.statutory.tax.taxable_income,
                                            currency
                                        )}
                                    </p>

                                    <p className="text-sm">
                                        Deductible amount:{' '}
                                        {money(
                                            result.statutory.tax.deductible_amount,
                                            currency
                                        )}
                                    </p>
                                </div>

                                <div className="mt-3 rounded-lg bg-muted/50 p-4">
                                    <p className="text-sm font-medium">
                                        Pension configuration
                                    </p>

                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {result.statutory.pension.setting_name}
                                    </p>

                                    <p className="mt-2 text-sm">
                                        Calculation base:{' '}
                                        {result.statutory.pension.calculation_base_name}
                                    </p>
                                </div>
                            </Section>
                        </div>

                        {/* Payroll summary and save */}
                        <Section title="Payroll summary">
                            <Amount
                                label="Gross salary"
                                value={result.totals.gross_salary}
                                currency={currency}
                            />

                            <Amount
                                label="Income tax"
                                value={result.totals.income_tax}
                                currency={currency}
                            />

                            <Amount
                                label="Employee pension"
                                value={result.totals.employee_pension}
                                currency={currency}
                            />

                            <Amount
                                label="Other deductions"
                                value={Math.max(
                                    0,
                                    result.totals.total_deductions -
                                        result.totals.statutory_deductions
                                )}
                                currency={currency}
                            />

                            <Amount
                                label="Net salary"
                                value={result.totals.net_salary}
                                currency={currency}
                                emphasis
                            />

                            <div className="mt-4 border-t pt-4">
                                <Amount
                                    label="Employer pension"
                                    value={result.totals.employer_pension}
                                    currency={currency}
                                />

                                <Amount
                                    label="Total employer cost"
                                    value={result.totals.total_employer_cost}
                                    currency={currency}
                                    emphasis
                                />
                            </div>

                            {/* Save payroll draft */}
                            <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t pt-5">
                                <p className="text-sm text-muted-foreground">
                                    Save this calculation as a draft payroll
                                    record. Saving does not approve or pay it.
                                </p>

                                <Button
                                    type="button"
                                    onClick={savePayroll}
                                    disabled={
                                        saving ||
                                        processing ||
                                        submittingRecordId !== null ||
                                        !result ||
                                        Number(salaryId) !==
                                            result.employee_salary_id ||
                                        date !== result.period_date ||
                                        country.trim().toUpperCase() !==
                                            result.statutory.country_code
                                    }
                                >
                                    {saving ? (
                                        <RefreshCw className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <Save className="mr-2 h-4 w-4" />
                                    )}

                                    {saving
                                        ? 'Saving payroll...'
                                        : 'Save Payroll'}
                                </Button>
                            </div>
                        </Section>
                    </>
                )}
            </div>
        </AccessShell>
    );
}
