import { type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type Option = { id: number; label: string };
type VendorOption = {
    id: number;
    label: string;
    currency: string;
    payment_terms_days: number;
    default_expense_account_id: number | null;
};
type TaxOption = { id: number; label: string; rate: number };
type InventoryItemOption = {
    id: number;
    code: string;
    name: string;
    label: string;
    unit: string;
    warehouse_name: string;
    quantity: number;
};

type LineItem = {
    inventory_item_id: string;
    description: string;
    quantity_ordered: string;
    unit_of_measure: string;
    unit_price: string;
    tax_rate_id: string;
    account_id: string;
};

type ExistingOrder = {
    id: number;
    po_number: string;
    vendor_id: number;
    cost_center_id: number | null;
    project_id: number | null;
    order_date: string;
    expected_delivery_date: string;
    currency: string;
    delivery_address: string;
    terms: string;
    notes: string;
    items: {
        inventory_item_id: number | null;
        description: string;
        quantity_ordered: number;
        unit_of_measure: string;
        unit_price: number;
        tax_rate_id: number | null;
        account_id: number | null;
    }[];
};

type PageProps = {
    order: ExistingOrder | null;
    vendor_options: VendorOption[];
    cost_center_options: Option[];
    project_options: Option[];
    tax_rate_options: TaxOption[];
    expense_accounts: Option[];
    inventory_items: InventoryItemOption[];
};

const toSelectOptions = (list: { id: number; label: string }[]) => list.map((o) => ({ value: String(o.id), label: o.label }));

export default function ProcurementOrderForm() {
    const { order, vendor_options, cost_center_options, project_options, tax_rate_options, expense_accounts, inventory_items = [] } =
        usePage<PageProps>().props;

    const isEditing = order !== null;
    const today = new Date().toISOString().slice(0, 10);
    const inventorySelectOptions = inventory_items.map((item) => ({
        value: String(item.id),
        label: item.label,
        sublabel: `${item.warehouse_name} · On hand ${item.quantity} ${item.unit}`,
    }));

    const form = useForm<{
        vendor_id: string;
        cost_center_id: string;
        project_id: string;
        order_date: string;
        expected_delivery_date: string;
        currency: string;
        delivery_address: string;
        terms: string;
        notes: string;
        items: LineItem[];
    }>({
        vendor_id: order ? String(order.vendor_id) : '',
        cost_center_id: order?.cost_center_id ? String(order.cost_center_id) : '',
        project_id: order?.project_id ? String(order.project_id) : '',
        order_date: order?.order_date ?? today,
        expected_delivery_date: order?.expected_delivery_date ?? '',
        currency: order?.currency ?? 'ETB',
        delivery_address: order?.delivery_address ?? '',
        terms: order?.terms ?? '',
        notes: order?.notes ?? '',
        items: order
            ? order.items.map((item) => ({
                  inventory_item_id: item.inventory_item_id ? String(item.inventory_item_id) : '',
                  description: item.description,
                  quantity_ordered: String(item.quantity_ordered),
                  unit_of_measure: item.unit_of_measure ?? '',
                  unit_price: String(item.unit_price),
                  tax_rate_id: item.tax_rate_id ? String(item.tax_rate_id) : '',
                  account_id: item.account_id ? String(item.account_id) : '',
              }))
            : [
                  {
                      inventory_item_id: '',
                      description: '',
                      quantity_ordered: '1',
                      unit_of_measure: 'pcs',
                      unit_price: '',
                      tax_rate_id: '',
                      account_id: '',
                  },
              ],
    });

    function handleVendorChange(nextVendorId: string) {
        const selected = vendor_options.find((v) => String(v.id) === nextVendorId);
        if (!selected) {
            form.setData('vendor_id', nextVendorId);
            return;
        }
        form.setData((prev) => ({
            ...prev,
            vendor_id: nextVendorId,
            currency: selected.currency || 'ETB',
            terms: prev.terms || `Net ${selected.payment_terms_days} days`,
            items: prev.items.map((row) => ({
                ...row,
                account_id: row.account_id || (selected.default_expense_account_id ? String(selected.default_expense_account_id) : ''),
            })),
        }));
    }

    function addLine() {
        const selectedVendor = vendor_options.find((v) => String(v.id) === form.data.vendor_id);
        form.setData('items', [
            ...form.data.items,
            {
                inventory_item_id: '',
                description: '',
                quantity_ordered: '1',
                unit_of_measure: 'pcs',
                unit_price: '',
                tax_rate_id: '',
                account_id: selectedVendor?.default_expense_account_id ? String(selectedVendor.default_expense_account_id) : '',
            },
        ]);
    }

    function selectCatalogItem(index: number, nextItemId: string) {
        const selected = inventory_items.find((i) => String(i.id) === nextItemId);
        if (!selected) {
            updateLine(index, { inventory_item_id: '' });
            return;
        }
        updateLine(index, {
            inventory_item_id: nextItemId,
            description: selected.name,
            unit_of_measure: selected.unit || 'pcs',
        });
    }

    function removeLine(index: number) {
        if (form.data.items.length <= 1) {
            return;
        }
        form.setData(
            'items',
            form.data.items.filter((_, idx) => idx !== index),
        );
    }

    function updateLine(index: number, patch: Partial<LineItem>) {
        form.setData(
            'items',
            form.data.items.map((row, idx) => (idx === index ? { ...row, ...patch } : row)),
        );
    }

    const totals = form.data.items.reduce(
        (acc, row) => {
            const qty = Number.parseFloat(row.quantity_ordered) || 0;
            const price = Number.parseFloat(row.unit_price) || 0;
            const lineSub = qty * price;
            const tax = tax_rate_options.find((t) => String(t.id) === row.tax_rate_id);
            const lineTax = tax ? lineSub * (tax.rate / 100) : 0;
            return {
                subtotal: acc.subtotal + lineSub,
                tax: acc.tax + lineTax,
                total: acc.total + lineSub + lineTax,
            };
        },
        { subtotal: 0, tax: 0, total: 0 },
    );

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        if (isEditing && order) {
            form.put(`/procurement/orders/${order.id}`);
        } else {
            form.post('/procurement/orders');
        }
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Procurement', href: '/procurement/orders' },
                { label: 'Purchase Orders', href: '/procurement/orders' },
                { label: isEditing ? order.po_number : 'New Purchase Order' },
            ]}
            title={isEditing ? `Edit ${order.po_number}` : 'New Purchase Order'}
            description="Create a draft purchase order for a vendor with line items, taxes, and Cost Center allocation."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref={isEditing ? `/procurement/orders/${order.id}` : '/procurement/orders'}
            submitLabel={isEditing ? 'Save Changes' : 'Save Draft PO'}
            processing={form.processing}
        >
                <FormSection title="Order Header" description="Vendor, dates, and accounting dimensions.">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Vendor / Supplier" required error={form.errors.vendor_id}>
                            <SearchableSelect
                                options={toSelectOptions(vendor_options)}
                                value={form.data.vendor_id}
                                onChange={handleVendorChange}
                                placeholder="Select vendor"
                            />
                        </FormField>

                        <FormField label="Currency" required error={form.errors.currency}>
                            <Input
                                value={form.data.currency}
                                onChange={(e) => form.setData('currency', e.target.value.toUpperCase().slice(0, 3))}
                                maxLength={3}
                            />
                        </FormField>

                        <FormField label="Order Date" required error={form.errors.order_date}>
                            <FinanceDateInput
                                value={form.data.order_date}
                                onChange={(val) => form.setData('order_date', val)}
                            />
                        </FormField>

                        <FormField label="Expected Delivery Date" error={form.errors.expected_delivery_date}>
                            <FinanceDateInput
                                value={form.data.expected_delivery_date}
                                onChange={(val) => form.setData('expected_delivery_date', val)}
                            />
                        </FormField>

                        <FormField label="Cost Center" error={form.errors.cost_center_id}>
                            <SearchableSelect
                                options={toSelectOptions(cost_center_options)}
                                value={form.data.cost_center_id}
                                onChange={(val) => form.setData('cost_center_id', val)}
                                placeholder="Select cost center (optional)"
                                clearable
                            />
                        </FormField>

                        <FormField label="Project" error={form.errors.project_id}>
                            <SearchableSelect
                                options={toSelectOptions(project_options)}
                                value={form.data.project_id}
                                onChange={(val) => form.setData('project_id', val)}
                                placeholder="Select project (optional)"
                                clearable
                            />
                        </FormField>

                        <FormField label="Delivery Address" error={form.errors.delivery_address}>
                            <Input
                                value={form.data.delivery_address}
                                onChange={(e) => form.setData('delivery_address', e.target.value)}
                                placeholder="Warehouse or office delivery address"
                            />
                        </FormField>

                        <FormField label="Payment / Delivery Terms" error={form.errors.terms}>
                            <Input
                                value={form.data.terms}
                                onChange={(e) => form.setData('terms', e.target.value)}
                                placeholder="e.g. Net 30 days"
                            />
                        </FormField>

                        <FormField label="Notes" error={form.errors.notes} className="sm:col-span-2">
                            <Textarea
                                rows={2}
                                value={form.data.notes}
                                onChange={(e) => form.setData('notes', e.target.value)}
                                placeholder="Special instructions for the supplier..."
                            />
                        </FormField>
                    </div>
                </FormSection>

                <FormSection title="Order Line Items" description="Ordered quantities, unit prices, tax rates, and expense accounts.">
                    {form.errors.items && <p className="mb-3 text-xs text-destructive">{form.errors.items}</p>}

                    <div className="space-y-3">
                        {form.data.items.map((item, idx) => {
                            const qty = Number.parseFloat(item.quantity_ordered) || 0;
                            const price = Number.parseFloat(item.unit_price) || 0;
                            const tax = tax_rate_options.find((t) => String(t.id) === item.tax_rate_id);
                            const lineTotal = qty * price * (1 + (tax ? tax.rate / 100 : 0));
                            const errorsRecord = form.errors as Record<string, string | undefined>;

                            return (
                                <div key={idx} className="rounded-lg border border-border bg-muted/20 p-3">
                                    <div className="grid gap-3 md:grid-cols-12">
                                        <div className="md:col-span-3">
                                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Inventory Item</label>
                                            <SearchableSelect
                                                options={inventorySelectOptions}
                                                value={item.inventory_item_id}
                                                onChange={(val) => selectCatalogItem(idx, val)}
                                                placeholder="Search item code or name..."
                                                searchPlaceholder="Search by code or name..."
                                                clearable
                                            />
                                        </div>

                                        <div className="md:col-span-2">
                                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Description *</label>
                                            <Input
                                                value={item.description}
                                                onChange={(e) => updateLine(idx, { description: e.target.value })}
                                                placeholder="Item or service"
                                            />
                                            {errorsRecord[`items.${idx}.description`] && (
                                                <p className="mt-1 text-xs text-destructive">{errorsRecord[`items.${idx}.description`]}</p>
                                            )}
                                        </div>

                                        <div className="md:col-span-1">
                                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Qty *</label>
                                            <Input
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                value={item.quantity_ordered}
                                                onChange={(e) => updateLine(idx, { quantity_ordered: e.target.value })}
                                            />
                                        </div>

                                        <div className="md:col-span-1">
                                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Unit</label>
                                            <Input
                                                value={item.unit_of_measure}
                                                onChange={(e) => updateLine(idx, { unit_of_measure: e.target.value })}
                                                placeholder="pcs"
                                            />
                                        </div>

                                        <div className="md:col-span-1">
                                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Unit Price *</label>
                                            <Input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={item.unit_price}
                                                onChange={(e) => updateLine(idx, { unit_price: e.target.value })}
                                                placeholder="0.00"
                                            />
                                        </div>

                                        <div className="md:col-span-2">
                                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Tax Rate</label>
                                            <SearchableSelect
                                                options={toSelectOptions(tax_rate_options)}
                                                value={item.tax_rate_id}
                                                onChange={(val) => updateLine(idx, { tax_rate_id: val })}
                                                placeholder="Exempt"
                                                clearable
                                            />
                                        </div>

                                        <div className="md:col-span-1">
                                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Account</label>
                                            <SearchableSelect
                                                options={toSelectOptions(expense_accounts)}
                                                value={item.account_id}
                                                onChange={(val) => updateLine(idx, { account_id: val })}
                                                placeholder="Default"
                                                clearable
                                            />
                                        </div>

                                        <div className="flex flex-col items-end justify-between md:col-span-1">
                                            <span className="text-[11px] text-muted-foreground">Total</span>
                                            <div className="flex items-center gap-1">
                                                <span className="font-mono text-xs font-semibold">
                                                    {lineTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                </span>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    disabled={form.data.items.length <= 1}
                                                    onClick={() => removeLine(idx)}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <div className="mt-4 flex flex-wrap items-start justify-between gap-4 border-t border-border pt-4">
                        <Button type="button" variant="outline" size="sm" onClick={addLine}>
                            <Plus className="size-4" /> Add Line Item
                        </Button>

                        <div className="w-64 space-y-1 text-sm">
                            <div className="flex justify-between text-xs text-muted-foreground">
                                <span>Subtotal</span>
                                <span className="font-mono">
                                    {totals.subtotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}{' '}
                                    {form.data.currency || 'ETB'}
                                </span>
                            </div>
                            <div className="flex justify-between text-xs text-muted-foreground">
                                <span>Tax</span>
                                <span className="font-mono">
                                    {totals.tax.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}{' '}
                                    {form.data.currency || 'ETB'}
                                </span>
                            </div>
                            <div className="flex justify-between border-t border-border pt-1.5 font-bold">
                                <span>Total</span>
                                <span className="font-mono">
                                    {totals.total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}{' '}
                                    {form.data.currency || 'ETB'}
                                </span>
                            </div>
                        </div>
                    </div>
            </FormSection>
        </FormPage>
    );
}
