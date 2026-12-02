import { FormEvent, useMemo, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Copy, Lock, Plus, Search, X } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import CalendarModeToggle from '../../../components/finance/calendar-mode-toggle';
import FinanceDateInput from '../../../components/finance/finance-date-input';
import FinanceSetupBanner from '../../../components/finance/setup-banner';
import FiscalYearPanel, { type FiscalPeriodItem, type FiscalYearItem } from '../../../components/finance/fiscal-year-panel';
import PeriodCloseReviewDialog from '../../../components/finance/period-close-review-dialog';
import PeriodTaxSummaryDialog from '../../../components/finance/period-tax-summary-dialog';
import { currentEthiopianFiscalYear, ethiopianFiscalYearRange } from '../../../lib/ethiopian-calendar';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '../../../components/shadcn/alert-dialog';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import { Textarea } from '../../../components/shadcn/textarea';
import FormField from '../../../components/ui/form-field';

type PageProps = {
    fiscal_years: FiscalYearItem[];
    can: { manage: boolean };
    errors?: Record<string, string>;
};

type BudgetRow = {
    cost_center_id: number;
    code: string;
    name: string;
    currency: string;
    budget_amount: number | null;
};

type BudgetYear = {
    id: number;
    name: string;
    date_range: string;
    is_closed: boolean;
};

type ConfirmState = {
    title: string;
    description: string;
    label: string;
    run: () => void;
};

function resolveDefaultYearId(years: FiscalYearItem[]): string {
    if (years.length === 0) {
        return 'all';
    }

    const today = new Date().toISOString().slice(0, 10);
    const activeCoveringToday = years.find((y) => !y.is_closed && y.starts_on <= today && y.ends_on >= today);
    if (activeCoveringToday) {
        return String(activeCoveringToday.id);
    }

    const firstOpen = years.find((y) => !y.is_closed);
    return String((firstOpen ?? years[0]).id);
}

