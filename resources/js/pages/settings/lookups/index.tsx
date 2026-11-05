import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowUpDown, Check, Pencil, Plus, Power, Trash2 } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import ModuleSubnav from '../../../components/common/module-subnav';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '../../../components/shadcn/alert-dialog';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import { Switch } from '../../../components/shadcn/switch';
import { Textarea } from '../../../components/shadcn/textarea';
import { cn } from '../../../lib/utils';

type LookupItem = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    color: string;
    position: number;
    is_active: boolean;
    is_terminal: boolean;
    is_converted: boolean;
    requires_due_date: boolean;
    requires_start_end: boolean;
    counts_as_lead_response: boolean;
};

type LookupTypeMeta = {
    label: string;
    group: string;
    has_behavioral_flags: boolean;
    flags?: string[];
};

type ModuleContext = {
    module: string;
    entity: string;
    title: string;
    nav: { label: string; href: string; exact?: boolean }[];
    breadcrumbs: { label: string; href?: string }[];
    description: string;
};

type Props = {
    type: string;
    typeMeta: LookupTypeMeta;
    moduleContext?: ModuleContext | null;
    types: { key: string; label: string; group: string }[];
    items: LookupItem[];
    colorPalette: Record<string, { hex: string; label: string }>;
};

// AIT Pure UI — Soft-tinted semantic badges (10–12% opacity, 1px subtle border, deep readable ink)
const badgeClasses: Record<string, string> = {
    slate: 'bg-[#EEF3FA] text-[#5B6B86] border border-[#D5DEEC]',
    blue: 'bg-[#E8F1FF] text-[#003F94] border border-[#C9DAF4]',
    emerald: 'bg-[#ECFDF3] text-[#067647] border border-[#ABEFC6]',
    amber: 'bg-[#FFF1CF] text-[#6B4200] border border-[#FDE68A]',
    rose: 'bg-[#FEF3F2] text-[#B42318] border border-[#FECDCA]',
    indigo: 'bg-[#E8F1FF] text-[#003F94] border border-[#C9DAF4]',
    purple: 'bg-[#E8F1FF] text-[#003F94] border border-[#C9DAF4]',
    cyan: 'bg-[#E8F1FF] text-[#003F94] border border-[#C9DAF4]',
    orange: 'bg-[#FFF1CF] text-[#6B4200] border border-[#FDE68A]',
    teal: 'bg-[#ECFDF3] text-[#067647] border border-[#ABEFC6]',
};

