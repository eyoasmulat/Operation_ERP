import type { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { ClipboardList, PackagePlus, Plus, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';
import { Button } from '@/components/shadcn/button';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Notice, tdClass, thClass, tableClass } from '@/components/inventory/ui';

type Option = {
    id: number;
    name: string;
};

type WarehouseOption = Option & {
    code: string;
};

type ItemOption = {
    id: number;
    code: string;
    name: string;
    quantity: string | number;
    unit: string;
};

type PageProps = {
    warehouses: WarehouseOption[];
    departments: Option[];
    items: ItemOption[];
};

type RequestLine = {
    item_id: string;
    quantity: string;
    notes: string;
};

type FormData = {
    warehouse_id: string;
    department_id: string;
    required_date: string;
    purpose: string;
    notes: string;
    lines: RequestLine[];
};

const emptyLine: RequestLine = { item_id: '', quantity: '1', notes: '' };

export default function MaterialRequestCreate() {
    const { warehouses, departments, items } = usePage<PageProps>().props;

    const form = useForm<FormData>({
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        department_id: '',
        required_date: '',
        purpose: '',
        notes: '',
        lines: [{ ...emptyLine }],
    });

    function updateLine(index: number, key: keyof RequestLine, value: string): void {
        const lines = form.data.lines.map((line, lineIndex) => (lineIndex === index ? { ...line, [key]: value } : line));
        form.setData('lines', lines);
    }

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post('/inventory/material-requests');
    }

    return (
        <AccessShell title="New material request" hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Inventory' }, { label: 'Material Requests', href: '/inventory/material-requests' }, { label: 'New request' }]}
                title="Create Material Request"
                description="Request stock for a department and record the items, quantities and required date."
                onSubmit={submit}
                errors={form.errors}
                cancelHref="/inventory/material-requests"
                submitLabel={form.processing ? 'Creating…' : 'Create request'}
                processing={form.processing}
            >
                <Notice>
                    Requests are created as drafts. Submit them for approval from the request list after saving.
                </Notice>

                <FormSection title="Request details" description="Where the materials are needed and who requested them." icon={<ClipboardList className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Source warehouse" htmlFor="warehouse_id" required error={form.errors.warehouse_id}>
                            <select
                                id="warehouse_id"
                                className={selectClass}
                                value={form.data.warehouse_id}
                                onChange={(event) => form.setData('warehouse_id', event.target.value)}
                            >
                                <option value="">Select a warehouse</option>
                                {warehouses.map((warehouse) => (
                                    <option key={warehouse.id} value={warehouse.id}>
                                        {warehouse.name} ({warehouse.code})
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Department" htmlFor="department_id" error={form.errors.department_id}>
                            <select
                                id="department_id"
                                className={selectClass}
                                value={form.data.department_id}
                                onChange={(event) => form.setData('department_id', event.target.value)}
                            >
                                <option value="">No department</option>
                                {departments.map((department) => (
                                    <option key={department.id} value={department.id}>
                                        {department.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Required date" htmlFor="required_date" error={form.errors.required_date}>
                            <input
                                id="required_date"
                                type="date"
                                className={inputClass}
                                value={form.data.required_date}
                                onChange={(event) => form.setData('required_date', event.target.value)}
                            />
                        </Field>

                        <Field label="Purpose" htmlFor="purpose" error={form.errors.purpose}>
                            <input
                                id="purpose"
                                className={inputClass}
                                value={form.data.purpose}
                                onChange={(event) => form.setData('purpose', event.target.value)}
                                placeholder="e.g. Field service deployment"
                            />
                        </Field>
                    </div>

                    <Field label="Notes" htmlFor="notes" error={form.errors.notes}>
                        <textarea
                            id="notes"
                            rows={3}
                            className={textareaClass}
                            value={form.data.notes}
                            onChange={(event) => form.setData('notes', event.target.value)}
                            placeholder="Optional instructions for the approver…"
                        />
                    </Field>
                </FormSection>

                <FormSection title="Requested items" description="Add one row per item. Duplicate items are not allowed in the same request." icon={<PackagePlus className="size-4" />}>
                    {form.errors.lines && <p className="text-sm font-medium text-destructive">{form.errors.lines}</p>}

                    <div className="overflow-x-auto rounded-xl border border-border">
                        <table className={tableClass}>
                            <thead>
                                <tr>
                                    <th className={thClass}>Item</th>
                                    <th className={thClass}>Quantity</th>
                                    <th className={thClass}>Notes</th>
                                    <th className={thClass} aria-label="Actions" />
                                </tr>
                            </thead>
                            <tbody>
                                {form.data.lines.map((line, index) => {
                                    const selectedItem = items.find((item) => String(item.id) === line.item_id);

                                    return (
                                        <tr key={index}>
                                            <td className={tdClass}>
                                                <select
                                                    aria-label={`Item for line ${index + 1}`}
                                                    className={selectClass}
                                                    value={line.item_id}
                                                    onChange={(event) => updateLine(index, 'item_id', event.target.value)}
                                                >
                                                    <option value="">Select an item</option>
                                                    {items.map((item) => (
                                                        <option key={item.id} value={item.id}>
                                                            {item.code} — {item.name} ({item.quantity} {item.unit} available)
                                                        </option>
                                                    ))}
                                                </select>
                                                {form.errors[`lines.${index}.item_id`] && (
                                                    <p className="mt-1 text-xs font-medium text-destructive">{form.errors[`lines.${index}.item_id`]}</p>
                                                )}
                                            </td>
                                            <td className={tdClass}>
                                                <input
                                                    aria-label={`Quantity for line ${index + 1}`}
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    className={inputClass}
                                                    value={line.quantity}
                                                    onChange={(event) => updateLine(index, 'quantity', event.target.value)}
                                                />
                                                <p className="mt-1 text-xs text-muted-foreground">{selectedItem?.unit ?? 'unit'}</p>
                                                {form.errors[`lines.${index}.quantity`] && (
                                                    <p className="mt-1 text-xs font-medium text-destructive">{form.errors[`lines.${index}.quantity`]}</p>
                                                )}
                                            </td>
                                            <td className={tdClass}>
                                                <input
                                                    aria-label={`Notes for line ${index + 1}`}
                                                    className={inputClass}
                                                    value={line.notes}
                                                    onChange={(event) => updateLine(index, 'notes', event.target.value)}
                                                    placeholder="Optional"
                                                />
                                            </td>
                                            <td className={tdClass}>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Remove line ${index + 1}`}
                                                    disabled={form.data.lines.length === 1}
                                                    onClick={() => form.setData('lines', form.data.lines.filter((_, lineIndex) => lineIndex !== index))}
                                                >
                                                    <Trash2 className="size-4 text-destructive" />
                                                </Button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => form.setData('lines', [...form.data.lines, { ...emptyLine }])}
                    >
                        <Plus className="size-4" /> Add item
                    </Button>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
