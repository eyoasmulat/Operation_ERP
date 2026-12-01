import { Head, router, useForm } from '@inertiajs/react';
import { Edit3, Plus, Power, Scale } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '@/components/common/flash-message';
import PageHeader from '@/components/common/page-header';
import { SearchableSelect } from '@/components/common/searchable-select';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';
import AppLayout from '@/layouts/app-layout';

type TaxRuleRow = {
    id: number;
    code: string;
    name: string;
    tax_category: string;
    tax_category_label: string;
    calculation_basis: string;
    calculation_basis_label: string;
    rate: number;
    threshold_amount: number | null;
    effective_from: string;
    effective_to: string | null;
    gl_account_id: number | null;
    gl_account_label: string | null;
    proclamation_ref: string | null;
    is_active: boolean;
    notes: string | null;
};

type TaxPosition = {
    window: { starts_on: string; ends_on: string };
    ledger_totals: {
        gross_turnover: number;
        total_expenses: number;
        net_profit: number;
    };
    monthly_remittance: {
        net_output_vat: number;
        net_input_vat: number;
        net_vat_payable: number;
        vat_to_remit: number;
        vat_credit_carryforward: number;
        wht_payable_to_remit: number;
        total_monthly_remittance: number;
    };
    corporate_income_tax: {
        cit_rate: number;
        mat_rate: number;
        regular_cit: number;
        minimum_alternative_tax: number;
        binding_tax: number;
        binding_basis: 'CIT' | 'MAT';
        wht_receivable_credit: number;
        advance_cit_paid: number;
        net_cit_payable: number;
        overpayment_credit: number;
    };
    quarterly_advance?: {
        prior_fiscal_year_label: string;
        prior_year_binding_tax: number;
        is_first_year_exempt: boolean;
        rate: number;
        quarterly_installment: number;
        annual_advance_total: number;
        paid_to_date: number;
        quarters: Array<{
            quarter: string;
            starts_on: string;
            ends_on: string;
            due_on: string;
            installment_amount: number;
            paid_amount: number;
            balance_due: number;
            status: 'exempt' | 'paid' | 'partial' | 'pending';
        }>;
    } | null;
};

type Props = {
    rules: TaxRuleRow[];
    taxPosition: TaxPosition;
    filters: { starts_on: string; ends_on: string };
    categories: Array<{ value: string; label: string }>;
    bases: Array<{ value: string; label: string }>;
    glAccounts: Array<{ id: number; label: string }>;
    can: { manage: boolean };
};

