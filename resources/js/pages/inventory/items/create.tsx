import { type FormEvent, useRef, useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Head } from '@inertiajs/react';
import { Layers, Package, Scale, Tags, Upload, X } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';

type Category = { id: number; name: string; code: string; item_type_id: number | null };
type ItemType = { id: number; name: string; code: string };
type Unit = { id: number; name: string; symbol: string };

type PageProps = {
    categories: Category[];
    itemTypes: ItemType[];
    units: Unit[];
};

type FormData = {
    sku: string;
    name: string;
    category_id: string;
    item_type_id: string;
    unit_id: string;
    tracking_type: string;
    reorder_level: string;
    standard_cost: string;
    description: string;
    image: File | null;
    document: File | null;
};

export default function CreateInventoryItem() {
    const { categories, itemTypes, units } = usePage<PageProps>().props;

    const form = useForm<FormData>({
        sku: '',
        name: '',
        category_id: '',
        item_type_id: '',
        unit_id: '',
        tracking_type: 'none',
        reorder_level: '',
        standard_cost: '',
        description: '',
        image: null,
        document: null,
    });

    const [imagePreview, setImagePreview] = useState<string | null>(null);
    const imageRef = useRef<HTMLInputElement>(null);
    const documentRef = useRef<HTMLInputElement>(null);

    function handleImageChange(e: React.ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0] ?? null;
        form.setData('image', file);
        if (file) {
            const reader = new FileReader();
            reader.onloadend = () => setImagePreview(reader.result as string);
            reader.readAsDataURL(file);
        } else {
            setImagePreview(null);
        }
    }

    function clearImage() {
        form.setData('image', null);
        setImagePreview(null);
        if (imageRef.current) imageRef.current.value = '';
    }

    function handleDocumentChange(e: React.ChangeEvent<HTMLInputElement>) {
        form.setData('document', e.target.files?.[0] ?? null);
    }

    function clearDocument() {
        form.setData('document', null);
        if (documentRef.current) documentRef.current.value = '';
    }

    function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        form.transform((data) => {
            const payload = new FormData();
            (Object.entries(data) as [string, unknown][]).forEach(([key, val]) => {
                if (val === null || val === '') return;
                if (val instanceof File) {
                    payload.append(key, val);
                } else {
                    payload.append(key, String(val));
                }
            });
            return payload as unknown as FormData;
        });
        form.post('/inventory/items', {
            forceFormData: true,
            onSuccess: () => {},
        });
    }

    return (
        <AccessShell title="Add Item" hideHeader>
            <Head title="Add Item — Inventory" />
            <FormPage
                breadcrumbs={[
                    { label: 'Inventory' },
                    { label: 'Items', href: '/inventory/items' },
                    { label: 'Add Item' },
                ]}
                title="Add Item"
                description="Register a new item in the inventory catalog. Set its identity, unit of measure, and tracking mode."
                onSubmit={submit}
                errors={form.errors}
                cancelHref="/inventory/items"
                submitLabel={form.processing ? 'Saving…' : 'Create Item'}
                processing={form.processing}
            >
                {/* ── 01 · Identity ── */}
                <FormSection
                    title="Item identity"
                    description="Name the item and assign it to a category."
                    icon={<Package className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Item name" htmlFor="name" error={form.errors.name} required>
                            <input
                                id="name"
                                type="text"
                                className={inputClass}
                                placeholder="e.g. Office Chair, Laptop Battery"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                            />
                        </Field>

                        <Field label="SKU" htmlFor="sku" error={form.errors.sku} required hint="Unique stock-keeping identifier.">
                            <input
                                id="sku"
                                type="text"
                                className={inputClass}
                                placeholder="e.g. FURN-001"
                                value={form.data.sku}
                                onChange={(e) => form.setData('sku', e.target.value)}
                            />
                        </Field>

                        <Field label="Category" htmlFor="category_id" error={form.errors.category_id} required>
                            <select
                                id="category_id"
                                className={selectClass}
                                value={form.data.category_id}
                                onChange={(e) => form.setData('category_id', e.target.value)}
                            >
                                <option value="">Select a category…</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Item type" htmlFor="item_type_id" error={form.errors.item_type_id} hint="Optional classification within the category.">
                            <select
                                id="item_type_id"
                                className={selectClass}
                                value={form.data.item_type_id}
                                onChange={(e) => form.setData('item_type_id', e.target.value)}
                            >
                                <option value="">None</option>
                                {itemTypes.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Description" htmlFor="description" error={form.errors.description} hint="Optional. Visible on item detail pages.">
                            <textarea
                                id="description"
                                rows={3}
                                className={textareaClass}
                                placeholder="Describe the item, its purpose or key features…"
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </Field>
                    </div>
                </FormSection>

                {/* ── 02 · Tracking & Stock ── */}
                <FormSection
                    title="Unit, tracking and stock levels"
                    description="Set how this item is measured, how it is tracked, and when to reorder."
                    icon={<Scale className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Unit of measure" htmlFor="unit_id" error={form.errors.unit_id} required>
                            <select
                                id="unit_id"
                                className={selectClass}
                                value={form.data.unit_id}
                                onChange={(e) => form.setData('unit_id', e.target.value)}
                            >
                                <option value="">Select a unit…</option>
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name} ({u.symbol})
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field
                            label="Tracking mode"
                            htmlFor="tracking_type"
                            error={form.errors.tracking_type}
                            required
                            hint="Serial: individual units tracked by serial number. Batch: grouped by batch. Standard: quantity only."
                        >
                            <select
                                id="tracking_type"
                                className={selectClass}
                                value={form.data.tracking_type}
                                onChange={(e) => form.setData('tracking_type', e.target.value)}
                            >
                                <option value="none">Standard (quantity only)</option>
                                <option value="serial">Serial tracking</option>
                                <option value="batch">Batch tracking</option>
                            </select>
                        </Field>

                        <Field label="Reorder level" htmlFor="reorder_level" error={form.errors.reorder_level} hint="Stock quantity that triggers a low-stock alert.">
                            <input
                                id="reorder_level"
                                type="number"
                                min="0"
                                step="0.01"
                                className={inputClass}
                                placeholder="e.g. 10"
                                value={form.data.reorder_level}
                                onChange={(e) => form.setData('reorder_level', e.target.value)}
                            />
                        </Field>

                        <Field label="Standard cost" htmlFor="standard_cost" error={form.errors.standard_cost} hint="Unit cost used for valuation and reporting.">
                            <input
                                id="standard_cost"
                                type="number"
                                min="0"
                                step="0.01"
                                className={inputClass}
                                placeholder="0.00"
                                value={form.data.standard_cost}
                                onChange={(e) => form.setData('standard_cost', e.target.value)}
                            />
                        </Field>
                    </div>
                </FormSection>

                {/* ── 03 · Media & Documents ── */}
                <FormSection
                    title="Image and document"
                    description="Attach a photo and any supporting document such as a datasheet or specification sheet."
                    icon={<Upload className="size-4" />}
                >
                    <div className="grid gap-6 sm:grid-cols-2">
                        {/* Image */}
                        <div className="space-y-3">
                            <p className="text-sm font-semibold text-foreground">Item image</p>
                            <p className="text-xs text-muted-foreground">JPEG, PNG, WebP or GIF — max 4 MB.</p>
                            {imagePreview ? (
                                <div className="relative inline-block">
                                    <img src={imagePreview} alt="Preview" className="size-28 rounded-lg border border-border object-cover" />
                                    <button
                                        type="button"
                                        onClick={clearImage}
                                        className="absolute -right-2 -top-2 flex size-6 items-center justify-center rounded-full bg-destructive text-white shadow"
                                        aria-label="Remove image"
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                </div>
                            ) : (
                                <label className="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-border bg-muted/40 px-6 py-8 text-center transition-colors hover:border-primary/50 hover:bg-muted/60">
                                    <Upload className="size-7 text-muted-foreground" />
                                    <span className="text-sm font-medium text-muted-foreground">Click to upload image</span>
                                    <input
                                        ref={imageRef}
                                        type="file"
                                        accept="image/jpeg,image/png,image/jpg,image/webp,image/gif"
                                        className="sr-only"
                                        onChange={handleImageChange}
                                    />
                                </label>
                            )}
                            {form.errors.image && <p className="text-sm text-destructive">{form.errors.image}</p>}
                        </div>

                        {/* Document */}
                        <div className="space-y-3">
                            <p className="text-sm font-semibold text-foreground">Supporting document</p>
                            <p className="text-xs text-muted-foreground">PDF, Word, Excel, CSV or ZIP — max 10 MB.</p>
                            {form.data.document ? (
                                <div className="flex items-center gap-3 rounded-lg border border-border bg-muted/40 px-4 py-3">
                                    <Tags className="size-5 shrink-0 text-muted-foreground" />
                                    <span className="min-w-0 flex-1 truncate text-sm">{form.data.document.name}</span>
                                    <button
                                        type="button"
                                        onClick={clearDocument}
                                        className="shrink-0 text-muted-foreground hover:text-destructive"
                                        aria-label="Remove document"
                                    >
                                        <X className="size-4" />
                                    </button>
                                </div>
                            ) : (
                                <label className="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-border bg-muted/40 px-6 py-8 text-center transition-colors hover:border-primary/50 hover:bg-muted/60">
                                    <Upload className="size-7 text-muted-foreground" />
                                    <span className="text-sm font-medium text-muted-foreground">Click to upload document</span>
                                    <input
                                        ref={documentRef}
                                        type="file"
                                        accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.csv,.zip"
                                        className="sr-only"
                                        onChange={handleDocumentChange}
                                    />
                                </label>
                            )}
                            {form.errors.document && <p className="text-sm text-destructive">{form.errors.document}</p>}
                        </div>
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
