import { type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import FormPage, { FormSection } from '@/components/common/form-page';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type FiscalYearOption = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    is_current: boolean;
};

type CostCenterOption = {
    id: number;
    code: string;
    name: string;
    currency: string;
};

type ExistingBudget = {
    id: number;
    budget_number: string;
    name: string;
    fiscal_year_id: number | null;
    duration_months: number | null;
    starts_on: string;
    ends_on: string;
    currency: string;
    notes: string;
    allocations: { cost_center_id: number; budget_amount: number; notes: string }[];
};

type PageProps = {
    budget: ExistingBudget | null;
    fiscal_years: FiscalYearOption[];
    cost_centers: CostCenterOption[];
};

type AllocationRow = {
    cost_center_id: number;
    code: string;
    name: string;
    budget_amount: string;
    notes: string;
};

/**
 * Add `months` calendar months to an ISO date and subtract 1 day (e.g. Jan 1 + 3 months -> Mar 31)
 * using UTC math so there are no timezone off-by-one shifts.
 */
function computeEndDate(startIso: string, months: number): string {
    if (!startIso || !/^\d{4}-\d{2}-\d{2}$/.test(startIso)) {
        return startIso;
    }
    const [y, m, d] = startIso.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1 + months, d - 1));
    return dt.toISOString().slice(0, 10);
}

const DURATION_OPTIONS = [
    { value: '1', label: '1 Month (Monthly)' },
    { value: '3', label: '3 Months (Quarterly)' },
    { value: '6', label: '6 Months (Semi-Annual)' },
    { value: '12', label: '12 Months (Annual)' },
    { value: 'custom', label: 'Custom Duration (Pick Dates)' },
];

