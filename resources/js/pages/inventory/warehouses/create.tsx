import type { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { MapPin, ShieldCheck, UserRound, Warehouse } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Notice } from '@/components/inventory/ui';

type Manager = {
    id: number;
    name: string;
};

type PageProps = {
    managers: Manager[];
};

type FormData = {
    code: string;
    name: string;
    location: string;
    manager_id: string;
    description: string;
    is_active: boolean;
    allow_negative_stock: boolean;
};

export default function WarehouseCreate() {
    const { managers } = usePage<PageProps>().props;

    const form = useForm<FormData>({
        code: '',
        name: '',
        location: '',
        manager_id: '',
        description: '',
        is_active: true,
        allow_negative_stock: false,
    });

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post('/inventory/warehouses');
    }

    return (
        <AccessShell title="New warehouse" hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Inventory' }, { label: 'Warehouses', href: '/inventory/warehouses' }, { label: 'New warehouse' }]}
                title="Create Warehouse"
                description="Add a storage location, assign its manager, and set the stock policy used by inventory movements."
                onSubmit={submit}
                errors={form.errors}
                cancelHref="/inventory/warehouses"
                submitLabel={form.processing ? 'Creating…' : 'Create warehouse'}
                processing={form.processing}
            >
                <Notice>
                    Warehouse codes are permanent identifiers. Use lowercase letters, numbers and hyphens only.
                </Notice>

                <FormSection title="Warehouse identity" description="How this warehouse appears across inventory records and transfers." icon={<Warehouse className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Code" htmlFor="code" required error={form.errors.code} hint="e.g. MAIN-WH">
                            <input
                                id="code"
                                className={inputClass}
                                value={form.data.code}
                                onChange={(event) => form.setData('code', event.target.value)}
                                placeholder="MAIN-WH"
                            />
                        </Field>

                        <Field label="Name" htmlFor="name" required error={form.errors.name}>
                            <input
                                id="name"
                                className={inputClass}
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                                placeholder="Main Warehouse"
                            />
                        </Field>
                    </div>

                    <Field label="Location" htmlFor="location" required error={form.errors.location}>
                        <input
                            id="location"
                            className={inputClass}
                            value={form.data.location}
                            onChange={(event) => form.setData('location', event.target.value)}
                            placeholder="Building, floor, room or address"
                        />
                    </Field>

                    <Field label="Description" htmlFor="description" error={form.errors.description}>
                        <textarea
                            id="description"
                            rows={3}
                            className={textareaClass}
                            value={form.data.description}
                            onChange={(event) => form.setData('description', event.target.value)}
                            placeholder="Optional operating notes…"
                        />
                    </Field>
                </FormSection>

                <FormSection title="Management and policy" description="Accountability and stock movement rules for this warehouse." icon={<UserRound className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Manager" htmlFor="manager_id" error={form.errors.manager_id}>
                            <select
                                id="manager_id"
                                className={selectClass}
                                value={form.data.manager_id}
                                onChange={(event) => form.setData('manager_id', event.target.value)}
                            >
                                <option value="">No manager assigned</option>
                                {managers.map((manager) => (
                                    <option key={manager.id} value={manager.id}>
                                        {manager.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <div className="space-y-3 rounded-xl border border-border bg-muted/30 p-4">
                            <p className="flex items-center gap-2 text-sm font-semibold">
                                <ShieldCheck className="size-4 text-primary" aria-hidden="true" /> Stock policy
                            </p>

                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_active}
                                    onChange={(event) => form.setData('is_active', event.target.checked)}
                                    className="mt-1"
                                />
                                <span>
                                    <strong className="font-semibold">Active</strong>
                                    <span className="block text-xs text-muted-foreground">Available for new items, requests and transfers.</span>
                                </span>
                            </label>

                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.allow_negative_stock}
                                    onChange={(event) => form.setData('allow_negative_stock', event.target.checked)}
                                    className="mt-1"
                                />
                                <span>
                                    <strong className="font-semibold">Allow negative stock</strong>
                                    <span className="block text-xs text-muted-foreground">Permit issues when physical stock is insufficient. Use with care.</span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <p className="flex items-center gap-2 text-xs text-muted-foreground">
                        <MapPin className="size-3.5" aria-hidden="true" /> Warehouse selection is available in every stock movement form.
                    </p>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