function fmt(amount: number): string {
    return `${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;
}

export default function FinanceTaxRulesIndex({ rules, taxPosition, filters, categories, bases, glAccounts, can }: Props) {
    const [startsOn, setStartsOn] = useState(filters.starts_on);
    const [endsOn, setEndsOn] = useState(filters.ends_on);
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);

    const form = useForm({
        code: '',
        name: '',
        tax_category: 'wht_services',
        calculation_basis: 'transaction_subtotal',
        rate: '',
        threshold_amount: '0',
        effective_from: new Date().toISOString().slice(0, 10),
        effective_to: '',
        gl_account_id: '',
        proclamation_ref: '',
        is_active: true,
        notes: '',
    });

    function applyWindow() {
        router.get('/finance/tax-rules', { starts_on: startsOn, ends_on: endsOn }, { preserveState: true, replace: true });
    }

    function openCreate() {
        setEditingId(null);
        form.reset();
        form.clearErrors();
        setModalOpen(true);
    }

    function openEdit(rule: TaxRuleRow) {
        setEditingId(rule.id);
        form.clearErrors();
        form.setData({
            code: rule.code,
            name: rule.name,
            tax_category: rule.tax_category,
            calculation_basis: rule.calculation_basis,
            rate: String(rule.rate),
            threshold_amount: rule.threshold_amount !== null ? String(rule.threshold_amount) : '',
            effective_from: rule.effective_from,
            effective_to: rule.effective_to ?? '',
            gl_account_id: rule.gl_account_id ? String(rule.gl_account_id) : '',
            proclamation_ref: rule.proclamation_ref ?? '',
            is_active: rule.is_active,
            notes: rule.notes ?? '',
        });
        setModalOpen(true);
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                form.reset();
            },
        };
        if (editingId !== null) {
            form.put(`/finance/tax-rules/${editingId}`, opts);
        } else {
            form.post('/finance/tax-rules', opts);
        }
    }

    return (
        <div className="w-full space-y-6">
            <Head title="Tax Rules & Exact Liability" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'Finance' }, { label: 'Tax Rules & Liability' }]}
                title="Dynamic Tax Rules & Exact Liability"
                description="Effective-dated statutory tax rules (VAT, WHT Goods/Services, CIT, MAT) computed directly from posted General Ledger entries."
                actions={
                    can.manage ? (
                        <Button onClick={openCreate} className="rounded-xl">
                            <Plus className="mr-1.5 size-4" />
                            Add Tax Rule
                        </Button>
                    ) : undefined
                }
            />

            <FlashMessage />

            {/* Date Window Filter */}
            <div className="flex flex-wrap items-end gap-3 rounded-2xl border border-border bg-card p-4">
                <FormField htmlFor="tax_from" label="From Date" className="w-48">
                    <FinanceDateInput id="tax_from" value={startsOn} onChange={setStartsOn} />
                </FormField>
                <FormField htmlFor="tax_to" label="To Date" className="w-48">
                    <FinanceDateInput id="tax_to" value={endsOn} onChange={setEndsOn} />
                </FormField>
                <Button onClick={applyWindow} className="h-10 rounded-xl">
                    Recalculate from GL
                </Button>
            </div>

            {/* Exact GL-Backed Tax Position */}
            <div className="grid gap-4 lg:grid-cols-2">
                <div className="rounded-2xl border border-border bg-card p-5 space-y-4">
                    <div className="flex items-center justify-between">
                        <div>
                            <h2 className="text-base font-bold text-foreground">VAT & WHT Remittance (Posted GL)</h2>
                            <p className="text-xs text-muted-foreground">
                                Exact posted balances for {taxPosition.window.starts_on} → {taxPosition.window.ends_on}
                            </p>
                        </div>
                        <Badge variant="outline">Monthly Return</Badge>
                    </div>
                    <div className="space-y-2 text-sm">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Net Output VAT (2100)</span>
                            <span className="font-mono font-semibold">{fmt(taxPosition.monthly_remittance.net_output_vat)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Less: Net Input VAT (1160)</span>
                            <span className="font-mono font-semibold text-emerald-600">
                                − {fmt(taxPosition.monthly_remittance.net_input_vat)}
                            </span>
                        </div>
                        <div className="flex justify-between border-t border-border pt-2">
                            <span className="font-semibold text-foreground">VAT Cash to Remit</span>
                            <span className="font-mono font-bold text-foreground">{fmt(taxPosition.monthly_remittance.vat_to_remit)}</span>
                        </div>
                        {taxPosition.monthly_remittance.vat_credit_carryforward > 0 && (
                            <div className="flex justify-between text-xs text-emerald-600">
                                <span>VAT Credit Carryforward</span>
                                <span className="font-mono">{fmt(taxPosition.monthly_remittance.vat_credit_carryforward)}</span>
                            </div>
                        )}
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Withholding Tax Payable (2150)</span>
                            <span className="font-mono font-semibold">{fmt(taxPosition.monthly_remittance.wht_payable_to_remit)}</span>
                        </div>
                        <div className="flex justify-between border-t border-border pt-2 text-base">
                            <span className="font-bold text-foreground">Total VAT + WHT to Remit</span>
                            <span className="font-mono font-bold text-primary">
                                {fmt(taxPosition.monthly_remittance.total_monthly_remittance)}
                            </span>
                        </div>
                    </div>
                </div>

                <div className="rounded-2xl border border-border bg-card p-5 space-y-4">
                    <div className="flex items-center justify-between">
                        <div>
                            <h2 className="text-base font-bold text-foreground">Corporate Income Tax vs. MAT (Posted GL)</h2>
                            <p className="text-xs text-muted-foreground">
                                Computed from exact posted Revenue & Expenses using active statutory rules
                            </p>
                        </div>
                        <Badge variant={taxPosition.corporate_income_tax.binding_basis === 'MAT' ? 'destructive' : 'default'}>
                            Binding: {taxPosition.corporate_income_tax.binding_basis}
                        </Badge>
                    </div>
                    <div className="space-y-2 text-sm">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Posted Gross Turnover (Revenue)</span>
                            <span className="font-mono font-semibold">{fmt(taxPosition.ledger_totals.gross_turnover)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Posted Net Profit (Revenue − Expenses)</span>
                            <span className="font-mono font-semibold">{fmt(taxPosition.ledger_totals.net_profit)}</span>
                        </div>
                        <div className="flex justify-between border-t border-border pt-2">
                            <span className="text-muted-foreground">
                                Regular CIT ({taxPosition.corporate_income_tax.cit_rate}% of Profit)
                            </span>
                            <span className="font-mono">{fmt(taxPosition.corporate_income_tax.regular_cit)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">
                                Minimum Alternative Tax ({taxPosition.corporate_income_tax.mat_rate}% of Turnover)
                            </span>
                            <span className="font-mono">{fmt(taxPosition.corporate_income_tax.minimum_alternative_tax)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Less: WHT Receivable Credits (1150)</span>
                            <span className="font-mono text-emerald-600">
                                − {fmt(taxPosition.corporate_income_tax.wht_receivable_credit)}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Less: Quarterly Advance CIT Paid (1170)</span>
                            <span className="font-mono text-emerald-600">
                                − {fmt(taxPosition.corporate_income_tax.advance_cit_paid)}
                            </span>
                        </div>
                        <div className="flex justify-between border-t border-border pt-2 text-base">
                            <span className="font-bold text-foreground">Net Corporate Tax Payable</span>
                            <span className="font-mono font-bold text-primary">
                                {fmt(taxPosition.corporate_income_tax.net_cit_payable)}
                            </span>
                        </div>
                        {taxPosition.corporate_income_tax.overpayment_credit > 0 && (
                            <div className="flex justify-between text-xs font-semibold text-emerald-600">
                                <span>Overpayment Refund / Carryforward Credit</span>
                                <span className="font-mono">{fmt(taxPosition.corporate_income_tax.overpayment_credit)}</span>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* Quarterly Advance CIT Schedule */}
            {taxPosition.quarterly_advance && (
                <div className="rounded-2xl border border-border bg-card">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-4">
                        <div>
                            <h2 className="text-base font-bold text-foreground">
                                Quarterly Advance Corporate Tax Schedule ({taxPosition.quarterly_advance.rate}% of Prior Fiscal Year)
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Prior baseline ({taxPosition.quarterly_advance.prior_fiscal_year_label}):{' '}
                                <span className="font-mono font-semibold text-foreground">
                                    {fmt(taxPosition.quarterly_advance.prior_year_binding_tax)}
                                </span>{' '}
                                • Posted to GL 1170:{' '}
                                <span className="font-mono font-semibold text-emerald-600">
                                    {fmt(taxPosition.quarterly_advance.paid_to_date)}
                                </span>
                            </p>
                        </div>
                        {taxPosition.quarterly_advance.is_first_year_exempt ? (
                            <Badge variant="secondary">First-Year / Zero Prior Baseline — Exempt</Badge>
                        ) : (
                            <Badge variant="outline">
                                {fmt(taxPosition.quarterly_advance.quarterly_installment)} / quarter
                            </Badge>
                        )}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3">Quarter</th>
                                    <th className="px-4 py-3">Quarter Window</th>
                                    <th className="px-4 py-3">Payment Deadline (+30d)</th>
                                    <th className="px-4 py-3 text-right">Installment ({taxPosition.quarterly_advance.rate}%)</th>
                                    <th className="px-4 py-3 text-right">Paid (GL 1170)</th>
                                    <th className="px-4 py-3 text-right">Remaining Due</th>
                                    <th className="px-4 py-3">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {taxPosition.quarterly_advance.quarters.map((q) => (
                                    <tr key={q.quarter} className="hover:bg-muted/20">
                                        <td className="px-4 py-2.5 font-mono font-bold text-foreground">{q.quarter}</td>
                                        <td className="px-4 py-2.5 font-mono text-xs text-muted-foreground">
                                            {q.starts_on} → {q.ends_on}
                                        </td>
                                        <td className="px-4 py-2.5 font-mono text-xs text-foreground">{q.due_on}</td>
                                        <td className="px-4 py-2.5 text-right font-mono font-semibold">
                                            {fmt(q.installment_amount)}
                                        </td>
                                        <td className="px-4 py-2.5 text-right font-mono text-emerald-600">
                                            {fmt(q.paid_amount)}
                                        </td>
                                        <td className="px-4 py-2.5 text-right font-mono font-semibold">
                                            {fmt(q.balance_due)}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <Badge
                                                variant={
                                                    q.status === 'paid'
                                                        ? 'default'
                                                        : q.status === 'exempt'
                                                          ? 'secondary'
                                                          : 'outline'
                                                }
                                                className="capitalize"
                                            >
                                                {q.status === 'exempt' ? 'Exempt (No Prior Tax)' : q.status}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* Rules Catalog */}
            <div className="rounded-2xl border border-border bg-card">
                <div className="flex items-center justify-between border-b border-border px-5 py-4">
                    <div className="flex items-center gap-2">
                        <Scale className="size-4 text-primary" />
                        <h2 className="text-base font-bold text-foreground">Configured Statutory Tax Rules</h2>
                    </div>
                    <span className="text-xs text-muted-foreground">{rules.length} rules configured</span>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3">Rule & Proclamation</th>
                                <th className="px-4 py-3">Category</th>
                                <th className="px-4 py-3 text-right">Rate</th>
                                <th className="px-4 py-3 text-right">Threshold</th>
                                <th className="px-4 py-3">Effective Window</th>
                                <th className="px-4 py-3">Status</th>
                                {can.manage && <th className="px-4 py-3 text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {rules.map((r) => (
                                <tr key={r.id} className="hover:bg-muted/20">
                                    <td className="px-4 py-3">
                                        <div className="font-semibold text-foreground">{r.name}</div>
                                        <div className="text-xs text-muted-foreground">
                                            <span className="font-mono">{r.code}</span>
                                            {r.proclamation_ref && ` • ${r.proclamation_ref}`}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-xs font-medium">{r.tax_category_label}</td>
                                    <td className="px-4 py-3 text-right font-mono font-bold text-foreground">{r.rate}%</td>
                                    <td className="px-4 py-3 text-right font-mono text-xs text-muted-foreground">
                                        {r.threshold_amount && r.threshold_amount > 0 ? fmt(r.threshold_amount) : 'No min'}
                                    </td>
                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                        {r.effective_from} → {r.effective_to ?? 'Present'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge variant={r.is_active ? 'default' : 'secondary'}>
                                            {r.is_active ? 'Active' : 'Inactive'}
                                        </Badge>
                                    </td>
                                    {can.manage && (
                                        <td className="px-4 py-3 text-right">
                                            <div className="inline-flex items-center gap-1">
                                                <Button variant="ghost" size="icon" onClick={() => openEdit(r)} title="Edit rule">
                                                    <Edit3 className="size-4" />
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() => router.post(`/finance/tax-rules/${r.id}/toggle`, {}, { preserveScroll: true })}
                                                    title={r.is_active ? 'Deactivate rule' : 'Activate rule'}
                                                >
                                                    <Power className="size-4" />
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="sm:max-w-xl rounded-2xl">
                    <DialogHeader>
                        <DialogTitle>{editingId !== null ? 'Edit Tax Rule' : 'Add Effective-Dated Tax Rule'}</DialogTitle>
                        <DialogDescription>
                            Add a new statutory rule or update rates/thresholds when tax law changes. Historical periods automatically use the rule effective on their date.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField htmlFor="rule_code" label="Rule Code" required error={form.errors.code}>
                                <Input
                                    id="rule_code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                                    placeholder="e.g. ET-WHT-SERVICES-2026"
                                />
                            </FormField>
                            <FormField htmlFor="rule_category" label="Tax Category" required error={form.errors.tax_category}>
                                <Select value={form.data.tax_category} onValueChange={(v) => form.setData('tax_category', v)}>
                                    <SelectTrigger id="rule_category">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories.map((c) => (
                                            <SelectItem key={c.value} value={c.value}>
                                                {c.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField htmlFor="rule_name" label="Rule Name" required error={form.errors.name} className="sm:col-span-2">
                                <Input
                                    id="rule_name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="e.g. Withholding Tax — Services (3%)"
                                />
                            </FormField>
                            <FormField htmlFor="rule_basis" label="Calculation Basis" required error={form.errors.calculation_basis}>
                                <Select value={form.data.calculation_basis} onValueChange={(v) => form.setData('calculation_basis', v)}>
                                    <SelectTrigger id="rule_basis">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {bases.map((b) => (
                                            <SelectItem key={b.value} value={b.value}>
                                                {b.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField htmlFor="rule_rate" label="Rate (%)" required error={form.errors.rate}>
                                <Input
                                    id="rule_rate"
                                    type="number"
                                    step="0.0001"
                                    min="0"
                                    max="100"
                                    value={form.data.rate}
                                    onChange={(e) => form.setData('rate', e.target.value)}
                                />
                            </FormField>
                            <FormField htmlFor="rule_threshold" label="Minimum Threshold (ETB)" error={form.errors.threshold_amount}>
                                <Input
                                    id="rule_threshold"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={form.data.threshold_amount}
                                    onChange={(e) => form.setData('threshold_amount', e.target.value)}
                                />
                            </FormField>
                            <FormField htmlFor="rule_proclamation" label="Proclamation / Legal Reference" error={form.errors.proclamation_ref}>
                                <Input
                                    id="rule_proclamation"
                                    value={form.data.proclamation_ref}
                                    onChange={(e) => form.setData('proclamation_ref', e.target.value)}
                                    placeholder="e.g. Proclamation No. 1395/2025"
                                />
                            </FormField>
                            <FormField htmlFor="rule_from" label="Effective From" required error={form.errors.effective_from}>
                                <FinanceDateInput
                                    id="rule_from"
                                    value={form.data.effective_from}
                                    onChange={(v) => form.setData('effective_from', v)}
                                />
                            </FormField>
                            <FormField htmlFor="rule_to" label="Effective To (blank = ongoing)" error={form.errors.effective_to}>
                                <FinanceDateInput
                                    id="rule_to"
                                    value={form.data.effective_to}
                                    onChange={(v) => form.setData('effective_to', v)}
                                />
                            </FormField>
                            <FormField htmlFor="rule_gl" label="GL Account (Optional)" className="sm:col-span-2">
                                <SearchableSelect
                                    id="rule_gl"
                                    options={glAccounts.map((a) => ({ value: String(a.id), label: a.label }))}
                                    value={form.data.gl_account_id}
                                    onChange={(v) => form.setData('gl_account_id', v)}
                                    placeholder="None"
                                    searchPlaceholder="Search accounts…"
                                    clearable
                                />
                            </FormField>
                            <FormField htmlFor="rule_notes" label="Notes" className="sm:col-span-2">
                                <Textarea id="rule_notes" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                            </FormField>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Saving…' : editingId !== null ? 'Save Changes' : 'Create Rule'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

FinanceTaxRulesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
