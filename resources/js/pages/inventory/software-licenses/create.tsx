import { type FormEvent, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Calendar, FileText, Key, Package, Upload, X } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';

export default function CreateSoftwareLicense() {
    const [form, setForm] = useState({
        name: '',
        vendor: '',
        version: '',
        license_type: 'perpetual',
        purchased_seats: '1',
        purchase_date: '',
        purchase_cost: '',
        expiry_date: '',
        renewal_date: '',
        renewal_cost: '',
        license_key: '',
        notes: '',
    });
    const [documentFile, setDocumentFile] = useState<File | null>(null);
    const documentRef = useRef<HTMLInputElement>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [showLicenseKey, setShowLicenseKey] = useState(false);

    const isSubscription = form.license_type === 'subscription';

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

        data.append('name', form.name);
        if (form.vendor) data.append('vendor', form.vendor);
        if (form.version) data.append('version', form.version);
        data.append('license_type', form.license_type);
        data.append('purchased_seats', form.purchased_seats);
        if (form.purchase_date) data.append('purchase_date', form.purchase_date);
        if (form.purchase_cost) data.append('purchase_cost', form.purchase_cost);
        if (form.expiry_date) data.append('expiry_date', form.expiry_date);
        if (form.renewal_date) data.append('renewal_date', form.renewal_date);
        if (form.renewal_cost) data.append('renewal_cost', form.renewal_cost);
        if (form.license_key) data.append('license_key', form.license_key);
        if (form.notes) data.append('notes', form.notes);
        if (documentFile) data.append('document', documentFile);

        fetch('/inventory/software-licenses', {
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
                router.visit('/inventory/software-licenses');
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
        <AccessShell title="Add Software License" hideHeader>
            <Head title="Add Software License — Inventory" />
            <FormPage
                breadcrumbs={[
                    { label: 'Inventory' },
                    { label: 'Software Licenses', href: '/inventory/software-licenses' },
                    { label: 'Add License' },
                ]}
                title="Add Software License"
                description="Register a new software license. Track its seats, expiry, and cost for effective license management."
                onSubmit={handleSubmit}
                errors={errors}
                cancelHref="/inventory/software-licenses"
                submitLabel={processing ? 'Saving…' : 'Create License'}
                processing={processing}
            >
                {/* ── 01 · Identity ── */}
                <FormSection
                    title="License identity"
                    description="Name the software, vendor, version and license type."
                    icon={<Package className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Software name" htmlFor="name" error={errors.name} required>
                            <input
                                id="name"
                                type="text"
                                className={inputClass}
                                placeholder="e.g. Microsoft Office 365"
                                value={form.name}
                                onChange={(e) => setForm((prev) => ({ ...prev, name: e.target.value }))}
                            />
                        </Field>

                        <Field label="Vendor" htmlFor="vendor" error={errors.vendor} hint="Company that sells or provides the license.">
                            <input
                                id="vendor"
                                type="text"
                                className={inputClass}
                                placeholder="e.g. Microsoft"
                                value={form.vendor}
                                onChange={(e) => setForm((prev) => ({ ...prev, vendor: e.target.value }))}
                            />
                        </Field>

                        <Field label="Version" htmlFor="version" error={errors.version}>
                            <input
                                id="version"
                                type="text"
                                className={inputClass}
                                placeholder="e.g. 2024, v10.2"
                                value={form.version}
                                onChange={(e) => setForm((prev) => ({ ...prev, version: e.target.value }))}
                            />
                        </Field>

                        <Field label="License type" htmlFor="license_type" error={errors.license_type} required>
                            <select
                                id="license_type"
                                className={selectClass}
                                value={form.license_type}
                                onChange={(e) => setForm((prev) => ({ ...prev, license_type: e.target.value }))}
                            >
                                <option value="perpetual">Perpetual</option>
                                <option value="subscription">Subscription</option>
                                <option value="concurrent">Concurrent</option>
                                <option value="named_user">Named User</option>
                                <option value="device">Device</option>
                            </select>
                        </Field>

                        <Field label="Number of seats" htmlFor="purchased_seats" error={errors.purchased_seats} required hint="Total purchased seats or licences.">
                            <input
                                id="purchased_seats"
                                type="number"
                                min="1"
                                className={inputClass}
                                placeholder="1"
                                value={form.purchased_seats}
                                onChange={(e) => setForm((prev) => ({ ...prev, purchased_seats: e.target.value }))}
                            />
                        </Field>
                    </div>
                </FormSection>

                {/* ── 02 · Dates & Cost ── */}
                <FormSection
                    title="Dates and cost"
                    description="Purchase and expiry dates, plus optional renewal information."
                    icon={<Calendar className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Purchase date" htmlFor="purchase_date" error={errors.purchase_date}>
                            <input
                                id="purchase_date"
                                type="date"
                                className={inputClass}
                                value={form.purchase_date}
                                onChange={(e) => setForm((prev) => ({ ...prev, purchase_date: e.target.value }))}
                            />
                        </Field>

                        <Field label="Purchase cost" htmlFor="purchase_cost" error={errors.purchase_cost}>
                            <input
                                id="purchase_cost"
                                type="number"
                                min="0"
                                step="0.01"
                                className={inputClass}
                                placeholder="0.00"
                                value={form.purchase_cost}
                                onChange={(e) => setForm((prev) => ({ ...prev, purchase_cost: e.target.value }))}
                            />
                        </Field>

                        <Field
                            label="Expiry date"
                            htmlFor="expiry_date"
                            error={errors.expiry_date}
                            hint={isSubscription ? 'Required for subscriptions.' : 'Leave blank for perpetual licenses.'}
                        >
                            <input
                                id="expiry_date"
                                type="date"
                                className={inputClass}
                                value={form.expiry_date}
                                onChange={(e) => setForm((prev) => ({ ...prev, expiry_date: e.target.value }))}
                            />
                        </Field>

                        {isSubscription && (
                            <>
                                <Field label="Renewal date" htmlFor="renewal_date" error={errors.renewal_date} hint="When the renewal decision is due.">
                                    <input
                                        id="renewal_date"
                                        type="date"
                                        className={inputClass}
                                        value={form.renewal_date}
                                        onChange={(e) => setForm((prev) => ({ ...prev, renewal_date: e.target.value }))}
                                    />
                                </Field>

                                <Field label="Renewal cost" htmlFor="renewal_cost" error={errors.renewal_cost}>
                                    <input
                                        id="renewal_cost"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        className={inputClass}
                                        placeholder="0.00"
                                        value={form.renewal_cost}
                                        onChange={(e) => setForm((prev) => ({ ...prev, renewal_cost: e.target.value }))}
                                    />
                                </Field>
                            </>
                        )}
                    </div>
                </FormSection>

                {/* ── 03 · License Key & Notes ── */}
                <FormSection
                    title="License key and notes"
                    description="Store the license key securely and add any additional notes."
                    icon={<Key className="size-4" />}
                >
                    <div className="space-y-4">
                        <Field label="License key" htmlFor="license_key" error={errors.license_key} hint="Stored securely. Only users with the view_keys permission can read it.">
                            <div className="relative">
                                <input
                                    id="license_key"
                                    type={showLicenseKey ? 'text' : 'password'}
                                    className={`${inputClass} pr-20`}
                                    placeholder="XXXXX-XXXXX-XXXXX-XXXXX"
                                    value={form.license_key}
                                    onChange={(e) => setForm((prev) => ({ ...prev, license_key: e.target.value }))}
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowLicenseKey((v) => !v)}
                                    className="absolute inset-y-0 right-0 flex items-center px-3 text-xs font-semibold text-muted-foreground hover:text-foreground"
                                >
                                    {showLicenseKey ? 'Hide' : 'Show'}
                                </button>
                            </div>
                        </Field>

                        <Field label="Notes" htmlFor="notes" error={errors.notes}>
                            <textarea
                                id="notes"
                                rows={3}
                                className={textareaClass}
                                placeholder="Any extra notes — usage restrictions, support contact, etc."
                                value={form.notes}
                                onChange={(e) => setForm((prev) => ({ ...prev, notes: e.target.value }))}
                            />
                        </Field>
                    </div>
                </FormSection>

                {/* ── 04 · Document ── */}
                <FormSection
                    title="License document"
                    description="Attach the license certificate or agreement — PDF or Word, up to 10 MB."
                    icon={<FileText className="size-4" />}
                >
                    {documentFile ? (
                        <div className="flex items-center gap-3 rounded-lg border border-border bg-muted/40 px-4 py-3">
                            <FileText className="size-5 shrink-0 text-muted-foreground" />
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
                        <label className="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-border bg-muted/40 px-6 py-10 text-center transition-colors hover:border-primary/50 hover:bg-muted/60">
                            <Upload className="size-7 text-muted-foreground" />
                            <span className="text-sm font-medium text-muted-foreground">Click to upload license document</span>
                            <span className="text-xs text-muted-foreground">PDF or Word, max 10 MB</span>
                            <input
                                ref={documentRef}
                                type="file"
                                accept=".pdf,.doc,.docx"
                                className="sr-only"
                                onChange={handleDocumentChange}
                            />
                        </label>
                    )}
                    {errors.document && <p className="mt-2 text-sm text-destructive">{errors.document}</p>}
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
