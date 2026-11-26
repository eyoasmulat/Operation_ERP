import { FormEvent, useEffect, useMemo, useRef } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Plus, Trash2 } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import FinanceDateInput from '../../../components/finance/finance-date-input';
import FormPage, { FormSection } from '../../../components/common/form-page';
import { SearchableSelect } from '../../../components/common/searchable-select';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import { Textarea } from '../../../components/shadcn/textarea';
import FormField from '../../../components/ui/form-field';

type Option = { id: number; label: string };
type TaxOption = { id: number; label: string; rate: number; is_inclusive: boolean; is_default: boolean };

type ProductPlanOption = {
    id: number;
    name: string;
    billing_cycle: string;
    unit_price: string;
    currency: string;
};

type ProductOption = {
    id: number;
    label: string;
    name: string;
    description: string;
    unit_price: string;
    currency: string;
    plans?: ProductPlanOption[];
};

type OpportunityOption = {
    id: number;
    label: string;
    name: string;
    customer_id: number | null;
    currency: string;
    estimated_amount: number;
    invoiced_count: number;
    invoiced_total: number;
    line_items: {
        product_id: string;
        description: string;
        quantity: string;
        unit_price: string;
        discount_amount: string;
    }[];
};

type LineItem = {
    product_id: string;
    description: string;
    quantity: string;
    unit_price: string;
    discount_amount: string;
    tax_rate_id: string;
    account_id: string;
};

type InvoiceData = {
    id: number;
    invoice_number: string;
    customer_id: number;
    opportunity_id: number | null;
    project_id: number | null;
    cost_center_id: number | null;
    issue_date: string;
    due_date: string;
    currency: string;
    notes: string;
    terms: string;
    items: LineItem[];
};

type PageProps = {
    invoice: InvoiceData | null;
    initial_opportunity_id: number | null;
    customers: Option[];
    opportunities: OpportunityOption[];
    products: ProductOption[];
    projects: Option[];
    cost_centers: Option[];
    tax_rates: TaxOption[];
    revenue_accounts: Option[];
};

