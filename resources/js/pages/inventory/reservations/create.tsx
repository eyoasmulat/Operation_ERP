import { type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import type { InventoryCatalogOption, WarehouseOption } from '@/components/inventory/movement-columns';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type PageProps = {
    items: InventoryCatalogOption[];
    warehouses: WarehouseOption[];
};

export default function InventoryReservationsCreate() {
    const { items, warehouses } = usePage<PageProps>().props;

    const form = useForm({
        item_id: '',
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        quantity: '1',
        demand_reference: '',
        notes: '',
    });

    const selectedItem = items.find((i) => String(i.id) === form.data.item_id) ?? null;

    function handleItemChange(itemId: string) {
        const picked = items.find((i) => String(i.id) === itemId);
        form.setData((prev) => ({
            ...prev,
            item_id: itemId,
            warehouse_id: picked ? String(picked.warehouse_id) : prev.warehouse_id,
        }));
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        form.post('/inventory/reservations');
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Inventory', href: '/inventory/items' },
                { label: 'Reservations', href: '/inventory/reservations' },
                { label: 'Reserve Stock' },
            ]}
            title="Reserve Stock"
            description="Allocate available stock to a project, request, or department without changing on-hand quantity."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref="/inventory/reservations"
            submitLabel={form.processing ? 'Reserving…' : 'Create Reservation'}
            processing={form.processing}
        >
            <FormSection title="Reservation Details" description="Available Quantity = On Hand - Active Reservations.">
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
                                Available: <span className="font-mono font-semibold text-primary">{selectedItem.available_quantity} {selectedItem.unit}</span> (On hand {selectedItem.quantity}, Reserved {selectedItem.reserved_quantity})
                            </p>
                        )}
                    </FormField>

                    <FormField label="Warehouse" required error={form.errors.warehouse_id}>
                        <SearchableSelect
                            options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                            value={form.data.warehouse_id}
                            onChange={(val) => form.setData('warehouse_id', val)}
                            placeholder="Select warehouse"
                        />
                    </FormField>

                    <FormField label="Quantity to Reserve" required error={form.errors.quantity}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0.01"
                            value={form.data.quantity}
                            onChange={(e) => form.setData('quantity', e.target.value)}
                        />
                    </FormField>

                    <FormField label="Demand Reference" required error={form.errors.demand_reference}>
                        <Input
                            value={form.data.demand_reference}
                            onChange={(e) => form.setData('demand_reference', e.target.value)}
                            placeholder="e.g. PRJ-2026-004 or IT Onboarding"
                        />
                    </FormField>

                    <FormField label="Notes" error={form.errors.notes} className="sm:col-span-2">
                        <Textarea
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Optional reservation notes..."
                        />
                    </FormField>
                </div>
            </FormSection>
        </FormPage>
    );
}
