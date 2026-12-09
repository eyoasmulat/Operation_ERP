import type { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Boxes, FileText, Image as ImageIcon, Package, Warehouse } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Notice } from '@/components/inventory/ui';

type Category = {
    id: number;
    name: string;
    code: string;
};

type WarehouseOption = {
    id: number;
    code: string;
    name: string;
};

type PageProps = {
    categories: Category[];
    material_types: Array<{ id: number; name: string; description: string | null }>;
    warehouses: WarehouseOption[];
    units: string[];
    return_to?: string | null;
    line_index?: number | null;
    prefill_name?: string;
};

type FormData = {
    name: string;
    category_id: string;
    material_type_id: string;
    warehouse_id: string;
    unit: string;
    tracking_mode: 'quantity' | 'serial_number';
    quantity: string;
    reorder_level: string;
    expiry_date: string;
    brand: string;
    description: string;
    image: File | null;
    document: File | null;
    return_to: string;
    line_index: string;
};

export default function InventoryItemCreate() {
    const {
        categories,
        material_types,
        warehouses,
        units,
        return_to = null,
        line_index = null,
        prefill_name = '',
    } = usePage<PageProps>().props;

    const form = useForm<FormData>({
        name: prefill_name ?? '',
        category_id: '',
        material_type_id: '',
        warehouse_id: '',
        unit: units[0] ?? 'pcs',
        tracking_mode: 'quantity',
        quantity: '1',
        reorder_level: '0',
        expiry_date: '',
        brand: '',
        description: '',
        image: null,
        document: null,
        return_to: return_to ?? '',
        line_index: line_index !== null && line_index !== undefined ? String(line_index) : '',
    });

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post('/inventory/items', { forceFormData: true });
    }

    return (
        <AccessShell title="New item" hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Inventory' }, { label: 'Items', href: '/inventory/items' }, { label: 'New item' }]}
                title="Create Inventory Item"
                description="Register a product in a warehouse. Item codes are generated automatically and cannot be changed later."
                onSubmit={submit}
                errors={form.errors}
                cancelHref={return_to || '/inventory/items'}
                submitLabel={form.processing ? 'Creating…' : 'Create item'}
                processing={form.processing}
            >
                {return_to && (
                    <Notice>
                        After creating this item, you will return directly to the Purchase Requisition page with the item ready in the catalog dropdown.
                    </Notice>
                )}
                <Notice>
                    The item code is generated as <strong>AIT-&lt;CATEGORY CODE&gt;-&lt;6 digits&gt;</strong>. Choose the correct category before saving because the code is immutable.
                </Notice>

                <FormSection title="Item identity" description="The product details that identify this stock record." icon={<Package className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Item name" htmlFor="name" required error={form.errors.name}>
                            <input
                                id="name"
                                className={inputClass}
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                                placeholder="e.g. Laptop Dell Latitude 5440"
                            />
                        </Field>

                        <Field label="Brand" htmlFor="brand" error={form.errors.brand}>
                            <input
                                id="brand"
                                className={inputClass}
                                value={form.data.brand}
                                onChange={(event) => form.setData('brand', event.target.value)}
                                placeholder="Optional"
                            />
                        </Field>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Category"
                            htmlFor="category_id"
                            required
                            error={form.errors.category_id}
                            hint="The category classifies the item; tracking mode below controls how stock is recorded."
                        >
                            <select
                                id="category_id"
                                className={selectClass}
                                value={form.data.category_id}
                                onChange={(event) => form.setData('category_id', event.target.value)}
                            >
                                <option value="">Select a category</option>
                                {categories.map((category) => (
                                    <option key={category.id} value={category.id}>
                                        {category.name} ({category.code})
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Tracking mode" htmlFor="tracking_mode" required error={form.errors.tracking_mode} hint="Physical stock is recorded only when a GRN is posted.">
                            <select id="tracking_mode" className={selectClass} value={form.data.tracking_mode} onChange={(event) => form.setData('tracking_mode', event.target.value as FormData['tracking_mode'])}>
                                <option value="quantity">Quantity Tracking</option>
                                <option value="serial_number">Serial Number Tracking</option>
                            </select>
                        </Field>

                        <Field label="Material type" htmlFor="material_type_id" error={form.errors.material_type_id} hint="Optional classification">
                            <select
                                id="material_type_id"
                                className={selectClass}
                                value={form.data.material_type_id}
                                onChange={(event) => form.setData('material_type_id', event.target.value)}
                            >
                                <option value="">Select material type (optional)</option>
                                {material_types.map((mt) => (
                                    <option key={mt.id} value={mt.id}>
                                        {mt.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Warehouse" htmlFor="warehouse_id" required error={form.errors.warehouse_id}>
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
                    </div>

                    <Field label="Description" htmlFor="description" error={form.errors.description}>
                        <textarea
                            id="description"
                            rows={3}
                            className={textareaClass}
                            value={form.data.description}
                            onChange={(event) => form.setData('description', event.target.value)}
                            placeholder="Optional notes about this item…"
                        />
                    </Field>
                </FormSection>

                <FormSection title="Stock details" description="Expected quantity and replenishment threshold. On-hand stock changes only through inventory transactions." icon={<Boxes className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Field
                            label="Expected quantity"
                            htmlFor="quantity"
                            required
                            error={form.errors.quantity}
                        >
                            <input
                                id="quantity"
                                type="number"
                                min="0"
                                step={form.data.tracking_mode === 'serial_number' ? 1 : 'any'}
                                className={inputClass}
                                value={form.data.quantity}
                                onChange={(event) => form.setData('quantity', event.target.value)}
                            />
                        </Field>

                        <Field label="Unit" htmlFor="unit" required error={form.errors.unit}>
                            <select
                                id="unit"
                                className={selectClass}
                                value={form.data.unit}
                                onChange={(event) => form.setData('unit', event.target.value)}
                            >
                                {units.map((unit) => (
                                    <option key={unit} value={unit}>
                                        {unit}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Reorder level" htmlFor="reorder_level" error={form.errors.reorder_level}>
                            <input
                                id="reorder_level"
                                type="number"
                                min="0"
                                step="any"
                                className={inputClass}
                                value={form.data.reorder_level}
                                onChange={(event) => form.setData('reorder_level', event.target.value)}
                            />
                        </Field>

                        <Field label="Expiry date" htmlFor="expiry_date" error={form.errors.expiry_date}>
                            <input
                                id="expiry_date"
                                type="date"
                                className={inputClass}
                                value={form.data.expiry_date}
                                onChange={(event) => form.setData('expiry_date', event.target.value)}
                            />
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Attachments" description="Optional item image and supporting document." icon={<FileText className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Item image" htmlFor="image" error={form.errors.image} hint="JPEG, PNG, JPG, WEBP or GIF up to 4 MB.">
                            <div className="rounded-xl border border-dashed border-border bg-muted/30 p-3">
                                <ImageIcon className="mb-2 size-4 text-primary" aria-hidden="true" />
                                <input
                                    id="image"
                                    type="file"
                                    accept="image/jpeg,image/png,image/jpg,image/webp,image/gif"
                                    className={inputClass}
                                    onChange={(event) => form.setData('image', event.target.files?.[0] ?? null)}
                                />
                            </div>
                        </Field>

                        <Field label="Supporting document" htmlFor="document" error={form.errors.document} hint="PDF, Word, Excel, text, CSV or ZIP up to 10 MB.">
                            <div className="rounded-xl border border-dashed border-border bg-muted/30 p-3">
                                <FileText className="mb-2 size-4 text-primary" aria-hidden="true" />
                                <input
                                    id="document"
                                    type="file"
                                    accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.csv,.zip"
                                    className={inputClass}
                                    onChange={(event) => form.setData('document', event.target.files?.[0] ?? null)}
                                />
                            </div>
                        </Field>
                    </div>
                </FormSection>

                <Notice>
                    <Warehouse className="mr-1 inline size-3.5" aria-hidden="true" /> One catalog definition is created. No stock or physical serial records are created until receiving.
                </Notice>
            </FormPage>
        </AccessShell>
    );
}