export default function LookupIndex() {
    const { type, typeMeta, moduleContext, types, items, colorPalette } = usePage<Props>().props;
    const [createOpen, setCreateOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<LookupItem | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<LookupItem | null>(null);

    const form = useForm({
        name: '',
        code: '',
        description: '',
        color: 'slate',
        is_terminal: false,
        is_converted: false,
        requires_due_date: false,
        requires_start_end: false,
        counts_as_lead_response: false,
    });

    const editForm = useForm({
        name: '',
        description: '',
        color: 'slate',
        is_terminal: false,
        is_converted: false,
        requires_due_date: false,
        requires_start_end: false,
        counts_as_lead_response: false,
    });

    function openCreate() {
        form.reset();
        form.clearErrors();
        setCreateOpen(true);
    }

    function openEdit(item: LookupItem) {
        editForm.setData({
            name: item.name,
            description: item.description ?? '',
            color: item.color,
            is_terminal: item.is_terminal,
            is_converted: item.is_converted,
            requires_due_date: item.requires_due_date,
            requires_start_end: item.requires_start_end,
            counts_as_lead_response: item.counts_as_lead_response,
        });
        editForm.clearErrors();
        setEditingItem(item);
    }

    function submitCreate(e: FormEvent) {
        e.preventDefault();
        form.post(`/settings/lookups/${type}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setCreateOpen(false);
            },
        });
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        if (!editingItem) return;
        editForm.patch(`/settings/lookups/${type}/${editingItem.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditingItem(null);
            },
        });
    }

    function toggleActive(item: LookupItem) {
        router.patch(`/settings/lookups/${type}/${item.id}/toggle`, {}, {
            preserveScroll: true,
        });
    }

    const availableColors = Object.entries(colorPalette);

    const pageTitle = moduleContext?.title ?? typeMeta.label;
    const pageDescription = moduleContext?.description ?? 'Manage options, palettes and behavioral flags for CRM dropdowns and status values.';
    const breadcrumbs = moduleContext?.breadcrumbs ?? [{ label: 'Settings' }, { label: 'Lookups' }, { label: typeMeta.label }];

    return (
        <AccessShell
            title={pageTitle}
            description={pageDescription}
            breadcrumbs={breadcrumbs}
            actions={
                <Button onClick={openCreate} className="bg-[#0057C6] hover:bg-[#004AAD] text-white rounded-[10px]">
                    <Plus className="size-4 mr-1.5" /> Add {typeMeta.label.replace(/s$/, '')}
                </Button>
            }
        >
            {/* Module Sub-Navigation: either module-owned or legacy global tab strip */}
            {moduleContext ? (
                <ModuleSubnav items={moduleContext.nav} />
            ) : (
                <nav className="no-scrollbar flex gap-4 overflow-x-auto border-b border-[#E3E9F3] pb-1" aria-label="Lookup types">
                    {types.map((t) => (
                        <Link
                            key={t.key}
                            href={`/settings/lookups/${t.key}`}
                            aria-current={t.key === type ? 'page' : undefined}
                            className={cn(
                                '-mb-px inline-flex h-11 shrink-0 items-center border-b-2 text-sm font-medium whitespace-nowrap transition-colors px-1',
                                t.key === type ? 'border-[#0057C6] font-semibold text-[#0057C6]' : 'border-transparent text-[#5B6B86] hover:text-[#0A1F44]'
                            )}
                        >
                            {t.label}
                        </Link>
                    ))}
                </nav>
            )}

            {/* Lookups Table */}
            <section className="overflow-hidden rounded-2xl border border-[#E3E9F3] bg-card mt-6">
                <div className="p-6 pb-4">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h2 className="text-base font-semibold tracking-tight text-[#0A1F44]">{typeMeta.label}</h2>
                            <p className="mt-1 text-sm text-[#5B6B86]">
                                Active machine keys and display names used across Operation ERP.
                            </p>
                        </div>
                        <Badge variant="muted" className="rounded-md border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86] px-2.5 py-0.5 text-xs font-medium">
                            {items.length} items
                        </Badge>
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[50rem] border-collapse text-left text-sm">
                        <thead>
                            <tr className="border-y border-[#E3E9F3] bg-[#F5F8FD] text-[11px] font-semibold tracking-[0.08em] text-[#5B6B86] uppercase">
                                <th className="px-6 py-3">Code / Name</th>
                                <th className="px-4 py-3">Color tone</th>
                                {typeMeta.has_behavioral_flags && <th className="px-4 py-3">Behavioral flags</th>}
                                <th className="px-4 py-3">Status</th>
                                <th className="w-28 px-6 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-[#E3E9F3]/60">
                            {items.length === 0 && (
                                <tr>
                                    <td colSpan={typeMeta.has_behavioral_flags ? 5 : 4} className="px-6 py-10 text-center text-[#5B6B86]">
                                        No items configured for this lookup.
                                    </td>
                                </tr>
                            )}
                            {items.map((item) => (
                                <tr key={item.id} className="hover:bg-[#F8FBFF] transition-colors">
                                    <td className="px-6 py-3.5">
                                        <div className="flex flex-col">
                                            <span className="font-semibold text-[#0A1F44]">{item.name}</span>
                                            <span className="font-mono text-xs text-[#5B6B86]">{item.code}</span>
                                            {item.description && (
                                                <span className="mt-0.5 text-xs text-[#5B6B86] line-clamp-1">{item.description}</span>
                                            )}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3.5">
                                        <span className={cn('inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-xs font-medium', badgeClasses[item.color] || badgeClasses.slate)}>
                                            <span className="size-1.5 rounded-full bg-current opacity-70" />
                                            {item.color}
                                        </span>
                                    </td>
                                    {typeMeta.has_behavioral_flags && (
                                        <td className="px-4 py-3.5">
                                            <div className="flex flex-wrap gap-1.5">
                                                {item.is_terminal && (
                                                    <span className="inline-flex items-center rounded-md border border-[#D5DEEC] bg-[#EEF3FA] px-2 py-0.5 text-xs text-[#5B6B86]">
                                                        Terminal
                                                    </span>
                                                )}
                                                {item.is_converted && (
                                                    <span className="inline-flex items-center rounded-md border border-[#C9DAF4] bg-[#E8F1FF] px-2 py-0.5 text-xs text-[#003F94]">
                                                        Converted
                                                    </span>
                                                )}
                                                {item.requires_due_date && (
                                                    <span className="inline-flex items-center rounded-md border border-[#FDE68A] bg-[#FFF1CF] px-2 py-0.5 text-xs text-[#6B4200]">
                                                        Requires Due Date
                                                    </span>
                                                )}
                                                {item.requires_start_end && (
                                                    <span className="inline-flex items-center rounded-md border border-[#C9DAF4] bg-[#E8F1FF] px-2 py-0.5 text-xs text-[#003F94]">
                                                        Requires Start/End
                                                    </span>
                                                )}
                                                {item.counts_as_lead_response && (
                                                    <span className="inline-flex items-center rounded-md border border-[#ABEFC6] bg-[#ECFDF3] px-2 py-0.5 text-xs text-[#067647]">
                                                        Lead Response
                                                    </span>
                                                )}
                                                {!item.is_terminal && !item.is_converted && !item.requires_due_date && !item.requires_start_end && !item.counts_as_lead_response && (
                                                    <span className="text-xs text-[#5B6B86]">—</span>
                                                )}
                                            </div>
                                        </td>
                                    )}
                                    <td className="px-4 py-3.5">
                                        <span className={cn('inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium border', item.is_active ? 'border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]' : 'border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]')}>
                                            {item.is_active ? 'Active' : 'Inactive'}
                                        </span>
                                    </td>
                                    <td className="px-6 py-3.5 text-right">
                                        <div className="flex items-center justify-end gap-1.5">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => openEdit(item)}
                                                className="h-8 w-8 p-0 text-[#5B6B86] hover:text-[#0A1F44] hover:bg-[#EEF3FA] rounded-[8px]"
                                                title="Edit"
                                            >
                                                <Pencil className="size-3.5" />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => toggleActive(item)}
                                                className={cn('h-8 w-8 p-0 hover:bg-[#EEF3FA] rounded-[8px]', item.is_active ? 'text-[#067647]' : 'text-[#5B6B86]')}
                                                title={item.is_active ? 'Deactivate' : 'Activate'}
                                            >
                                                <Power className="size-3.5" />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setDeleteTarget(item)}
                                                className="h-8 w-8 p-0 text-[#B42318] hover:text-[#B42318] hover:bg-[#FEF3F2] rounded-[8px]"
                                                title="Delete"
                                            >
                                                <Trash2 className="size-3.5" />
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* Create Dialog */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-md rounded-2xl border border-[#E3E9F3] bg-white">
                    <DialogHeader>
                        <DialogTitle className="text-base font-semibold text-[#0A1F44]">Add {typeMeta.label.replace(/s$/, '')}</DialogTitle>
                        <DialogDescription className="text-xs text-[#5B6B86]">
                            Create a new lookup option. Machine key and color are automatically generated if left blank.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitCreate} className="space-y-4">
                        <div className="space-y-3">
                            <div>
                                <label className="text-xs font-medium text-[#0A1F44]">Display Name *</label>
                                <Input
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="e.g. Inbound Marketing"
                                    className="mt-1 rounded-[10px] border-[#D5DEEC] focus:border-[#0057C6]"
                                    required
                                />
                                {form.errors.name && <p className="mt-1 text-xs text-[#B42318]">{form.errors.name}</p>}
                            </div>

                            <div>
                                <label className="text-xs font-medium text-[#0A1F44]">Machine Key (optional)</label>
                                <Input
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    placeholder="auto-generated from name if blank"
                                    className="mt-1 rounded-[10px] border-[#D5DEEC] focus:border-[#0057C6]"
                                />
                                {form.errors.code && <p className="mt-1 text-xs text-[#B42318]">{form.errors.code}</p>}
                            </div>

                            <div>
                                <label className="text-xs font-medium text-[#0A1F44]">Color Tone</label>
                                <Select value={form.data.color} onValueChange={(val) => form.setData('color', val)}>
                                    <SelectTrigger className="mt-1 rounded-[10px] border-[#D5DEEC]">
                                        <SelectValue placeholder="Select color" />
                                    </SelectTrigger>
                                    <SelectContent className="rounded-xl border border-[#E3E9F3]">
                                        {availableColors.map(([colorKey, colorMeta]) => (
                                            <SelectItem key={colorKey} value={colorKey}>
                                                <div className="flex items-center gap-2">
                                                    <span className="size-2.5 rounded-full" style={{ backgroundColor: colorMeta.hex }} />
                                                    <span>{colorMeta.label}</span>
                                                </div>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div>
                                <label className="text-xs font-medium text-[#0A1F44]">Description (optional)</label>
                                <Textarea
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    placeholder="Brief usage description..."
                                    className="mt-1 rounded-[10px] border-[#D5DEEC] focus:border-[#0057C6]"
                                    rows={2}
                                />
                            </div>

                            {typeMeta.has_behavioral_flags && (
                                <div className="space-y-2 rounded-xl border border-[#E3E9F3] bg-[#F5F8FD] p-3">
                                    <h4 className="text-xs font-semibold text-[#0A1F44]">Behavioral Flags</h4>
                                    {(!typeMeta.flags || typeMeta.flags.includes('is_terminal')) && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Is terminal (closed/finished)</span>
                                            <Switch checked={form.data.is_terminal} onCheckedChange={(val) => form.setData('is_terminal', val)} />
                                        </div>
                                    )}
                                    {typeMeta.flags?.includes('is_converted') && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Is converted state</span>
                                            <Switch checked={form.data.is_converted} onCheckedChange={(val) => form.setData('is_converted', val)} />
                                        </div>
                                    )}
                                    {typeMeta.flags?.includes('requires_due_date') && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Requires due date</span>
                                            <Switch checked={form.data.requires_due_date} onCheckedChange={(val) => form.setData('requires_due_date', val)} />
                                        </div>
                                    )}
                                    {typeMeta.flags?.includes('requires_start_end') && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Requires start and end times</span>
                                            <Switch checked={form.data.requires_start_end} onCheckedChange={(val) => form.setData('requires_start_end', val)} />
                                        </div>
                                    )}
                                    {typeMeta.flags?.includes('counts_as_lead_response') && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Counts as human lead response</span>
                                            <Switch checked={form.data.counts_as_lead_response} onCheckedChange={(val) => form.setData('counts_as_lead_response', val)} />
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0">
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)} className="rounded-[10px] border-[#D5DEEC]">
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing} className="rounded-[10px] bg-[#0057C6] hover:bg-[#004AAD] text-white">
                                Create option
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Dialog */}
            <Dialog open={editingItem !== null} onOpenChange={(open) => !open && setEditingItem(null)}>
                <DialogContent className="sm:max-w-md rounded-2xl border border-[#E3E9F3] bg-white">
                    <DialogHeader>
                        <DialogTitle className="text-base font-semibold text-[#0A1F44]">Edit {editingItem?.name}</DialogTitle>
                        <DialogDescription className="text-xs text-[#5B6B86]">
                            Machine code: <code className="font-mono text-xs text-[#0057C6]">{editingItem?.code}</code>
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="space-y-4">
                        <div className="space-y-3">
                            <div>
                                <label className="text-xs font-medium text-[#0A1F44]">Display Name *</label>
                                <Input
                                    value={editForm.data.name}
                                    onChange={(e) => editForm.setData('name', e.target.value)}
                                    className="mt-1 rounded-[10px] border-[#D5DEEC] focus:border-[#0057C6]"
                                    required
                                />
                                {editForm.errors.name && <p className="mt-1 text-xs text-[#B42318]">{editForm.errors.name}</p>}
                            </div>

                            <div>
                                <label className="text-xs font-medium text-[#0A1F44]">Color Tone</label>
                                <Select value={editForm.data.color} onValueChange={(val) => editForm.setData('color', val)}>
                                    <SelectTrigger className="mt-1 rounded-[10px] border-[#D5DEEC]">
                                        <SelectValue placeholder="Select color" />
                                    </SelectTrigger>
                                    <SelectContent className="rounded-xl border border-[#E3E9F3]">
                                        {availableColors.map(([colorKey, colorMeta]) => (
                                            <SelectItem key={colorKey} value={colorKey}>
                                                <div className="flex items-center gap-2">
                                                    <span className="size-2.5 rounded-full" style={{ backgroundColor: colorMeta.hex }} />
                                                    <span>{colorMeta.label}</span>
                                                </div>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div>
                                <label className="text-xs font-medium text-[#0A1F44]">Description (optional)</label>
                                <Textarea
                                    value={editForm.data.description}
                                    onChange={(e) => editForm.setData('description', e.target.value)}
                                    placeholder="Brief usage description..."
                                    className="mt-1 rounded-[10px] border-[#D5DEEC] focus:border-[#0057C6]"
                                    rows={2}
                                />
                            </div>

                            {typeMeta.has_behavioral_flags && (
                                <div className="space-y-2 rounded-xl border border-[#E3E9F3] bg-[#F5F8FD] p-3">
                                    <h4 className="text-xs font-semibold text-[#0A1F44]">Behavioral Flags</h4>
                                    {(!typeMeta.flags || typeMeta.flags.includes('is_terminal')) && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Is terminal (closed/finished)</span>
                                            <Switch checked={editForm.data.is_terminal} onCheckedChange={(val) => editForm.setData('is_terminal', val)} />
                                        </div>
                                    )}
                                    {typeMeta.flags?.includes('is_converted') && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Is converted state</span>
                                            <Switch checked={editForm.data.is_converted} onCheckedChange={(val) => editForm.setData('is_converted', val)} />
                                        </div>
                                    )}
                                    {typeMeta.flags?.includes('requires_due_date') && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Requires due date</span>
                                            <Switch checked={editForm.data.requires_due_date} onCheckedChange={(val) => editForm.setData('requires_due_date', val)} />
                                        </div>
                                    )}
                                    {typeMeta.flags?.includes('requires_start_end') && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Requires start and end times</span>
                                            <Switch checked={editForm.data.requires_start_end} onCheckedChange={(val) => editForm.setData('requires_start_end', val)} />
                                        </div>
                                    )}
                                    {typeMeta.flags?.includes('counts_as_lead_response') && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs text-[#33466B]">Counts as human lead response</span>
                                            <Switch checked={editForm.data.counts_as_lead_response} onCheckedChange={(val) => editForm.setData('counts_as_lead_response', val)} />
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0">
                            <Button type="button" variant="outline" onClick={() => setEditingItem(null)} className="rounded-[10px] border-[#D5DEEC]">
                                Cancel
                            </Button>
                            <Button type="submit" disabled={editForm.processing} className="rounded-[10px] bg-[#0057C6] hover:bg-[#004AAD] text-white">
                                Save changes
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation Alert */}
            <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
                <AlertDialogContent className="rounded-2xl border border-[#E3E9F3] bg-white">
                    <AlertDialogHeader>
                        <AlertDialogTitle className="text-base font-semibold text-[#0A1F44]">Delete {deleteTarget?.name}?</AlertDialogTitle>
                        <AlertDialogDescription className="text-xs text-[#5B6B86]">
                            Are you sure you want to permanently delete this item? If it is referenced by existing records, the system will block deletion and suggest deactivating it instead.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter className="gap-2 sm:gap-0">
                        <AlertDialogCancel className="rounded-[10px] border-[#D5DEEC]">Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (deleteTarget) {
                                    router.delete(`/settings/lookups/${type}/${deleteTarget.id}`, {
                                        preserveScroll: true,
                                        onSuccess: () => setDeleteTarget(null),
                                    });
                                }
                            }}
                            className="bg-[#B42318] text-white hover:bg-[#911C13] rounded-[10px]"
                        >
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
