import { FormEvent, useCallback, useMemo, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, Download, Plus, X } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import ModuleSubnav from '../../../components/common/module-subnav';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '../../../components/shadcn/alert-dialog';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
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
    colorPalette: Record<string, { hex: string; label: string }>;
    can?: { manage: boolean };
};

export default function LookupIndex() {
    const { type, typeMeta, moduleContext, types, colorPalette, can } = usePage<Props>().props;
    const [statusFilter, setStatusFilter] = useState<string>('all');
    const [createOpen, setCreateOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<LookupItem | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<{ id: number; name: string } | null>(null);
    const [reloadKey, setReloadKey] = useState(0);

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

    const columns: YajraColumn[] = useMemo(() => {
        const cols: YajraColumn[] = [
            { data: 'name', title: 'Code / Name', orderable: true },
            { data: 'color', title: 'Color tone', orderable: false, searchable: false },
        ];

        if (typeMeta.has_behavioral_flags) {
            cols.push({
                data: 'behavioral_flags',
                title: 'Behavioral flags',
                orderable: false,
                searchable: false,
            });
        }

        cols.push(
            { data: 'status', title: 'Status', orderable: true },
            { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' }
        );

        return cols;
    }, [typeMeta.has_behavioral_flags]);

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
                setReloadKey((k) => k + 1);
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
                setReloadKey((k) => k + 1);
            },
        });
    }

    const onAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'edit') {
            openEdit({
                id: Number(data.id),
                name: data.name || '',
                code: data.code || '',
                description: data.description || null,
                color: data.color || 'slate',
                position: 0,
                is_active: true,
                is_terminal: data.isTerminal === '1',
                is_converted: data.isConverted === '1',
                requires_due_date: data.requiresDueDate === '1',
                requires_start_end: data.requiresStartEnd === '1',
                counts_as_lead_response: data.countsAsLeadResponse === '1',
            });
        } else if (action === 'toggle') {
            router.patch(`/settings/lookups/${type}/${data.id}/toggle`, {}, {
                preserveScroll: true,
                onSuccess: () => setReloadKey((k) => k + 1),
            });
        } else if (action === 'delete') {
            setDeleteTarget({
                id: Number(data.id),
                name: data.name || 'this item',
            });
        }
    }, [type]);

    const hasActiveFilters = statusFilter !== 'all';

    function handleClearFilters() {
        setStatusFilter('all');
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleExport(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(statusFilter && statusFilter !== 'all' ? { status: statusFilter } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/settings/lookups/${type}/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const availableColors = Object.entries(colorPalette);

    const pageTitle = moduleContext?.title ?? typeMeta.label;
    const pageDescription = moduleContext?.description ?? 'Manage options, palettes and behavioral flags for CRM dropdowns and status values.';
    const breadcrumbs = moduleContext?.breadcrumbs ?? [{ label: 'Settings' }, { label: 'Lookups' }, { label: typeMeta.label }];

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <select
                aria-label="Filter by Status"
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="all">Status: All</option>
                <option value="active">Status: Active</option>
                <option value="inactive">Status: Inactive</option>
            </select>

            {hasActiveFilters && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={handleClearFilters}
                    className="h-10 text-xs text-muted-foreground hover:text-foreground"
                >
                    <X className="mr-1 h-3.5 w-3.5" />
                    Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-10 text-xs font-medium">
                        <Download className="mr-1.5 h-3.5 w-3.5" />
                        Export
                        <ChevronDown className="ml-1 h-3 w-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuLabel className="text-xs">Quick Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Download as CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Download as Excel
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-xs">Background Export</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv', true)}>
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx', true)}>
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            {can?.manage !== false && (
                <Button onClick={openCreate} size="sm" className="h-10 bg-[#0057C6] hover:bg-[#004AAD] text-white rounded-[10px]">
                    <Plus className="size-4 mr-1.5" /> Add {typeMeta.label.replace(/s$/, '')}
                </Button>
            )}
        </div>
    );

    return (
        <AccessShell
            title={pageTitle}
            description={pageDescription}
            breadcrumbs={breadcrumbs}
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
            <div className="mt-6">
                <YajraTable
                    id={`lookups-table-${type}`}
                    url={`/settings/lookups/${type}/data`}
                    columns={columns}
                    variant="table"
                    toolbar={toolbar}
                    filterPayload={{
                        status: statusFilter,
                    }}
                    reloadKey={reloadKey}
                    onAction={onAction}
                />
            </div>

            {/* Create Dialog */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-md rounded-2xl border border-[#E3E9F3] bg-white">
                    <DialogHeader>
                        <DialogTitle className="text-base font-semibold text-[#0A1F44]">Add {typeMeta.label.replace(/s$/, '')}</DialogTitle>
                        <DialogDescription className="text-xs text-[#5B6B86]">
                            Define a new option for this CRM lookup. Machine key codes will be automatically generated if omitted.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitCreate} className="space-y-4 pt-2">
                        <div className="space-y-3">
                            <div>
                                <label className="text-xs font-semibold text-[#33466B]">Display Name *</label>
                                <Input
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="e.g. Inbound Website"
                                    className="mt-1 h-10 rounded-[10px] border-[#D5DEEC]"
                                    required
                                />
                                {form.errors.name && <p className="mt-1 text-xs text-rose-500">{form.errors.name}</p>}
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-[#33466B]">Machine Code (optional)</label>
                                <Input
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    placeholder="e.g. inbound_website (auto-generated if empty)"
                                    className="mt-1 h-10 font-mono text-xs rounded-[10px] border-[#D5DEEC]"
                                />
                                {form.errors.code && <p className="mt-1 text-xs text-rose-500">{form.errors.code}</p>}
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-[#33466B]">Description</label>
                                <Textarea
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    placeholder="Brief explanation of when this status or option is used."
                                    className="mt-1 min-h-[60px] text-xs rounded-[10px] border-[#D5DEEC]"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-[#33466B]">Color Tone</label>
                                <Select value={form.data.color} onValueChange={(val) => form.setData('color', val)}>
                                    <SelectTrigger className="mt-1 h-10 rounded-[10px] border-[#D5DEEC]">
                                        <SelectValue placeholder="Select color" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableColors.map(([name, opt]) => (
                                            <SelectItem key={name} value={name}>
                                                <div className="flex items-center gap-2">
                                                    <span className="size-2.5 rounded-full" style={{ backgroundColor: opt.hex }} />
                                                    <span>{opt.label}</span>
                                                </div>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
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
                                Create {typeMeta.label.replace(/s$/, '')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Dialog */}
            <Dialog open={editingItem !== null} onOpenChange={(open) => !open && setEditingItem(null)}>
                <DialogContent className="sm:max-w-md rounded-2xl border border-[#E3E9F3] bg-white">
                    <DialogHeader>
                        <DialogTitle className="text-base font-semibold text-[#0A1F44]">Edit {typeMeta.label.replace(/s$/, '')}</DialogTitle>
                        <DialogDescription className="text-xs text-[#5B6B86]">
                            Update display label, color tone, or operational behavior for machine code{' '}
                            <span className="font-mono font-semibold">{editingItem?.code}</span>.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="space-y-4 pt-2">
                        <div className="space-y-3">
                            <div>
                                <label className="text-xs font-semibold text-[#33466B]">Display Name *</label>
                                <Input
                                    value={editForm.data.name}
                                    onChange={(e) => editForm.setData('name', e.target.value)}
                                    className="mt-1 h-10 rounded-[10px] border-[#D5DEEC]"
                                    required
                                />
                                {editForm.errors.name && <p className="mt-1 text-xs text-rose-500">{editForm.errors.name}</p>}
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-[#33466B]">Description</label>
                                <Textarea
                                    value={editForm.data.description}
                                    onChange={(e) => editForm.setData('description', e.target.value)}
                                    className="mt-1 min-h-[60px] text-xs rounded-[10px] border-[#D5DEEC]"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-[#33466B]">Color Tone</label>
                                <Select value={editForm.data.color} onValueChange={(val) => editForm.setData('color', val)}>
                                    <SelectTrigger className="mt-1 h-10 rounded-[10px] border-[#D5DEEC]">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableColors.map(([name, opt]) => (
                                            <SelectItem key={name} value={name}>
                                                <div className="flex items-center gap-2">
                                                    <span className="size-2.5 rounded-full" style={{ backgroundColor: opt.hex }} />
                                                    <span>{opt.label}</span>
                                                </div>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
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
                                        onSuccess: () => {
                                            setDeleteTarget(null);
                                            setReloadKey((k) => k + 1);
                                        },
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