export default function FinanceInvoiceForm() {
    const {
        invoice,
        initial_opportunity_id,
        customers,
        opportunities,
        products,
        projects,
        cost_centers,
        tax_rates,
        revenue_accounts,
    } = usePage<PageProps>().props;
    const creating = invoice === null;

    const today = new Date().toISOString().slice(0, 10);
    const defaultDue = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);
    const defaultTax = tax_rates.find((t) => t.is_default);
    const defaultTaxId = defaultTax ? String(defaultTax.id) : '';
    const defaultRevenueAccountId = revenue_accounts[0] ? String(revenue_accounts[0].id) : '';

    const opportunitiesById = useMemo(
        () => new Map(opportunities.map((o) => [String(o.id), o])),
        [opportunities],
    );
    const productsById = useMemo(
        () => new Map(products.map((p) => [String(p.id), p])),
        [products],
    );

    const form = useForm({
        customer_id: invoice ? String(invoice.customer_id) : '',
        opportunity_id: invoice?.opportunity_id ? String(invoice.opportunity_id) : '',
        project_id: invoice?.project_id ? String(invoice.project_id) : '',
        cost_center_id: invoice?.cost_center_id ? String(invoice.cost_center_id) : '',
        issue_date: invoice?.issue_date ?? today,
        due_date: invoice?.due_date ?? defaultDue,
        currency: invoice?.currency ?? 'ETB',
        notes: invoice?.notes ?? '',
        terms: invoice?.terms ?? 'Payment due within 30 days.',
        items:
            invoice?.items && invoice.items.length > 0
                ? invoice.items
                : [
                      {
                          product_id: '',
                          description: '',
                          quantity: '1',
                          unit_price: '',
                          discount_amount: '0',
                          tax_rate_id: defaultTaxId,
                          account_id: defaultRevenueAccountId,
                      },
                  ],
    });

    function applyOpportunityPrefill(opportunityId: string) {
        const opp = opportunitiesById.get(opportunityId);
        if (!opp) {
            form.setData('opportunity_id', opportunityId);
            return;
        }

        const nextItems: LineItem[] =
            opp.line_items.length > 0
                ? opp.line_items.map((li) => ({
                      product_id: li.product_id,
                      description: li.description || opp.name,
                      quantity: li.quantity || '1',
                      unit_price: li.unit_price || '0',
                      discount_amount: li.discount_amount || '0',
                      tax_rate_id: defaultTaxId,
                      account_id: defaultRevenueAccountId,
                  }))
                : [
                      {
                          product_id: '',
                          description: opp.name,
                          quantity: '1',
                          unit_price: opp.estimated_amount > 0 ? String(opp.estimated_amount) : '',
                          discount_amount: '0',
                          tax_rate_id: defaultTaxId,
                          account_id: defaultRevenueAccountId,
                      },
                  ];

        form.setData((prev) => ({
            ...prev,
            opportunity_id: opportunityId,
            customer_id: opp.customer_id ? String(opp.customer_id) : prev.customer_id,
            currency: opp.currency || prev.currency,
            items: nextItems,
        }));
    }

    const prefilledRef = useRef(false);
    useEffect(() => {
        if (creating && initial_opportunity_id && !prefilledRef.current) {
            prefilledRef.current = true;
            applyOpportunityPrefill(String(initial_opportunity_id));
        }
    }, [creating, initial_opportunity_id]);

    const selectedOpportunity = form.data.opportunity_id
        ? opportunitiesById.get(form.data.opportunity_id) ?? null
        : null;

    const taxById = useMemo(() => new Map(tax_rates.map((t) => [String(t.id), t])), [tax_rates]);

    const totals = useMemo(() => {
        let subtotal = 0;
        let taxTotal = 0;

        for (const item of form.data.items) {
            const qty = Number(item.quantity) || 0;
            const price = Number(item.unit_price) || 0;
            const discount = Math.max(0, Number(item.discount_amount) || 0);
            const gross = Math.max(0, qty * price - discount);
            const tax = taxById.get(item.tax_rate_id);
            const rate = tax ? tax.rate : 0;

            if (tax && tax.is_inclusive && rate > 0) {
                const sub = gross / (1 + rate / 100);
                subtotal += sub;
                taxTotal += gross - sub;
            } else {
                subtotal += gross;
                taxTotal += gross * (rate / 100);
            }
        }

        return {
            subtotal: Math.round(subtotal * 100) / 100,
            taxTotal: Math.round(taxTotal * 100) / 100,
            total: Math.round((subtotal + taxTotal) * 100) / 100,
        };
    }, [form.data.items, taxById]);

    function updateItem(index: number, patch: Partial<LineItem>) {
        form.setData(
            'items',
            form.data.items.map((row, idx) => (idx === index ? { ...row, ...patch } : row)),
        );
    }

    function selectProduct(index: number, productId: string) {
        const product = productsById.get(productId);
        if (!product) {
            updateItem(index, { product_id: '' });
            return;
        }

        const firstPlan = product.plans && product.plans.length === 1 ? product.plans[0] : null;

        updateItem(index, {
            product_id: productId,
            description: firstPlan
                ? `${product.name} — ${firstPlan.name}`
                : product.description
                  ? `${product.name} — ${product.description}`
                  : product.name,
            unit_price: firstPlan ? firstPlan.unit_price : product.unit_price,
        });
    }

    function selectProductPlan(index: number, productId: string, planId: string) {
        const product = productsById.get(productId);
        const plan = product?.plans?.find((p) => String(p.id) === planId);
        if (!product || !plan) {
            return;
        }

        updateItem(index, {
            description: `${product.name} — ${plan.name}`,
            unit_price: plan.unit_price,
        });
    }

    function addItem() {
        form.setData('items', [
            ...form.data.items,
            {
                product_id: '',
                description: '',
                quantity: '1',
                unit_price: '',
                discount_amount: '0',
                tax_rate_id: defaultTaxId,
                account_id: defaultRevenueAccountId,
            },
        ]);
    }

    function removeItem(index: number) {
        if (form.data.items.length <= 1) {
            return;
        }
        form.setData(
            'items',
            form.data.items.filter((_, idx) => idx !== index),
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (creating) {
            form.post('/finance/invoices');
        } else {
            form.put(`/finance/invoices/${invoice.id}`);
        }
    }

    return (
        <AccessShell title={creating ? 'New Customer Invoice' : `Edit ${invoice.invoice_number}`} hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Finance', href: '/finance/invoices' },
                    { label: 'Invoices', href: '/finance/invoices' },
                    { label: creating ? 'New Invoice' : `Edit ${invoice.invoice_number}` },
                ]}
                title={creating ? 'New Customer Invoice' : `Edit ${invoice.invoice_number}`}
                description="Draft invoices can be edited freely until issued to the customer and posted to the ledger."
                onSubmit={submit}
                errors={form.errors as Record<string, string>}
                cancelHref={creating ? '/finance/invoices' : `/finance/invoices/${invoice.id}`}
                submitLabel={creating ? 'Save Draft Invoice' : 'Save Changes'}
                processing={form.processing}
            >
                <FormSection title="01 · Customer & Billing Details" description="Select an Opportunity to auto-fill quoted products, or choose a customer manually.">
                    {selectedOpportunity && selectedOpportunity.invoiced_count > 0 && (
                        <div className="mb-4 flex items-start gap-2.5 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-700" />
                            <div>
                                <span className="font-bold">Already invoiced:</span> {selectedOpportunity.invoiced_count}{' '}
                                {selectedOpportunity.invoiced_count === 1 ? 'invoice' : 'invoices'} totaling{' '}
                                <span className="font-mono font-semibold">
                                    {selectedOpportunity.invoiced_total.toLocaleString(undefined, { minimumFractionDigits: 2 })}{' '}
                                    {selectedOpportunity.currency}
                                </span>{' '}
                                already exist for this opportunity. Adjust line items if you are creating a milestone/partial invoice.
                            </div>
                        </div>
                    )}

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <FormField label="CRM Opportunity (optional)" htmlFor="inv_opportunity" error={form.errors.opportunity_id}>
                            <SearchableSelect
                                id="inv_opportunity"
                                value={form.data.opportunity_id}
                                onChange={(value) => (creating ? applyOpportunityPrefill(value) : form.setData('opportunity_id', value))}
                                options={opportunities.map((o) => ({ value: String(o.id), label: o.label }))}
                                placeholder="None"
                                searchPlaceholder="Search opportunities..."
                                clearable
                                hasError={Boolean(form.errors.opportunity_id)}
                            />
                        </FormField>

                        <FormField label="Customer" htmlFor="inv_customer" required error={form.errors.customer_id}>
                            <SearchableSelect
                                id="inv_customer"
                                value={form.data.customer_id}
                                onChange={(value) => form.setData('customer_id', value)}
                                options={customers.map((c) => ({ value: String(c.id), label: c.label }))}
                                placeholder="Choose a customer..."
                                searchPlaceholder="Search customers..."
                                hasError={Boolean(form.errors.customer_id)}
                            />
                        </FormField>

                        <FormField label="Issue Date" htmlFor="inv_issue_date" required error={form.errors.issue_date}>
                            <FinanceDateInput
                                id="inv_issue_date"
                                value={form.data.issue_date}
                                onChange={(value) => form.setData('issue_date', value)}
                                blockClosedPeriods
                            />
                        </FormField>

                        <FormField label="Due Date" htmlFor="inv_due_date" required error={form.errors.due_date}>
                            <FinanceDateInput
                                id="inv_due_date"
                                value={form.data.due_date}
                                onChange={(value) => form.setData('due_date', value)}
                            />
                        </FormField>

                        <FormField label="Currency" htmlFor="inv_currency" error={form.errors.currency}>
                            <Input
                                id="inv_currency"
                                maxLength={3}
                                value={form.data.currency}
                                onChange={(e) => form.setData('currency', e.target.value.toUpperCase())}
                            />
                        </FormField>

                        <FormField label="Project (optional)" htmlFor="inv_project" error={form.errors.project_id}>
                            <SearchableSelect
                                id="inv_project"
                                value={form.data.project_id}
                                onChange={(value) => form.setData('project_id', value)}
                                options={projects.map((p) => ({ value: String(p.id), label: p.label }))}
                                placeholder="None"
                                searchPlaceholder="Search projects..."
                                clearable
                                hasError={Boolean(form.errors.project_id)}
                            />
                        </FormField>

                        <FormField label="Cost Center (optional)" htmlFor="inv_cost_center" error={form.errors.cost_center_id}>
                            <SearchableSelect
                                id="inv_cost_center"
                                value={form.data.cost_center_id}
                                onChange={(value) => form.setData('cost_center_id', value)}
                                options={cost_centers.map((c) => ({ value: String(c.id), label: c.label }))}
                                placeholder="None"
                                searchPlaceholder="Search cost centers..."
                                clearable
                                hasError={Boolean(form.errors.cost_center_id)}
                            />
                        </FormField>
                    </div>
                </FormSection>

                <FormSection title="02 · Line Items" description="Pick products from the catalog or enter custom service lines with quantities, discounts, and taxes.">
                    <div className="space-y-3">
                        {form.data.items.map((item, idx) => {
                            const selectedProduct = item.product_id ? productsById.get(item.product_id) : undefined;
                            const productPlans = selectedProduct?.plans ?? [];

                            return (
                            <div key={idx} className="space-y-3 rounded-xl border border-border bg-muted/20 p-4">
                                <div className="grid grid-cols-1 gap-3 md:grid-cols-12">
                                    <div className={productPlans.length > 0 ? 'md:col-span-4' : 'md:col-span-5'}>
                                        <FormField label="Product (optional)" htmlFor={`item_product_${idx}`}>
                                            <SearchableSelect
                                                id={`item_product_${idx}`}
                                                value={item.product_id}
                                                onChange={(value) => selectProduct(idx, value)}
                                                options={products.map((p) => ({ value: String(p.id), label: p.label }))}
                                                placeholder="Custom item (no catalog product)"
                                                searchPlaceholder="Search products..."
                                                clearable
                                            />
                                        </FormField>
                                    </div>

                                    {productPlans.length > 0 && (
                                        <div className="md:col-span-3">
                                            <FormField label="Product Tier" htmlFor={`item_plan_${idx}`}>
                                                <SearchableSelect
                                                    id={`item_plan_${idx}`}
                                                    value=""
                                                    onChange={(planId) => selectProductPlan(idx, item.product_id, planId)}
                                                    options={productPlans.map((plan) => ({
                                                        value: String(plan.id),
                                                        label: `${plan.name} — ${plan.currency} ${Number(plan.unit_price).toLocaleString()}`,
                                                    }))}
                                                    placeholder="Apply tier price..."
                                                    searchPlaceholder="Search tiers..."
                                                />
                                            </FormField>
                                        </div>
                                    )}

                                    <div className={productPlans.length > 0 ? 'md:col-span-4' : 'md:col-span-6'}>
                                        <FormField label="Description" htmlFor={`item_desc_${idx}`} required>
                                            <Input
                                                id={`item_desc_${idx}`}
                                                value={item.description}
                                                onChange={(e) => updateItem(idx, { description: e.target.value })}
                                                placeholder="Service or item description"
                                            />
                                        </FormField>
                                    </div>

                                    <div className="flex items-end justify-end md:col-span-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={form.data.items.length <= 1}
                                            onClick={() => removeItem(idx)}
                                            aria-label="Remove line item"
                                        >
                                            <Trash2 className="size-4 text-destructive" />
                                        </Button>
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 gap-3 md:grid-cols-12">
                                    <div className="md:col-span-2">
                                        <FormField label="Qty" htmlFor={`item_qty_${idx}`} required>
                                            <Input
                                                id={`item_qty_${idx}`}
                                                type="number"
                                                step="0.001"
                                                min="0.001"
                                                value={item.quantity}
                                                onChange={(e) => updateItem(idx, { quantity: e.target.value })}
                                            />
                                        </FormField>
                                    </div>

                                    <div className="md:col-span-3">
                                        <FormField label="Unit Price" htmlFor={`item_price_${idx}`} required>
                                            <Input
                                                id={`item_price_${idx}`}
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={item.unit_price}
                                                onChange={(e) => updateItem(idx, { unit_price: e.target.value })}
                                            />
                                        </FormField>
                                    </div>

                                    <div className="md:col-span-3">
                                        <FormField label="Discount" htmlFor={`item_discount_${idx}`}>
                                            <Input
                                                id={`item_discount_${idx}`}
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={item.discount_amount}
                                                onChange={(e) => updateItem(idx, { discount_amount: e.target.value })}
                                            />
                                        </FormField>
                                    </div>

                                    <div className="md:col-span-4">
                                        <FormField label="Tax Rate" htmlFor={`item_tax_${idx}`}>
                                            <SearchableSelect
                                                id={`item_tax_${idx}`}
                                                value={item.tax_rate_id}
                                                onChange={(value) => updateItem(idx, { tax_rate_id: value })}
                                                options={tax_rates.map((t) => ({ value: String(t.id), label: t.label }))}
                                                placeholder="No tax (0%)"
                                                searchPlaceholder="Search tax rates..."
                                                clearable
                                            />
                                        </FormField>
                                    </div>
                                </div>
                            </div>
                            );
                        })}

                        <div className="flex flex-wrap items-start justify-between gap-4 pt-2">
                            <Button type="button" variant="outline" onClick={addItem}>
                                <Plus /> Add Line Item
                            </Button>

                            <div className="w-full max-w-xs space-y-1.5 rounded-xl border border-border bg-muted/30 p-4 text-sm">
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Subtotal</span>
                                    <span className="font-mono font-medium">
                                        {totals.subtotal.toFixed(2)} {form.data.currency}
                                    </span>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Tax</span>
                                    <span className="font-mono font-medium">
                                        {totals.taxTotal.toFixed(2)} {form.data.currency}
                                    </span>
                                </div>
                                <div className="flex justify-between border-t border-border pt-2 text-base font-bold text-foreground">
                                    <span>Total</span>
                                    <span className="font-mono">
                                        {totals.total.toFixed(2)} {form.data.currency}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </FormSection>

                <FormSection title="03 · Notes & Terms" description="Optional instructions or payment terms displayed on the invoice.">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <FormField label="Notes" htmlFor="inv_notes" error={form.errors.notes}>
                            <Textarea
                                id="inv_notes"
                                rows={3}
                                value={form.data.notes}
                                onChange={(e) => form.setData('notes', e.target.value)}
                                placeholder="Notes visible to the customer"
                            />
                        </FormField>

                        <FormField label="Payment Terms" htmlFor="inv_terms" error={form.errors.terms}>
                            <Textarea
                                id="inv_terms"
                                rows={3}
                                value={form.data.terms}
                                onChange={(e) => form.setData('terms', e.target.value)}
                                placeholder="Bank details or payment terms"
                            />
                        </FormField>
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
