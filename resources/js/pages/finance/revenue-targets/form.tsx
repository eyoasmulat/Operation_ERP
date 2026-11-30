import { type FormEvent, type ReactNode } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';
import AppLayout from '@/layouts/app-layout';

type AllocationInput = {
    organizational_unit_id: string;
    deal_type: string;
    target_amount: string;
    notes: string;
};

type Props = {
    batch: {
        id: number;
        target_number: string;
        name: string;
        fiscal_year_id: string;
        duration_months: string;
        starts_on: string;
        ends_on: string;
        currency: string;
        notes: string;
        allocations: AllocationInput[];
    } | null;
    fiscalYears: Array<{ id: number; name: string; starts_on: string; ends_on: string }>;
    units: Array<{ id: number; name: string; code: string | null }>;
    defaultCurrency: string;
};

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

export default function FinanceRevenueTargetForm({ batch, fiscalYears = [], units = [], defaultCurrency = 'ETB' }: Props) {
    const isEdit = batch !== null;
    const today = new Date().toISOString().slice(0, 10);
    const defaultStart = batch?.starts_on ?? fiscalYears[0]?.starts_on ?? today;
    const defaultDuration = batch ? (batch.duration_months && batch.duration_months !== 'custom' ? batch.duration_months : 'custom') : '3';
    const defaultEnd =
        batch?.ends_on ?? (defaultDuration !== 'custom' ? computeEndDate(defaultStart, Number(defaultDuration)) : defaultStart);

    const form = useForm({
        name: batch?.name ?? '',
        fiscal_year_id: batch?.fiscal_year_id ?? (fiscalYears[0]?.id ? String(fiscalYears[0].id) : ''),
        duration_mode: defaultDuration,
        duration_months: defaultDuration === 'custom' ? '' : defaultDuration,
        starts_on: defaultStart,
        ends_on: defaultEnd,
        currency: batch?.currency ?? defaultCurrency,
        notes: batch?.notes ?? '',
        allocations:
            batch?.allocations && batch.allocations.length > 0
                ? batch.allocations
                : [{ organizational_unit_id: units[0]?.id ? String(units[0].id) : '', deal_type: 'all', target_amount: '', notes: '' }],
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
        const fy = fiscalYears.find((y) => String(y.id) === nextFyId);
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

    function addRow() {
        form.setData('allocations', [
            ...form.data.allocations,
            { organizational_unit_id: '', deal_type: 'all', target_amount: '', notes: '' },
        ]);
    }

    function removeRow(index: number) {
        form.setData(
            'allocations',
            form.data.allocations.filter((_, i) => i !== index),
        );
    }

    function updateRow(index: number, field: keyof AllocationInput, value: string) {
        form.setData(
            'allocations',
            form.data.allocations.map((row, i) => (i === index ? { ...row, [field]: value } : row)),
        );
    }

    const total = form.data.allocations.reduce((sum, row) => sum + (Number.parseFloat(row.target_amount) || 0), 0);

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        if (isEdit && batch) {
            form.put(`/finance/revenue-targets/${batch.id}`);
        } else {
            form.post('/finance/revenue-targets');
        }
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Finance', href: '/finance/revenue-targets' },
                { label: 'Revenue Targets', href: '/finance/revenue-targets' },
                { label: isEdit ? batch.target_number : 'New Target Batch' },
            ]}
            title={isEdit ? `Edit Draft ${batch.target_number}` : 'New Team Revenue Target Batch'}
            description="Set dynamic-duration revenue targets for Marketing sub-teams and the Tender Department. Saved as Draft until you click Post & Lock."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref={isEdit ? `/finance/revenue-targets/${batch.id}` : '/finance/revenue-targets'}
            submitLabel={isEdit ? 'Save Draft Changes' : 'Save Draft Target Batch'}
            processing={form.processing}
        >
            <FormSection title="Target Window & Duration" description="Configure the fiscal year, duration, and exact date range for this target batch.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField htmlFor="target_name" label="Target Batch Name" required error={form.errors.name} className="sm:col-span-2">
                        <Input
                            id="target_name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="e.g. Q1 2026 Commercial & Tender Revenue Targets"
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
                                {fiscalYears.map((y) => (
                                    <SelectItem key={y.id} value={String(y.id)}>
                                        {y.name} ({y.starts_on} → {y.ends_on})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField htmlFor="duration_mode" label="Target Duration" required error={form.errors.duration_months}>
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

                    <FormField htmlFor="notes" label="Notes" error={form.errors.notes} className="sm:col-span-2">
                        <Textarea
                            id="notes"
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Optional target assumptions or commercial notes"
                        />
                    </FormField>
                </div>
            </FormSection>

            <FormSection
                title="Team Target Allocations"
                description="Assign revenue targets per department/sub-team and choose whether they track Commercial Deals, Tenders, or All."
            >
                <div className="space-y-3">
                    {form.errors.allocations && <p className="text-xs text-destructive">{form.errors.allocations}</p>}

                    {form.data.allocations.map((row, idx) => (
                        <div key={idx} className="grid items-end gap-3 rounded-xl border border-border bg-muted/20 p-3 md:grid-cols-12">
                            <FormField htmlFor={`unit_${idx}`} label="Department / Team" required className="md:col-span-4">
                                <SearchableSelect
                                    id={`unit_${idx}`}
                                    options={units.map((u) => ({ value: String(u.id), label: u.name }))}
                                    value={row.organizational_unit_id}
                                    onChange={(val) => updateRow(idx, 'organizational_unit_id', val)}
                                    placeholder="Select team…"
                                    searchPlaceholder="Search departments…"
                                />
                            </FormField>

                            <FormField htmlFor={`stream_${idx}`} label="Deal Stream" className="md:col-span-2">
                                <Select value={row.deal_type} onValueChange={(val) => updateRow(idx, 'deal_type', val)}>
                                    <SelectTrigger id={`stream_${idx}`}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">All (Deals + Tenders)</SelectItem>
                                        <SelectItem value="commercial">Commercial Deals</SelectItem>
                                        <SelectItem value="tender">Tenders Only</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>

                            <FormField htmlFor={`amount_${idx}`} label={`Target (${form.data.currency})`} required className="md:col-span-3">
                                <Input
                                    id={`amount_${idx}`}
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={row.target_amount}
                                    onChange={(e) => updateRow(idx, 'target_amount', e.target.value)}
                                    placeholder="0.00"
                                />
                            </FormField>

                            <FormField htmlFor={`notes_${idx}`} label="Notes" className="md:col-span-2">
                                <Input
                                    id={`notes_${idx}`}
                                    value={row.notes}
                                    onChange={(e) => updateRow(idx, 'notes', e.target.value)}
                                    placeholder="Optional"
                                />
                            </FormField>

                            <div className="flex justify-end md:col-span-1">
                                {form.data.allocations.length > 1 && (
                                    <Button type="button" variant="ghost" size="icon" onClick={() => removeRow(idx)} className="text-destructive">
                                        <Trash2 className="size-4" />
                                    </Button>
                                )}
                            </div>
                        </div>
                    ))}

                    <div className="flex items-center justify-between pt-2">
                        <Button type="button" variant="outline" size="sm" onClick={addRow} className="rounded-xl">
                            <Plus className="mr-1.5 size-4" />
                            Add Team Target
                        </Button>
                        <div className="text-sm font-semibold text-foreground">
                            Total Batch Target:{' '}
                            <span className="font-mono text-primary">
                                {total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} {form.data.currency}
                            </span>
                        </div>
                    </div>
                </div>
            </FormSection>
        </FormPage>
    );
}

FinanceRevenueTargetForm.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
