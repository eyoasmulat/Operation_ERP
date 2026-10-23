import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';
import { useCrmOptions } from '../../../hooks/use-crm-options';
import type { FieldDefinition } from '../../../types/crm';

type Props = {
    definitions: FieldDefinition[];
};

export default function CustomFieldsSettings({ definitions }: Props) {
    const options = useCrmOptions();
    const { props } = usePage<{ auth?: { permissions?: string[] } }>();
    const canManage = (props.auth?.permissions ?? []).includes('crm_settings.manage');

    const { data, setData, post, processing, errors, reset } = useForm({
        entity_type: options.entityTypes[0]?.value ?? 'lead',
        name: '',
        key: '',
        field_type: options.customFieldTypes[0]?.value ?? 'text',
        is_required: false,
        options: [{ label: '', value: '' }],
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/crm/settings/custom-fields', {
            preserveScroll: true,
            onSuccess: () => reset('name', 'key', 'is_required', 'options'),
        });
    }

    return (
        <>
            <Head title="CRM custom fields" />
            <PageHeader title="Custom fields" description="Extra fields on leads, contacts, organizations, customers and opportunities." />
            <FlashMessage />

            <div className="space-y-6">
                <section className="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <thead className="bg-slate-50 text-left text-slate-600">
                            <tr>
                                <th className="px-4 py-3 font-medium">Entity</th>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">Key</th>
                                <th className="px-4 py-3 font-medium">Type</th>
                                <th className="px-4 py-3 font-medium">Required</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {definitions.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="px-4 py-6 text-slate-500">
                                        No custom fields yet.
                                    </td>
                                </tr>
                            )}
                            {definitions.map((definition) => (
                                <tr key={definition.id}>
                                    <td className="px-4 py-3 capitalize">{definition.entity_type}</td>
                                    <td className="px-4 py-3">{definition.name}</td>
                                    <td className="px-4 py-3 font-mono text-xs text-slate-600">{definition.key}</td>
                                    <td className="px-4 py-3 capitalize">{definition.field_type}</td>
                                    <td className="px-4 py-3">{definition.is_required ? 'Yes' : 'No'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                {canManage && (
                    <form onSubmit={submit} className="space-y-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                        <h2 className="text-base font-semibold text-slate-900">Add field</h2>
                        <div className="grid gap-4 md:grid-cols-2">
                            <FormField label="Entity" htmlFor="entity_type" required error={errors.entity_type}>
                                <Select id="entity_type" value={data.entity_type} onChange={(e) => setData('entity_type', e.target.value)}>
                                    {options.entityTypes.map((choice) => (
                                        <option key={choice.value} value={choice.value}>
                                            {choice.label}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Type" htmlFor="field_type" required error={errors.field_type}>
                                <Select id="field_type" value={data.field_type} onChange={(e) => setData('field_type', e.target.value)}>
                                    {options.customFieldTypes.map((choice) => (
                                        <option key={choice.value} value={choice.value}>
                                            {choice.label}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Label" htmlFor="name" required error={errors.name}>
                                <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                            </FormField>
                            <FormField label="Key" htmlFor="key" required error={errors.key}>
                                <Input id="key" value={data.key} onChange={(e) => setData('key', e.target.value)} placeholder="e.g. industry_size" />
                            </FormField>
                        </div>
                        <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" checked={data.is_required} onChange={(e) => setData('is_required', e.target.checked)} />
                            Required
                        </label>
                        {data.field_type === 'select' && (
                            <div className="space-y-2">
                                <p className="text-sm font-medium text-slate-700">Options</p>
                                {data.options.map((option, index) => (
                                    <div key={index} className="grid gap-2 md:grid-cols-2">
                                        <Input
                                            placeholder="Label"
                                            value={option.label}
                                            onChange={(e) => {
                                                const next = [...data.options];
                                                next[index] = { ...next[index], label: e.target.value };
                                                setData('options', next);
                                            }}
                                        />
                                        <Input
                                            placeholder="Value"
                                            value={option.value}
                                            onChange={(e) => {
                                                const next = [...data.options];
                                                next[index] = { ...next[index], value: e.target.value };
                                                setData('options', next);
                                            }}
                                        />
                                    </div>
                                ))}
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setData('options', [...data.options, { label: '', value: '' }])}
                                >
                                    Add option
                                </Button>
                            </div>
                        )}
                        <div className="flex justify-end">
                            <Button type="submit" loading={processing}>
                                Create field
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </>
    );
}

CustomFieldsSettings.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
