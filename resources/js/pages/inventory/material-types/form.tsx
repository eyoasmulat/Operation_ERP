import type { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '@/components/access/access-shell';
import { Field, inputClass, textareaClass } from '@/components/access/ui';
import FormPage from '@/components/common/form-page';

type MaterialTypeDetail = {
    id: number;
    name: string;
    description: string;
    is_active: boolean;
};

type PageProps = {
    material_type: MaterialTypeDetail | null;
};

export default function InventoryMaterialTypesForm() {
    const { material_type } = usePage<PageProps>().props;
    const isEditing = material_type !== null;

    const form = useForm({
        name: material_type?.name ?? '',
        description: material_type?.description ?? '',
        is_active: material_type?.is_active ?? true,
    });

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        if (isEditing && material_type) {
            form.put(`/inventory/material-types/${material_type.id}`);
        } else {
            form.post('/inventory/material-types');
        }
    }

    return (
        <AccessShell title={isEditing ? 'Edit Material Type' : 'New Material Type'} hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Inventory', href: '/inventory/items' },
                    { label: 'Material Types', href: '/inventory/material-types' },
                    { label: isEditing ? material_type!.name : 'New Material Type' },
                ]}
                title={isEditing ? `Edit ${material_type!.name}` : 'New Material Type'}
                description="Material types classify items (e.g., Consumable, Fixed Asset, Spare Part, Raw Material)."
                onSubmit={handleSubmit}
                errors={form.errors}
                cancelHref="/inventory/material-types"
                submitLabel={form.processing ? 'Saving…' : 'Save Material Type'}
                processing={form.processing}
            >
                <div className="space-y-4">
                    <Field label="Name" htmlFor="name" required error={form.errors.name}>
                        <input
                            id="name"
                            type="text"
                            className={inputClass}
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="e.g., Consumable, Fixed Asset, Spare Part"
                            maxLength={100}
                            required
                        />
                    </Field>

                    <Field label="Description" htmlFor="description" error={form.errors.description}>
                        <textarea
                            id="description"
                            rows={3}
                            className={textareaClass}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            placeholder="Optional description of this material type…"
                            maxLength={1000}
                        />
                    </Field>

                    <Field label="Status" htmlFor="is_active">
                        <label className="flex items-center gap-2">
                            <input
                                id="is_active"
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(e) => form.setData('is_active', e.target.checked)}
                                className="size-4 rounded border-input text-primary focus:ring-2 focus:ring-ring focus:ring-offset-2"
                            />
                            <span className="text-sm text-muted-foreground">Active (available for new items)</span>
                        </label>
                    </Field>
                </div>
            </FormPage>
        </AccessShell>
    );
}
