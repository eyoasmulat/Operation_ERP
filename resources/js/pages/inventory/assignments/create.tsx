import type { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { CalendarClock, ClipboardCheck, Warehouse } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Notice } from '@/components/inventory/ui';

type Employee = {
    id: number;
    name: string;
};

type WarehouseOption = {
    id: number;
    code: string;
    name: string;
};

type AvailableItem = {
    id: number;
    code: string;
    name: string;
    category: string;
    warehouse_id: number;
    warehouse: string;
    tracking_mode: string;
    available_quantity: string;
    unit: string;
    serial_units: Array<{ id: number; asset_tag: string; serial_number: string | null }>;
};

type PageProps = {
    employees: Employee[];
    warehouses: WarehouseOption[];
    available_items: AvailableItem[];
};

type FormData = {
    warehouse_id: string;
    item_id: string;
    inventory_serial_id: string;
    quantity_assigned: string;
    employee_id: string;
    assigned_at: string;
    expected_return_at: string;
    condition_before: string;
    notes: string;
};

const conditions = [
    { value: 'new', label: 'New' },
    { value: 'good', label: 'Good' },
    { value: 'fair', label: 'Fair' },
    { value: 'poor', label: 'Poor' },
    { value: 'damaged', label: 'Damaged' },
];

export default function AssignmentCreate() {
    const { employees, warehouses, available_items } = usePage<PageProps>().props;

    const form = useForm<FormData>({
        warehouse_id: '',
        item_id: '',
        inventory_serial_id: '',
        quantity_assigned: '',
        employee_id: '',
        assigned_at: '',
        expected_return_at: '',
        condition_before: 'good',
        notes: '',
    });

    const warehouseItems = form.data.warehouse_id
        ? available_items.filter((item) => String(item.warehouse_id) === form.data.warehouse_id)
        : [];
    const selectedItem = warehouseItems.find((item) => String(item.id) === form.data.item_id);

    function changeWarehouse(warehouseId: string): void {
        form.setData('warehouse_id', warehouseId);
        form.setData('item_id', '');
        form.setData('inventory_serial_id', '');
        form.setData('quantity_assigned', '');
        form.clearErrors('item_id');
    }

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post('/inventory/assignments');
    }

    return (
        <AccessShell title="Assign item" hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Inventory' }, { label: 'Assignments', href: '/inventory/assignments' }, { label: 'Assign item' }]}
                title="Assign Inventory Item"
                description="Assign serialized units or a quantity from available stock, and record who takes custody."
                onSubmit={submit}
                errors={form.errors}
                cancelHref="/inventory/assignments"
                submitLabel={form.processing ? 'Assigning…' : 'Assign item'}
                processing={form.processing}
            >
                <Notice>
                    Choose a warehouse and item. Quantity tracked items can be assigned up to their available stock; serialized items require selecting an available unit.
                </Notice>

                <FormSection title="Assignment" description="Choose the warehouse, the item, and the employee taking custody." icon={<Warehouse className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Field
                            label="Warehouse"
                            htmlFor="warehouse_id"
                            required
                            error={form.errors.warehouse_id}
                            hint="Select the source warehouse before choosing an item."
                        >
                            <select
                                id="warehouse_id"
                                className={selectClass}
                                value={form.data.warehouse_id}
                                onChange={(event) => changeWarehouse(event.target.value)}
                                disabled={form.processing}
                            >
                                <option value="">Select a warehouse</option>
                                {warehouses.map((warehouse) => (
                                    <option key={warehouse.id} value={warehouse.id}>
                                        {warehouse.name} ({warehouse.code})
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Item" htmlFor="item_id" required error={form.errors.item_id}>
                            <select
                                id="item_id"
                                className={selectClass}
                                value={form.data.item_id}
                                onChange={(event) => {
                                    form.setData('item_id', event.target.value);
                                    form.setData('inventory_serial_id', '');
                                    form.setData('quantity_assigned', '');
                                }}
                                disabled={!form.data.warehouse_id || form.processing}
                            >
                                <option value="">
                                    {form.data.warehouse_id ? 'Select an available item' : 'Select a warehouse first'}
                                </option>
                                {warehouseItems.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.code} — {item.name} ({item.category})
                                        {item.tracking_mode === 'quantity' ? ` · ${item.available_quantity} ${item.unit} available` : ''}
                                    </option>
                                ))}
                            </select>
                            {form.data.warehouse_id && warehouseItems.length === 0 && (
                                <p className="mt-1 text-xs text-muted-foreground">No available items in this warehouse.</p>
                            )}
                        </Field>

                        {selectedItem?.tracking_mode === 'serial_number' && (
                            <Field label="Available unit" htmlFor="inventory_serial_id" required error={form.errors.inventory_serial_id} hint="Asset Tag and manufacturer serial identify the exact device.">
                                <select id="inventory_serial_id" className={selectClass} value={form.data.inventory_serial_id} onChange={(event) => form.setData('inventory_serial_id', event.target.value)} disabled={form.processing}>
                                    <option value="">Select a received unit</option>
                                    {selectedItem.serial_units.map((serial) => <option key={serial.id} value={serial.id}>{serial.asset_tag}{serial.serial_number ? ` — ${serial.serial_number}` : ' — Serial number unavailable'}</option>)}
                                </select>
                                {selectedItem.serial_units.length === 0 && <p className="mt-1 text-xs text-muted-foreground">No available received units for this item.</p>}
                            </Field>
                        )}

                        {selectedItem?.tracking_mode === 'quantity' && (
                            <Field
                                label={`Quantity to assign (${selectedItem.unit})`}
                                htmlFor="quantity_assigned"
                                required
                                error={form.errors.quantity_assigned}
                                hint={`${selectedItem.available_quantity} ${selectedItem.unit} currently available.`}
                            >
                                <input
                                    id="quantity_assigned"
                                    type="number"
                                    min="0.0001"
                                    max={selectedItem.available_quantity}
                                    step="0.0001"
                                    className={inputClass}
                                    value={form.data.quantity_assigned}
                                    onChange={(event) => form.setData('quantity_assigned', event.target.value)}
                                    disabled={form.processing}
                                    required
                                />
                            </Field>
                        )}

                        <Field label="Employee" htmlFor="employee_id" required error={form.errors.employee_id}>
                            <select
                                id="employee_id"
                                className={selectClass}
                                value={form.data.employee_id}
                                onChange={(event) => form.setData('employee_id', event.target.value)}
                                disabled={form.processing}
                            >
                                <option value="">Select an employee</option>
                                {employees.map((employee) => (
                                    <option key={employee.id} value={employee.id}>
                                        {employee.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Handover details" description="Dates and condition recorded at the time of assignment." icon={<CalendarClock className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Assigned at" htmlFor="assigned_at" error={form.errors.assigned_at} hint="Leave empty to use the current date and time.">
                            <input
                                id="assigned_at"
                                type="date"
                                className={inputClass}
                                value={form.data.assigned_at}
                                onChange={(event) => form.setData('assigned_at', event.target.value)}
                            />
                        </Field>

                        <Field label="Expected return date" htmlFor="expected_return_at" error={form.errors.expected_return_at}>
                            <input
                                id="expected_return_at"
                                type="date"
                                className={inputClass}
                                value={form.data.expected_return_at}
                                onChange={(event) => form.setData('expected_return_at', event.target.value)}
                            />
                        </Field>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Condition before assignment" htmlFor="condition_before" error={form.errors.condition_before}>
                            <select
                                id="condition_before"
                                className={selectClass}
                                value={form.data.condition_before}
                                onChange={(event) => form.setData('condition_before', event.target.value)}
                            >
                                <option value="">Not recorded</option>
                                {conditions.map((condition) => (
                                    <option key={condition.value} value={condition.value}>
                                        {condition.label}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Notes" htmlFor="notes" error={form.errors.notes}>
                            <textarea
                                id="notes"
                                rows={3}
                                className={textareaClass}
                                value={form.data.notes}
                                onChange={(event) => form.setData('notes', event.target.value)}
                                placeholder="Optional handover notes…"
                            />
                        </Field>
                    </div>
                </FormSection>

                <Notice>
                    <ClipboardCheck className="mr-1 inline size-3.5" aria-hidden="true" /> Return the item from the assignment list and record its condition after use.
                </Notice>
            </FormPage>
        </AccessShell>
    );
}