export default function FinanceBudgetForm() {
    const { budget, fiscal_years, cost_centers } = usePage<PageProps>().props;
    const isEditing = budget !== null;

    const currentFy = fiscal_years.find((y) => y.is_current) ?? fiscal_years[0] ?? null;
    const defaultStart = budget?.starts_on ?? currentFy?.starts_on ?? new Date().toISOString().slice(0, 10);
    const defaultDuration = budget
        ? budget.duration_months !== null
            ? String(budget.duration_months)
            : 'custom'
        : '3';
    const defaultEnd =
        budget?.ends_on ?? (defaultDuration !== 'custom' ? computeEndDate(defaultStart, Number(defaultDuration)) : defaultStart);

    const existingMap = new Map((budget?.allocations ?? []).map((a) => [a.cost_center_id, a]));

    const form = useForm<{
        name: string;
        fiscal_year_id: string;
        duration_mode: string;
        duration_months: string;
        starts_on: string;
        ends_on: string;
        currency: string;
        notes: string;
        allocations: AllocationRow[];
    }>({
        name: budget?.name ?? '',
        fiscal_year_id: budget?.fiscal_year_id ? String(budget.fiscal_year_id) : currentFy ? String(currentFy.id) : '',
        duration_mode: defaultDuration,
        duration_months: defaultDuration === 'custom' ? '' : defaultDuration,
        starts_on: defaultStart,
        ends_on: defaultEnd,
        currency: budget?.currency ?? 'ETB',
        notes: budget?.notes ?? '',
        allocations: cost_centers.map((cc) => {
            const existing = existingMap.get(cc.id);
            return {
                cost_center_id: cc.id,
                code: cc.code,
                name: cc.name,
                budget_amount: existing ? String(existing.budget_amount) : '',
                notes: existing?.notes ?? '',
            };
        }),
    });

    function handleDurationChange(nextMode: string) {
        form.setData((prev) => {
            if (nextMode === 'custom') {
                return { ...prev, duration_mode: 'custom', duration_months: '' };
            }
            const months = Number(nextMode);
            return {
                ...prev,
                duration_mode: nextMode,
                duration_months: String(months),
                ends_on: prev.starts_on ? computeEndDate(prev.starts_on, months) : prev.ends_on,
            };
        });
    }

    function handleStartDateChange(nextStart: string) {
        form.setData((prev) => {
            if (prev.duration_mode !== 'custom' && prev.duration_months) {
                return {
                    ...prev,
                    starts_on: nextStart,
                    ends_on: computeEndDate(nextStart, Number(prev.duration_months)),
                };
            }
            return { ...prev, starts_on: nextStart };
        });
    }

    function handleFiscalYearChange(nextFyId: string) {
        const fy = fiscal_years.find((y) => String(y.id) === nextFyId);
        form.setData((prev) => {
            if (!fy) {
                return { ...prev, fiscal_year_id: '' };
            }
            const nextStart = fy.starts_on;
            const nextEnd =
                prev.duration_mode !== 'custom' && prev.duration_months
                    ? computeEndDate(nextStart, Number(prev.duration_months))
                    : fy.ends_on;
            return {
                ...prev,
                fiscal_year_id: nextFyId,
                starts_on: nextStart,
                ends_on: nextEnd > fy.ends_on ? fy.ends_on : nextEnd,
            };
        });
    }

    function updateAllocation(index: number, patch: Partial<AllocationRow>) {
        form.setData(
            'allocations',
            form.data.allocations.map((row, idx) => (idx === index ? { ...row, ...patch } : row)),
        );
    }

    const totalBudget = form.data.allocations.reduce(
        (sum, row) => sum + (Number.parseFloat(row.budget_amount) || 0),
        0,
    );

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        if (isEditing && budget) {
            form.put(`/finance/budgets/${budget.id}`);
        } else {
            form.post('/finance/budgets');
        }
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Finance', href: '/finance/budgets' },
                { label: 'Budgets', href: '/finance/budgets' },
                { label: isEditing ? budget.budget_number : 'New Budget' },
            ]}
            title={isEditing ? `Edit Draft ${budget.budget_number}` : 'New Cost Center Budget'}
            description="Choose any budget duration (defaults to 3 months / quarterly) and allocate one total per Cost Center. Saved as Draft until you click Post & Lock."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref={isEditing ? `/finance/budgets/${budget.id}` : '/finance/budgets'}
            submitLabel={isEditing ? 'Save Draft Changes' : 'Save Draft Budget'}
            processing={form.processing}
        >
            <FormSection title="Budget Window & Duration" description="Configure the fiscal year, duration, and exact date range for this budget.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField htmlFor="budget_name" label="Budget Name" required error={form.errors.name} className="sm:col-span-2">
                        <Input
                            id="budget_name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="e.g. Q1 2026 Operating Budget (Jan–Mar)"
                        />
                    </FormField>

                    <FormField htmlFor="fiscal_year_id" label="Fiscal Year" error={form.errors.fiscal_year_id}>
                        <Select
                            value={form.data.fiscal_year_id || 'none'}
                            onValueChange={(val) => handleFiscalYearChange(val === 'none' ? '' : val)}
                        >
                            <SelectTrigger id="fiscal_year_id">
                                <SelectValue placeholder="Select fiscal year" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">No Fiscal Year</SelectItem>
                                {fiscal_years.map((y) => (
                                    <SelectItem key={y.id} value={String(y.id)}>
                                        {y.name} ({y.starts_on} → {y.ends_on})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField htmlFor="duration_mode" label="Budget Duration" required error={form.errors.duration_months}>
                        <Select value={form.data.duration_mode} onValueChange={handleDurationChange}>
                            <SelectTrigger id="duration_mode">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {DURATION_OPTIONS.map((opt) => (
                                    <SelectItem key={opt.value} value={opt.value}>
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField htmlFor="starts_on" label="Start Date" required error={form.errors.starts_on}>
                        <FinanceDateInput id="starts_on" value={form.data.starts_on} onChange={handleStartDateChange} />
                    </FormField>

                    <FormField htmlFor="ends_on" label="End Date" required error={form.errors.ends_on}>
                        <FinanceDateInput
                            id="ends_on"
                            value={form.data.ends_on}
                            onChange={(val) =>
                                form.setData((prev) => ({
                                    ...prev,
                                    ends_on: val,
                                    duration_mode: 'custom',
                                    duration_months: '',
                                }))
                            }
                        />
                    </FormField>

                    <FormField htmlFor="currency" label="Currency" required error={form.errors.currency}>
                        <Input
                            id="currency"
                            value={form.data.currency}
                            onChange={(e) => form.setData('currency', e.target.value.toUpperCase().slice(0, 3))}
                            maxLength={3}
                        />
                    </FormField>

                    <FormField htmlFor="budget_notes" label="Notes" error={form.errors.notes} className="sm:col-span-2">
                        <Textarea
                            id="budget_notes"
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Optional budget assumptions or management notes..."
                        />
                    </FormField>
                </div>
            </FormSection>

            <FormSection
                title="Cost Center Allocations"
                description="Enter one total budget amount per Cost Center for this window. Leave blank or 0 to exclude a Cost Center from this batch."
            >
                {form.errors.allocations && <p className="mb-3 text-xs text-destructive">{form.errors.allocations}</p>}

                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className="w-full text-sm">
                        <thead className="border-b border-border bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-2.5 text-left">Cost Center</th>
                                <th className="w-52 px-4 py-2.5 text-right">Budget Amount ({form.data.currency || 'ETB'})</th>
                                <th className="px-4 py-2.5 text-left">Notes (Optional)</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {form.data.allocations.map((row, idx) => (
                                <tr key={row.cost_center_id}>
                                    <td className="px-4 py-2.5">
                                        <span className="font-mono text-xs font-semibold text-foreground">{row.code}</span>
                                        <span className="ml-2 text-foreground">{row.name}</span>
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            className="text-right font-mono"
                                            value={row.budget_amount}
                                            onChange={(e) => updateAllocation(idx, { budget_amount: e.target.value })}
                                            placeholder="0.00"
                                        />
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <Input
                                            value={row.notes}
                                            onChange={(e) => updateAllocation(idx, { notes: e.target.value })}
                                            placeholder="Optional remark"
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot className="border-t-2 border-border bg-muted/20">
                            <tr>
                                <td className="px-4 py-3 text-xs font-bold uppercase">Total Budget Batch</td>
                                <td className="px-4 py-3 text-right font-mono text-sm font-bold text-primary">
                                    {totalBudget.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}{' '}
                                    {form.data.currency || 'ETB'}
                                </td>
                                <td />
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </FormSection>
        </FormPage>
    );
}
