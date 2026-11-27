import { type FormEvent, useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Layers, Package, RefreshCw, Server, Upload, X } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';

type Warehouse = { id: number; code: string; name: string };
type WarehouseItem = { id: number; sku: string; name: string; tracking_type: string };

type PageProps = {
    warehouses: Warehouse[];
};

export default function CreateAsset() {
    const { warehouses } = usePage<PageProps>().props;

    // Form state
    const [form, setForm] = useState({
        warehouse_id: '',
        item_id: '',
        brand: '',
        model: '',
        condition: 'new',
        specifications: '',
        notes: '',
        // tracking
        serial_no: '',
        serial_id: '',
        batch_id: '',
        quantity: '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    // Warehouse item lookup
    const [warehouseItems, setWarehouseItems] = useState<WarehouseItem[]>([]);
    const [loadingItems, setLoadingItems] = useState(false);

    // Item tracking details
    const [trackingType, setTrackingType] = useState('');
    const [availableSerials, setAvailableSerials] = useState<Array<{ id: number; serial_no: string }>>([]);
    const [availableBatches, setAvailableBatches] = useState<Array<{ id: number; batch_no: string }>>([]);
    const [loadingDetails, setLoadingDetails] = useState(false);

    // File state
    const [imageFile, setImageFile] = useState<File | null>(null);
    const [imagePreview, setImagePreview] = useState<string | null>(null);
    const [documentFile, setDocumentFile] = useState<File | null>(null);
    const imageRef = useRef<HTMLInputElement>(null);
    const documentRef = useRef<HTMLInputElement>(null);

    // Fetch available items when warehouse changes
    function fetchWarehouseItems(warehouseId: string) {
        if (!warehouseId) {
            setWarehouseItems([]);
            return;
        }
        setLoadingItems(true);
        fetch(`/inventory/assets/available-items?warehouse_id=${warehouseId}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((data) => setWarehouseItems(data.items ?? []))
            .catch(() => setWarehouseItems([]))
            .finally(() => setLoadingItems(false));
    }

    // Fetch tracking details when item changes
    useEffect(() => {
        if (!form.item_id) {
            setTrackingType('');
            return;
        }
        setLoadingDetails(true);
        const qs = form.warehouse_id ? `&warehouse_id=${form.warehouse_id}` : '';
        fetch(`/inventory/assets/item-details?item_id=${form.item_id}${qs}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((data) => {
                setTrackingType(data.tracking_type ?? 'none');
                setAvailableSerials(data.available_serials ?? []);
                setAvailableBatches(data.available_batches ?? []);
                setForm((prev) => ({ ...prev, serial_no: '', serial_id: '', batch_id: '', quantity: '' }));
            })
            .catch(() => setTrackingType(''))
            .finally(() => setLoadingDetails(false));
    }, [form.item_id]);

    function handleImageChange(e: React.ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0] ?? null;
        setImageFile(file);
        if (file) {
            const reader = new FileReader();
            reader.onloadend = () => setImagePreview(reader.result as string);
            reader.readAsDataURL(file);
        } else {
            setImagePreview(null);
        }
    }

    function clearImage() {
        setImageFile(null);
        setImagePreview(null);
        if (imageRef.current) imageRef.current.value = '';
    }

    function handleDocumentChange(e: React.ChangeEvent<HTMLInputElement>) {
        setDocumentFile(e.target.files?.[0] ?? null);
    }

    function clearDocument() {
        setDocumentFile(null);
        if (documentRef.current) documentRef.current.value = '';
    }

    function handleSubmit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        setErrors({});
        setProcessing(true);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        const data = new FormData();

        data.append('item_id', form.item_id);
        data.append('warehouse_id', form.warehouse_id);
        if (form.brand) data.append('brand', form.brand);
        if (form.model) data.append('model', form.model);
        data.append('condition', form.condition);
        if (form.specifications) data.append('specifications', form.specifications);
        if (form.notes) data.append('notes', form.notes);

        if (trackingType === 'serial') {
            if (form.serial_no) data.append('serial_no', form.serial_no);
            if (form.serial_id) data.append('serial_id', form.serial_id);
        } else if (trackingType === 'batch') {
            if (form.batch_id) data.append('batch_id', form.batch_id);
        } else {
            if (form.quantity) data.append('quantity', form.quantity);
        }

        if (imageFile) data.append('image', imageFile);
        if (documentFile) data.append('document', documentFile);

        fetch('/inventory/assets', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: data,
        })
            .then(async (res) => {
                const body = await res.json();
                if (!res.ok) throw body;
                return body;
            })
            .then(() => {
                router.visit('/inventory/assets');
            })
            .catch((err) => {
                if (err?.errors) {
                    setErrors(
                        Object.fromEntries(
                            Object.entries(err.errors as Record<string, string[]>).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)]),
                        ),
                    );
                } else {
                    setErrors({ form: err?.message ?? 'An unexpected error occurred.' });
                }
            })
            .finally(() => setProcessing(false));
    }

    return (
        <AccessShell title="Add Asset" hideHeader>
            <Head title="Add Asset — Inventory" />
            <FormPage
                breadcrumbs={[
                    { label: 'Inventory' },
                    { label: 'Assets', href: '/inventory/assets' },
                    { label: 'Add Asset' },
                ]}
                title="Add Asset"
                description="Register a new physical asset into the inventory system. Select a warehouse, then pick an item with available stock."
                onSubmit={handleSubmit}
                errors={errors}
                cancelHref="/inventory/assets"
                submitLabel={processing ? 'Saving…' : 'Create Asset'}
                processing={processing}
            >
                {/* ── 01 · Location & Item ── */}
                <FormSection
                    title="Warehouse and item"
                    description="Select the warehouse first — only items with available stock in that warehouse will be shown."
                    icon={<Layers className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Warehouse" htmlFor="warehouse_id" error={errors.warehouse_id} required>
                            <select
                                id="warehouse_id"
                                className={selectClass}
                                value={form.warehouse_id}
                                onChange={(e) => {
                                    const val = e.target.value;
                                    setForm((prev) => ({ ...prev, warehouse_id: val, item_id: '' }));
                                    setTrackingType('');
                                    fetchWarehouseItems(val);
                                }}
                            >
                                <option value="">Select warehouse first…</option>
                                {warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {w.name} ({w.code})
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field
                            label="Item"
                            htmlFor="item_id"
                            error={errors.item_id}
                            required
                            hint={
                                !form.warehouse_id
                                    ? 'Select a warehouse first.'
                                    : warehouseItems.length === 0 && !loadingItems
                                      ? 'No items available in this warehouse.'
                                      : undefined
                            }
                        >
                            {loadingItems ? (
                                <div className={`${inputClass} flex items-center gap-2 text-muted-foreground`}>
                                    <RefreshCw className="size-4 animate-spin" />
                                    Loading available items…
                                </div>
                            ) : (
                                <select
                                    id="item_id"
                                    className={selectClass}
                                    value={form.item_id}
                                    disabled={!form.warehouse_id || loadingItems}
                                    onChange={(e) => setForm((prev) => ({ ...prev, item_id: e.target.value }))}
                                >
                                    <option value="">
                                        {!form.warehouse_id
                                            ? 'Select warehouse first…'
                                            : warehouseItems.length === 0
                                              ? 'No items available in this warehouse'
                                              : 'Select an item…'}
                                    </option>
                                    {warehouseItems.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.sku} — {item.name}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </Field>
                    </div>

                    {/* Dynamic tracking fields */}
                    {loadingDetails && (
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <RefreshCw className="size-4 animate-spin" />
                            Loading item details…
                        </div>
                    )}

                    {!loadingDetails && trackingType === 'serial' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="New serial number"
                                htmlFor="serial_no"
                                error={errors.serial_no}
                                hint="Enter a new serial number, or select an existing one below."
                            >
                                <input
                                    id="serial_no"
                                    type="text"
                                    className={inputClass}
                                    placeholder="Enter serial number"
                                    value={form.serial_no}
                                    disabled={!!form.serial_id}
                                    onChange={(e) => setForm((prev) => ({ ...prev, serial_no: e.target.value, serial_id: '' }))}
                                />
                            </Field>

                            <Field label="Or select existing serial" htmlFor="serial_id" error={errors.serial_id}>
                                <select
                                    id="serial_id"
                                    className={selectClass}
                                    value={form.serial_id}
                                    disabled={!!form.serial_no}
                                    onChange={(e) => setForm((prev) => ({ ...prev, serial_id: e.target.value, serial_no: '' }))}
                                >
                                    <option value="">— Select existing —</option>
                                    {availableSerials.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.serial_no}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>
                    )}

                    {!loadingDetails && trackingType === 'batch' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Batch" htmlFor="batch_id" error={errors.batch_id} required>
                                <select
                                    id="batch_id"
                                    className={selectClass}
                                    value={form.batch_id}
                                    onChange={(e) => setForm((prev) => ({ ...prev, batch_id: e.target.value }))}
                                >
                                    <option value="">Select a batch…</option>
                                    {availableBatches.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.batch_no}
                                        </option>
                                    ))}
                                </select>
                                {availableBatches.length === 0 && (
                                    <p className="mt-1 text-xs text-amber-600">No batches available. Create a batch in Batch Management first.</p>
                                )}
                            </Field>
                        </div>
                    )}

                    {!loadingDetails && trackingType !== '' && trackingType !== 'serial' && trackingType !== 'batch' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Quantity" htmlFor="quantity" error={errors.quantity}>
                                <input
                                    id="quantity"
                                    type="number"
                                    min="1"
                                    className={inputClass}
                                    placeholder="e.g. 1"
                                    value={form.quantity}
                                    onChange={(e) => setForm((prev) => ({ ...prev, quantity: e.target.value }))}
                                />
                            </Field>
                        </div>
                    )}
                </FormSection>

                {/* ── 02 · Asset Details ── */}
                <FormSection
                    title="Asset details"
                    description="Brand, model, physical condition and storage location."
                    icon={<Server className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Brand" htmlFor="brand" error={errors.brand} hint="e.g. Dell, HP, Lenovo">
                            <input
                                id="brand"
                                type="text"
                                className={inputClass}
                                placeholder="e.g. Dell"
                                value={form.brand}
                                onChange={(e) => setForm((prev) => ({ ...prev, brand: e.target.value }))}
                            />
                        </Field>

                        <Field label="Model" htmlFor="model" error={errors.model} hint="e.g. ThinkPad X1 Carbon">
                            <input
                                id="model"
                                type="text"
                                className={inputClass}
                                placeholder="e.g. ThinkPad X1 Carbon"
                                value={form.model}
                                onChange={(e) => setForm((prev) => ({ ...prev, model: e.target.value }))}
                            />
                        </Field>

                        <Field label="Condition" htmlFor="condition" error={errors.condition} required>
                            <select
                                id="condition"
                                className={selectClass}
                                value={form.condition}
                                onChange={(e) => setForm((prev) => ({ ...prev, condition: e.target.value }))}
                            >
                                <option value="new">New</option>
                                <option value="good">Good</option>
                                <option value="fair">Fair</option>
                                <option value="damaged">Damaged</option>
                                <option value="unusable">Unusable</option>
                            </select>
                        </Field>
                    </div>

                    <Field label="Specifications" htmlFor="specifications" error={errors.specifications}>
                        <textarea
                            id="specifications"
                            rows={3}
                            className={textareaClass}
                            placeholder="Technical specifications, features, etc."
                            value={form.specifications}
                            onChange={(e) => setForm((prev) => ({ ...prev, specifications: e.target.value }))}
                        />
                    </Field>

                    <Field label="Notes" htmlFor="notes" error={errors.notes}>
                        <textarea
                            id="notes"
                            rows={2}
                            className={textareaClass}
                            placeholder="Additional notes…"
                            value={form.notes}
                            onChange={(e) => setForm((prev) => ({ ...prev, notes: e.target.value }))}
                        />
                    </Field>
                </FormSection>

                {/* ── 03 · Media ── */}
                <FormSection
                    title="Image and document"
                    description="Optionally attach a photo and a supporting document such as a warranty or manual."
                    icon={<Upload className="size-4" />}
                >
                    <div className="grid gap-6 sm:grid-cols-2">
                        {/* Image */}
                        <div className="space-y-3">
                            <p className="text-sm font-semibold text-foreground">Asset image</p>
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
                            {errors.image && <p className="text-sm text-destructive">{errors.image}</p>}
                        </div>

                        {/* Document */}
                        <div className="space-y-3">
                            <p className="text-sm font-semibold text-foreground">Supporting document</p>
                            <p className="text-xs text-muted-foreground">PDF, Word, Excel, CSV or ZIP — max 10 MB.</p>
                            {documentFile ? (
                                <div className="flex items-center gap-3 rounded-lg border border-border bg-muted/40 px-4 py-3">
                                    <Package className="size-5 shrink-0 text-muted-foreground" />
                                    <span className="min-w-0 flex-1 truncate text-sm">{documentFile.name}</span>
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
                            {errors.document && <p className="text-sm text-destructive">{errors.document}</p>}
                        </div>
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
