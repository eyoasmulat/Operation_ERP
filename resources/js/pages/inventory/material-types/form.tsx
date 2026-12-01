import { type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type MaterialTypeDetail = {
    id: number;
    name: string;
    description: string;
    is_active: boolean;
} | null;

type PageProps = {
    material_type: MaterialTypeDetail;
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
        <FormPage
            breadcrumbs={[
                { label: 'Inventory', href: '/inventory/items' },
                { label: 'Material Types', href: '/inventory/material-types' },
                { label: isEditing ? material_type.name : 'New Material Type' },
            ]}
            title={isEditing ? `Edit ${material_type.name}` : 'New Material Type'}
            description="Material types classify items (e.g. Consumable, Fixed Asset, Spare Part, Raw Material)."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref="/inventory/material-types"
            submitLabel={form.processing ? 'Saving…' : isEditing ? 'Save Changes' : 'Create Material Type'}
            processing={form.processing}
        >
            <FormSection title="Material Type Details">
                <div className="grid gap-4">
                    <FormField label="Material Type Name" required error={form.errors.name}>
                        <Input
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="e.g. Consumable, Fixed Asset, Spare Part"
                        />
                    </FormField>

                    <FormField label="Description" error={form.errors.description}>
                        <Textarea
                            rows={3}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            placeholder="Optional description..."
                        />
                    </FormField>

                    <label className="flex items-center gap-2 text-sm text-foreground">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(checked) => form.setData('is_active', Boolean(checked))}
                        />
                        Active
                    </label>
                </div>
            </FormSection>
        </FormPage>
    );
}
