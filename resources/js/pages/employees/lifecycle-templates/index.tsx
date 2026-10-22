import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../../components/access/ui';

type TemplateStep = { title: string; is_required: boolean };

type Template = {
    id: number;
    type: 'onboarding' | 'offboarding';
    name: string;
    code: string;
    description: string | null;
    is_active: boolean;
    is_default: boolean;
    cases_count: number;
    steps: TemplateStep[];
};

type PageProps = {
    templates: Template[];
    types: { value: string; label: string }[];
};

type FormData = {
    type: string;
    name: string;
    code: string;
    description: string;
    is_default: boolean;
    steps: TemplateStep[];
};

const blank: FormData = {
    type: 'onboarding',
    name: '',
    code: '',
    description: '',
    is_default: false,
    steps: [{ title: '', is_required: true }],
};

export default function LifecycleTemplatesIndex() {
    const { templates, types } = usePage<PageProps>().props;
    const [editing, setEditing] = useState<Template | null>(null);
    const form = useForm<FormData>(blank);

    function edit(template: Template) {
        setEditing(template);
        form.clearErrors();
        form.setData({
            type: template.type,
            name: template.name,
            code: template.code,
            description: template.description ?? '',
            is_default: template.is_default,
            steps: template.steps.length > 0 ? template.steps.map((s) => ({ ...s })) : [{ title: '', is_required: true }],
        });
    }

    function reset() {
        setEditing(null);
        form.clearErrors();
        form.setData(blank);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (editing === null) {
            form.post('/employees/lifecycle-templates', { preserveScroll: true, onSuccess: reset });
        } else {
            form.transform((data) => ({
                name: data.name,
                code: data.code,
                description: data.description,
                is_default: data.is_default,
                steps: data.steps,
            }));
            form.put(`/employees/lifecycle-templates/${editing.id}`, { preserveScroll: true, onSuccess: reset });
        }
    }

    function setStep(index: number, patch: Partial<TemplateStep>) {
        form.setData(
            'steps',
            form.data.steps.map((step, i) => (i === index ? { ...step, ...patch } : step)),
        );
    }

    function addStep() {
        form.setData('steps', [...form.data.steps, { title: '', is_required: true }]);
    }

    function removeStep(index: number) {
        const next = form.data.steps.filter((_, i) => i !== index);
        form.setData('steps', next.length > 0 ? next : [{ title: '', is_required: true }]);
    }

    return (
        <AccessShell title="Lifecycle checklists">
            <div className="flex flex-wrap items-center gap-4">
                <Link href="/employees" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    Back to employees
                </Link>
            </div>

            <Card
                title={editing === null ? 'New checklist template' : `Edit: ${editing.name}`}
                description="These lists are applied when someone starts onboarding or offboarding. Changing a template does not rewrite open or completed cases."
            >
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {editing === null && (
                            <Field label="Process" htmlFor="type" error={form.errors.type}>
                                <select id="type" className={inputClass} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                                    {types.map((t) => (
                                        <option key={t.value} value={t.value}>
                                            {t.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        )}
                        <Field label="Name" htmlFor="name" error={form.errors.name}>
                            <input id="name" className={inputClass} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        </Field>
                        <Field label="Code" htmlFor="code" error={form.errors.code} hint="Letters, digits, dash and underscore.">
                            <input id="code" className={inputClass} value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} />
                        </Field>
                        <Field label="Description" htmlFor="description" error={form.errors.description}>
                            <input id="description" className={inputClass} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        </Field>
                        <label className="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                            <input type="checkbox" className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" checked={form.data.is_default} onChange={(e) => form.setData('is_default', e.target.checked)} />
                            Default for this process (used when starting without picking another list)
                        </label>
                    </div>

                    <div>
                        <div className="mb-2 flex items-center justify-between">
                            <p className="text-sm font-medium text-slate-800">Steps</p>
                            <button type="button" className={linkButton} onClick={addStep}>
                                Add step
                            </button>
                        </div>
                        {form.errors.steps && <p className="mb-2 text-sm text-red-600">{form.errors.steps}</p>}
                        <div className="space-y-3">
                            {form.data.steps.map((step, index) => (
                                <div key={index} className="grid gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-[1fr_auto_auto]">
                                    <Field label={`Step ${index + 1}`} htmlFor={`step_${index}`} error={form.errors[`steps.${index}.title`]}>
                                        <input
                                            id={`step_${index}`}
                                            className={inputClass}
                                            value={step.title}
                                            onChange={(e) => setStep(index, { title: e.target.value })}
                                        />
                                    </Field>
                                    <label className="flex items-center gap-2 self-end pb-2 text-sm text-slate-700">
                                        <input
                                            type="checkbox"
                                            className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                            checked={step.is_required}
                                            onChange={(e) => setStep(index, { is_required: e.target.checked })}
                                        />
                                        Required
                                    </label>
                                    <button type="button" className={`${dangerButton} self-end`} onClick={() => removeStep(index)}>
                                        Remove
                                    </button>
                                </div>
                            ))}
                        </div>
                        <p className="mt-2 text-xs text-slate-500">Required steps must be checked before the process can complete. Optional steps may stay open and remain on the record.</p>
                    </div>

                    <div className="flex flex-wrap gap-3">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {form.processing ? 'Saving...' : editing === null ? 'Create template' : 'Save template'}
                        </button>
                        {editing !== null && (
                            <button type="button" className={linkButton} onClick={reset}>
                                Cancel edit
                            </button>
                        )}
                    </div>
                </form>
            </Card>

            <Card title="Templates">
                <Table>
                    <thead className="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th className="px-4 py-3 font-medium">Name</th>
                            <th className="px-4 py-3 font-medium">Process</th>
                            <th className="px-4 py-3 font-medium">Steps</th>
                            <th className="px-4 py-3 font-medium">Status</th>
                            <th className="px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {templates.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-4 py-6 text-center text-slate-500">
                                    No templates yet. Create the first checklist above.
                                </td>
                            </tr>
                        )}
                        {templates.map((template) => (
                            <tr key={template.id}>
                                <td className="px-4 py-3">
                                    <div className="font-medium text-slate-900">{template.name}</div>
                                    <div className="font-mono text-xs text-slate-500">{template.code}</div>
                                    {template.description && <p className="mt-1 text-sm text-slate-600">{template.description}</p>}
                                </td>
                                <td className="px-4 py-3 capitalize text-slate-700">{template.type}</td>
                                <td className="px-4 py-3 text-sm text-slate-700">
                                    {template.steps.length} ({template.steps.filter((s) => s.is_required).length} required)
                                    <ul className="mt-1 space-y-0.5 text-xs text-slate-500">
                                        {template.steps.slice(0, 4).map((s, i) => (
                                            <li key={i}>
                                                {s.title}
                                                {!s.is_required && ' (optional)'}
                                            </li>
                                        ))}
                                        {template.steps.length > 4 && <li>+{template.steps.length - 4} more</li>}
                                    </ul>
                                </td>
                                <td className="px-4 py-3">
                                    <div className="flex flex-wrap gap-2">
                                        <Badge tone={template.is_active ? 'green' : 'slate'}>{template.is_active ? 'active' : 'inactive'}</Badge>
                                        {template.is_default && <Badge tone="indigo">default</Badge>}
                                        <span className="text-xs text-slate-500">{template.cases_count} cases</span>
                                    </div>
                                </td>
                                <td className="px-4 py-3 text-right">
                                    <div className="flex flex-wrap justify-end gap-2">
                                        <button type="button" className={linkButton} onClick={() => edit(template)}>
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            className={template.is_active ? dangerButton : primaryButton}
                                            onClick={() =>
                                                router.post(`/employees/lifecycle-templates/${template.id}/${template.is_active ? 'deactivate' : 'activate'}`, {}, { preserveScroll: true })
                                            }
                                        >
                                            {template.is_active ? 'Deactivate' : 'Activate'}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>
            </Card>
        </AccessShell>
    );
}
