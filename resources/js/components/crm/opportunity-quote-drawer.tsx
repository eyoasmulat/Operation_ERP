import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Package, Plus, Trash2, X } from 'lucide-react';
import Button from '../ui/button';
import type { OpportunityRow } from '../../types/crm';

type ProductOption = {
    id: number;
    name: string;
    sku?: string;
    unit_price?: number;
    currency?: string;
};

type Props = {
    open: boolean;
    onClose: () => void;
    opportunity: OpportunityRow;
    products?: ProductOption[];
};

type LineItemState = {
    id?: number;
    product_id: number | null;
    product_name: string;
    product_sku: string;
    description: string;
    quantity: number;
    unit_price: number;
    discount_amount: number;
};

export default function OpportunityQuoteDrawer({ open, onClose, opportunity, products = [] }: Props) {
    const currency = opportunity.currency ?? 'USD';

    // Initialize line items from opportunity
    const [items, setItems] = useState<LineItemState[]>(() => {
        if (opportunity.line_items && opportunity.line_items.length > 0) {
            return opportunity.line_items.map((li) => ({
                id: li.id,
                product_id: li.product_id ?? null,
                product_name: li.product_name ?? '',
                product_sku: li.product_sku ?? '',
                description: li.description ?? '',
                quantity: Number(li.quantity || 1),
                unit_price: Number(li.unit_price || 0),
                discount_amount: Number(li.discount_amount || 0),
            }));
        }
        return [];
    });

    const [saving, setSaving] = useState(false);

    if (!open) {
        return null;
    }

    function addItem() {
        setItems((prev) => [
            ...prev,
            {
                product_id: null,
                product_name: '',
                product_sku: '',
                description: '',
                quantity: 1,
                unit_price: 0,
                discount_amount: 0,
            },
        ]);
    }

    function removeItem(index: number) {
        setItems((prev) => prev.filter((_, i) => i !== index));
    }

    function updateItem<K extends keyof LineItemState>(index: number, field: K, value: LineItemState[K]) {
        setItems((prev) => {
            const next = [...prev];
            next[index] = { ...next[index], [field]: value };
            return next;
        });
    }

    function handleProductSelect(index: number, productIdStr: string) {
        if (!productIdStr) {
            updateItem(index, 'product_id', null);
            return;
        }

        const pId = Number(productIdStr);
        const prod = products.find((p) => p.id === pId);

        setItems((prev) => {
            const next = [...prev];
            next[index] = {
                ...next[index],
                product_id: pId,
                product_name: prod?.name ?? '',
                product_sku: prod?.sku ?? '',
                description: prod?.name ?? next[index].description,
                unit_price: prod?.unit_price ? Number(prod.unit_price) : next[index].unit_price,
            };
            return next;
        });
    }

    const subtotal = items.reduce((acc, it) => acc + (Number(it.quantity) || 0) * (Number(it.unit_price) || 0), 0);
    const totalDiscount = items.reduce((acc, it) => acc + (Number(it.discount_amount) || 0), 0);
    const grandTotal = Math.max(0, subtotal - totalDiscount);

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        setSaving(true);

        router.post(
            `/crm/opportunities/${opportunity.id}/quotes`,
            {
                line_items: items.map((it) => ({
                    product_id: it.product_id,
                    product_name: it.product_name || undefined,
                    product_sku: it.product_sku || undefined,
                    description: it.description || it.product_name || 'Quoted product',
                    quantity: Number(it.quantity) || 1,
                    unit_price: Number(it.unit_price) || 0,
                    discount_amount: Number(it.discount_amount) || 0,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSaving(false);
                    onClose();
                },
                onError: () => {
                    setSaving(false);
                },
            }
        );
    }

    return (
        <div className="fixed inset-0 z-50 flex justify-end bg-black/40 backdrop-blur-xs transition-opacity animate-in fade-in duration-200">
            <div className="flex h-full w-full max-w-3xl flex-col bg-card shadow-2xl border-l border-border animate-in slide-in-from-right duration-200">
                {/* Header */}
                <div className="flex items-center justify-between border-b border-border bg-(--ait-card-header-well) px-6 py-4">
                    <div className="flex items-center gap-3">
                        <Package className="h-5 w-5 text-primary" />
                        <div>
                            <h2 className="text-base font-semibold text-foreground">Manage Quoted Products</h2>
                            <p className="text-xs text-muted-foreground">
                                {opportunity.number} · Historical catalog snapshot is frozen at quote time
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground transition-colors"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                {/* Body Form */}
                <form onSubmit={handleSubmit} className="flex flex-1 flex-col overflow-hidden">
                    <div className="flex-1 overflow-y-auto p-6 space-y-4">
                        <div className="rounded-xl border border-border/80 bg-muted/20 p-4 text-xs text-muted-foreground">
                            <span className="font-semibold text-foreground">Independence Notice:</span> Opportunity estimated amount (
                            <span className="font-semibold text-foreground">
                                {currency} {Number(opportunity.estimated_amount ?? 0).toLocaleString()}
                            </span>
                            ) is commercial deal value and is never overwritten by line items total.
                        </div>

                        <div className="space-y-3">
                            {items.map((item, idx) => {
                                const lineTotal = Math.max(
                                    0,
                                    (Number(item.quantity) || 0) * (Number(item.unit_price) || 0) - (Number(item.discount_amount) || 0)
                                );

                                return (
                                    <div
                                        key={idx}
                                        className="rounded-xl border border-border/70 bg-card p-4 shadow-2xs space-y-3 transition-colors hover:border-border"
                                    >
                                        <div className="grid grid-cols-12 gap-3 items-start">
                                            <div className="col-span-12 sm:col-span-5 space-y-1">
                                                <label className="text-[11px] font-semibold uppercase text-muted-foreground">
                                                    Product (optional catalog link)
                                                </label>
                                                <select
                                                    value={item.product_id ?? ''}
                                                    onChange={(e) => handleProductSelect(idx, e.target.value)}
                                                    className="w-full rounded-lg border border-input bg-card px-2.5 py-1.5 text-xs text-foreground focus:border-ring focus:ring-1 focus:ring-ring focus:outline-none"
                                                >
                                                    <option value="">Custom Item (No Product)</option>
                                                    {products.map((p) => (
                                                        <option key={p.id} value={p.id}>
                                                            {p.name} {p.sku ? `(${p.sku})` : ''} · {currency} {Number(p.unit_price ?? 0).toFixed(2)}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>

                                            <div className="col-span-12 sm:col-span-6 space-y-1">
                                                <label className="text-[11px] font-semibold uppercase text-muted-foreground">
                                                    Item Description / Snapshot Name
                                                </label>
                                                <input
                                                    type="text"
                                                    value={item.description}
                                                    onChange={(e) => updateItem(idx, 'description', e.target.value)}
                                                    placeholder="Description as quoted to customer"
                                                    required
                                                    className="w-full rounded-lg border border-input bg-card px-2.5 py-1.5 text-xs text-foreground focus:border-ring focus:ring-1 focus:ring-ring focus:outline-none"
                                                />
                                            </div>

                                            <div className="col-span-12 sm:col-span-1 flex justify-end pt-5">
                                                <button
                                                    type="button"
                                                    onClick={() => removeItem(idx)}
                                                    className="rounded-md p-1.5 text-muted-foreground hover:bg-rose-50 hover:text-rose-600 transition-colors"
                                                    title="Remove item"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-4 gap-3 pt-1 border-t border-border/40 items-center">
                                            <div>
                                                <label className="text-[11px] font-medium text-muted-foreground">Quantity</label>
                                                <input
                                                    type="number"
                                                    min="0.001"
                                                    step="any"
                                                    value={item.quantity}
                                                    onChange={(e) => updateItem(idx, 'quantity', parseFloat(e.target.value) || 0)}
                                                    className="mt-0.5 w-full rounded-lg border border-input bg-card px-2.5 py-1.5 text-xs text-right text-foreground focus:border-ring focus:outline-none"
                                                />
                                            </div>

                                            <div>
                                                <label className="text-[11px] font-medium text-muted-foreground">Unit Price ({currency})</label>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={item.unit_price}
                                                    onChange={(e) => updateItem(idx, 'unit_price', parseFloat(e.target.value) || 0)}
                                                    className="mt-0.5 w-full rounded-lg border border-input bg-card px-2.5 py-1.5 text-xs text-right text-foreground focus:border-ring focus:outline-none"
                                                />
                                            </div>

                                            <div>
                                                <label className="text-[11px] font-medium text-muted-foreground">Discount ({currency})</label>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={item.discount_amount}
                                                    onChange={(e) => updateItem(idx, 'discount_amount', parseFloat(e.target.value) || 0)}
                                                    className="mt-0.5 w-full rounded-lg border border-input bg-card px-2.5 py-1.5 text-xs text-right text-foreground focus:border-ring focus:outline-none"
                                                />
                                            </div>

                                            <div className="text-right">
                                                <span className="text-[11px] font-medium text-muted-foreground block">Line Total</span>
                                                <span className="text-xs font-bold text-foreground">
                                                    {currency} {lineTotal.toFixed(2)}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}

                            <Button
                                type="button"
                                variant="outline"
                                onClick={addItem}
                                className="w-full flex items-center justify-center gap-2 border-dashed py-3"
                            >
                                <Plus className="h-4 w-4" /> Add Quoted Item
                            </Button>
                        </div>
                    </div>

                    {/* Footer Totals & Actions */}
                    <div className="border-t border-border bg-(--ait-card-header-well) px-6 py-4">
                        <div className="flex items-center justify-between mb-4 text-sm">
                            <div className="space-y-0.5">
                                <span className="text-xs text-muted-foreground">Quote Line Items Total</span>
                                <p className="text-lg font-bold text-foreground">
                                    {currency} {grandTotal.toFixed(2)}
                                </p>
                            </div>
                            <div className="text-right text-xs text-muted-foreground space-y-0.5">
                                <div>Subtotal: {currency} {subtotal.toFixed(2)}</div>
                                {totalDiscount > 0 && <div className="text-emerald-600">Discount: -{currency} {totalDiscount.toFixed(2)}</div>}
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-3">
                            <Button type="button" variant="secondary" onClick={onClose} disabled={saving}>
                                Cancel
                            </Button>
                            <Button type="submit" loading={saving}>
                                Save Quoted Items
                            </Button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
}

