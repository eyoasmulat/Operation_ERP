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

    return (
        <div className="space-y-3">
            <div className="flex items-center justify-between">
                <h3 className="text-sm font-medium text-foreground">Quoted products</h3>
                <Button
                    type="button"
                    variant="secondary"
                    onClick={() => onChange([...items, { product_id: '', quantity: '1', unit_price: '0', description: '' }])}
                >
                    Add line
                </Button>
            </div>
            {items.length === 0 && <p className="text-sm text-muted-foreground">No quotation lines.</p>}
            {items.map((item, index) => (
                <div key={index} className="grid gap-2 rounded-lg bg-background p-3 md:grid-cols-5">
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
                    <Input
                        placeholder="Description"
                        value={item.description ?? ''}
                        onChange={(event) => update(index, { description: event.target.value })}
                    />
                    <Input
                        type="number"
                        min="0.01"
                        step="0.01"
                        value={String(item.quantity)}
                        onChange={(event) => update(index, { quantity: event.target.value })}
                    />
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        value={String(item.unit_price)}
                        onChange={(event) => update(index, { unit_price: event.target.value })}
                    />
                    <Button type="button" variant="danger" onClick={() => onChange(items.filter((_, current) => current !== index))}>
                        Remove
                    </Button>
                </div>
            ))}
        </div>
    );
}
