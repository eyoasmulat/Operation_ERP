import Button from '../ui/button';
import Input from '../ui/input';
import Select from '../ui/select';
import type { OpportunityLine } from '../../types/crm';

type Product = { id: number; name: string; sku: string | null; unit_price: string | number | null; currency: string };

export default function OpportunityLines({
    items,
    products,
    onChange,
}: {
    items: OpportunityLine[];
    products: Product[];
    onChange: (items: OpportunityLine[]) => void;
}) {
    function update(index: number, patch: Partial<OpportunityLine>) {
        onChange(items.map((item, current) => (current === index ? { ...item, ...patch } : item)));
    }

    const grandTotal = items.reduce((sum, item) => {
        const qty = parseFloat(String(item.quantity || 0));
        const price = parseFloat(String(item.unit_price || 0));
        const discount = parseFloat(String(item.discount_amount || 0));
        return sum + Math.max(0, (qty * price) - discount);
    }, 0);

    return (
        <div className="space-y-3">
            <div className="flex items-center justify-between">
                <div>
                    <h3 className="text-sm font-medium text-foreground">Quoted products</h3>
                    <p className="text-xs text-muted-foreground">Product, quantity, unit price, and discount per line.</p>
                </div>
                <Button
                    type="button"
                    variant="secondary"
                    onClick={() => onChange([...items, { product_id: '', quantity: '1', unit_price: '0', discount_amount: '0', description: '' }])}
                >
                    Add line
                </Button>
            </div>
            {items.length === 0 && <p className="text-sm text-muted-foreground">No quotation lines.</p>}
            {items.length > 0 && (
                <div className="hidden grid-cols-12 gap-2 px-3 text-xs font-medium text-muted-foreground md:grid">
                    <span className="col-span-3">Product</span>
                    <span className="col-span-3">Description</span>
                    <span className="col-span-1">Qty</span>
                    <span className="col-span-2">Unit Price</span>
                    <span className="col-span-1">Discount</span>
                    <span className="col-span-1 text-right">Total</span>
                    <span className="col-span-1"></span>
                </div>
            )}
            {items.map((item, index) => {
                const qty = parseFloat(String(item.quantity || 0));
                const price = parseFloat(String(item.unit_price || 0));
                const discount = parseFloat(String(item.discount_amount || 0));
                const lineTotal = Math.max(0, qty * price - discount).toFixed(2);

                return (
                    <div key={index} className="grid grid-cols-1 gap-2 rounded-lg bg-background p-3 md:grid-cols-12 md:items-center">
                        <div className="col-span-3">
                            <Select
                                value={String(item.product_id)}
                                onChange={(event) => {
                                    const product = products.find((entry) => String(entry.id) === event.target.value);
                                    update(index, {
                                        product_id: event.target.value,
                                        unit_price: product ? String(product.unit_price ?? 0) : item.unit_price,
                                    });
                                }}
                            >
                                <option value="">Product…</option>
                                {products.map((product) => (
                                    <option key={product.id} value={product.id}>
                                        {product.name}
                                    </option>
                                ))}
                            </Select>
                        </div>
                        <div className="col-span-3">
                            <Input
                                placeholder="Description"
                                value={item.description ?? ''}
                                onChange={(event) => update(index, { description: event.target.value })}
                            />
                        </div>
                        <div className="col-span-1">
                            <Input
                                type="number"
                                min="0.01"
                                step="0.01"
                                placeholder="Qty"
                                value={String(item.quantity)}
                                onChange={(event) => update(index, { quantity: event.target.value })}
                            />
                        </div>
                        <div className="col-span-2">
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="Price"
                                value={String(item.unit_price)}
                                onChange={(event) => update(index, { unit_price: event.target.value })}
                            />
                        </div>
                        <div className="col-span-1">
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="Discount"
                                value={String(item.discount_amount ?? 0)}
                                onChange={(event) => update(index, { discount_amount: event.target.value })}
                            />
                        </div>
                        <div className="col-span-1 text-right text-sm font-semibold text-foreground">
                            {lineTotal}
                        </div>
                        <div className="col-span-1 text-right">
                            <Button type="button" variant="danger" onClick={() => onChange(items.filter((_, current) => current !== index))}>
                                Remove
                            </Button>
                        </div>
                    </div>
                );
            })}
            {items.length > 0 && (
                <div className="flex justify-end pt-2 text-sm font-semibold text-foreground">
                    <span>Quotation Total: {grandTotal.toFixed(2)}</span>
                </div>
            )}
        </div>
    );
}