export default function FinanceFiscalPeriodsIndex() {
    const { fiscal_years, can, errors } = usePage<PageProps>().props;
    const currentYear = new Date().getFullYear();

    const defaultYearId = useMemo(() => resolveDefaultYearId(fiscal_years), [fiscal_years]);
    const [selectedYearId, setSelectedYearId] = useState<string>(defaultYearId);
    const [statusFilter, setStatusFilter] = useState<'all' | 'open' | 'closed'>('all');
    const [searchQuery, setSearchQuery] = useState('');

    const [yearModalOpen, setYearModalOpen] = useState(false);
    const [editingPeriod, setEditingPeriod] = useState<FiscalPeriodItem | null>(null);
    const [closeReviewPeriod, setCloseReviewPeriod] = useState<FiscalPeriodItem | null>(null);
    const [taxSummaryPeriod, setTaxSummaryPeriod] = useState<FiscalPeriodItem | null>(null);
    const [reopenTarget, setReopenTarget] = useState<{ kind: 'period' | 'year'; id: number; name: string } | null>(null);
    const [confirm, setConfirm] = useState<ConfirmState | null>(null);

    const reopenForm = useForm({ reason: '' });

    const [budgetYear, setBudgetYear] = useState<BudgetYear | null>(null);
    const [budgetRows, setBudgetRows] = useState<BudgetRow[]>([]);
    const [budgetValues, setBudgetValues] = useState<Record<number, string>>({});
    const [previousYearName, setPreviousYearName] = useState<string | null>(null);
    const [loadingBudgets, setLoadingBudgets] = useState(false);
    const [savingBudgets, setSavingBudgets] = useState(false);
    const [copyingBudgets, setCopyingBudgets] = useState(false);

    const yearForm = useForm({
        name: `FY ${currentYear + 1}`,
        starts_on: `${currentYear + 1}-01-01`,
        ends_on: `${currentYear + 1}-12-31`,
        period_structure: 'ethiopian_monthly',
    });

    function applyEthiopianFiscalYearPreset(ecYear: number) {
        const range = ethiopianFiscalYearRange(ecYear);
        yearForm.setData({
            name: range.name,
            starts_on: range.starts_on,
            ends_on: range.ends_on,
            period_structure: 'ethiopian_monthly',
        });
    }

    const periodForm = useForm({
        name: '',
        fiscal_year: String(currentYear),
        starts_on: '',
        ends_on: '',
    });

    const effectiveYearId = useMemo(() => {
        if (selectedYearId === 'all') {
            return 'all';
        }
        const exists = fiscal_years.some((y) => String(y.id) === selectedYearId);
        return exists ? selectedYearId : defaultYearId;
    }, [selectedYearId, fiscal_years, defaultYearId]);

    const visibleYears = useMemo(() => {
        const needle = searchQuery.trim().toLowerCase();

        return fiscal_years
            .filter((year) => effectiveYearId === 'all' || String(year.id) === effectiveYearId)
            .map((year) => {
                const filteredPeriods = year.periods.filter((period) => {
                    if (statusFilter === 'open' && period.is_closed) {
                        return false;
                    }
                    if (statusFilter === 'closed' && !period.is_closed) {
                        return false;
                    }
                    if (needle !== '') {
                        const haystack = `${year.name} ${period.name} ${period.starts_on} ${period.ends_on}`.toLowerCase();
                        if (!haystack.includes(needle)) {
                            return false;
                        }
                    }
                    return true;
                });

                return { year, periods: filteredPeriods };
            })
            .filter(({ periods }) => effectiveYearId !== 'all' || (statusFilter === 'all' && needle === '') || periods.length > 0);
    }, [fiscal_years, effectiveYearId, statusFilter, searchQuery]);

    const hasCustomFilters = effectiveYearId !== defaultYearId || statusFilter !== 'all' || searchQuery.trim() !== '';

    function resetFilters() {
        setSelectedYearId(defaultYearId);
        setStatusFilter('all');
        setSearchQuery('');
    }

    function openCreateYear() {
        yearForm.reset();
        yearForm.clearErrors();
        setYearModalOpen(true);
    }

    function submitYear(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        yearForm.post('/finance/fiscal-periods/years', {
            preserveScroll: true,
            onSuccess: () => {
                setYearModalOpen(false);
                yearForm.reset();
                setSelectedYearId('all');
            },
        });
    }

    function openEditPeriod(period: FiscalPeriodItem) {
        setEditingPeriod(period);
        periodForm.clearErrors();
        periodForm.setData({
            name: period.name,
            fiscal_year: String(period.fiscal_year),
            starts_on: period.starts_on,
            ends_on: period.ends_on,
        });
    }

    function submitPeriodEdit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!editingPeriod) {
            return;
        }
        periodForm.put(`/finance/fiscal-periods/${editingPeriod.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingPeriod(null),
        });
    }

    async function loadYearBudgets(yearId: number) {
        setLoadingBudgets(true);
        try {
            const response = await fetch(`/finance/fiscal-periods/years/${yearId}/budgets`, {
                headers: { Accept: 'application/json' },
            });
            if (response.ok) {
                const payload = await response.json();
                const rows: BudgetRow[] = payload.rows ?? [];
                setBudgetYear(payload.year);
                setBudgetRows(rows);
                setPreviousYearName(payload.previous_year_name ?? null);
                const nextValues: Record<number, string> = {};
                for (const r of rows) {
                    nextValues[r.cost_center_id] = r.budget_amount !== null ? String(r.budget_amount) : '';
                }
                setBudgetValues(nextValues);
            }
        } finally {
            setLoadingBudgets(false);
        }
    }

    function openYearBudgets(year: FiscalYearItem) {
        setBudgetYear({
            id: year.id,
            name: year.name,
            date_range: `${year.starts_on} → ${year.ends_on}`,
            is_closed: year.is_closed,
        });
        setBudgetRows([]);
        setBudgetValues({});
        setPreviousYearName(null);
        void loadYearBudgets(year.id);
    }

    function saveYearBudgets(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!budgetYear || budgetYear.is_closed) {
            return;
        }

        setSavingBudgets(true);
        router.put(
            `/finance/fiscal-periods/years/${budgetYear.id}/budgets`,
            {
                budgets: budgetRows.map((row) => ({
                    cost_center_id: row.cost_center_id,
                    budget_amount: budgetValues[row.cost_center_id] === '' ? null : budgetValues[row.cost_center_id],
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => setBudgetYear(null),
                onFinish: () => setSavingBudgets(false),
            },
        );
    }

    function copyFromPreviousYear() {
        if (!budgetYear || budgetYear.is_closed) {
            return;
        }

        setCopyingBudgets(true);
        router.post(
            `/finance/fiscal-periods/years/${budgetYear.id}/budgets/copy-previous`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => void loadYearBudgets(budgetYear.id),
                onFinish: () => setCopyingBudgets(false),
            },
        );
    }

    return (
        <AccessShell
            title="Fiscal Years & Periods"
            description="Manage fiscal years, annual cost center budgets, and monthly/quarterly posting locks."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <CalendarModeToggle />
                    {can.manage && (
                        <Button onClick={openCreateYear}>
                            <Plus /> Add Fiscal Year
                        </Button>
                    )}
                </div>
            }
        >
            <FinanceSetupBanner />

            {errors?.period && (
                <div className="mb-4 rounded-xl border border-destructive/40 bg-destructive/5 px-4 py-3 text-xs font-medium text-destructive">
                    {errors.period}
                </div>
            )}

            {fiscal_years.length === 0 ? (
                <div className="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center">
                    <p className="text-sm font-semibold text-foreground">No fiscal years configured yet</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Create a fiscal year to auto-generate monthly, quarterly, or yearly posting periods and manage annual budgets.
                    </p>
                    {can.manage && (
                        <Button className="mt-4" onClick={openCreateYear}>
                            <Plus /> Add Fiscal Year
                        </Button>
                    )}
                </div>
            ) : (
                <div className="space-y-4">
                    {/* Filter Bar */}
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-border bg-card p-3 shadow-xs">
                        <div className="w-56">
                            <Select value={effectiveYearId} onValueChange={setSelectedYearId}>
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue placeholder="Select fiscal year" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Fiscal Years ({fiscal_years.length})</SelectItem>
                                    {fiscal_years.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name} ({y.status_label})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-36">
                            <Select value={statusFilter} onValueChange={(v) => setStatusFilter(v as 'all' | 'open' | 'closed')}>
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All statuses</SelectItem>
                                    <SelectItem value="open">Open only</SelectItem>
                                    <SelectItem value="closed">Closed only</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="relative min-w-48 flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Search periods..."
                                className="h-9 pl-8 text-xs"
                            />
                        </div>

                        {hasCustomFilters && (
                            <Button type="button" variant="ghost" size="sm" onClick={resetFilters} className="h-9 text-xs">
                                <X className="size-3.5" /> Reset
                            </Button>
                        )}
                    </div>

                    {/* Fiscal Year Panel(s) */}
                    {visibleYears.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-border bg-card px-6 py-10 text-center text-xs text-muted-foreground">
                            No fiscal years or periods match your current filter.
                        </div>
                    ) : (
                        visibleYears.map(({ year, periods }, index) => (
                            <FiscalYearPanel
                                key={year.id}
                                year={year}
                                periods={periods}
                                canManage={can.manage}
                                collapsible={effectiveYearId === 'all'}
                                defaultExpanded={effectiveYearId !== 'all' || index === 0}
                                onOpenBudgets={openYearBudgets}
                                onCloseYear={(target) =>
                                    setConfirm({
                                        title: `Close fiscal year "${target.name}"?`,
                                        description:
                                            'Closing the fiscal year locks its annual budgets and prevents reopening its child periods until the year is reopened.',
                                        label: 'Close Fiscal Year',
                                        run: () =>
                                            router.post(
                                                `/finance/fiscal-periods/years/${target.id}/close`,
                                                {},
                                                { preserveScroll: true },
                                            ),
                                    })
                                }
                                onReopenYear={(target) => {
                                    reopenForm.reset();
                                    reopenForm.clearErrors();
                                    setReopenTarget({ kind: 'year', id: target.id, name: target.name });
                                }}
                                onEditPeriod={openEditPeriod}
                                onClosePeriod={(target) => setCloseReviewPeriod(target)}
                                onOpenTaxSummary={(target) => setTaxSummaryPeriod(target)}
                                onReopenPeriod={(target) => {
                                    reopenForm.reset();
                                    reopenForm.clearErrors();
                                    setReopenTarget({ kind: 'period', id: target.id, name: target.name });
                                }}
                            />
                        ))
                    )}
                </div>
            )}

            {/* Create Fiscal Year Dialog */}
            <Dialog open={yearModalOpen} onOpenChange={setYearModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Add Fiscal Year</DialogTitle>
                        <DialogDescription>
                            Creates the fiscal year and automatically generates its posting periods.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitYear} className="space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-muted/30 px-3 py-2 text-xs">
                            <span className="text-muted-foreground">Ethiopian FY (Hamle 1 – Sene 30):</span>
                            <div className="flex items-center gap-1.5">
                                {[currentEthiopianFiscalYear(), currentEthiopianFiscalYear() + 1].map((ecYear) => (
                                    <Button
                                        key={ecYear}
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="h-7 px-2 text-[11px]"
                                        onClick={() => applyEthiopianFiscalYearPreset(ecYear)}
                                    >
                                        FY {ecYear} EC
                                    </Button>
                                ))}
                            </div>
                        </div>

                        <FormField label="Fiscal Year Name" htmlFor="fy_name" required error={yearForm.errors.name}>
                            <Input
                                id="fy_name"
                                value={yearForm.data.name}
                                onChange={(e) => yearForm.setData('name', e.target.value)}
                                placeholder="e.g. FY 2019 EC"
                            />
                        </FormField>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField label="Start Date" htmlFor="fy_starts_on" required error={yearForm.errors.starts_on}>
                                <FinanceDateInput
                                    id="fy_starts_on"
                                    value={yearForm.data.starts_on}
                                    onChange={(value) => yearForm.setData('starts_on', value)}
                                />
                            </FormField>

                            <FormField label="End Date" htmlFor="fy_ends_on" required error={yearForm.errors.ends_on}>
                                <FinanceDateInput
                                    id="fy_ends_on"
                                    value={yearForm.data.ends_on}
                                    onChange={(value) => yearForm.setData('ends_on', value)}
                                />
                            </FormField>
                        </div>

                        <FormField label="Period Structure" htmlFor="fy_structure" required error={yearForm.errors.period_structure}>
                            <Select
                                value={yearForm.data.period_structure}
                                onValueChange={(value) => yearForm.setData('period_structure', value)}
                            >
                                <SelectTrigger id="fy_structure">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="ethiopian_monthly">12 Ethiopian Months (VAT-aligned)</SelectItem>
                                    <SelectItem value="monthly">12 Gregorian Months</SelectItem>
                                    <SelectItem value="quarterly">4 Quarterly Periods</SelectItem>
                                    <SelectItem value="yearly">Single Yearly Period</SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setYearModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={yearForm.processing}>
                                {yearForm.processing ? 'Creating…' : 'Create Fiscal Year'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Individual Period Dialog */}
            <Dialog open={editingPeriod !== null} onOpenChange={(open) => !open && setEditingPeriod(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Edit Fiscal Period</DialogTitle>
                        <DialogDescription>Fiscal period date ranges cannot overlap with existing periods.</DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitPeriodEdit} className="space-y-4">
                        <FormField label="Period Name" htmlFor="period_name" required error={periodForm.errors.name}>
                            <Input
                                id="period_name"
                                value={periodForm.data.name}
                                onChange={(e) => periodForm.setData('name', e.target.value)}
                            />
                        </FormField>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField label="Start Date" htmlFor="period_starts_on" required error={periodForm.errors.starts_on}>
                                <FinanceDateInput
                                    id="period_starts_on"
                                    value={periodForm.data.starts_on}
                                    onChange={(value) => periodForm.setData('starts_on', value)}
                                />
                            </FormField>

                            <FormField label="End Date" htmlFor="period_ends_on" required error={periodForm.errors.ends_on}>
                                <FinanceDateInput
                                    id="period_ends_on"
                                    value={periodForm.data.ends_on}
                                    onChange={(value) => periodForm.setData('ends_on', value)}
                                />
                            </FormField>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditingPeriod(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={periodForm.processing}>
                                {periodForm.processing ? 'Saving…' : 'Save Changes'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Annual Budgets Dialog */}
            <Dialog open={budgetYear !== null} onOpenChange={(open) => !open && setBudgetYear(null)}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <span>Annual Budgets — {budgetYear?.name}</span>
                            {budgetYear?.is_closed && (
                                <Badge variant="secondary" className="inline-flex items-center gap-1">
                                    <Lock className="size-3" /> Closed
                                </Badge>
                            )}
                        </DialogTitle>
                        <DialogDescription>
                            <span className="font-mono text-xs">{budgetYear?.date_range}</span>
                            {budgetYear?.is_closed
                                ? ' · Closed fiscal year budgets are read-only.'
                                : ' · Set the annual budget for each cost center in this fiscal year.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={saveYearBudgets} className="space-y-4">
                        {!budgetYear?.is_closed && can.manage && previousYearName && (
                            <div className="flex items-center justify-between rounded-lg border border-border bg-muted/30 px-3 py-2 text-xs">
                                <span className="text-muted-foreground">
                                    Pre-fill from <span className="font-semibold text-foreground">{previousYearName}</span>?
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={copyingBudgets}
                                    onClick={copyFromPreviousYear}
                                >
                                    <Copy className="size-3.5" />
                                    {copyingBudgets ? 'Copying…' : 'Copy previous'}
                                </Button>
                            </div>
                        )}

                        {loadingBudgets ? (
                            <p className="py-6 text-center text-xs text-muted-foreground">Loading cost centers…</p>
                        ) : budgetRows.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-border bg-muted/20 px-4 py-6 text-center text-xs text-muted-foreground">
                                No active cost centers found. Create a cost center first.
                            </div>
                        ) : (
                            <div className="max-h-80 overflow-y-auto rounded-xl border border-border">
                                <table className="w-full text-left text-xs">
                                    <thead className="sticky top-0 border-b border-border bg-muted/60 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-3 py-2">Cost Center</th>
                                            <th className="px-3 py-2 text-right">Annual Budget</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-card">
                                        {budgetRows.map((row) => (
                                            <tr key={row.cost_center_id}>
                                                <td className="px-3 py-2">
                                                    <div className="font-semibold text-foreground">{row.name}</div>
                                                    <div className="font-mono text-[11px] text-muted-foreground">{row.code}</div>
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    {budgetYear?.is_closed || !can.manage ? (
                                                        <span className="font-mono font-semibold text-foreground">
                                                            {row.budget_amount !== null
                                                                ? `${row.budget_amount.toLocaleString(undefined, { minimumFractionDigits: 2 })} ${row.currency}`
                                                                : '—'}
                                                        </span>
                                                    ) : (
                                                        <div className="inline-flex items-center justify-end gap-1.5">
                                                            <Input
                                                                type="number"
                                                                step="0.01"
                                                                min="0"
                                                                className="h-8 w-36 text-right font-mono text-xs"
                                                                placeholder="No budget"
                                                                value={budgetValues[row.cost_center_id] ?? ''}
                                                                onChange={(e) =>
                                                                    setBudgetValues((prev) => ({
                                                                        ...prev,
                                                                        [row.cost_center_id]: e.target.value,
                                                                    }))
                                                                }
                                                            />
                                                            <span className="w-8 text-left font-mono text-[11px] text-muted-foreground">
                                                                {row.currency}
                                                            </span>
                                                        </div>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setBudgetYear(null)}>
                                {budgetYear?.is_closed || !can.manage ? 'Close' : 'Cancel'}
                            </Button>
                            {!budgetYear?.is_closed && can.manage && budgetRows.length > 0 && (
                                <Button type="submit" disabled={savingBudgets}>
                                    {savingBudgets ? 'Saving…' : 'Save Budgets'}
                                </Button>
                            )}
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Smart Month-End Close Review Dialog */}
            <PeriodCloseReviewDialog
                period={closeReviewPeriod}
                onOpenChange={(open) => !open && setCloseReviewPeriod(null)}
                onOpenTaxSummary={(target) => setTaxSummaryPeriod(target)}
            />

            {/* Monthly VAT & Withholding Tax Summary Dialog */}
            <PeriodTaxSummaryDialog
                period={taxSummaryPeriod}
                onOpenChange={(open) => !open && setTaxSummaryPeriod(null)}
            />

            {/* Reopen Fiscal Period / Year Reason Dialog */}
            <Dialog open={reopenTarget !== null} onOpenChange={(open) => !open && setReopenTarget(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Reopen {reopenTarget?.kind === 'year' ? 'Fiscal Year' : 'Fiscal Period'} &ldquo;{reopenTarget?.name}&rdquo;
                        </DialogTitle>
                        <DialogDescription>
                            Reopening unlocks previously closed ledger books and VAT/WHT totals. Provide a clear reason for the audit trail.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (!reopenTarget) {
                                return;
                            }
                            const url =
                                reopenTarget.kind === 'year'
                                    ? `/finance/fiscal-periods/years/${reopenTarget.id}/reopen`
                                    : `/finance/fiscal-periods/${reopenTarget.id}/reopen`;
                            reopenForm.post(url, {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setReopenTarget(null);
                                    reopenForm.reset();
                                },
                            });
                        }}
                        className="space-y-4"
                    >
                        <FormField label="Reason for reopening" htmlFor="reopen_reason" required error={reopenForm.errors.reason}>
                            <Textarea
                                id="reopen_reason"
                                rows={3}
                                value={reopenForm.data.reason}
                                onChange={(e) => reopenForm.setData('reason', e.target.value)}
                                placeholder="e.g. Post late supplier VAT invoice approved by Finance Director"
                            />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setReopenTarget(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={reopenForm.processing}>
                                {reopenForm.processing ? 'Reopening…' : 'Confirm Reopen'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Confirmation Dialog */}
            <AlertDialog open={confirm !== null} onOpenChange={(open) => !open && setConfirm(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{confirm?.title}</AlertDialogTitle>
                        <AlertDialogDescription>{confirm?.description}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                confirm?.run();
                                setConfirm(null);
                            }}
                        >
                            {confirm?.label}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
