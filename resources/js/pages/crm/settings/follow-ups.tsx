import { FormEvent, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Clock, Pencil, Plus, Power, Search, Trash2 } from 'lucide-react';
import PageHeader from '../../../components/common/page-header';
import ModuleSubnav from '../../../components/common/module-subnav';
import SectionCard from '../../../components/crm/section-card';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '../../../components/shadcn/alert-dialog';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import { Switch } from '../../../components/shadcn/switch';
import AppLayout from '../../../layouts/app-layout';
import { cn } from '../../../lib/utils';

type FollowUpActionRow = {
    id?: number;
    action_type: string;
    action_configuration?: {
        subject?: string;
        due_days?: number;
    };
    subject?: string;
    due_days?: number;
    position?: number;
};

type FollowUpRule = {
    id: number;
    name: string;
    trigger_entity: string;
    trigger_event: string;
    activity_subject: string;
    due_days: number;
    delay_minutes?: number;
    is_active: boolean;
    actions?: FollowUpActionRow[];
};

type Props = {
    rules: FollowUpRule[];
    supportedTriggers: Record<string, string[]>;
    entityTypes: Array<{ value: string; label: string }>;
    filters: { search: string; entity: string | null; status: string | null };
    can: { manage: boolean };
};

export default function FollowUpsIndex({ rules, supportedTriggers, entityTypes, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [entityFilter, setEntityFilter] = useState<string>(filters.entity || 'all');
    const [statusFilter, setStatusFilter] = useState<string>(filters.status || 'all');
    const [createOpen, setCreateOpen] = useState(false);
    const [editingRule, setEditingRule] = useState<FollowUpRule | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<FollowUpRule | null>(null);

    const defaultEntity = entityTypes[0]?.value || 'lead';
    const defaultEvent = supportedTriggers[defaultEntity]?.[0] || 'created';

    const createForm = useForm({
        name: '',
        trigger_entity: defaultEntity,
        trigger_event: defaultEvent,
        activity_subject: '',
        due_days: 2,
        delay_minutes: 0,
        is_active: true,
        actions: [] as Array<{ action_type: string; subject: string; due_days: number }>,
    });

    const editForm = useForm({
        name: '',
        trigger_entity: defaultEntity,
        trigger_event: defaultEvent,
        activity_subject: '',
        due_days: 2,
        delay_minutes: 0,
        is_active: true,
        actions: [] as Array<{ action_type: string; subject: string; due_days: number }>,
    });

    function handleSearch(e: FormEvent) {
        e.preventDefault();
        router.get('/crm/settings/follow-ups', {
            search: search || undefined,
            entity: entityFilter !== 'all' ? entityFilter : undefined,
            status: statusFilter !== 'all' ? statusFilter : undefined,
        }, { preserveState: true });
    }

    function handleEntityFilter(newEntity: string) {
        setEntityFilter(newEntity);
        router.get('/crm/settings/follow-ups', {
            search: search || undefined,
            entity: newEntity !== 'all' ? newEntity : undefined,
            status: statusFilter !== 'all' ? statusFilter : undefined,
        }, { preserveState: true });
    }

    function handleStatusFilter(newStatus: string) {
        setStatusFilter(newStatus);
        router.get('/crm/settings/follow-ups', {
            search: search || undefined,
            entity: entityFilter !== 'all' ? entityFilter : undefined,
            status: newStatus !== 'all' ? newStatus : undefined,
        }, { preserveState: true });
    }

    function openEdit(rule: FollowUpRule) {
        setEditingRule(rule);
        const mappedActions = (rule.actions || []).map((a) => ({
            action_type: a.action_type || 'create_activity',
            subject: a.action_configuration?.subject || a.subject || '',
            due_days: a.action_configuration?.due_days ?? a.due_days ?? 2,
        }));
        editForm.setData({
            name: rule.name,
            trigger_entity: rule.trigger_entity,
            trigger_event: rule.trigger_event,
            activity_subject: rule.activity_subject,
            due_days: rule.due_days,
            delay_minutes: rule.delay_minutes ?? 0,
            is_active: rule.is_active,
            actions: mappedActions,
        });
    }

    function submitCreate(e: FormEvent) {
        e.preventDefault();
        createForm.post('/crm/settings/follow-ups', {
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        if (!editingRule) return;
        editForm.put(`/crm/settings/follow-ups/${editingRule.id}`, {
            onSuccess: () => {
                setEditingRule(null);
            },
        });
    }

    function toggleActive(rule: FollowUpRule) {
        router.patch(`/crm/settings/follow-ups/${rule.id}/toggle`, {}, { preserveScroll: true });
    }

    function confirmDelete() {
        if (!deleteTarget) return;
        router.delete(`/crm/settings/follow-ups/${deleteTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => setDeleteTarget(null),
        });
    }

    return (
        <>
            <Head title="CRM Follow-Up Rules" />

            <div className="space-y-6">
                <PageHeader
                    variant="hero"
                    breadcrumbs={[{ label: 'CRM', href: '/crm/leads' }, { label: 'CRM Settings', href: '/crm/settings/custom-fields' }, { label: 'Follow-Up Rules' }]}
                    title="Follow-Up Rules"
                    description="Automate task creation and follow-up reminders when key CRM events trigger."
                    actions={
                        can.manage && (
                            <Button onClick={() => setCreateOpen(true)} className="gap-2">
                                <Plus className="h-4 w-4" />
                                Add Rule
                            </Button>
                        )
                    }
                />

                <ModuleSubnav module="crm_settings" />

                {/* Filters */}
                <div className="filter-panel flex flex-wrap items-center gap-3">
                    <form onSubmit={handleSearch} className="flex items-center gap-2 flex-1 min-w-[240px]">
                        <div className="relative flex-1">
                            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                            <Input
                                placeholder="Search rules or trigger events..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="bg-(--ait-card-header-well) pl-9"
                            />
                        </div>
                        <Button type="submit" variant="outline" size="sm">Search</Button>
                    </form>

                    <Select value={entityFilter} onValueChange={handleEntityFilter}>
                        <SelectTrigger className="w-[180px] bg-(--ait-card-header-well)">
                            <SelectValue placeholder="All entities" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All entities</SelectItem>
                            {entityTypes.map((type) => (
                                <SelectItem key={type.value} value={type.value}>{type.label}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={statusFilter} onValueChange={handleStatusFilter}>
                        <SelectTrigger className="w-[140px]">
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="active">Active</SelectItem>
                            <SelectItem value="inactive">Inactive</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                {/* Rules Table */}
                <SectionCard
                    title="Configured follow-up rules"
                    subtitle="Automatic task triggers and reminder workflows across CRM entity lifecycles"
                >
                    <div className="overflow-x-auto rounded-xl border border-border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-(--ait-card-header-well) text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3">Name</th>
                                    <th className="px-4 py-3">Entity</th>
                                    <th className="px-4 py-3">Trigger Event</th>
                                    <th className="px-4 py-3">Activity Subject</th>
                                    <th className="px-4 py-3">Due in</th>
                                    <th className="px-4 py-3">Status</th>
                                    {can.manage && <th className="px-4 py-3 text-right">Actions</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border bg-card">
                                {rules.length === 0 ? (
                                    <tr>
                                        <td colSpan={can.manage ? 7 : 6} className="px-4 py-12 text-center text-muted-foreground">
                                            <Clock className="mx-auto h-8 w-8 text-muted-foreground/50 mb-2" />
                                            No follow-up rules found.
                                        </td>
                                    </tr>
                                ) : (
                                    rules.map((rule) => (
                                        <tr key={rule.id} className={cn(!rule.is_active ? 'opacity-60 bg-muted/20' : 'hover:bg-muted/40 transition-colors')}>
                                            <td className="px-4 py-3 font-semibold text-foreground">{rule.name}</td>
                                            <td className="px-4 py-3">
                                                <span className="inline-flex items-center rounded-full border border-primary/20 bg-primary/5 px-2 py-0.5 text-xs font-semibold text-primary capitalize">
                                                    {rule.trigger_entity}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs text-muted-foreground">{rule.trigger_event}</td>
                                            <td className="px-4 py-3 text-foreground font-medium">{rule.activity_subject}</td>
                                            <td className="px-4 py-3 text-muted-foreground font-medium">
                                                {rule.due_days} {rule.due_days === 1 ? 'day' : 'days'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <span
                                                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                        rule.is_active
                                                            ? 'border border-emerald-500/20 bg-emerald-500/10 text-emerald-700'
                                                            : 'border border-border bg-muted/40 text-muted-foreground'
                                                    }`}
                                                >
                                                    <span className={`size-1.5 rounded-full ${rule.is_active ? 'bg-emerald-600' : 'bg-muted-foreground'}`} />
                                                    {rule.is_active ? 'Active' : 'Inactive'}
                                                </span>
                                            </td>
                                            {can.manage && (
                                                <td className="px-4 py-3 text-right">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <button
                                                            type="button"
                                                            className="h-7 w-7 rounded-lg border border-border flex items-center justify-center text-muted-foreground hover:bg-muted transition-colors"
                                                            title={rule.is_active ? 'Deactivate' : 'Activate'}
                                                            onClick={() => toggleActive(rule)}
                                                        >
                                                            <Power className={cn('h-3.5 w-3.5', rule.is_active ? 'text-amber-500' : 'text-emerald-500')} />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="h-7 w-7 rounded-lg border border-border flex items-center justify-center text-muted-foreground hover:bg-muted transition-colors"
                                                            title="Edit"
                                                            onClick={() => openEdit(rule)}
                                                        >
                                                            <Pencil className="h-3.5 w-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="h-7 w-7 rounded-lg border border-border flex items-center justify-center text-destructive hover:bg-destructive/10 transition-colors"
                                                            title="Delete"
                                                            onClick={() => setDeleteTarget(rule)}
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                        </button>
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </SectionCard>
            </div>

            {/* Create Dialog */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-[480px]">
                    <form onSubmit={submitCreate}>
                        <DialogHeader>
                            <DialogTitle>Add Follow-Up Rule</DialogTitle>
                            <DialogDescription>Define an automated follow-up activity triggered by CRM lifecycle events.</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4 py-4">
                            <div className="space-y-1.5">
                                <label className="text-sm font-medium">Rule Name</label>
                                <Input
                                    required
                                    placeholder="e.g. Lead contacted follow-up"
                                    value={createForm.data.name}
                                    onChange={(e) => createForm.setData('name', e.target.value)}
                                />
                                {createForm.errors.name && <p className="text-xs text-destructive">{createForm.errors.name}</p>}
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Trigger Entity</label>
                                    <Select
                                        value={createForm.data.trigger_entity}
                                        onValueChange={(val) => {
                                            const events = supportedTriggers[val] || [];
                                            createForm.setData({
                                                ...createForm.data,
                                                trigger_entity: val,
                                                trigger_event: events[0] || 'created',
                                            });
                                        }}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {entityTypes.map((type) => (
                                                <SelectItem key={type.value} value={type.value}>{type.label}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Trigger Event</label>
                                    <Select
                                        value={createForm.data.trigger_event}
                                        onValueChange={(val) => createForm.setData('trigger_event', val)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {(supportedTriggers[createForm.data.trigger_entity] || []).map((ev) => (
                                                <SelectItem key={ev} value={ev}>{ev}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {createForm.errors.trigger_event && <p className="text-xs text-destructive">{createForm.errors.trigger_event}</p>}
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-sm font-medium">Activity Subject</label>
                                <Input
                                    required
                                    placeholder="e.g. Follow up on proposal"
                                    value={createForm.data.activity_subject}
                                    onChange={(e) => createForm.setData('activity_subject', e.target.value)}
                                />
                                {createForm.errors.activity_subject && <p className="text-xs text-destructive">{createForm.errors.activity_subject}</p>}
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Due in (days after trigger)</label>
                                    <Input
                                        type="number"
                                        min="1"
                                        max="365"
                                        required
                                        value={createForm.data.due_days}
                                        onChange={(e) => createForm.setData('due_days', parseInt(e.target.value, 10) || 1)}
                                    />
                                    {createForm.errors.due_days && <p className="text-xs text-destructive">{createForm.errors.due_days}</p>}
                                </div>
                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Delay Execution (minutes)</label>
                                    <Input
                                        type="number"
                                        min="0"
                                        max="10080"
                                        value={createForm.data.delay_minutes}
                                        onChange={(e) => createForm.setData('delay_minutes', parseInt(e.target.value, 10) || 0)}
                                    />
                                    {createForm.errors.delay_minutes && <p className="text-xs text-destructive">{createForm.errors.delay_minutes}</p>}
                                </div>
                            </div>

                            {/* Additional Actions Builder */}
                            <div className="space-y-2 rounded-lg border p-3 bg-muted/20">
                                <div className="flex items-center justify-between">
                                    <div>
                                        <p className="text-sm font-medium">Multi-Action Sequence</p>
                                        <p className="text-xs text-muted-foreground">Optional additional follow-up tasks to create.</p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            createForm.setData('actions', [
                                                ...createForm.data.actions,
                                                { action_type: 'create_activity', subject: '', due_days: 3 },
                                            ])
                                        }
                                    >
                                        <Plus className="size-3.5 mr-1" /> Add Action
                                    </Button>
                                </div>
                                {createForm.data.actions.map((act, index) => (
                                    <div key={index} className="flex items-center gap-2 pt-2 border-t border-border">
                                        <span className="text-xs font-mono text-muted-foreground w-4">#{index + 1}</span>
                                        <Input
                                            placeholder="Action task subject"
                                            value={act.subject}
                                            onChange={(e) => {
                                                const next = [...createForm.data.actions];
                                                next[index].subject = e.target.value;
                                                createForm.setData('actions', next);
                                            }}
                                            className="h-8 text-xs flex-1"
                                        />
                                        <Input
                                            type="number"
                                            min="1"
                                            placeholder="Days"
                                            value={act.due_days}
                                            onChange={(e) => {
                                                const next = [...createForm.data.actions];
                                                next[index].due_days = parseInt(e.target.value, 10) || 1;
                                                createForm.setData('actions', next);
                                            }}
                                            className="h-8 text-xs w-20"
                                            title="Due in days"
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="h-8 w-8 text-destructive"
                                            onClick={() => {
                                                const next = createForm.data.actions.filter((_, i) => i !== index);
                                                createForm.setData('actions', next);
                                            }}
                                        >
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    </div>
                                ))}
                            </div>

                            <div className="flex items-center justify-between rounded-lg border p-3">
                                <div>
                                    <p className="text-sm font-medium">Active Rule</p>
                                    <p className="text-xs text-muted-foreground">Inactive rules won't automatically create follow-up activities.</p>
                                </div>
                                <Switch
                                    checked={createForm.data.is_active}
                                    onCheckedChange={(checked) => createForm.setData('is_active', checked)}
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>Cancel</Button>
                            <Button type="submit" disabled={createForm.processing}>Create Rule</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Dialog */}
            <Dialog open={editingRule !== null} onOpenChange={(open) => !open && setEditingRule(null)}>
                <DialogContent className="sm:max-w-[480px]">
                    <form onSubmit={submitEdit}>
                        <DialogHeader>
                            <DialogTitle>Edit Follow-Up Rule</DialogTitle>
                            <DialogDescription>Update trigger criteria or activity reminder parameters.</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4 py-4">
                            <div className="space-y-1.5">
                                <label className="text-sm font-medium">Rule Name</label>
                                <Input
                                    required
                                    value={editForm.data.name}
                                    onChange={(e) => editForm.setData('name', e.target.value)}
                                />
                                {editForm.errors.name && <p className="text-xs text-destructive">{editForm.errors.name}</p>}
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Trigger Entity</label>
                                    <Select
                                        value={editForm.data.trigger_entity}
                                        onValueChange={(val) => {
                                            const events = supportedTriggers[val] || [];
                                            editForm.setData({
                                                ...editForm.data,
                                                trigger_entity: val,
                                                trigger_event: events[0] || 'created',
                                            });
                                        }}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {entityTypes.map((type) => (
                                                <SelectItem key={type.value} value={type.value}>{type.label}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Trigger Event</label>
                                    <Select
                                        value={editForm.data.trigger_event}
                                        onValueChange={(val) => editForm.setData('trigger_event', val)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {(supportedTriggers[editForm.data.trigger_entity] || []).map((ev) => (
                                                <SelectItem key={ev} value={ev}>{ev}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {editForm.errors.trigger_event && <p className="text-xs text-destructive">{editForm.errors.trigger_event}</p>}
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-sm font-medium">Activity Subject</label>
                                <Input
                                    required
                                    value={editForm.data.activity_subject}
                                    onChange={(e) => editForm.setData('activity_subject', e.target.value)}
                                />
                                {editForm.errors.activity_subject && <p className="text-xs text-destructive">{editForm.errors.activity_subject}</p>}
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Due in (days after trigger)</label>
                                    <Input
                                        type="number"
                                        min="1"
                                        max="365"
                                        required
                                        value={editForm.data.due_days}
                                        onChange={(e) => editForm.setData('due_days', parseInt(e.target.value, 10) || 1)}
                                    />
                                    {editForm.errors.due_days && <p className="text-xs text-destructive">{editForm.errors.due_days}</p>}
                                </div>
                                <div className="space-y-1.5">
                                    <label className="text-sm font-medium">Delay Execution (minutes)</label>
                                    <Input
                                        type="number"
                                        min="0"
                                        max="10080"
                                        value={editForm.data.delay_minutes}
                                        onChange={(e) => editForm.setData('delay_minutes', parseInt(e.target.value, 10) || 0)}
                                    />
                                    {editForm.errors.delay_minutes && <p className="text-xs text-destructive">{editForm.errors.delay_minutes}</p>}
                                </div>
                            </div>

                            {/* Additional Actions Builder */}
                            <div className="space-y-2 rounded-lg border p-3 bg-muted/20">
                                <div className="flex items-center justify-between">
                                    <div>
                                        <p className="text-sm font-medium">Multi-Action Sequence</p>
                                        <p className="text-xs text-muted-foreground">Optional additional follow-up tasks to create.</p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            editForm.setData('actions', [
                                                ...editForm.data.actions,
                                                { action_type: 'create_activity', subject: '', due_days: 3 },
                                            ])
                                        }
                                    >
                                        <Plus className="size-3.5 mr-1" /> Add Action
                                    </Button>
                                </div>
                                {editForm.data.actions.map((act, index) => (
                                    <div key={index} className="flex items-center gap-2 pt-2 border-t border-border">
                                        <span className="text-xs font-mono text-muted-foreground w-4">#{index + 1}</span>
                                        <Input
                                            placeholder="Action task subject"
                                            value={act.subject}
                                            onChange={(e) => {
                                                const next = [...editForm.data.actions];
                                                next[index].subject = e.target.value;
                                                editForm.setData('actions', next);
                                            }}
                                            className="h-8 text-xs flex-1"
                                        />
                                        <Input
                                            type="number"
                                            min="1"
                                            placeholder="Days"
                                            value={act.due_days}
                                            onChange={(e) => {
                                                const next = [...editForm.data.actions];
                                                next[index].due_days = parseInt(e.target.value, 10) || 1;
                                                editForm.setData('actions', next);
                                            }}
                                            className="h-8 text-xs w-20"
                                            title="Due in days"
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="h-8 w-8 text-destructive"
                                            onClick={() => {
                                                const next = editForm.data.actions.filter((_, i) => i !== index);
                                                editForm.setData('actions', next);
                                            }}
                                        >
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    </div>
                                ))}
                            </div>

                            <div className="flex items-center justify-between rounded-lg border p-3">
                                <div>
                                    <p className="text-sm font-medium">Active Rule</p>
                                    <p className="text-xs text-muted-foreground">Inactive rules won't automatically create follow-up activities.</p>
                                </div>
                                <Switch
                                    checked={editForm.data.is_active}
                                    onCheckedChange={(checked) => editForm.setData('is_active', checked)}
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditingRule(null)}>Cancel</Button>
                            <Button type="submit" disabled={editForm.processing}>Save Changes</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Delete Alert Dialog */}
            <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete Follow-Up Rule</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to permanently delete "{deleteTarget?.name}"? Existing activities generated by this rule will remain intact.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={confirmDelete} className="bg-destructive hover:bg-destructive/90 text-destructive-foreground">
                            Delete Rule
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
