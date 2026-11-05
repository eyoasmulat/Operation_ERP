import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Pencil, Plus, Power, Trash2, X } from 'lucide-react';
import { type FormEvent, type ReactNode, useEffect, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
import PageHeader from '../../../components/common/page-header';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '../../../components/shadcn/alert-dialog';
import { Badge } from '../../../components/shadcn/badge';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Switch } from '../../../components/shadcn/switch';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import { useCrmOptions } from '../../../hooks/use-crm-options';
import AppLayout from '../../../layouts/app-layout';
import type { CustomFieldOptionRow, FieldDefinition } from '../../../types/crm';

type Props = {
    definitions: FieldDefinition[];
};

export default function CustomFieldsSettings({ definitions }: Props) {
    const options = useCrmOptions();
    const { props } = usePage<{ auth?: { permissions?: string[] } }>();
    const canManage = (props.auth?.permissions ?? []).includes('crm_settings.manage');

    const [list, setList] = useState<FieldDefinition[]>(definitions);
    const [editingField, setEditingField] = useState<FieldDefinition | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<FieldDefinition | null>(null);

    useEffect(() => {
        setList(definitions);
    }, [definitions]);

    const createForm = useForm({
        entity_type: options.entityTypes[0]?.value ?? 'lead',
        name: '',
        key: '',
        field_type: options.customFieldTypes[0]?.value ?? 'text',
        is_required: false,
        options: [{ label: '', value: '', is_active: true }] as CustomFieldOptionRow[],
    });

    const editForm = useForm({
        name: '',
        is_required: false,
        is_active: true,
        options: [] as CustomFieldOptionRow[],
    });

    const isCreateSelectType = createForm.data.field_type === 'select' || createForm.data.field_type === 'multi_select';

    function handleCreateNameChange(name: string) {
        const autoKey = name.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        const prevAutoKey = createForm.data.name.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
        const shouldUpdateKey = !createForm.data.key || createForm.data.key === prevAutoKey;

        createForm.setData((prev) => ({
            ...prev,
            name,
            key: shouldUpdateKey ? autoKey : prev.key,
        }));
    }

    function submitCreate(event: FormEvent) {
        event.preventDefault();
        createForm.transform((data) => ({
            ...data,
            options: isCreateSelectType
                ? data.options.filter((opt) => (opt.label?.trim() ?? '') !== '' || (opt.value?.trim() ?? '') !== '')
                : [],
        }));
        createForm.post('/crm/settings/custom-fields', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset('name', 'key', 'is_required', 'options');
                createForm.setData('options', [{ label: '', value: '', is_active: true }]);
            },
        });
    }

    function openEdit(field: FieldDefinition) {
        setEditingField(field);
        editForm.setData({
            name: field.name,
            is_required: field.is_required,
            is_active: field.is_active,
            options: (field.options || []).map((opt) => ({
                id: opt.id,
                label: opt.label,
                value: opt.value,
                is_active: opt.is_active ?? true,
                sort_order: opt.sort_order ?? 0,
            })),
        });
    }

    function submitEdit(event: FormEvent) {
        event.preventDefault();
        if (!editingField) return;
        editForm.put(`/crm/settings/custom-fields/${editingField.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingField(null),
        });
    }

    function toggleActive(field: FieldDefinition) {
        router.patch(`/crm/settings/custom-fields/${field.id}/toggle`, {}, { preserveScroll: true });
    }

    function confirmDelete() {
        if (!deleteTarget) return;
        router.delete(`/crm/settings/custom-fields/${deleteTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => setDeleteTarget(null),
        });
    }

    function move(field: FieldDefinition, direction: -1 | 1) {
        const entityFields = list.filter((f) => f.entity_type === field.entity_type);
        const currentIndex = entityFields.findIndex((f) => f.id === field.id);
        const targetIndex = currentIndex + direction;

        if (targetIndex < 0 || targetIndex >= entityFields.length) return;

        const nextEntityFields = [...entityFields];
        [nextEntityFields[currentIndex], nextEntityFields[targetIndex]] = [
            nextEntityFields[targetIndex],
            nextEntityFields[currentIndex],
        ];

        // Reconstruct full list preserving order
        const reorderedIds = nextEntityFields.map((f) => f.id);
        router.patch(
            '/crm/settings/custom-fields/reorder',
            { definition_ids: reorderedIds },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="CRM custom fields" />
            <PageHeader
                breadcrumbs={[{ label: 'CRM', href: '/crm/leads' }, { label: 'CRM Settings', href: '/crm/settings/custom-fields' }, { label: 'Custom Fields' }]}
                title="Custom fields"
                description="Extra fields on leads, contacts, organizations, customers and opportunities."
            />
            <ModuleSubnav
                items={[
                    { label: 'Follow-Up Rules', href: '/crm/settings/follow-ups' },
                    { label: 'Custom Fields', href: '/crm/settings/custom-fields' },
                ]}
            />
            <FlashMessage />

            <div className="space-y-6">
                <section className="overflow-hidden rounded-xl bg-card border border-border">
                    <table className="min-w-full divide-y divide-border text-sm">
                        <thead className="bg-background text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 font-medium">Order</th>
                                <th className="px-4 py-3 font-medium">Entity</th>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">Key</th>
                                <th className="px-4 py-3 font-medium">Type</th>
                                <th className="px-4 py-3 font-medium">Required</th>
                                <th className="px-4 py-3 font-medium">Status</th>
                                {canManage && <th className="px-4 py-3 font-medium text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {list.length === 0 ? (
                                <tr>
                                    <td colSpan={canManage ? 8 : 7} className="px-4 py-6 text-center text-muted-foreground">
                                        No custom fields yet.
                                    </td>
                                </tr>
                            ) : (
                                list.map((definition) => {
                                    const entityFields = list.filter((f) => f.entity_type === definition.entity_type);
                                    const entityIndex = entityFields.findIndex((f) => f.id === definition.id);

                                    return (
                                        <tr key={definition.id} className={!definition.is_active ? 'opacity-60' : undefined}>
                                            <td className="px-4 py-3">
                                                {canManage ? (
                                                    <div className="flex items-center gap-1">
                                                        <button
                                                            type="button"
                                                            disabled={entityIndex === 0}
                                                            className="h-6 w-6 rounded border border-border flex items-center justify-center text-muted-foreground hover:bg-muted disabled:opacity-30"
                                                            onClick={() => move(definition, -1)}
                                                        >
                                                            <ArrowUp className="h-3 w-3" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            disabled={entityIndex === entityFields.length - 1}
                                                            className="h-6 w-6 rounded border border-border flex items-center justify-center text-muted-foreground hover:bg-muted disabled:opacity-30"
                                                            onClick={() => move(definition, 1)}
                                                        >
                                                            <ArrowDown className="h-3 w-3" />
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground">{entityIndex + 1}</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 capitalize font-medium">{definition.entity_type}</td>
                                            <td className="px-4 py-3 text-foreground font-medium">{definition.name}</td>
                                            <td className="px-4 py-3 font-mono text-xs text-muted-foreground">{definition.key}</td>
                                            <td className="px-4 py-3 capitalize">
                                                <div className="flex items-center gap-1.5">
                                                    <span>{definition.field_type}</span>
                                                    {definition.field_type === 'select' && (
                                                        <Badge variant="outline" className="text-[10px] px-1.5 py-0">
                                                            {definition.options?.length ?? 0} options
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">{definition.is_required ? 'Yes' : 'No'}</td>
                                            <td className="px-4 py-3">
                                                <Badge variant={definition.is_active ? 'default' : 'muted'}>
                                                    {definition.is_active ? 'Active' : 'Inactive'}
                                                </Badge>
                                            </td>
                                            {canManage && (
                                                <td className="px-4 py-3 text-right">
                                                    <div className="flex items-center justify-end gap-1">
                                                        <button
                                                            type="button"
                                                            title={definition.is_active ? 'Deactivate' : 'Activate'}
                                                            className="h-7 w-7 rounded border border-border flex items-center justify-center text-muted-foreground hover:bg-muted"
                                                            onClick={() => toggleActive(definition)}
                                                        >
                                                            <Power className={`h-3.5 w-3.5 ${definition.is_active ? 'text-amber-500' : 'text-emerald-500'}`} />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            title="Edit"
                                                            className="h-7 w-7 rounded border border-border flex items-center justify-center text-muted-foreground hover:bg-muted"
                                                            onClick={() => openEdit(definition)}
                                                        >
                                                            <Pencil className="h-3.5 w-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            title="Delete"
                                                            className="h-7 w-7 rounded border border-border flex items-center justify-center text-destructive hover:bg-destructive/10"
                                                            onClick={() => setDeleteTarget(definition)}
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                        </button>
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </section>

                {canManage && (
                    <form onSubmit={submitCreate} className="space-y-4 rounded-2xl border border-border bg-card p-6">
                        <h2 className="text-base font-semibold text-foreground">Add field</h2>
                        <div className="grid gap-4 md:grid-cols-2">
                            <FormField label="Entity" htmlFor="entity_type" required error={createForm.errors.entity_type}>
                                <Select id="entity_type" value={createForm.data.entity_type} onChange={(e) => createForm.setData('entity_type', e.target.value)}>
                                    {options.entityTypes.map((choice) => (
                                        <option key={choice.value} value={choice.value}>
                                            {choice.label}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Type" htmlFor="field_type" required error={createForm.errors.field_type}>
                                <Select id="field_type" value={createForm.data.field_type} onChange={(e) => createForm.setData('field_type', e.target.value)}>
                                    {options.customFieldTypes.map((choice) => (
                                        <option key={choice.value} value={choice.value}>
                                            {choice.label}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Label" htmlFor="name" required error={createForm.errors.name}>
                                <Input id="name" value={createForm.data.name} onChange={(e) => handleCreateNameChange(e.target.value)} />
                            </FormField>
                            <FormField label="Key" htmlFor="key" required error={createForm.errors.key}>
                                <Input id="key" value={createForm.data.key} onChange={(e) => createForm.setData('key', e.target.value)} placeholder="e.g. industry_size" />
                            </FormField>
                        </div>
                        <label className="inline-flex items-center gap-2 text-sm text-foreground">
                            <input type="checkbox" checked={createForm.data.is_required} onChange={(e) => createForm.setData('is_required', e.target.checked)} />
                            Required
                        </label>
                        {isCreateSelectType && (
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <p className="text-sm font-medium text-foreground">Options</p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => createForm.setData('options', [...createForm.data.options, { label: '', value: '', is_active: true }])}
                                    >
                                        <Plus className="h-3.5 w-3.5 mr-1" />
                                        Add option
                                    </Button>
                                </div>
                                {createForm.errors.options && (
                                    <p className="text-xs text-destructive">{createForm.errors.options}</p>
                                )}
                                {createForm.data.options.map((option, index) => {
                                    const labelError = (createForm.errors as Record<string, string>)[`options.${index}.label`];
                                    const valueError = (createForm.errors as Record<string, string>)[`options.${index}.value`];

                                    return (
                                        <div key={index} className="space-y-1">
                                            <div className="flex items-center gap-2">
                                                <Input
                                                    placeholder="Label"
                                                    value={option.label}
                                                    onChange={(e) => {
                                                        const next = [...createForm.data.options];
                                                        next[index] = { ...next[index], label: e.target.value };
                                                        createForm.setData('options', next);
                                                    }}
                                                />
                                                <Input
                                                    placeholder="Value"
                                                    value={option.value}
                                                    onChange={(e) => {
                                                        const next = [...createForm.data.options];
                                                        next[index] = { ...next[index], value: e.target.value };
                                                        createForm.setData('options', next);
                                                    }}
                                                />
                                                {createForm.data.options.length > 1 && (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="shrink-0 text-muted-foreground hover:text-destructive"
                                                        onClick={() => {
                                                            const next = createForm.data.options.filter((_, i) => i !== index);
                                                            createForm.setData('options', next);
                                                        }}
                                                    >
                                                        <X className="h-4 w-4" />
                                                    </Button>
                                                )}
                                            </div>
                                            {(labelError || valueError) && (
                                                <p className="text-xs text-destructive">{labelError || valueError}</p>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                        <div className="flex justify-end">
                            <Button type="submit" loading={createForm.processing}>
                                Create field
                            </Button>
                        </div>
                    </form>
                )}

                {/* Edit Dialog */}
                <Dialog open={editingField !== null} onOpenChange={(open) => !open && setEditingField(null)}>
                    <DialogContent className="sm:max-w-[560px]">
                        <form onSubmit={submitEdit}>
                            <DialogHeader>
                                <DialogTitle>Edit Custom Field: {editingField?.name}</DialogTitle>
                                <DialogDescription>Update field label, validation rules and select options.</DialogDescription>
                            </DialogHeader>

                            <div className="space-y-4 py-4">
                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Field Label</label>
                                    <Input
                                        required
                                        value={editForm.data.name}
                                        onChange={(e) => editForm.setData('name', e.target.value)}
                                    />
                                    {editForm.errors.name && <p className="text-xs text-destructive">{editForm.errors.name}</p>}
                                </div>

                                <div className="flex items-center justify-between rounded-lg border p-3">
                                    <div>
                                        <p className="text-sm font-medium">Required field</p>
                                        <p className="text-xs text-muted-foreground">Require a value when creating or editing records.</p>
                                    </div>
                                    <Switch
                                        checked={editForm.data.is_required}
                                        onCheckedChange={(checked) => editForm.setData('is_required', checked)}
                                    />
                                </div>

                                <div className="flex items-center justify-between rounded-lg border p-3">
                                    <div>
                                        <p className="text-sm font-medium">Active field</p>
                                        <p className="text-xs text-muted-foreground">Inactive fields are hidden from CRM entry forms.</p>
                                    </div>
                                    <Switch
                                        checked={editForm.data.is_active}
                                        onCheckedChange={(checked) => editForm.setData('is_active', checked)}
                                    />
                                </div>

                                {(editingField?.field_type === 'select' || editingField?.field_type === 'multi_select') && (
                                    <div className="space-y-3 pt-2">
                                        <div className="flex items-center justify-between">
                                            <label className="text-sm font-medium">Select Options</label>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => editForm.setData('options', [
                                                    ...editForm.data.options,
                                                    { label: '', value: '', is_active: true, sort_order: editForm.data.options.length },
                                                ])}
                                            >
                                                <Plus className="h-3.5 w-3.5 mr-1" />
                                                Add Option
                                            </Button>
                                        </div>

                                        <div className="space-y-2 max-h-60 overflow-y-auto pr-1">
                                            {editForm.data.options.map((option, index) => (
                                                <div key={index} className="flex items-center gap-2 rounded-md border p-2 bg-muted/20">
                                                    <Input
                                                        placeholder="Label"
                                                        className="flex-1"
                                                        value={option.label}
                                                        onChange={(e) => {
                                                            const next = [...editForm.data.options];
                                                            next[index] = { ...next[index], label: e.target.value };
                                                            editForm.setData('options', next);
                                                        }}
                                                    />
                                                    <Input
                                                        placeholder="Value"
                                                        className="w-32"
                                                        value={option.value}
                                                        onChange={(e) => {
                                                            const next = [...editForm.data.options];
                                                            next[index] = { ...next[index], value: e.target.value };
                                                            editForm.setData('options', next);
                                                        }}
                                                    />
                                                    <div className="flex items-center gap-1.5 px-2">
                                                        <Switch
                                                            checked={option.is_active ?? true}
                                                            title={option.is_active ?? true ? 'Active option' : 'Inactive option'}
                                                            onCheckedChange={(checked) => {
                                                                const next = [...editForm.data.options];
                                                                next[index] = { ...next[index], is_active: checked };
                                                                editForm.setData('options', next);
                                                            }}
                                                        />
                                                    </div>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="shrink-0 text-muted-foreground hover:text-destructive"
                                                        onClick={() => {
                                                            const next = editForm.data.options.filter((_, i) => i !== index);
                                                            editForm.setData('options', next);
                                                        }}
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                    </Button>
                                                </div>
                                            ))}
                                        </div>
                                        {editForm.errors.options && (
                                            <p className="text-xs text-destructive">{editForm.errors.options}</p>
                                        )}
                                    </div>
                                )}
                            </div>

                            <DialogFooter>
                                <Button type="button" variant="outline" onClick={() => setEditingField(null)}>Cancel</Button>
                                <Button type="submit" disabled={editForm.processing}>Save Changes</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Delete Alert Dialog */}
                <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>Delete Custom Field</AlertDialogTitle>
                            <AlertDialogDescription>
                                Are you sure you want to delete "{deleteTarget?.name}"? Fields with existing stored values cannot be deleted and must be deactivated instead.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <AlertDialogAction onClick={confirmDelete} className="bg-destructive hover:bg-destructive/90 text-destructive-foreground">
                                Delete Field
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </div>
        </>
    );
}

CustomFieldsSettings.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
