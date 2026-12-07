import type { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Package, Warehouse } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';
import FormPage, { FormSection } from '@/components/common/form-page';

type ItemOption = {
    id: number;
    code: string;
    name: string;
    label: string;
    sublabel: string;
    unit: string;
    warehouse_id: number;
    warehouse_name: string;
    quantity: number;
    available_quantity: number;
};

type WarehouseOption = {
    id: number;
    code: string;
    name: string;
};

type PageProps = {
    items: ItemOption[];
    warehouses: WarehouseOption[];
};

type FormData = {
    item_id: string;
    warehouse_id: string;
    quantity: string;
    demand_reference: string;
    notes: string;
};

export default function InventoryReservationCreate() {
    const { items, warehouses } = usePage<PageProps>().props;

    const form = useForm<FormData>({
        item_id: '',
        warehouse_id: '',
        quantity: '1',
        demand_reference: '',
        notes: '',
    });

    const selectedItem = items.find((item) => String(item.id) === form.data.item_id);

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post('/inventory/reservations');
    }

    function handleItemChange(itemId: string) {
        const item = items.find((i) => String(i.id) === itemId);
        form.setData({
            ...form.data,
            item_id: itemId,
            warehouse_id: item ? String(item.warehouse_id) : '',
        });
    }

    return (
        <AccessShell title="New Reservation" hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Inventory' },
                    { label: 'Reservations', href: '/inventory/reservations' },
                    { label: 'New Reservation' },
                ]}
                title="Create Stock Reservation"
                description="Reserve stock for a specific demand. The quantity will be held until released."
                onSubmit={submit}
                errors={form.errors}
                cancelHref="/inventory/reservations"
                submitLabel={form.processing ? 'Creating…' : 'Create Reservation'}
                processing={form.processing}
            >
                <FormSection
                    title="Item Selection"
                    description="Choose the item and warehouse to reserve stock from."
                    icon={<Package className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Item" htmlFor="item_id" required error={form.errors.item_id} className="sm:col-span-2">
                            <select
                                id="item_id"
                                className={selectClass}
                                value={form.data.item_id}
                                onChange={(e) => handleItemChange(e.target.value)}
                                required
                            >
                                <option value="">Select an item</option>
                                {items.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.label} — Available: {item.available_quantity} {item.unit}
                                    </option>
                                ))}
                            </select>
                            {form.errors.item_id && <p className="mt-1 text-xs text-destructive">{form.errors.item_id}</p>}
                        </Field>

                        <Field label="Warehouse" htmlFor="warehouse_id" required error={form.errors.warehouse_id}>
                            <select
                                id="warehouse_id"
                                className={selectClass}
                                value={form.data.warehouse_id}
                                onChange={(e) => form.setData('warehouse_id', e.target.value)}
                                disabled={!form.data.item_id}
                                required
                            >
                                <option value="">Select warehouse</option>
                                {warehouses
                                    .filter((w) => !selectedItem || w.id === selectedItem.warehouse_id)
                                    .map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.name} ({w.code})
                                        </option>
                                    ))}
                            </select>
                            {form.errors.warehouse_id && <p className="mt-1 text-xs text-destructive">{form.errors.warehouse_id}</p>}
                            {selectedItem && (
                                <p className="mt-1 text-[11px] text-muted-foreground">
                                    Item location: {selectedItem.warehouse_name}. Available: {selectedItem.available_quantity} {selectedItem.unit}
                                </p>
                            )}
                        </Field>

                        <Field label="Quantity to Reserve" htmlFor="quantity" required error={form.errors.quantity}>
                            <input
                                id="quantity"
                                type="number"
                                min="1"
                                step="1"
                                className={inputClass}
                                value={form.data.quantity}
                                onChange={(e) => form.setData('quantity', e.target.value)}
                                required
                            />
                            {form.errors.quantity && <p className="mt-1 text-xs text-destructive">{form.errors.quantity}</p>}
                            {selectedItem && (
                                <p className="mt-1 text-[11px] text-muted-foreground">
                                    Unit: {selectedItem.unit}
                                </p>
                            )}
                        </Field>
                    </div>
                </FormSection>

                <FormSection
                    title="Demand Details"
                    description="Provide reference information for this reservation."
                    icon={<Warehouse className="size-4" />}
                >
                    <Field label="Demand Reference" htmlFor="demand_reference" required error={form.errors.demand_reference}>
                        <input
                            id="demand_reference"
                            type="text"
                            className={inputClass}
                            value={form.data.demand_reference}
                            onChange={(e) => form.setData('demand_reference', e.target.value)}
                            placeholder="e.g., Project XYZ, Work Order #1234"
                            maxLength={150}
                            required
                        />
                        {form.errors.demand_reference && <p className="mt-1 text-xs text-destructive">{form.errors.demand_reference}</p>}
                    </Field>

                    <Field label="Notes" htmlFor="notes" error={form.errors.notes}>
                        <textarea
                            id="notes"
                            rows={3}
                            className={textareaClass}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Optional notes about this reservation..."
                            maxLength={1000}
                        />
                        {form.errors.notes && <p className="mt-1 text-xs text-destructive">{form.errors.notes}</p>}
                    </Field>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
