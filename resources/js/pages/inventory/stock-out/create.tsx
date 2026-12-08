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
    items: Array<InventoryCatalogOption & {
        serial_units: Array<{ id: number; asset_tag: string; serial_number: string | null }>;
    }>;
    warehouses: WarehouseOption[];
    reasons: string[];
};

export default function InventoryStockOutCreate() {
    const { items, warehouses, reasons } = usePage<PageProps>().props;
    const today = new Date().toISOString().slice(0, 10);

    const form = useForm({
        item_id: '',
        serial_id: '',
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        quantity: '1',
        reason: reasons[0] ?? 'Issue to Department',
        reference: '',
        moved_at: today,
        notes: '',
    });

    const selectedItem = items.find((i) => String(i.id) === form.data.item_id) ?? null;

    function handleItemChange(itemId: string) {
        const picked = items.find((i) => String(i.id) === itemId);
        form.setData((prev) => ({
            ...prev,
            item_id: itemId,
            serial_id: '',
            quantity: '1',
            warehouse_id: picked ? String(picked.warehouse_id) : prev.warehouse_id,
        }));
    }

    function handleWarehouseChange(warehouseId: string) {
        form.setData((prev) => ({ ...prev, warehouse_id: warehouseId, item_id: '', serial_id: '' }));
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        form.post('/inventory/stock-out');
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Inventory', href: '/inventory/items' },
                { label: 'Stock Out', href: '/inventory/stock-out' },
                { label: 'New Stock Out' },
            ]}
            title="Post Stock Out"
            description="Issue stock to a department, record damage/write-offs, or return goods to a supplier. Available stock is validated."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref="/inventory/stock-out"
            submitLabel={form.processing ? 'Posting…' : 'Post Stock Out'}
            processing={form.processing}
        >
            <FormSection title="Stock Out Details" description="Select an item and warehouse. Reserved stock cannot be issued directly.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField label="Inventory Item" required error={form.errors.item_id}>
                        <SearchableSelect
                            options={items.map((i) => ({
                                value: String(i.id),
                                label: i.label,
                                sublabel: `${i.warehouse_name} · Avail ${i.available_quantity} ${i.unit}`,
                            }))}
                            value={form.data.item_id}
                            onChange={handleItemChange}
                            placeholder="Search item by code or name..."
                        />
                        {selectedItem && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                On Hand: <span className="font-mono font-semibold">{selectedItem.quantity}</span> · Reserved:{' '}
                                <span className="font-mono font-semibold">{selectedItem.reserved_quantity}</span> · Available:{' '}
                                <span className="font-mono font-semibold text-primary">
                                    {selectedItem.available_quantity} {selectedItem.unit}
                                </span>
                            </p>
                        )}
                    </FormField>

                    <FormField label="From Warehouse" required error={form.errors.warehouse_id}>
                        <SearchableSelect
                            options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                            value={form.data.warehouse_id}
                            onChange={handleWarehouseChange}
                            placeholder="Select warehouse"
                        />
                    </FormField>

                    <FormField label="Reason" required error={form.errors.reason}>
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

                    {selectedItem?.tracking_mode === 'serial_number' ? (
                        <FormField label="Asset Tag Number" required error={form.errors.serial_id}>
                            <SearchableSelect
                                options={selectedItem.serial_units.map((unit) => ({
                                    value: String(unit.id),
                                    label: unit.asset_tag,
                                    sublabel: unit.serial_number ? `Manufacturer serial: ${unit.serial_number}` : 'Manufacturer serial unavailable',
                                }))}
                                value={form.data.serial_id}
                                onChange={(serialId) => {
                                    form.setData('serial_id', serialId);
                                    form.setData('quantity', '1');
                                }}
                                placeholder="Choose the Asset Tag leaving stock..."
                            />
                            {selectedItem.serial_units.length === 0 ? (
                                <p className="mt-1 text-xs text-muted-foreground">No available Asset Tags for this item in this warehouse.</p>
                            ) : (
                                <p className="mt-1 text-xs text-muted-foreground">Stock out is recorded for exactly one selected Asset Tag.</p>
                            )}
                        </FormField>
                    ) : (
                        <FormField label="Quantity" required error={form.errors.quantity}>
                            <Input
                                type="number"
                                step="0.01"
                                min="0.01"
                                value={form.data.quantity}
                                onChange={(e) => form.setData('quantity', e.target.value)}
                            />
                        </FormField>
                    )}

                    <FormField label="Destination / Department / Reference" required error={form.errors.reference}>
                        <Input
                            value={form.data.reference}
                            onChange={(e) => form.setData('reference', e.target.value)}
                            placeholder="e.g. IT Department, Write-off #01, or Supplier"
                        />
                    </FormField>

                    <FormField label="Issue Date" error={form.errors.moved_at}>
                        <Input
                            type="date"
                            value={form.data.moved_at}
                            onChange={(e) => form.setData('moved_at', e.target.value)}
                        />
                    </FormField>

                    <FormField label="Notes / Purpose" error={form.errors.notes} className="sm:col-span-2">
                        <Textarea
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Explain why this stock is being issued or written off..."
                        />
                    </FormField>
                </div>
            </FormSection>
        </FormPage>
    );
}
