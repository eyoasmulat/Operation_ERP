import { Package, Plus, Receipt, Trash2 } from 'lucide-react';
import Button from '../ui/button';
import Input from '../ui/input';
import Select from '../ui/select';
import type { OpportunityLine } from '../../types/crm';

export type ProductPlanOption = {
    id: number;
    product_id: number;
    name: string;
    code?: string | null;
    billing_cycle: string;
    unit_price: string | number;
    currency: string;
};

export type Product = {
    id: number;
    name: string;
    sku?: string | null;
    unit_price?: string | number | null;
    currency?: string | null;
    plans?: ProductPlanOption[];
};

interface Props {
    items: OpportunityLine[];
    products: Product[];
    onChange: (items: OpportunityLine[]) => void;
}

function formatAmount(value: number | string): string {
    const num = typeof value === 'string' ? parseFloat(value) : value;
    if (isNaN(num)) return '0.00';
    return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export default function OpportunityLines({ items, products, onChange }: Props) {
    function update(index: number, patch: Partial<OpportunityLine>) {
        onChange(items.map((item, current) => (current === index ? { ...item, ...patch } : item)));
    }

    function addLine() {
        onChange([
            ...items,
            {
                product_id: '',
                product_plan_id: '',
                quantity: '1',
                unit_price: '0',
                discount_amount: '0',
                description: '',
            },
        ]);
    }

    function removeLine(index: number) {
        onChange(items.filter((_, current) => current !== index));
    }

    const subtotal = items.reduce((sum, item) => {
        const qty = parseFloat(String(item.quantity || 0));
        const price = parseFloat(String(item.unit_price || 0));
        return sum + (isNaN(qty) || isNaN(price) ? 0 : qty * price);
    }, 0);

    const totalDiscount = items.reduce((sum, item) => {
        const discount = parseFloat(String(item.discount_amount || 0));
        return sum + (isNaN(discount) ? 0 : discount);
    }, 0);

    const grandTotal = Math.max(0, subtotal - totalDiscount);

    return (
        <div className="relative overflow-hidden rounded-2xl border border-slate-200/90 bg-[#f8fafd] p-4 sm:p-5 shadow-xs transition-all">
            {/* Signature calm blue top highlight */}
            <div className="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-[#0057c6] to-[#4da3ff]" />

            {/* Component Header */}
            <div className="flex flex-col gap-3 pb-4 sm:flex-row sm:items-center sm:justify-between border-b border-slate-200/80">
                <div className="flex items-center gap-3">
                    <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#0057c6] ring-1 ring-blue-500/20 shadow-2xs">
                        <Package className="size-4.5" />
                    </div>
                    <div>
                        <div className="flex items-center gap-2">
                            <h3 className="text-sm font-semibold text-slate-900">Quotation & Product Lines</h3>
                            <span className="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-[#0057c6] ring-1 ring-blue-500/20">
                                {items.length} {items.length === 1 ? 'item' : 'items'}
                            </span>
                        </div>
                        <p className="text-xs text-slate-500 mt-0.5">
                            Configure quoted products, custom specifications, quantities, and line-level discounts.
                        </p>
                    </div>
                </div>

                <Button
                    type="button"
                    variant="primary"
                    size="sm"
                    onClick={addLine}
                    className="self-start sm:self-auto gap-1.5 shadow-xs"
                >
                    <Plus className="size-3.5" />
                    <span>Add Line Item</span>
                </Button>
            </div>

            {/* Empty State */}
            {items.length === 0 && (
                <div className="mt-4 flex flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/90 py-9 px-4 text-center shadow-2xs">
                    <div className="flex size-11 items-center justify-center rounded-full bg-slate-100 text-slate-400 mb-2.5">
                        <Receipt className="size-5" />
                    </div>
                    <p className="text-sm font-semibold text-slate-800">No quotation lines added</p>
                    <p className="mt-1 text-xs text-slate-500 max-w-sm">
                        Add product quotation items to automatically compute subtotal, line discounts, and deal value.
                    </p>
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        onClick={addLine}
                        className="mt-4 gap-1.5 text-xs bg-white hover:bg-slate-50"
                    >
                        <Plus className="size-3.5" />
                        <span>Add First Line Item</span>
                    </Button>
                </div>
            )}

            {/* Line Items List */}
            {items.length > 0 && (
                <div className="mt-4 space-y-3">
                    {/* Desktop Table View */}
                    <div className="hidden md:block overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs">
                        <table className="w-full text-left text-xs">
                            <thead className="bg-slate-50/90 text-[11px] font-bold uppercase tracking-wider text-slate-600 border-b border-slate-200">
                                <tr>
                                    <th className="py-2.5 px-3 text-center w-10">#</th>
                                    <th className="py-2.5 px-3 w-5/12">Product & Specification</th>
                                    <th className="py-2.5 px-3 w-28">Quantity</th>
                                    <th className="py-2.5 px-3 w-32">Unit Price</th>
                                    <th className="py-2.5 px-3 w-28">Discount</th>
                                    <th className="py-2.5 px-3 w-32 text-right">Line Total</th>
                                    <th className="py-2.5 px-3 text-center w-12"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {items.map((item, index) => {
                                    const qty = parseFloat(String(item.quantity || 0));
                                    const price = parseFloat(String(item.unit_price || 0));
                                    const discount = parseFloat(String(item.discount_amount || 0));
                                    const lineTotal = Math.max(0, (isNaN(qty) ? 0 : qty) * (isNaN(price) ? 0 : price) - (isNaN(discount) ? 0 : discount));
                                    const selectedProduct = products.find((entry) => String(entry.id) === String(item.product_id));
                                    const productPlans = selectedProduct?.plans ?? [];

                                    return (
                                        <tr key={index} className="hover:bg-blue-50/20 transition-colors">
                                            <td className="py-3 px-3 text-center align-top">
                                                <span className="inline-flex size-6 items-center justify-center rounded-full bg-slate-100 text-[11px] font-bold text-slate-600">
                                                    {index + 1}
                                                </span>
                                            </td>
                                            <td className="py-3 px-3 align-top space-y-1.5">
                                                <Select
                                                    value={String(item.product_id)}
                                                    onChange={(event) => {
                                                        const product = products.find((entry) => String(entry.id) === event.target.value);
                                                        update(index, {
                                                            product_id: event.target.value,
                                                            product_plan_id: '',
                                                            plan_name: null,
                                                            unit_price: product ? String(product.unit_price ?? 0) : item.unit_price,
                                                        });
                                                    }}
                                                    className="h-9 text-xs bg-white"
                                                >
                                                    <option value="">Select a product…</option>
                                                    {products.map((product) => (
                                                        <option key={product.id} value={product.id}>
                                                            {product.name} {product.sku ? `(${product.sku})` : ''}
                                                        </option>
                                                    ))}
                                                </Select>
                                                {productPlans.length > 0 && (
                                                    <Select
                                                        value={String(item.product_plan_id ?? '')}
                                                        onChange={(event) => {
                                                            const plan = productPlans.find((p) => String(p.id) === event.target.value);
                                                            update(index, {
                                                                product_plan_id: event.target.value,
                                                                plan_name: plan?.name ?? null,
                                                                unit_price: plan
                                                                    ? String(plan.unit_price)
                                                                    : String(selectedProduct?.unit_price ?? item.unit_price),
                                                            });
                                                        }}
                                                        className="h-8 text-xs bg-blue-50/40 border-blue-200"
                                                    >
                                                        <option value="">Select product tier…</option>
                                                        {productPlans.map((plan) => (
                                                            <option key={plan.id} value={plan.id}>
                                                                {plan.name} — {plan.currency} {formatAmount(plan.unit_price)} ({plan.billing_cycle.replace('_', ' ')})
                                                            </option>
                                                        ))}
                                                    </Select>
                                                )}
                                                <Input
                                                    placeholder="Custom specification or line notes (optional)"
                                                    value={item.description ?? ''}
                                                    onChange={(event) => update(index, { description: event.target.value })}
                                                    className="h-8 text-xs bg-slate-50/60 placeholder:text-slate-400 focus:bg-white"
                                                />
                                            </td>
                                            <td className="py-3 px-3 align-top">
                                                <Input
                                                    type="number"
                                                    min="0.01"
                                                    step="any"
                                                    placeholder="1"
                                                    value={String(item.quantity ?? '')}
                                                    onChange={(event) => update(index, { quantity: event.target.value })}
                                                    className="h-9 text-xs font-mono bg-white text-right"
                                                />
                                            </td>
                                            <td className="py-3 px-3 align-top">
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    placeholder="0.00"
                                                    value={String(item.unit_price ?? '')}
                                                    onChange={(event) => update(index, { unit_price: event.target.value })}
                                                    className="h-9 text-xs font-mono bg-white text-right"
                                                />
                                            </td>
                                            <td className="py-3 px-3 align-top">
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    placeholder="0.00"
                                                    value={String(item.discount_amount ?? 0)}
                                                    onChange={(event) => update(index, { discount_amount: event.target.value })}
                                                    className="h-9 text-xs font-mono bg-white text-right"
                                                />
                                            </td>
                                            <td className="py-3 px-3 align-top text-right">
                                                <div className="inline-flex h-9 items-center justify-end font-mono text-xs font-semibold text-slate-800 bg-slate-100/70 border border-slate-200/60 rounded-xl px-2.5 py-1 whitespace-nowrap min-w-[5.5rem]">
                                                    {formatAmount(lineTotal)}
                                                </div>
                                            </td>
                                            <td className="py-3 px-3 align-top text-center">
                                                <button
                                                    type="button"
                                                    onClick={() => removeLine(index)}
                                                    title="Remove line item"
                                                    aria-label="Remove line item"
                                                    className="inline-flex size-9 items-center justify-center rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 border border-transparent hover:border-rose-200 transition-colors"
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    {/* Mobile Card View (< md) */}
                    <div className="block md:hidden space-y-3">
                        {items.map((item, index) => {
                            const qty = parseFloat(String(item.quantity || 0));
                            const price = parseFloat(String(item.unit_price || 0));
                            const discount = parseFloat(String(item.discount_amount || 0));
                            const lineTotal = Math.max(0, (isNaN(qty) ? 0 : qty) * (isNaN(price) ? 0 : price) - (isNaN(discount) ? 0 : discount));
                            const selectedProduct = products.find((entry) => String(entry.id) === String(item.product_id));
                            const productPlans = selectedProduct?.plans ?? [];

                            return (
                                <div key={index} className="rounded-xl border border-slate-200 bg-white p-3.5 shadow-2xs space-y-3">
                                    <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                                        <div className="flex items-center gap-2">
                                            <span className="inline-flex size-6 items-center justify-center rounded-full bg-slate-100 text-xs font-bold text-slate-600">
                                                #{index + 1}
                                            </span>
                                            <span className="text-xs font-semibold text-slate-700">Line Item</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="font-mono text-xs font-bold text-slate-900 bg-slate-100 px-2 py-0.5 rounded-md">
                                                {formatAmount(lineTotal)}
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => removeLine(index)}
                                                className="inline-flex size-7 items-center justify-center rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50"
                                            >
                                                <Trash2 className="size-3.5" />
                                            </button>
                                        </div>
                                    </div>

                                    <div className="space-y-2">
                                        <div>
                                            <label className="text-[11px] font-semibold text-slate-500 uppercase">Product</label>
                                            <Select
                                                value={String(item.product_id)}
                                                onChange={(event) => {
                                                    const product = products.find((entry) => String(entry.id) === event.target.value);
                                                    update(index, {
                                                        product_id: event.target.value,
                                                        product_plan_id: '',
                                                        plan_name: null,
                                                        unit_price: product ? String(product.unit_price ?? 0) : item.unit_price,
                                                    });
                                                }}
                                                className="mt-1 h-9 text-xs bg-white"
                                            >
                                                <option value="">Select a product…</option>
                                                {products.map((product) => (
                                                    <option key={product.id} value={product.id}>
                                                        {product.name} {product.sku ? `(${product.sku})` : ''}
                                                    </option>
                                                ))}
                                            </Select>
                                        </div>

                                        {productPlans.length > 0 && (
                                            <div>
                                                <label className="text-[11px] font-semibold text-slate-500 uppercase">Product Tier</label>
                                                <Select
                                                    value={String(item.product_plan_id ?? '')}
                                                    onChange={(event) => {
                                                        const plan = productPlans.find((p) => String(p.id) === event.target.value);
                                                        update(index, {
                                                            product_plan_id: event.target.value,
                                                            plan_name: plan?.name ?? null,
                                                            unit_price: plan
                                                                ? String(plan.unit_price)
                                                                : String(selectedProduct?.unit_price ?? item.unit_price),
                                                        });
                                                    }}
                                                    className="mt-1 h-9 text-xs bg-blue-50/40 border-blue-200"
                                                >
                                                    <option value="">Select product tier…</option>
                                                    {productPlans.map((plan) => (
                                                        <option key={plan.id} value={plan.id}>
                                                            {plan.name} — {plan.currency} {formatAmount(plan.unit_price)}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </div>
                                        )}

                                        <div>
                                            <label className="text-[11px] font-semibold text-slate-500 uppercase">Specification / Notes</label>
                                            <Input
                                                placeholder="Custom specification or line notes"
                                                value={item.description ?? ''}
                                                onChange={(event) => update(index, { description: event.target.value })}
                                                className="mt-1 h-8 text-xs bg-slate-50/60"
                                            />
                                        </div>

                                        <div className="grid grid-cols-3 gap-2 pt-1">
                                            <div>
                                                <label className="text-[11px] font-semibold text-slate-500 uppercase">Quantity</label>
                                                <Input
                                                    type="number"
                                                    min="0.01"
                                                    step="any"
                                                    value={String(item.quantity ?? '')}
                                                    onChange={(event) => update(index, { quantity: event.target.value })}
                                                    className="mt-1 h-9 text-xs font-mono text-center"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[11px] font-semibold text-slate-500 uppercase">Price</label>
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={String(item.unit_price ?? '')}
                                                    onChange={(event) => update(index, { unit_price: event.target.value })}
                                                    className="mt-1 h-9 text-xs font-mono text-right"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[11px] font-semibold text-slate-500 uppercase">Discount</label>
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={String(item.discount_amount ?? 0)}
                                                    onChange={(event) => update(index, { discount_amount: event.target.value })}
                                                    className="mt-1 h-9 text-xs font-mono text-right"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    {/* Financial Summary Box */}
                    <div className="flex flex-col gap-3 pt-3 sm:flex-row sm:items-center sm:justify-between border-t border-slate-200/80">
                        <div className="flex items-center gap-1.5 text-xs text-slate-500">
                            <span className="size-1.5 rounded-full bg-emerald-500 shrink-0" />
                            <span>Calculated automatically based on quantity, unit price, and discounts.</span>
                        </div>

                        <div className="flex items-center justify-end gap-3 sm:gap-5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 shadow-2xs">
                            <div className="text-right">
                                <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Subtotal</span>
                                <span className="text-xs font-semibold font-mono text-slate-700">{formatAmount(subtotal)}</span>
                            </div>
                            {totalDiscount > 0 && (
                                <div className="text-right border-l border-slate-200 pl-3 sm:pl-5">
                                    <span className="block text-[10px] font-bold uppercase tracking-wider text-emerald-600">Discount</span>
                                    <span className="text-xs font-semibold font-mono text-emerald-600">-{formatAmount(totalDiscount)}</span>
                                </div>
                            )}
                            <div className="text-right border-l border-slate-200 pl-3 sm:pl-5">
                                <span className="block text-[10px] font-bold uppercase tracking-wider text-[#0057c6]">Quotation Total</span>
                                <span className="text-base font-bold font-mono text-slate-900">{formatAmount(grandTotal)}</span>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}