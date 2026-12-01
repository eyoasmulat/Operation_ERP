import { type FormEvent, type ReactNode } from 'react';
import { useForm } from '@inertiajs/react';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';
import AppLayout from '@/layouts/app-layout';

type Option = { id: number; name: string; code?: string | null };

type Props = {
    customers: Option[];
    units: Option[];
    projects: Option[];
    revenueAccounts: Option[];
    taxRates: Option[];
    costCenters: Option[];
    defaultCurrency: string;
};

export default function FinanceTenderCreate({
    customers = [],
    units = [],
    projects = [],
    revenueAccounts = [],
    taxRates = [],
    costCenters = [],
    defaultCurrency = 'ETB',
}: Props) {
    const today = new Date().toISOString().slice(0, 10);
    const dueDefault = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);

    const form = useForm({
        title: '',
        tender_reference: '',
        customer_id: '',
        new_organization_name: '',
        organizational_unit_id: units[0]?.id ? String(units[0].id) : '',
        project_id: '',
        award_date: today,
        currency: defaultCurrency || 'ETB',
        contract_value: '',
        notes: '',
        create_invoice: true,
        send_invoice: false,
        invoice_amount: '',
        invoice_description: '',
        issue_date: today,
        due_date: dueDefault,
        revenue_account_id: revenueAccounts[0]?.id ? String(revenueAccounts[0].id) : '',
        tax_rate_id: '',
        cost_center_id: '',
    });

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        form.post('/finance/tenders');
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Finance', href: '/finance/tenders' },
                { label: 'Won Tenders', href: '/finance/tenders' },
                { label: 'Register Won Tender' },
            ]}
            title="Register Won Tender"
            description="1-step registration that records the Won Tender Opportunity, attributes it to the Tender Department, and optionally generates a linked Finance AR Invoice."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref="/finance/tenders"
            submitLabel="Register Won Tender"
            processing={form.processing}
        >
            <FormSection title="Tender Contract Details" description="Awarding organization, contract value, and responsible department.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField htmlFor="title" label="Tender / Contract Title" required error={form.errors.title} className="sm:col-span-2">
                        <Input
                            id="title"
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                            placeholder="e.g. Ministry of Innovation ERP Implementation Tender"
                        />
                    </FormField>

                    <FormField htmlFor="tender_reference" label="Tender Reference / Bid Number" error={form.errors.tender_reference}>
                        <Input
                            id="tender_reference"
                            value={form.data.tender_reference}
                            onChange={(e) => form.setData('tender_reference', e.target.value)}
                            placeholder="e.g. NCB/2026/045"
                            className="font-mono text-xs"
                        />
                    </FormField>

                    <FormField
                        htmlFor="organizational_unit_id"
                        label="Responsible Department / Team"
                        required
                        error={form.errors.organizational_unit_id}
                    >
                        <SearchableSelect
                            id="organizational_unit_id"
                            options={units.map((u) => ({ value: String(u.id), label: u.name }))}
                            value={form.data.organizational_unit_id}
                            onChange={(v) => form.setData('organizational_unit_id', v)}
                            placeholder="Select Tender Department / Team…"
                            searchPlaceholder="Search departments…"
                            hasError={Boolean(form.errors.organizational_unit_id)}
                        />
                    </FormField>

                    <FormField htmlFor="customer_id" label="Awarding Customer (Existing)" error={form.errors.customer_id}>
                        <SearchableSelect
                            id="customer_id"
                            options={customers.map((c) => ({ value: String(c.id), label: c.name }))}
                            value={form.data.customer_id}
                            onChange={(v) => form.setData('customer_id', v)}
                            placeholder="Select existing customer or enter new…"
                            searchPlaceholder="Search customers…"
                            clearable
                            hasError={Boolean(form.errors.customer_id)}
                        />
                    </FormField>

                    {!form.data.customer_id && (
                        <FormField
                            htmlFor="new_organization_name"
                            label="Or New Awarding Organization Name"
                            required
                            error={form.errors.new_organization_name}
                        >
                            <Input
                                id="new_organization_name"
                                value={form.data.new_organization_name}
                                onChange={(e) => form.setData('new_organization_name', e.target.value)}
                                placeholder="Creates Organization + Customer automatically"
                            />
                        </FormField>
                    )}

                    <FormField htmlFor="project_id" label="Delivery Project (Optional)" error={form.errors.project_id}>
                        <SearchableSelect
                            id="project_id"
                            options={projects.map((p) => ({ value: String(p.id), label: p.name }))}
                            value={form.data.project_id}
                            onChange={(v) => form.setData('project_id', v)}
                            placeholder="Link to host project…"
                            searchPlaceholder="Search projects…"
                            clearable
                        />
                    </FormField>

                    <FormField htmlFor="award_date" label="Award Date" required error={form.errors.award_date}>
                        <FinanceDateInput
                            id="award_date"
                            value={form.data.award_date}
                            onChange={(val) => form.setData('award_date', val)}
                        />
                    </FormField>

                    <FormField
                        htmlFor="contract_value"
                        label={`Contract Value (${form.data.currency})`}
                        required
                        error={form.errors.contract_value}
                    >
                        <Input
                            id="contract_value"
                            type="number"
                            step="0.01"
                            min="0.01"
                            value={form.data.contract_value}
                            onChange={(e) => form.setData('contract_value', e.target.value)}
                            placeholder="0.00"
                        />
                    </FormField>

                    <FormField htmlFor="notes" label="Notes" error={form.errors.notes} className="sm:col-span-2">
                        <Textarea id="notes" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                    </FormField>
                </div>
            </FormSection>

            <FormSection
                title="Finance AR Invoice"
                description="Generate a linked Finance Invoice immediately so VAT/WHT, AR Aging, General Ledger, and Cash Flow stay unified."
            >
                <div className="space-y-4">
                    <label className="flex items-center gap-2 text-sm font-semibold text-foreground">
                        <input
                            type="checkbox"
                            checked={form.data.create_invoice}
                            onChange={(e) => form.setData('create_invoice', e.target.checked)}
                            className="size-4 rounded border-input"
                        />
                        Generate linked Finance AR Invoice immediately
                    </label>

                    {form.data.create_invoice && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField htmlFor="revenue_account_id" label="Revenue Account" required error={form.errors.revenue_account_id}>
                                <SearchableSelect
                                    id="revenue_account_id"
                                    options={revenueAccounts.map((a) => ({ value: String(a.id), label: a.name }))}
                                    value={form.data.revenue_account_id}
                                    onChange={(v) => form.setData('revenue_account_id', v)}
                                    placeholder="Select revenue account…"
                                    searchPlaceholder="Search accounts…"
                                    hasError={Boolean(form.errors.revenue_account_id)}
                                />
                            </FormField>

                            <FormField htmlFor="tax_rate_id" label="Tax Rate (VAT / WHT)" error={form.errors.tax_rate_id}>
                                <SearchableSelect
                                    id="tax_rate_id"
                                    options={taxRates.map((r) => ({ value: String(r.id), label: r.name }))}
                                    value={form.data.tax_rate_id}
                                    onChange={(v) => form.setData('tax_rate_id', v)}
                                    placeholder="No tax"
                                    searchPlaceholder="Search tax rates…"
                                    clearable
                                />
                            </FormField>

                            <FormField
                                htmlFor="invoice_amount"
                                label="Initial Invoice Amount (blank = full contract)"
                                error={form.errors.invoice_amount}
                            >
                                <Input
                                    id="invoice_amount"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={form.data.invoice_amount}
                                    onChange={(e) => form.setData('invoice_amount', e.target.value)}
                                    placeholder={form.data.contract_value || 'Full contract value'}
                                />
                            </FormField>

                            <FormField htmlFor="cost_center_id" label="Cost Center (Optional)" error={form.errors.cost_center_id}>
                                <SearchableSelect
                                    id="cost_center_id"
                                    options={costCenters.map((c) => ({ value: String(c.id), label: c.name }))}
                                    value={form.data.cost_center_id}
                                    onChange={(v) => form.setData('cost_center_id', v)}
                                    placeholder="None"
                                    searchPlaceholder="Search cost centers…"
                                    clearable
                                />
                            </FormField>

                            <FormField htmlFor="issue_date" label="Invoice Issue Date" error={form.errors.issue_date}>
                                <FinanceDateInput
                                    id="issue_date"
                                    value={form.data.issue_date}
                                    onChange={(val) => form.setData('issue_date', val)}
                                />
                            </FormField>

                            <FormField htmlFor="due_date" label="Invoice Due Date" error={form.errors.due_date}>
                                <FinanceDateInput
                                    id="due_date"
                                    value={form.data.due_date}
                                    onChange={(val) => form.setData('due_date', val)}
                                />
                            </FormField>

                            <label className="flex items-center gap-2 text-sm text-foreground sm:col-span-2">
                                <input
                                    type="checkbox"
                                    checked={form.data.send_invoice}
                                    onChange={(e) => form.setData('send_invoice', e.target.checked)}
                                    className="size-4 rounded border-input"
                                />
                                Post & Send invoice to General Ledger immediately (otherwise save as Draft)
                            </label>
                        </div>
                    )}
                </div>
            </FormSection>
        </FormPage>
    );
}

FinanceTenderCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
