import { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type Option = { id: number; label: string };
type VendorOption = {
    id: number;
    label: string;
    payment_terms_days: number;
    currency: string;
    default_expense_account_id: number | null;
};
type TaxOption = { id: number; label: string; rate: number };

type LineItem = {
    description: string;
    quantity: string;
    unit_price: string;
    tax_rate_id: string;
    account_id: string;
};

type ExistingBill = {
    id: number;
    bill_number: string;
    vendor_id: number;
    vendor_reference: string;
    project_id: number | null;
    cost_center_id: number | null;
    bill_date: string;
    due_date: string;
    currency: string;
    notes: string;
    items: LineItem[];
};

type PageProps = {
    bill: ExistingBill | null;
    vendors: VendorOption[];
    projects: Option[];
    cost_centers: Option[];
    tax_rates: TaxOption[];
    expense_accounts: Option[];
};

function addDays(dateIso: string, days: number): string {
    const dt = new Date(`${dateIso}T00:00:00`);
    dt.setDate(dt.getDate() + days);
    return dt.toISOString().slice(0, 10);
}

export default function FinanceBillForm() {
    const { bill, vendors, projects, cost_centers, tax_rates, expense_accounts } = usePage<PageProps>().props;
    const isEditing = bill !== null;
    const today = new Date().toISOString().slice(0, 10);

    const form = useForm<{
        vendor_id: string;
        vendor_reference: string;
        project_id: string;
        cost_center_id: string;
        bill_date: string;
        due_date: string;
        currency: string;
        notes: string;
        items: LineItem[];
    }>({
        vendor_id: bill ? String(bill.vendor_id) : '',
        vendor_reference: bill?.vendor_reference ?? '',
        project_id: bill?.project_id ? String(bill.project_id) : '',
        cost_center_id: bill?.cost_center_id ? String(bill.cost_center_id) : '',
        bill_date: bill?.bill_date ?? today,
        due_date: bill?.due_date ?? addDays(today, 30),
        currency: bill?.currency ?? 'ETB',
        notes: bill?.notes ?? '',
        items: bill?.items ?? [
            {
                description: '',
                quantity: '1',
                unit_price: '',
                tax_rate_id: '',
                account_id: expense_accounts[0] ? String(expense_accounts[0].id) : '',
            },
        ],
    });

    function handleVendorChange(nextVendorId: string) {
        const selected = vendors.find((v) => String(v.id) === nextVendorId);
        if (!selected) {
            form.setData('vendor_id', nextVendorId);
            return;
        }
        form.setData({
            ...form.data,
            vendor_id: nextVendorId,
            currency: selected.currency || 'ETB',
            due_date: addDays(form.data.bill_date, selected.payment_terms_days || 30),
            items: form.data.items.map((item) =>
                !item.account_id && selected.default_expense_account_id
                    ? { ...item, account_id: String(selected.default_expense_account_id) }
                    : item,
            ),
        });
    }

    function updateItem(index: number, patch: Partial<LineItem>) {
        form.setData(
            'items',
            form.data.items.map((item, i) => (i === index ? { ...item, ...patch } : item)),
        );
    }

    function addItem() {
        const selectedVendor = vendors.find((v) => String(v.id) === form.data.vendor_id);
        const defaultAcct = selectedVendor?.default_expense_account_id
            ? String(selectedVendor.default_expense_account_id)
            : expense_accounts[0]
              ? String(expense_accounts[0].id)
              : '';
        form.setData('items', [
            ...form.data.items,
            { description: '', quantity: '1', unit_price: '', tax_rate_id: '', account_id: defaultAcct },
        ]);
    }

    function removeItem(index: number) {
        if (form.data.items.length <= 1) {
            return;
        }
        form.setData(
            'items',
            form.data.items.filter((_, i) => i !== index),
        );
    }

    const totals = form.data.items.reduce(
        (acc, item) => {
            const qty = Number(item.quantity) || 0;
            const price = Number(item.unit_price) || 0;
            const sub = Math.round(qty * price * 100) / 100;
            const taxRate = tax_rates.find((t) => String(t.id) === item.tax_rate_id);
            const tax = taxRate ? Math.round(sub * (taxRate.rate / 100) * 100) / 100 : 0;
            return {
                subtotal: Math.round((acc.subtotal + sub) * 100) / 100,
                tax: Math.round((acc.tax + tax) * 100) / 100,
                total: Math.round((acc.total + sub + tax) * 100) / 100,
            };
        },
        { subtotal: 0, tax: 0, total: 0 },
    );

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (isEditing && bill) {
            form.put(`/finance/bills/${bill.id}`);
        } else {
            form.post('/finance/bills');
        }
    }

    return (
        <AccessShell title={isEditing ? `Edit ${bill?.bill_number}` : 'New Vendor Bill'} hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Finance', href: '/finance/bills' },
                    { label: 'Vendor Bills', href: '/finance/bills' },
                    { label: isEditing ? `Edit ${bill?.bill_number}` : 'New Vendor Bill' },
                ]}
                title={isEditing ? `Edit ${bill?.bill_number}` : 'New Vendor Bill'}
                description="Capture supplier invoices for hosting, software, rent, or contractors."
                onSubmit={submit}
                errors={form.errors as Record<string, string>}
                cancelHref="/finance/bills"
                submitLabel={isEditing ? 'Save Draft Changes' : 'Save Draft Bill'}
                processing={form.processing}
            >
                <FormSection title="01 · Vendor & Dates" description="Select the vendor and enter the supplier invoice details.">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <FormField label="Vendor" htmlFor="bill_vendor" required error={form.errors.vendor_id}>
                            <SearchableSelect
                                id="bill_vendor"
                                value={form.data.vendor_id}
                                onChange={handleVendorChange}
                                options={vendors.map((v) => ({ value: String(v.id), label: v.label }))}
                                placeholder="Select vendor..."
                                searchPlaceholder="Search vendors..."
                                hasError={Boolean(form.errors.vendor_id)}
                            />
                        </FormField>

                        <FormField
                            label="Vendor Invoice Reference #"
                            htmlFor="bill_vref"
                            error={form.errors.vendor_reference}
                            hint="The invoice or receipt number printed on the supplier's bill."
                        >
                            <Input
                                id="bill_vref"
                                value={form.data.vendor_reference}
                                onChange={(e) => form.setData('vendor_reference', e.target.value)}
                                placeholder="e.g. AWS-2026-11-0092"
                            />
                        </FormField>

                        <FormField label="Bill Date" htmlFor="bill_date" required error={form.errors.bill_date}>
                            <Input
                                id="bill_date"
                                type="date"
                                value={form.data.bill_date}
                                onChange={(e) => form.setData('bill_date', e.target.value)}
                            />
                        </FormField>

                        <FormField label="Due Date" htmlFor="due_date" required error={form.errors.due_date}>
                            <Input
                                id="due_date"
                                type="date"
                                value={form.data.due_date}
                                onChange={(e) => form.setData('due_date', e.target.value)}
                            />
                        </FormField>

                        <FormField label="Cost Center" htmlFor="bill_cc" error={form.errors.cost_center_id}>
                            <SearchableSelect
                                id="bill_cc"
                                value={form.data.cost_center_id}
                                onChange={(v) => form.setData('cost_center_id', v)}
                                options={cost_centers.map((c) => ({ value: String(c.id), label: c.label }))}
                                placeholder="None"
                                searchPlaceholder="Search cost centers..."
                                clearable
                            />
                        </FormField>

                        <FormField label="Project (Optional)" htmlFor="bill_proj" error={form.errors.project_id}>
                            <SearchableSelect
                                id="bill_proj"
                                value={form.data.project_id}
                                onChange={(v) => form.setData('project_id', v)}
                                options={projects.map((p) => ({ value: String(p.id), label: p.label }))}
                                placeholder="None"
                                searchPlaceholder="Search projects..."
                                clearable
                            />
                        </FormField>
                    </div>
                </FormSection>

                <FormSection title="02 · Bill Line Items" description="Itemize each charge and its expense account.">
                    <div className="space-y-4">
                        {form.data.items.map((item, idx) => (
                            <div key={idx} className="rounded-xl border border-border bg-muted/20 p-4 space-y-3">
                                <div className="grid grid-cols-1 gap-3 md:grid-cols-12">
                                    <div className="md:col-span-6">
                                        <FormField label="Description" htmlFor={`bill_item_desc_${idx}`} required>
                                            <Input
                                                id={`bill_item_desc_${idx}`}
                                                value={item.description}
                                                onChange={(e) => updateItem(idx, { description: e.target.value })}
                                                placeholder="e.g. Production AWS Servers (Nov 2026)"
                                            />
                                        </FormField>
                                    </div>
                                    <div className="md:col-span-2">
                                        <FormField label="Qty" htmlFor={`bill_item_qty_${idx}`} required>
                                            <Input
                                                id={`bill_item_qty_${idx}`}
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                value={item.quantity}
                                                onChange={(e) => updateItem(idx, { quantity: e.target.value })}
                                            />
                                        </FormField>
                                    </div>
                                    <div className="md:col-span-3">
                                        <FormField label="Unit Price" htmlFor={`bill_item_price_${idx}`} required>
                                            <Input
                                                id={`bill_item_price_${idx}`}
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={item.unit_price}
                                                onChange={(e) => updateItem(idx, { unit_price: e.target.value })}
                                            />
                                        </FormField>
                                    </div>
                                    <div className="flex items-end justify-end md:col-span-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() => removeItem(idx)}
                                            disabled={form.data.items.length <= 1}
                                        >
                                            <Trash2 className="size-4 text-destructive" />
                                        </Button>
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                    <FormField label="Expense Account" htmlFor={`bill_item_acct_${idx}`}>
                                        <SearchableSelect
                                            id={`bill_item_acct_${idx}`}
                                            value={item.account_id}
                                            onChange={(v) => updateItem(idx, { account_id: v })}
                                            options={expense_accounts.map((a) => ({ value: String(a.id), label: a.label }))}
                                            placeholder="Default Expense Account"
                                            searchPlaceholder="Search expense accounts..."
                                            clearable
                                        />
                                    </FormField>

                                    <FormField label="Input Tax (VAT)" htmlFor={`bill_item_tax_${idx}`}>
                                        <SearchableSelect
                                            id={`bill_item_tax_${idx}`}
                                            value={item.tax_rate_id}
                                            onChange={(v) => updateItem(idx, { tax_rate_id: v })}
                                            options={tax_rates.map((t) => ({ value: String(t.id), label: t.label }))}
                                            placeholder="No tax"
                                            searchPlaceholder="Search tax rates..."
                                            clearable
                                        />
                                    </FormField>
                                </div>
                            </div>
                        ))}

                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <Button type="button" variant="outline" onClick={addItem}>
                                <Plus /> Add Line Item
                            </Button>

                            <div className="min-w-[260px] space-y-1 text-right text-sm">
                                <div className="flex justify-between gap-6 text-muted-foreground">
                                    <span>Subtotal:</span>
                                    <span className="font-mono">{totals.subtotal.toFixed(2)} {form.data.currency}</span>
                                </div>
                                <div className="flex justify-between gap-6 text-muted-foreground">
                                    <span>Input Tax:</span>
                                    <span className="font-mono">{totals.tax.toFixed(2)} {form.data.currency}</span>
                                </div>
                                <div className="flex justify-between gap-6 border-t pt-1 text-base font-bold">
                                    <span>Bill Total:</span>
                                    <span className="font-mono">{totals.total.toFixed(2)} {form.data.currency}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </FormSection>

                <FormSection title="03 · Notes" description="Internal memo or payment instructions.">
                    <FormField label="Notes" htmlFor="bill_notes" error={form.errors.notes}>
                        <Textarea
                            id="bill_notes"
                            rows={3}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                        />
                    </FormField>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
