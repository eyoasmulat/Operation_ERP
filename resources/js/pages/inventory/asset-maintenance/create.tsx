import { type FormEvent, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { ClipboardList, Settings, User } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';

type Asset = { id: number; asset_tag: string };
type Technician = { id: number; name: string };

type PageProps = {
    assets: Asset[];
    technicians: Technician[];
};

export default function CreateAssetMaintenance() {
    const { assets, technicians } = usePage<PageProps>().props;

    const [form, setForm] = useState({
        asset_id: '',
        type: 'corrective',
        problem_description: '',
        technician_id: '',
        external_provider: '',
        cost: '',
        notes: '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    function handleSubmit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        setErrors({});
        setProcessing(true);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

        fetch('/inventory/maintenance', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                asset_id: form.asset_id,
                type: form.type,
                problem_description: form.problem_description,
                technician_id: form.technician_id || null,
                external_provider: form.external_provider || null,
                cost: form.cost || null,
                notes: form.notes || null,
            }),
        })
            .then(async (res) => {
                const body = await res.json();
                if (!res.ok) throw body;
                return body;
            })
            .then(() => {
                router.visit('/inventory/maintenance');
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
        <AccessShell title="New Maintenance Record" hideHeader>
            <Head title="New Maintenance — Inventory" />
            <FormPage
                breadcrumbs={[
                    { label: 'Inventory' },
                    { label: 'Asset Maintenance', href: '/inventory/maintenance' },
                    { label: 'New Maintenance Record' },
                ]}
                title="New Maintenance Record"
                description="Log a maintenance or repair request for an asset. The asset status will be set to Under Maintenance automatically."
                onSubmit={handleSubmit}
                errors={errors}
                cancelHref="/inventory/maintenance"
                submitLabel={processing ? 'Saving…' : 'Create Record'}
                processing={processing}
            >
                {/* ── 01 · Asset & Type ── */}
                <FormSection
                    title="Asset and maintenance type"
                    description="Select the asset and choose the kind of maintenance required."
                    icon={<Settings className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Asset" htmlFor="asset_id" error={errors.asset_id} required>
                            <select
                                id="asset_id"
                                className={selectClass}
                                value={form.asset_id}
                                onChange={(e) => setForm((prev) => ({ ...prev, asset_id: e.target.value }))}
                            >
                                <option value="">Select an asset…</option>
                                {assets.map((a) => (
                                    <option key={a.id} value={a.id}>
                                        {a.asset_tag}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Maintenance type" htmlFor="type" error={errors.type} required>
                            <select
                                id="type"
                                className={selectClass}
                                value={form.type}
                                onChange={(e) => setForm((prev) => ({ ...prev, type: e.target.value }))}
                            >
                                <option value="preventive">Preventive</option>
                                <option value="corrective">Corrective</option>
                                <option value="repair">Repair</option>
                                <option value="inspection">Inspection</option>
                            </select>
                        </Field>
                    </div>

                    <Field label="Problem description" htmlFor="problem_description" error={errors.problem_description} required>
                        <textarea
                            id="problem_description"
                            rows={4}
                            className={textareaClass}
                            placeholder="Describe the problem, fault or reason for maintenance…"
                            value={form.problem_description}
                            onChange={(e) => setForm((prev) => ({ ...prev, problem_description: e.target.value }))}
                        />
                    </Field>
                </FormSection>

                {/* ── 02 · Assignment & Cost ── */}
                <FormSection
                    title="Technician and cost"
                    description="Assign a technician or enter an external service provider. Record the estimated cost if known."
                    icon={<User className="size-4" />}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Assigned technician"
                            htmlFor="technician_id"
                            error={errors.technician_id}
                            hint="Leave blank if handled externally."
                        >
                            <select
                                id="technician_id"
                                className={selectClass}
                                value={form.technician_id}
                                onChange={(e) => setForm((prev) => ({ ...prev, technician_id: e.target.value }))}
                            >
                                <option value="">— Unassigned —</option>
                                {technicians.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field
                            label="External provider"
                            htmlFor="external_provider"
                            error={errors.external_provider}
                            hint="Name of a third-party repair service, if applicable."
                        >
                            <input
                                id="external_provider"
                                type="text"
                                className={inputClass}
                                placeholder="e.g. TechCare Ltd"
                                value={form.external_provider}
                                onChange={(e) => setForm((prev) => ({ ...prev, external_provider: e.target.value }))}
                            />
                        </Field>

                        <Field label="Estimated cost" htmlFor="cost" error={errors.cost} hint="Leave blank if unknown.">
                            <input
                                id="cost"
                                type="number"
                                min="0"
                                step="0.01"
                                className={inputClass}
                                placeholder="0.00"
                                value={form.cost}
                                onChange={(e) => setForm((prev) => ({ ...prev, cost: e.target.value }))}
                            />
                        </Field>
                    </div>
                </FormSection>

                {/* ── 03 · Notes ── */}
                <FormSection
                    title="Additional notes"
                    description="Any extra context, special instructions, or observations."
                    icon={<ClipboardList className="size-4" />}
                >
                    <Field label="Notes" htmlFor="notes" error={errors.notes}>
                        <textarea
                            id="notes"
                            rows={3}
                            className={textareaClass}
                            placeholder="Additional notes, observations or instructions…"
                            value={form.notes}
                            onChange={(e) => setForm((prev) => ({ ...prev, notes: e.target.value }))}
                        />
                    </Field>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
