import { type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import type { InventoryCatalogOption, WarehouseOption } from '@/components/inventory/movement-columns';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type PageProps = {
    items: InventoryCatalogOption[];
    warehouses: WarehouseOption[];
    reasons: string[];
};

export default function InventoryAdjustmentsCreate() {
    const { items, warehouses, reasons } = usePage<PageProps>().props;
    const today = new Date().toISOString().slice(0, 10);

    const form = useForm({
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        item_id: '',
        counted_quantity: '',
        reason: reasons[0] ?? 'Physical Count Difference',
        adjusted_at: today,
        notes: '',
    });

    const selectedItem = items.find((i) => String(i.id) === form.data.item_id) ?? null;
    const matchedInWarehouse = selectedItem
        ? (items.find(
              (i) =>
                  i.name === selectedItem.name &&
                  i.unit === selectedItem.unit &&
                  String(i.warehouse_id) === form.data.warehouse_id,
          ) ?? (String(selectedItem.warehouse_id) === form.data.warehouse_id ? selectedItem : null))
        : null;

    const systemQty = matchedInWarehouse ? matchedInWarehouse.quantity : 0;
    const countedNum = form.data.counted_quantity === '' ? null : Number.parseFloat(form.data.counted_quantity);
    const difference = countedNum !== null && !Number.isNaN(countedNum) ? countedNum - systemQty : null;

    function handleItemChange(itemId: string) {
        const picked = items.find((i) => String(i.id) === itemId);
        form.setData((prev) => ({
            ...prev,
            item_id: itemId,
            warehouse_id: picked ? String(picked.warehouse_id) : prev.warehouse_id,
            counted_quantity: picked ? String(picked.quantity) : '',
        }));
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        form.post('/inventory/adjustments');
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Inventory', href: '/inventory/items' },
                { label: 'Stock Adjustments', href: '/inventory/adjustments' },
                { label: 'New Adjustment' },
            ]}
            title="New Stock Adjustment"
            description="Difference = Physical Count - System Quantity. Positive differences post Stock IN; negative differences post Stock OUT."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref="/inventory/adjustments"
            submitLabel={form.processing ? 'Posting…' : 'Post Adjustment'}
            processing={form.processing}
        >
            <FormSection title="Physical Count & Variance" description="Select warehouse and item to view current system stock.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField label="Inventory Item" required error={form.errors.item_id}>
                        <SearchableSelect
                            options={items.map((i) => ({
                                value: String(i.id),
                                label: i.label,
                                sublabel: `${i.warehouse_name} · System ${i.quantity} ${i.unit}`,
                            }))}
                            value={form.data.item_id}
                            onChange={handleItemChange}
                            placeholder="Search item by code or name..."
                        />
                    </FormField>

                    <FormField label="Warehouse" required error={form.errors.warehouse_id}>
                        <SearchableSelect
                            options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                            value={form.data.warehouse_id}
                            onChange={(val) => form.setData('warehouse_id', val)}
                            placeholder="Select warehouse"
                        />
                    </FormField>

                    <FormField label="Current System Quantity">
                        <Input
                            readOnly
                            value={selectedItem ? `${systemQty} ${selectedItem.unit}` : 'Select an item'}
                            className="bg-muted font-mono font-semibold"
                        />
                    </FormField>

                    <FormField label="Actual Physical Count" required error={form.errors.counted_quantity}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0"
                            value={form.data.counted_quantity}
                            onChange={(e) => form.setData('counted_quantity', e.target.value)}
                            placeholder="Enter physical count"
                        />
                    </FormField>

                    <FormField label="Calculated Difference">
                        <Input
                            readOnly
                            value={
                                difference === null
                                    ? '—'
                                    : `${difference > 0 ? '+' : ''}${Number(difference.toFixed(4))} (${
                                          difference > 0 ? 'Stock IN Adjustment' : difference < 0 ? 'Stock OUT Adjustment' : 'No change'
                                      })`
                            }
                            className={`bg-muted font-mono font-bold ${
                                difference !== null && difference > 0
                                    ? 'text-emerald-700'
                                    : difference !== null && difference < 0
                                      ? 'text-rose-700'
                                      : ''
                            }`}
                        />
                    </FormField>

                    <FormField label="Adjustment Date" error={form.errors.adjusted_at}>
                        <Input
                            type="date"
                            value={form.data.adjusted_at}
                            onChange={(e) => form.setData('adjusted_at', e.target.value)}
                        />
                    </FormField>

                    <FormField label="Adjustment Reason" required error={form.errors.reason}>
                        <Select value={form.data.reason} onValueChange={(val) => form.setData('reason', val)}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {reasons.map((r) => (
                                    <SelectItem key={r} value={r}>
                                        {r}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField label="Explanation / Evidence Notes" required error={form.errors.notes} className="sm:col-span-2">
                        <Textarea
                            rows={3}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Describe physical count findings or evidence..."
                        />
                    </FormField>
                </div>
            </FormSection>
        </FormPage>
    );
}
