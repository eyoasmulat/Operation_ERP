
import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Download, Plus, Trash2, X } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '../../../components/shadcn/alert-dialog';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Checkbox } from '../../../components/shadcn/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import { Input } from '../../../components/shadcn/input';
import { Label } from '../../../components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import FormField from '@/components/ui/form-field';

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

type TemplateForm = {
    type: string;
    name: string;
    code: string;
    description: string;
    is_default: boolean;
    steps: TemplateStep[];
};

const ALL = '__all__';
const blankStep = (): TemplateStep => ({ title: '', is_required: true });

const columns: YajraColumn[] = [
    { data: 'name', title: 'Template' },
    { data: 'process', title: 'Process' },
    { data: 'steps_preview', title: 'Steps' },
    { data: 'cases_count', title: 'Used in', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right whitespace-nowrap' },
];

export default function LifecycleTemplatesIndex() {
    const { templates, types } = usePage<PageProps>().props;

    const [process, setProcess] = useState('');
    const [status, setStatus] = useState('');
    const [reloadKey, setReloadKey] = useState(0);
    const [viewing, setViewing] = useState<Template | null>(null);
    const [dialog, setDialog] = useState<{ editing: Template | null } | null>(null);
    const [deactivating, setDeactivating] = useState<{ id: number; name: string } | null>(null);

    const form = useForm<TemplateForm>({
        type: types[0]?.value ?? 'onboarding',
        name: '',
        code: '',
        description: '',
        is_default: false,
        steps: [blankStep()],
    });

    const reload = () => setReloadKey((key) => key + 1);
    const byId = (id: number) => templates.find((template) => template.id === id) ?? null;

    function onAction(action: string, data: DOMStringMap) {
        const id = Number(data.id);

        if (!id) return;

        switch (action) {
            case 'lifecycle-template-view': {
                const template = byId(id);
                if (template) setViewing(template);
                break;
            }

            case 'lifecycle-template-edit': {
                const template = byId(id);
                if (template) openEdit(template);
                break;
            }

            case 'lifecycle-template-deactivate': {
                setDeactivating({ id, name: data.name ?? '' });
                break;
            }

            case 'lifecycle-template-activate': {
                router.post(
                    `/employees/lifecycle-templates/${id}/activate`,
                    {},
                    {
                        preserveScroll: true,
                        onSuccess: reload,
                    },
                );
                break;
            }
        }
    }

    function openNew() {
        form.clearErrors();
        form.setData({
            type: process || (types[0]?.value ?? 'onboarding'),
            name: '',
            code: '',
            description: '',
            is_default: false,
            steps: [blankStep()],
        });
        setDialog({ editing: null });
    }

    function openEdit(template: Template) {
        form.clearErrors();
        form.setData({
            type: template.type,
            name: template.name,
            code: template.code,
            description: template.description ?? '',
            is_default: template.is_default,
            steps: template.steps.length > 0
                ? template.steps.map((step) => ({ ...step }))
                : [blankStep()],
        });
        setDialog({ editing: template });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const editing = dialog?.editing ?? null;
        const done = {
            preserveScroll: true,
            onSuccess: () => {
                setDialog(null);
                reload();
            },
        };

        if (editing === null) {
            form.post('/employees/lifecycle-templates', done);
        } else {
            form.transform((data) => ({
                name: data.name,
                code: data.code,
                description: data.description,
                is_default: data.is_default,
                steps: data.steps,
            }));
            form.put(`/employees/lifecycle-templates/${editing.id}`, done);
        }
    }

    function setStep(index: number, patch: Partial<TemplateStep>) {
        form.setData(
            'steps',
            form.data.steps.map((step, i) =>
                i === index ? { ...step, ...patch } : step,
            ),
        );
    }

    function removeStep(index: number) {
        const next = form.data.steps.filter((_, i) => i !== index);
        form.setData('steps', next.length > 0 ? next : [blankStep()]);
    }

    const errorFor = (key: string) =>
        (form.errors as Record<string, string | undefined>)[key];

    const count = (type: string) =>
        templates.filter((template) => type === '' || template.type === type).length;

    const hasActiveFilters = Boolean(process || status);

    function clearFilters() {
        setProcess('');
        setStatus('');
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>(
            '.dataTables_filter input, input[type="search"]',
        );
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(process ? { type: process } : {}),
            ...(status ? { status } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/employees/lifecycle-templates/export?${params.toString()}`;
    }

    const templateToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <Select value={process || ALL} onValueChange={(value) => setProcess(value === ALL ? '' : value)}>
                <SelectTrigger size="sm" aria-label="Process" className="h-9 w-auto min-w-36 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>Process: All ({count('')})</SelectItem>
                    {types.map((type) => (
                        <SelectItem key={type.value} value={type.value}>
                            {type.label} ({count(type.value)})
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Select value={status || ALL} onValueChange={(value) => setStatus(value === ALL ? '' : value)}>
                <SelectTrigger size="sm" aria-label="Status" className="h-9 w-auto min-w-36 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>Status: All</SelectItem>
                    <SelectItem value="active">Active</SelectItem>
                    <SelectItem value="inactive">Inactive</SelectItem>
                </SelectContent>
            </Select>

            {hasActiveFilters && (
                <Button variant="ghost" size="sm" onClick={clearFilters} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                        <Download className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Export CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Export Excel
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            title="Lifecycle checklists"
            description="Reusable steps for bringing people in and wrapping up their time here. Changing a template does not rewrite open or completed cases."
            actions={
                <Button onClick={openNew}>
                    <Plus /> New template
                </Button>
            }
        >
            <nav aria-label="Breadcrumb" className="-mt-2 flex items-center gap-1.5 text-sm text-muted-foreground">
                <Link href="/employees" className="font-medium hover:text-primary">
                    Employees
                </Link>
                <ChevronRight className="size-4" aria-hidden />
                <span className="font-semibold text-foreground">Lifecycle checklists</span>
            </nav>

            <YajraTable
                ajaxUrl="/employees/lifecycle-templates/data"
                columns={columns}
                order={null}
                variant="table"
                toolbar={templateToolbar}
                pageLength={15}
                params={{ type: process, status }}
                reloadKey={reloadKey}
                onAction={onAction}
                emptyMessage="No templates match. Create the first checklist with New template."
                searchPlaceholder="Search by name, code or description"
            />

            <Dialog open={viewing !== null} onOpenChange={(open) => !open && setViewing(null)}>
                <DialogContent className="flex max-h-[90vh] flex-col gap-0 p-0 sm:max-w-xl">
                    <DialogHeader className="border-b border-border px-7 pt-6 pb-5">
                        <div className="flex flex-wrap items-center gap-3 pr-8">
                            <DialogTitle>{viewing?.name}</DialogTitle>
                            {viewing && (
                                <Badge variant={viewing.is_active ? 'default' : 'muted'}>
                                    {viewing.is_active ? 'Active' : 'Inactive'}
                                </Badge>
                            )}
                            {viewing?.is_default && <Badge variant="accent">Default</Badge>}
                        </div>
                        <DialogDescription>
                            {viewing && `${viewing.type === 'onboarding' ? 'Onboarding' : 'Offboarding'} · ${viewing.steps.length} steps · used in ${viewing.cases_count} ${viewing.cases_count === 1 ? 'case' : 'cases'}`}
                            {viewing?.description ? ` · ${viewing.description}` : ''}
                        </DialogDescription>
                    </DialogHeader>

                    <ol className="flex-1 overflow-y-auto">
                        {viewing?.steps.length === 0 && (
                            <li className="px-7 py-10 text-center text-sm text-muted-foreground">
                                This template has no steps.
                            </li>
                        )}
                        {viewing?.steps.map((step, index) => (
                            <li key={index} className="flex items-center gap-4 border-b border-border px-7 py-3.5 last:border-b-0">
                                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-secondary text-xs font-bold text-primary">
                                    {index + 1}
                                </span>
                                <span className="flex-1 text-sm font-semibold">{step.title}</span>
                                {step.is_required
                                    ? <Badge dot={false}>Required</Badge>
                                    : <span className="text-xs text-muted-foreground">Optional</span>}
                            </li>
                        ))}
                    </ol>

                    <p className="border-t border-border bg-background px-7 py-3 text-xs text-muted-foreground">
                        Required steps must be checked before the process can complete. Optional steps may stay open and remain on the record.
                    </p>

                    <DialogFooter className="border-t border-border px-7 py-4">
                        <Button variant="outline" onClick={() => setViewing(null)}>
                            Close
                        </Button>
                        <Button
                            onClick={() => {
                                const t = viewing;
                                setViewing(null);
                                if (t) openEdit(t);
                            }}
                        >
                            Edit
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={dialog !== null} onOpenChange={(open) => !open && setDialog(null)}>
                <DialogContent className="flex max-h-[90vh] flex-col gap-0 p-0 sm:max-w-2xl">
                    <DialogHeader className="border-b border-border px-7 pt-6 pb-5">
                        <DialogTitle>
                            {dialog?.editing ? `Edit ${dialog.editing.name}` : 'New checklist template'}
                        </DialogTitle>
                        <DialogDescription>
                            Applied when someone starts onboarding or offboarding. Changing it does not rewrite open or completed cases.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
                        <div className="flex-1 space-y-5 overflow-y-auto px-7 py-6">
                            <div className="grid gap-5 sm:grid-cols-2">
                                {dialog?.editing == null && (
                                    <div className="sm:col-span-2">
                                        <FormField
                                            label="Process"
                                            htmlFor="lt_type"
                                            error={errorFor('type')}
                                            required
                                        >
                                            <Select value={form.data.type} onValueChange={(value) => form.setData('type', value)}>
                                                <SelectTrigger id="lt_type">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {types.map((type) => (
                                                        <SelectItem key={type.value} value={type.value}>
                                                            {type.label}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </FormField>
                                    </div>
                                )}

                                <FormField
                                    label="Name"
                                    htmlFor="lt_name"
                                    error={errorFor('name')}
                                    required
                                >
                                    <Input
                                        id="lt_name"
                                        value={form.data.name}
                                        onChange={(event) => form.setData('name', event.target.value)}
                                        aria-invalid={Boolean(errorFor('name'))}
                                    />
                                </FormField>

                                <FormField
                                    label="Code"
                                    htmlFor="lt_code"
                                    error={errorFor('code')}
                                    required
                                >
                                    <Input
                                        id="lt_code"
                                        value={form.data.code}
                                        onChange={(event) => form.setData('code', event.target.value)}
                                        aria-invalid={Boolean(errorFor('code'))}
                                    />
                                    {!errorFor('code') && (
                                        <p className="mt-1.5 text-xs text-muted-foreground">
                                            Letters, digits, dash and underscore.
                                        </p>
                                    )}
                                </FormField>

                                <div className="sm:col-span-2">
                                    <FormField
                                        label="Description"
                                        htmlFor="lt_description"
                                        error={errorFor('description')}
                                    >
                                        <Input
                                            id="lt_description"
                                            value={form.data.description}
                                            onChange={(event) => form.setData('description', event.target.value)}
                                        />
                                    </FormField>
                                </div>

                                <div className="flex items-center gap-2 sm:col-span-2">
                                    <Checkbox
                                        id="lt_default"
                                        checked={form.data.is_default}
                                        onCheckedChange={(checked) => form.setData('is_default', checked === true)}
                                    />
                                    <label htmlFor="lt_default" className="text-sm select-none">
                                        Default for this process (used when starting without picking another list)
                                    </label>
                                </div>
                            </div>

                            <div className="border-t border-border pt-5">
                                <div className="mb-3 flex items-center justify-between">
                                    <div>
                                        <p className="text-sm font-semibold">
                                            Steps <span className="ml-1 font-bold text-destructive">*</span>
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Add at least one step. Every step needs a title.
                                        </p>
                                    </div>

                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => form.setData('steps', [...form.data.steps, blankStep()])}
                                    >
                                        <Plus /> Add step
                                    </Button>
                                </div>

                                {errorFor('steps') && (
                                    <p role="alert" className="mb-2 text-sm text-destructive">
                                        {errorFor('steps')}
                                    </p>
                                )}

                                <div className="space-y-3">
                                    {form.data.steps.map((step, index) => (
                                        <div key={index} className="flex items-start gap-3">
                                            <span className="mt-2.5 grid size-6 shrink-0 place-items-center rounded-full bg-secondary text-xs font-bold text-primary">
                                                {index + 1}
                                            </span>

                                            <div className="min-w-0 flex-1">
                                                <FormField
                                                    label={`Step ${index + 1} title`}
                                                    htmlFor={`lt_step_${index}`}
                                                    error={errorFor(`steps.${index}.title`)}
                                                    required
                                                >
                                                    <Input
                                                        id={`lt_step_${index}`}
                                                        placeholder="What needs to happen?"
                                                        value={step.title}
                                                        onChange={(event) => setStep(index, { title: event.target.value })}
                                                        aria-invalid={Boolean(errorFor(`steps.${index}.title`))}
                                                    />
                                                </FormField>
                                            </div>

                                            <div className="mt-8 flex items-center gap-2">
                                                <Checkbox
                                                    id={`lt_req_${index}`}
                                                    checked={step.is_required}
                                                    onCheckedChange={(checked) => setStep(index, { is_required: checked === true })}
                                                />
                                                <label htmlFor={`lt_req_${index}`} className="text-sm select-none">
                                                    Required
                                                </label>
                                            </div>

                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="mt-6 size-10 text-muted-foreground"
                                                onClick={() => removeStep(index)}
                                                aria-label={`Remove step ${index + 1}`}
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>

                        <DialogFooter className="border-t border-border px-7 py-4">
                            <Button type="button" variant="outline" onClick={() => setDialog(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? 'Saving...' : dialog?.editing ? 'Save template' : 'Create template'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog open={deactivating !== null} onOpenChange={(open) => !open && setDeactivating(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Deactivate {deactivating?.name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            It can no longer be selected when starting a process. Existing cases are unchanged, and you can activate it again at any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (deactivating) {
                                    router.post(
                                        `/employees/lifecycle-templates/${deactivating.id}/deactivate`,
                                        {},
                                        {
                                            preserveScroll: true,
                                            onSuccess: reload,
                                        },
                                    );
                                }
                                setDeactivating(null);
                            }}
                        >
                            Deactivate
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
