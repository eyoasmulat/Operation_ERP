import { FormEvent, ReactNode, useCallback, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Bell, Check, ChevronDown, ChevronLeft, ChevronRight, Clock, Download, Pencil, Plus, Power, Trash2, X, Zap } from 'lucide-react';
import AccessShell from './../../components/access/access-shell';
import YajraTable, { type YajraColumn } from './../../components/common/yajra-table';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from './../../components/shadcn/alert-dialog';
import { Badge } from './../../components/shadcn/badge';
import { Button } from './../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from './../../components/shadcn/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from './../../components/shadcn/dropdown-menu';
import { Input } from './../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from './../../components/shadcn/select';
import { Switch } from './../../components/shadcn/switch';
import { Textarea } from './../../components/shadcn/textarea';
import { cn } from './../../lib/utils';
import { humanize } from '../../lib/projects';

type Condition = { field: string; op: string; value?: string };

type Transition = {
    id: number;
    from: string;
    from_label: string;
    to: string;
    to_label: string;
    required_fields: string[];
    required_permission: string | null;
    conditions: Condition[];
    notify_targets: string[];
    escalate_after_hours: number | null;
    escalate_targets: string[];
    actions: string[];
};

type StatusItem = {
    id: number;
    key: string;
    label: string;
    color: string;
    sort_order: number;
    is_active: boolean;
    is_terminal: boolean;
    is_closed: boolean;
    is_resolved?: boolean;
    pauses_sla?: boolean;
    is_blocked?: boolean;
    is_reopen_target?: boolean;
    requires_reason: boolean;
    gates_dependencies: boolean;
    records: number;
};

type WorkflowProps = {
    type: string;
    types: { key: string; label: string }[];
    colorPalette?: Record<string, { hex: string; label: string }>;
    definition: {
        name: string;
        description: string | null;
        version: number;
        trigger: string;
        is_active: boolean;
        effective_from: string | null;
        effective_to: string | null;
    };
    statuses: StatusItem[];
    transitions?: Transition[];
    field_options: string[];
    condition_field_options: string[];
    condition_operators: string[];
    notify_options: string[];
    action_options: string[];
    permission_options: { name: string; label: string }[];
    can: { manage: boolean };
    errors: Record<string, string>;
};

type ListKey = 'required_fields' | 'notify_targets' | 'escalate_targets' | 'actions';

const ALL = '__all__';
const NONE = '__none__';
const VISIBLE_MOVES = 8;

const DEFAULT_PALETTE: Record<string, { hex: string; label: string }> = {
    slate: { hex: '#64748B', label: 'Slate' },
    blue: { hex: '#2563EB', label: 'Blue' },
    emerald: { hex: '#059669', label: 'Emerald' },
    amber: { hex: '#D97706', label: 'Amber' },
    rose: { hex: '#E11D48', label: 'Rose' },
    indigo: { hex: '#4F46E5', label: 'Indigo' },
    purple: { hex: '#7C3AED', label: 'Purple' },
    cyan: { hex: '#0891B2', label: 'Cyan' },
    orange: { hex: '#EA580C', label: 'Orange' },
    teal: { hex: '#0D9488', label: 'Teal' },
};

const paletteTones: Record<string, { pill: string; dot: string }> = {
    slate: { pill: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]', dot: 'bg-[#5B6B86]' },
    blue: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    emerald: { pill: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]', dot: 'bg-[#067647]' },
    amber: { pill: 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]', dot: 'bg-[#6B4200]' },
    rose: { pill: 'border border-[#FECDCA] bg-[#FEF3F2] text-[#B42318]', dot: 'bg-[#B42318]' },
    indigo: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    purple: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    cyan: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    orange: { pill: 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]', dot: 'bg-[#6B4200]' },
    teal: { pill: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]', dot: 'bg-[#067647]' },
};

const fieldLabel = (field: string) => humanize(field.replace(/_user_id$/, '').replace(/_id$/, ''));

const emptyCondition = (): Condition => ({ field: '', op: 'eq', value: '' });

/** Pill colours per status key. Unknown keys (custom statuses) fall back to the muted style. */
const statusTone: Record<string, { pill: string; dot: string }> = {
    todo: { pill: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]', dot: 'bg-[#5B6B86]' },
    draft: { pill: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]', dot: 'bg-[#5B6B86]' },
    planned: { pill: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]', dot: 'bg-[#5B6B86]' },
    new: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    in_progress: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    active: { pill: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]', dot: 'bg-[#067647]' },
    open: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    blocked: { pill: 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]', dot: 'bg-[#6B4200]' },
    on_hold: { pill: 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]', dot: 'bg-[#6B4200]' },
    in_review: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    submitted: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    under_review: { pill: 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]', dot: 'bg-[#003F94]' },
    completed: { pill: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]', dot: 'bg-[#067647]' },
    approved: { pill: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]', dot: 'bg-[#067647]' },
    resolved: { pill: 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]', dot: 'bg-[#067647]' },
    closed: { pill: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]', dot: 'bg-[#5B6B86]' },
    cancelled: { pill: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]', dot: 'bg-[#5B6B86]' },
    rejected: { pill: 'border border-[#FECDCA] bg-[#FEF3F2] text-[#B42318]', dot: 'bg-[#B42318]' },
};
const fallbackTone = { pill: 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]', dot: 'bg-[#5B6B86]' };

function StatusPill({ statusKey, label, color }: { statusKey: string; label: string; color?: string }) {
    const tone = (color && paletteTones[color]) ? paletteTones[color] : (statusTone[statusKey] ?? fallbackTone);

    return (
        <span className={cn('inline-flex h-[26px] items-center gap-2 rounded-full px-3 text-[12.5px] font-semibold whitespace-nowrap', tone.pill)}>
            <span aria-hidden className={cn('size-[7px] rounded-full', tone.dot)} />
            {label}
        </span>
    );
}

function RuleBadge({ tone, children }: { tone: 'muted' | 'blue' | 'amber'; children: string }) {
    return (
        <span
            className={cn(
                'inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap',
                tone === 'muted' && 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]',
                tone === 'blue' && 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]',
                tone === 'amber' && 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]',
            )}
        >
            <span aria-hidden className="size-1.5 rounded-full bg-current" />
            {children}
        </span>
    );
}

/** A selectable pill, used instead of a row of checkboxes (same look as SegmentedControl's selected state). */
function ToggleChip({ label, on, onClick }: { label: string; on: boolean; onClick: () => void }) {
    return (
        <button
            type="button"
            aria-pressed={on}
            onClick={onClick}
            className={cn(
                'inline-flex h-[34px] items-center gap-1.5 rounded-lg border px-3.5 text-[13.5px] font-semibold transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30',
                on ? 'border-primary bg-secondary text-primary' : 'border-input bg-card text-foreground hover:bg-secondary/60',
            )}
        >
            {on && <Check className="size-4" />}
            {label}
        </button>
    );
}

function FieldBlock({ label, htmlFor, error, hint, required = false, children }: { label: string; htmlFor?: string; error?: string; hint?: string; required?: boolean; children: ReactNode }) {
    return (
        <div className="space-y-2">
            <label htmlFor={htmlFor} className="block text-xs font-semibold tracking-[0.01em] text-muted-foreground">
                {label}
                {required && <span className="ml-0.5 text-destructive">*</span>}
            </label>
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="text-xs font-medium text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

function StatusSelect({ id, value, onChange, statuses, placeholder, size = 'default', className }: { id?: string; value: string; onChange: (value: string) => void; statuses: { key: string; label: string }[]; placeholder: string; size?: 'default' | 'sm'; className?: string }) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger id={id} size={size} className={cn('w-full', className)}>
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent>
                {statuses.map((status) => (
                    <SelectItem key={status.key} value={status.key}>
                        {status.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

export default function WorkflowIndex() {
    const {
        type,
        types,
        definition,
        statuses,
        transitions,
        field_options,
        condition_field_options,
        condition_operators,
        notify_options,
        action_options,
        permission_options,
        can,
        errors,
    } = usePage<WorkflowProps>().props;
    const base = `/workflow/${type}`;
    const typeLabel = types.find((item) => item.key === type)?.label ?? humanize(type);
    const definitionForm = useForm({
        name: definition.name,
        description: definition.description ?? '',
        trigger: definition.trigger,
        is_active: definition.is_active,
        effective_from: definition.effective_from ?? '',
        effective_to: definition.effective_to ?? '',
    });
    const form = useForm({
        from_key: '',
        to_key: '',
        required_fields: [] as string[],
        required_permission: '',
        conditions: [] as Condition[],
        notify_targets: [] as string[],
        escalate_after_hours: '' as string | number,
        escalate_targets: [] as string[],
        actions: [] as string[],
    });
    const colorPalette = usePage<WorkflowProps>().props.colorPalette ?? DEFAULT_PALETTE;
    const statusMap = Object.fromEntries(statuses.map((s) => [s.key, s]));
    const statusLabel = (key: string) => statusMap[key]?.label ?? humanize(key);

    const [addStatusOpen, setAddStatusOpen] = useState(false);
    const addStatusForm = useForm({
        key: '',
        label: '',
        color: 'blue',
        is_terminal: false,
        is_closed: false,
        is_resolved: false,
        pauses_sla: false,
        is_blocked: false,
        is_reopen_target: false,
        requires_reason: false,
        gates_dependencies: false,
    });

    const [editingStatus, setEditingStatus] = useState<StatusItem | null>(null);
    const editStatusForm = useForm({
        label: '',
        color: 'blue',
        is_terminal: false,
        is_closed: false,
        is_resolved: false,
        pauses_sla: false,
        is_blocked: false,
        is_reopen_target: false,
        requires_reason: false,
        gates_dependencies: false,
    });

    function openEditStatus(s: StatusItem) {
        setEditingStatus(s);
        editStatusForm.setData({
            label: s.label,
            color: s.color || 'blue',
            is_terminal: s.is_terminal,
            is_closed: s.is_closed,
            is_resolved: Boolean(s.is_resolved),
            pauses_sla: Boolean(s.pauses_sla),
            is_blocked: Boolean(s.is_blocked),
            is_reopen_target: Boolean(s.is_reopen_target),
            requires_reason: s.requires_reason,
            gates_dependencies: s.gates_dependencies,
        });
        editStatusForm.clearErrors();
    }

    function handleCreateStatus(e: FormEvent) {
        e.preventDefault();
        addStatusForm.post(`${base}/statuses`, {
            preserveScroll: true,
            onSuccess: () => {
                setAddStatusOpen(false);
                addStatusForm.reset();
            },
        });
    }

    function handleUpdateStatus(e: FormEvent) {
        e.preventDefault();
        if (!editingStatus) return;
        editStatusForm.patch(`${base}/statuses/${editingStatus.key}`, {
            preserveScroll: true,
            onSuccess: () => setEditingStatus(null),
        });
    }

    function handleToggleStatus(s: StatusItem) {
        router.patch(`${base}/statuses/${s.key}/toggle`, {}, { preserveScroll: true });
    }

    function handleMoveStatus(currentIndex: number, direction: 'prev' | 'next') {
        const targetIndex = direction === 'prev' ? currentIndex - 1 : currentIndex + 1;
        if (targetIndex < 0 || targetIndex >= statuses.length) return;
        const reordered = [...statuses];
        const temp = reordered[currentIndex];
        reordered[currentIndex] = reordered[targetIndex];
        reordered[targetIndex] = temp;
        router.patch(`${base}/statuses/reorder`, { keys: reordered.map((s) => s.key) }, { preserveScroll: true });
    }

    const [moveOpen, setMoveOpen] = useState(false);
    const [editingMove, setEditingMove] = useState<Transition | null>(null);
    const [definitionOpen, setDefinitionOpen] = useState(false);
    const [removeTarget, setRemoveTarget] = useState<Transition | null>(null);
    const [fromFilter, setFromFilter] = useState('');
    const [toFilter, setToFilter] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    const hasActiveTransitionFilters = Boolean(fromFilter || toFilter);

    function handleClearTransitionFilters() {
        setFromFilter('');
        setToFilter('');
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleExportTransitions(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(fromFilter ? { from: fromFilter } : {}),
            ...(toFilter ? { to: toFilter } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/workflow/${type}/transitions/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const onTransitionAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'edit' && data.transition) {
            try {
                const t = JSON.parse(data.transition);
                edit(t);
            } catch (err) {
                console.error('Failed to parse transition payload', err);
            }
        } else if (action === 'delete') {
            setRemoveTarget({
                id: Number(data.id),
                from: '',
                from_label: data.fromLabel || '',
                to: '',
                to_label: data.toLabel || '',
                required_fields: [],
                required_permission: null,
                conditions: [],
                notify_targets: [],
                escalate_after_hours: null,
                escalate_targets: [],
                actions: [],
            });
        }
    }, []);

    const transitionColumns: YajraColumn[] = [
        { data: 'move', title: 'Move', orderable: true },
        { data: 'requires', title: 'Requires', orderable: false, searchable: false },
        { data: 'notify', title: 'Notify / escalate', orderable: false, searchable: false },
        { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
    ];

    function toggleList(key: ListKey, value: string) {
        const current = form.data[key];
        form.setData(key, current.includes(value) ? current.filter((item) => item !== value) : [...current, value]);
    }

    function openAdd() {
        form.reset();
        form.clearErrors();
        setEditingMove(null);
        setMoveOpen(true);
    }

    function edit(transition: Transition) {
        form.setData({
            from_key: transition.from,
            to_key: transition.to,
            required_fields: transition.required_fields,
            required_permission: transition.required_permission ?? '',
            conditions: transition.conditions.length > 0 ? transition.conditions.map((c) => ({ field: c.field, op: c.op, value: c.value != null ? String(c.value) : '' })) : [],
            notify_targets: transition.notify_targets,
            escalate_after_hours: transition.escalate_after_hours ?? '',
            escalate_targets: transition.escalate_targets,
            actions: transition.actions,
        });
        form.clearErrors();
        setEditingMove(transition);
        setMoveOpen(true);
    }

    function closeMove() {
        setMoveOpen(false);
        setEditingMove(null);
        form.reset();
        form.clearErrors();
    }

    function submitDefinition(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        definitionForm.put(`${base}/definition`, { preserveScroll: true, onSuccess: () => setDefinitionOpen(false) });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            escalate_after_hours: data.escalate_after_hours === '' || data.escalate_after_hours === null ? null : Number(data.escalate_after_hours),
            conditions: data.conditions.filter((c) => c.field !== ''),
        }));
        form.post(`${base}/transitions`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setMoveOpen(false);
                setEditingMove(null);
                setReloadKey((k) => k + 1);
            },
        });
    }

    function remove(transition: Transition, confirm = false) {
        router.delete(`${base}/transitions/${transition.id}`, {
            data: confirm ? { confirm: true } : {},
            preserveScroll: true,
            onSuccess: () => {
                setRemoveTarget(null);
                setReloadKey((k) => k + 1);
            },
            onError: (problems) => {
                if (problems.confirm && window.confirm(problems.confirm)) {
                    remove(transition, true);
                }
            },
        });
    }

    function updateCondition(index: number, patch: Partial<Condition>) {
        form.setData(
            'conditions',
            form.data.conditions.map((row, i) => (i === index ? { ...row, ...patch } : row)),
        );
    }

    function chipGroup(key: ListKey, options: string[]) {
        return (
            <div className="flex flex-wrap gap-2">
                {options.map((option) => (
                    <ToggleChip key={option} label={fieldLabel(option)} on={form.data[key].includes(option)} onClick={() => toggleList(key, option)} />
                ))}
            </div>
        );
    }

    const facts: { label: string; value: string }[] = [
        { label: 'Trigger', value: definition.trigger === 'status_change' ? 'Status change' : humanize(definition.trigger) },
        { label: 'Effective from', value: definition.effective_from ?? 'Always' },
        { label: 'Effective to', value: definition.effective_to ?? 'No end date' },
        { label: 'Statuses · Moves', value: `${statuses.length} · ${transitions?.length ?? 0}` },
    ];

    return (
        <AccessShell
            title="Workflow engine"
            subnav={type === 'task'}
            description="Statuses, allowed moves and runtime rules for each kind of record."
            breadcrumbs={[{ label: 'Access' }, { label: 'Workflows', href: `/workflow/${type}` }, { label: typeLabel }]}
            actions={
                can.manage && (
                    <>
                        <Button variant="outline" onClick={() => setDefinitionOpen(true)}>
                            <Pencil /> Edit definition
                        </Button>
                        <Button onClick={openAdd}>
                            <Plus /> Add move
                        </Button>
                    </>
                )
            }
        >
            <nav className="no-scrollbar flex gap-7 overflow-x-auto border-b border-border" aria-label="Workflow type">
                {types.map((item) => (
                    <Link
                        key={item.key}
                        href={`/workflow/${item.key}`}
                        aria-current={item.key === type ? 'page' : undefined}
                        className={cn(
                            '-mb-px inline-flex h-12 shrink-0 items-center border-b-2 text-sm font-medium whitespace-nowrap transition-colors',
                            item.key === type ? 'border-primary font-semibold text-primary' : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {item.label}
                    </Link>
                ))}
            </nav>

            {(errors.transition || errors.type) && (
                <p role="alert" className="rounded-xl bg-red-50 px-4 py-3 text-sm font-medium text-destructive">
                    {errors.transition ?? errors.type}
                </p>
            )}

            {/* Definition */}
            <section className="rounded-2xl border border-border bg-card p-6" aria-label="Definition">
                <div className="flex flex-wrap items-center gap-2.5">
                    <h2 className="text-base font-bold tracking-tight">{definition.name}</h2>
                    <Badge variant={definition.is_active ? 'default' : 'muted'}>{definition.is_active ? 'Active' : 'Inactive'}</Badge>
                    <Badge variant="muted" dot={false}>
                        Version {definition.version}
                    </Badge>
                </div>
                <p className="mt-1.5 text-sm text-muted-foreground">{definition.description || 'No description.'}</p>
                {!definition.is_active && <p className="mt-2 text-xs text-muted-foreground">Inactive or out-of-date definitions skip notifications and escalations; status moves still follow the rules below.</p>}
                <dl className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {facts.map((fact) => (
                        <div key={fact.label} className="rounded-xl bg-muted/70 px-5 py-4">
                            <dt className="text-xs text-muted-foreground">{fact.label}</dt>
                            <dd className="mt-1 text-base font-bold">{fact.value}</dd>
                        </div>
                    ))}
                </dl>
            </section>

            {/* Statuses & Lifecycle */}
            <section className="rounded-2xl border border-border bg-card p-6" aria-label="Statuses">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-base font-bold tracking-tight">Statuses & Lifecycle</h2>
                        <p className="mt-1 text-sm text-muted-foreground">Manage status states, colors, sequence ordering, and behavioral flags. System keys remain immutable.</p>
                    </div>
                    {can.manage && (
                        <Button size="sm" onClick={() => setAddStatusOpen(true)} className="gap-1.5 shrink-0 self-start sm:self-auto">
                            <Plus className="size-4" />
                            Add Status
                        </Button>
                    )}
                </div>

                <ul className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4">
                    {statuses.map((status, idx) => {
                        const tone = (status.color && paletteTones[status.color]) ? paletteTones[status.color] : (statusTone[status.key] ?? fallbackTone);

                        return (
                            <li
                                key={status.key}
                                className={cn(
                                    'flex min-w-0 flex-col justify-between rounded-xl border p-4 transition-colors',
                                    status.is_active ? 'border-border bg-card' : 'border-dashed border-border/80 bg-muted/30 opacity-75'
                                )}
                            >
                                <div>
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex min-w-0 items-center gap-2">
                                            <span aria-hidden className={cn('size-2.5 shrink-0 rounded-full', tone.dot)} />
                                            <span className="truncate text-sm font-semibold">{status.label}</span>
                                        </div>
                                        {can.manage && (
                                            <div className="flex items-center gap-1 shrink-0">
                                                <button
                                                    type="button"
                                                    aria-label={`Toggle active state for ${status.label}`}
                                                    title={status.is_active ? 'Active (click to deactivate)' : 'Inactive (click to activate)'}
                                                    onClick={() => handleToggleStatus(status)}
                                                    className={cn(
                                                        'grid size-6 place-items-center rounded-md transition-colors',
                                                        status.is_active ? 'text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950/40' : 'text-muted-foreground hover:bg-secondary'
                                                    )}
                                                >
                                                    <Power className="size-3.5" />
                                                </button>
                                                <button
                                                    type="button"
                                                    aria-label={`Edit ${status.label}`}
                                                    title="Edit status"
                                                    onClick={() => openEditStatus(status)}
                                                    className="grid size-6 place-items-center rounded-md text-muted-foreground transition-colors hover:bg-secondary hover:text-primary"
                                                >
                                                    <Pencil className="size-3.5" />
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                    <div className="mt-1 flex items-center justify-between gap-1">
                                        <span className="truncate font-mono text-[11.5px] text-slate-400">{status.key}</span>
                                        {!status.is_active && (
                                            <Badge variant="muted" className="text-[10px] px-1.5 py-0 h-4">Inactive</Badge>
                                        )}
                                    </div>

                                    {/* Behavioral Badges */}
                                    <div className="mt-2.5 flex flex-wrap gap-1">
                                        {status.is_terminal && (
                                            <span className="inline-flex items-center rounded bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 text-[10.5px] font-medium text-slate-600 dark:text-slate-300">
                                                Terminal
                                            </span>
                                        )}
                                        {status.is_closed && (
                                            <span className="inline-flex items-center rounded bg-blue-50 dark:bg-blue-950/60 px-1.5 py-0.5 text-[10.5px] font-medium text-blue-700 dark:text-blue-300">
                                                Closed
                                            </span>
                                        )}
                                        {status.is_resolved && (
                                            <span className="inline-flex items-center rounded bg-emerald-50 dark:bg-emerald-950/60 px-1.5 py-0.5 text-[10.5px] font-medium text-emerald-700 dark:text-emerald-300">
                                                Resolved
                                            </span>
                                        )}
                                        {status.pauses_sla && (
                                            <span className="inline-flex items-center rounded bg-purple-50 dark:bg-purple-950/60 px-1.5 py-0.5 text-[10.5px] font-medium text-purple-700 dark:text-purple-300">
                                                Pauses SLA
                                            </span>
                                        )}
                                        {status.is_blocked && (
                                            <span className="inline-flex items-center rounded bg-rose-50 dark:bg-rose-950/60 px-1.5 py-0.5 text-[10.5px] font-medium text-rose-700 dark:text-rose-300">
                                                Blocked
                                            </span>
                                        )}
                                        {status.is_reopen_target && (
                                            <span className="inline-flex items-center rounded bg-cyan-50 dark:bg-cyan-950/60 px-1.5 py-0.5 text-[10.5px] font-medium text-cyan-700 dark:text-cyan-300">
                                                Reopen target
                                            </span>
                                        )}
                                        {status.requires_reason && (
                                            <span className="inline-flex items-center rounded bg-amber-50 dark:bg-amber-950/60 px-1.5 py-0.5 text-[10.5px] font-medium text-amber-700 dark:text-amber-300">
                                                Reason req.
                                            </span>
                                        )}
                                        {status.gates_dependencies && (
                                            <span className="inline-flex items-center rounded border border-[#C9DAF4] bg-[#E8F1FF] px-1.5 py-0.5 text-[10.5px] font-medium text-[#003F94]">
                                                Gates deps
                                            </span>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-4 flex items-center justify-between pt-2 border-t border-border/50">
                                    <p className="text-[12px] text-muted-foreground">
                                        <span className="text-[16px] leading-none font-bold text-foreground">{status.records}</span> records
                                    </p>
                                    {can.manage && (
                                        <div className="flex items-center gap-0.5">
                                            <button
                                                type="button"
                                                disabled={idx === 0}
                                                title="Move left"
                                                onClick={() => handleMoveStatus(idx, 'prev')}
                                                className="grid size-6 place-items-center rounded text-muted-foreground hover:bg-secondary disabled:opacity-30 disabled:pointer-events-none"
                                            >
                                                <ChevronLeft className="size-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                disabled={idx === statuses.length - 1}
                                                title="Move right"
                                                onClick={() => handleMoveStatus(idx, 'next')}
                                                className="grid size-6 place-items-center rounded text-muted-foreground hover:bg-secondary disabled:opacity-30 disabled:pointer-events-none"
                                            >
                                                <ChevronRight className="size-3.5" />
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            </section>

            {/* Allowed moves */}
            <section className="space-y-4" aria-label="Allowed moves">
                <div className="flex flex-col gap-1">
                    <h2 className="text-base font-bold tracking-tight">Allowed moves</h2>
                    <p className="max-w-3xl text-sm text-muted-foreground">
                        A status can only change along these moves. Each move can require fields, approval, conditions, notifications, escalations and whitelisted actions. Arbitrary code is not allowed.
                    </p>
                </div>

                <YajraTable
                    ajaxUrl={`/workflow/${type}/transitions/data`}
                    columns={transitionColumns}
                    variant="table"
                    toolbar={
                        <div className="flex flex-wrap items-center gap-2">
                            <select
                                aria-label="From status"
                                value={fromFilter}
                                onChange={(e) => setFromFilter(e.target.value)}
                                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
                            >
                                <option value="">From: All</option>
                                {statuses.map((status) => (
                                    <option key={status.key} value={status.key}>
                                        From: {status.label}
                                    </option>
                                ))}
                            </select>

                            <select
                                aria-label="To status"
                                value={toFilter}
                                onChange={(e) => setToFilter(e.target.value)}
                                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
                            >
                                <option value="">To: All</option>
                                {statuses.map((status) => (
                                    <option key={status.key} value={status.key}>
                                        To: {status.label}
                                    </option>
                                ))}
                            </select>

                            {hasActiveTransitionFilters && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={handleClearTransitionFilters}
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
                                    <DropdownMenuItem onClick={() => handleExportTransitions('csv')}>
                                        Download as CSV
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onClick={() => handleExportTransitions('xlsx')}>
                                        Download as Excel
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuLabel className="text-xs">Background Export</DropdownMenuLabel>
                                    <DropdownMenuItem onClick={() => handleExportTransitions('csv', true)}>
                                        Queue CSV in Background
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onClick={() => handleExportTransitions('xlsx', true)}>
                                        Queue Excel in Background
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>

                            {can.manage && (
                                <Button size="sm" onClick={openAdd} className="h-10">
                                    <Plus className="mr-1 h-4 w-4" />
                                    Add allowed move
                                </Button>
                            )}
                        </div>
                    }
                    params={{
                        from: fromFilter,
                        to: toFilter,
                    }}
                    reloadKey={reloadKey}
                    onAction={onTransitionAction}
                />
            </section>

            {/* Edit definition */}
            <Dialog open={definitionOpen} onOpenChange={(open) => !open && setDefinitionOpen(false)}>
                <DialogContent className="sm:max-w-xl">
                    <form onSubmit={submitDefinition} className="grid gap-4" noValidate>
                        <DialogHeader>
                            <DialogTitle>Edit definition</DialogTitle>
                            <DialogDescription>Version {definition.version}. Saving a change creates a new version of this workflow.</DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FieldBlock label="Name" htmlFor="wf_name" error={definitionForm.errors.name}>
                                <Input id="wf_name" value={definitionForm.data.name} onChange={(e) => definitionForm.setData('name', e.target.value)} />
                            </FieldBlock>
                            <FieldBlock label="Trigger" htmlFor="wf_trigger" error={definitionForm.errors.trigger}>
                                <Select value={definitionForm.data.trigger} onValueChange={(value) => definitionForm.setData('trigger', value)}>
                                    <SelectTrigger id="wf_trigger" className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="status_change">Status change</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FieldBlock>
                            <div className="sm:col-span-2">
                                <FieldBlock label="Description" htmlFor="wf_description" error={definitionForm.errors.description}>
                                    <Textarea id="wf_description" rows={2} value={definitionForm.data.description} onChange={(e) => definitionForm.setData('description', e.target.value)} />
                                </FieldBlock>
                            </div>
                            <FieldBlock label="Effective from" htmlFor="wf_from" error={definitionForm.errors.effective_from}>
                                <Input id="wf_from" type="date" value={definitionForm.data.effective_from} onChange={(e) => definitionForm.setData('effective_from', e.target.value)} />
                            </FieldBlock>
                            <FieldBlock label="Effective to" htmlFor="wf_to" error={definitionForm.errors.effective_to}>
                                <Input id="wf_to" type="date" value={definitionForm.data.effective_to} onChange={(e) => definitionForm.setData('effective_to', e.target.value)} />
                            </FieldBlock>
                            <div className="flex items-center justify-between rounded-xl bg-muted/70 px-4 py-3 sm:col-span-2">
                                <div>
                                    <label htmlFor="wf_active" className="text-sm font-semibold">
                                        Active
                                    </label>
                                    <p className="text-xs text-muted-foreground">Inactive or out-of-date definitions skip notifications and escalations.</p>
                                </div>
                                <Switch id="wf_active" checked={definitionForm.data.is_active} onCheckedChange={(checked) => definitionForm.setData('is_active', checked)} />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setDefinitionOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={definitionForm.processing}>
                                Save definition
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Add / edit move */}
            <Dialog open={moveOpen} onOpenChange={(open) => !open && closeMove()}>
                <DialogContent className="max-h-[92vh] gap-0 overflow-hidden p-0 sm:max-w-[640px]">
                    <form onSubmit={submit} noValidate className="flex max-h-[92vh] min-h-0 flex-col">
                        <DialogHeader className="shrink-0 border-b border-border px-7 pt-6 pb-4">
                            <DialogTitle className="text-lg">{editingMove ? 'Edit move' : 'Add move'}</DialogTitle>
                            <DialogDescription asChild>
                                <div className="flex items-center gap-2.5">
                                    {form.data.from_key && form.data.to_key ? (
                                        <>
                                            <StatusPill statusKey={form.data.from_key} label={statusLabel(form.data.from_key)} color={statusMap[form.data.from_key]?.color} />
                                            <ArrowRight className="size-4 text-muted-foreground" aria-hidden />
                                            <StatusPill statusKey={form.data.to_key} label={statusLabel(form.data.to_key)} color={statusMap[form.data.to_key]?.color} />
                                        </>
                                    ) : (
                                        <span>Choose where a record can move from and to.</span>
                                    )}
                                </div>
                            </DialogDescription>
                        </DialogHeader>

                        <div className="min-h-0 flex-1 space-y-5 overflow-y-auto px-7 py-5">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FieldBlock label="From" htmlFor="from_key" error={form.errors.from_key}>
                                    <StatusSelect id="from_key" value={form.data.from_key} onChange={(value) => form.setData('from_key', value)} statuses={statuses} placeholder="Choose a status" />
                                </FieldBlock>
                                <FieldBlock label="To" htmlFor="to_key" error={form.errors.to_key}>
                                    <StatusSelect id="to_key" value={form.data.to_key} onChange={(value) => form.setData('to_key', value)} statuses={statuses} placeholder="Choose a status" />
                                </FieldBlock>
                            </div>

                            <FieldBlock label="Required fields" error={form.errors.required_fields}>
                                {chipGroup('required_fields', field_options)}
                            </FieldBlock>

                            <FieldBlock label="Approval permission" htmlFor="required_permission" error={form.errors.required_permission} hint="Checked for the record being changed, within the person's scope.">
                                <Select value={form.data.required_permission || NONE} onValueChange={(value) => form.setData('required_permission', value === NONE ? '' : value)}>
                                    <SelectTrigger id="required_permission" className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NONE}>No approval needed</SelectItem>
                                        {permission_options.map((permission) => (
                                            <SelectItem key={permission.name} value={permission.name}>
                                                {permission.label} ({permission.name})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FieldBlock>

                            <div className="space-y-2.5">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-semibold text-muted-foreground">Conditions</span>
                                    <span className="text-xs text-muted-foreground">Safe comparisons only</span>
                                </div>
                                {form.errors.conditions && <p className="text-xs font-medium text-destructive">{form.errors.conditions}</p>}
                                {form.data.conditions.length === 0 && <p className="rounded-xl bg-muted/60 px-4 py-3 text-sm text-muted-foreground">No conditions. The move is always allowed when other rules pass.</p>}
                                {form.data.conditions.map((condition, index) => (
                                    <div key={index} className="grid grid-cols-[1fr_6.5rem] gap-2 sm:grid-cols-[11rem_6.5rem_1fr_2.75rem]">
                                        <Select value={condition.field} onValueChange={(value) => updateCondition(index, { field: value })}>
                                            <SelectTrigger aria-label="Condition field" className="w-full">
                                                <SelectValue placeholder="Field" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {condition_field_options.map((field) => (
                                                    <SelectItem key={field} value={field}>
                                                        {fieldLabel(field)}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <Select value={condition.op} onValueChange={(value) => updateCondition(index, { op: value })}>
                                            <SelectTrigger aria-label="Condition operator" className="w-full">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {condition_operators.map((op) => (
                                                    <SelectItem key={op} value={op}>
                                                        {op}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <Input aria-label="Condition value" placeholder="Value" className="col-span-2 sm:col-span-1" value={condition.value ?? ''} onChange={(e) => updateCondition(index, { value: e.target.value })} disabled={condition.op === 'filled' || condition.op === 'blank'} />
                                        <Button type="button" variant="outline" size="icon" className="size-11 justify-self-end text-destructive hover:bg-red-50 hover:text-destructive sm:justify-self-auto" onClick={() => form.setData('conditions', form.data.conditions.filter((_, i) => i !== index))} aria-label="Remove condition">
                                            <Trash2 />
                                        </Button>
                                    </div>
                                ))}
                                <button type="button" onClick={() => form.setData('conditions', [...form.data.conditions, emptyCondition()])} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-primary hover:underline">
                                    <Plus className="size-3.5" /> Add condition
                                </button>
                            </div>

                            <FieldBlock label="Notify" error={form.errors.notify_targets}>
                                {chipGroup('notify_targets', notify_options)}
                            </FieldBlock>

                            <div className="grid gap-4 sm:grid-cols-[11rem_1fr]">
                                <FieldBlock label="Escalate after (hours)" htmlFor="escalate_after_hours" error={form.errors.escalate_after_hours} hint="Optional reminder if the record stays in the target status too long.">
                                    <Input id="escalate_after_hours" type="number" min={1} value={form.data.escalate_after_hours} onChange={(e) => form.setData('escalate_after_hours', e.target.value)} />
                                </FieldBlock>
                                <FieldBlock label="Escalate to" error={form.errors.escalate_targets}>
                                    {chipGroup('escalate_targets', notify_options)}
                                </FieldBlock>
                            </div>

                            {action_options.length > 0 && (
                                <FieldBlock label="Actions" error={form.errors.actions} hint="Whitelist only. No custom code.">
                                    {chipGroup('actions', action_options)}
                                </FieldBlock>
                            )}
                        </div>

                        <div className="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-border px-7 py-4">
                            <p className="text-xs text-muted-foreground">Saving updates this move's rules and bumps the workflow version to {definition.version + 1}.</p>
                            <div className="flex gap-2">
                                <Button type="button" variant="outline" onClick={closeMove}>
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={form.processing || form.data.from_key === '' || form.data.to_key === ''}>
                                    Save move
                                </Button>
                            </div>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Remove move */}
            <AlertDialog open={removeTarget !== null} onOpenChange={(open) => !open && setRemoveTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Remove {removeTarget?.from_label} → {removeTarget?.to_label}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>Records will no longer be able to change status along this move. This bumps the workflow version.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (removeTarget) {
                                    remove(removeTarget);
                                }
                                setRemoveTarget(null);
                            }}
                        >
                            Remove move
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
            {/* Add Status Dialog */}
            <Dialog open={addStatusOpen} onOpenChange={setAddStatusOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Add Workflow Status</DialogTitle>
                        <DialogDescription>
                            Create a new workflow status for {typeLabel}.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleCreateStatus} className="space-y-4 pt-2">
                        <FieldBlock label="Status Name" error={addStatusForm.errors.label} required>
                            <Input
                                placeholder="e.g. In Review"
                                value={addStatusForm.data.label}
                                onChange={(e) => {
                                    const val = e.target.value;
                                    const generatedKey = val.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
                                    addStatusForm.setData((data) => ({
                                        ...data,
                                        label: val,
                                        key: data.key === '' || data.key === data.label.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '') ? generatedKey : data.key,
                                    }));
                                }}
                                autoFocus
                            />
                        </FieldBlock>

                        <FieldBlock label="System Key (unique machine slug)" error={addStatusForm.errors.key} required>
                            <Input
                                placeholder="e.g. in_review"
                                value={addStatusForm.data.key}
                                onChange={(e) => addStatusForm.setData('key', e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, ''))}
                            />
                        </FieldBlock>

                        <div className="space-y-1.5">
                            <label className="text-xs font-semibold text-muted-foreground">Color Tone</label>
                            <div className="flex flex-wrap gap-2">
                                {Object.entries(colorPalette).map(([colorKey, cfg]) => {
                                    const isSelected = addStatusForm.data.color === colorKey;
                                    return (
                                        <button
                                            key={colorKey}
                                            type="button"
                                            onClick={() => addStatusForm.setData('color', colorKey)}
                                            className={cn(
                                                'flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition-all',
                                                isSelected ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'border-border hover:bg-muted/50'
                                            )}
                                        >
                                            <span className="size-2.5 rounded-full shrink-0" style={{ backgroundColor: cfg.hex }} />
                                            {cfg.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="space-y-3 rounded-lg border border-border p-3 bg-muted/20">
                            <h4 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Behavioral Flags</h4>
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs font-semibold">Terminal Status</p>
                                    <p className="text-[11px] text-muted-foreground">Marks an end state (e.g. closed, cancelled)</p>
                                </div>
                                <Switch
                                    checked={addStatusForm.data.is_terminal}
                                    onCheckedChange={(checked) => addStatusForm.setData('is_terminal', checked)}
                                />
                            </div>
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs font-semibold">Closed Status</p>
                                    <p className="text-[11px] text-muted-foreground">Marks entity as closed/read-only</p>
                                </div>
                                <Switch
                                    checked={addStatusForm.data.is_closed}
                                    onCheckedChange={(checked) => addStatusForm.setData('is_closed', checked)}
                                />
                            </div>
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs font-semibold">Requires Reason</p>
                                    <p className="text-[11px] text-muted-foreground">User must supply reason when moving here</p>
                                </div>
                                <Switch
                                    checked={addStatusForm.data.requires_reason}
                                    onCheckedChange={(checked) => addStatusForm.setData('requires_reason', checked)}
                                />
                            </div>
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs font-semibold">Gates Dependencies</p>
                                    <p className="text-[11px] text-muted-foreground">Blocks downstream items while in this status</p>
                                </div>
                                <Switch
                                    checked={addStatusForm.data.gates_dependencies}
                                    onCheckedChange={(checked) => addStatusForm.setData('gates_dependencies', checked)}
                                />
                            </div>
                            {(type === 'ticket' || type === 'bpo_ticket') && (
                                <>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-semibold">Resolves Ticket</p>
                                            <p className="text-[11px] text-muted-foreground">Sets resolved timestamp, unblocks tasks, eligible for auto-close</p>
                                        </div>
                                        <Switch
                                            checked={addStatusForm.data.is_resolved}
                                            onCheckedChange={(checked) => addStatusForm.setData('is_resolved', checked)}
                                        />
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-semibold">Pauses SLA Clock</p>
                                            <p className="text-[11px] text-muted-foreground">Freezes SLA timers while waiting on external response</p>
                                        </div>
                                        <Switch
                                            checked={addStatusForm.data.pauses_sla}
                                            onCheckedChange={(checked) => addStatusForm.setData('pauses_sla', checked)}
                                        />
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-semibold">Blocked State</p>
                                            <p className="text-[11px] text-muted-foreground">Sends blocked notification when entering this status</p>
                                        </div>
                                        <Switch
                                            checked={addStatusForm.data.is_blocked}
                                            onCheckedChange={(checked) => addStatusForm.setData('is_blocked', checked)}
                                        />
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-semibold">Auto-Reopen Target</p>
                                            <p className="text-[11px] text-muted-foreground">Target status when a resolved ticket reopens on reply</p>
                                        </div>
                                        <Switch
                                            checked={addStatusForm.data.is_reopen_target}
                                            onCheckedChange={(checked) => addStatusForm.setData('is_reopen_target', checked)}
                                        />
                                    </div>
                                </>
                            )}
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setAddStatusOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={addStatusForm.processing}>
                                Create Status
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Status Dialog */}
            <Dialog open={editingStatus !== null} onOpenChange={(open) => !open && setEditingStatus(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Edit Status: {editingStatus?.label}</DialogTitle>
                        <DialogDescription>
                            Key: <code className="font-mono text-xs text-muted-foreground">{editingStatus?.key}</code>
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleUpdateStatus} className="space-y-4 pt-2">
                        <FieldBlock label="Status Name" error={editStatusForm.errors.label} required>
                            <Input
                                value={editStatusForm.data.label}
                                onChange={(e) => editStatusForm.setData('label', e.target.value)}
                                autoFocus
                            />
                        </FieldBlock>

                        <div className="space-y-1.5">
                            <label className="text-xs font-semibold text-muted-foreground">Color Tone</label>
                            <div className="flex flex-wrap gap-2">
                                {Object.entries(colorPalette).map(([colorKey, cfg]) => {
                                    const isSelected = editStatusForm.data.color === colorKey;
                                    return (
                                        <button
                                            key={colorKey}
                                            type="button"
                                            onClick={() => editStatusForm.setData('color', colorKey)}
                                            className={cn(
                                                'flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition-all',
                                                isSelected ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'border-border hover:bg-muted/50'
                                            )}
                                        >
                                            <span className="size-2.5 rounded-full shrink-0" style={{ backgroundColor: cfg.hex }} />
                                            {cfg.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="space-y-3 rounded-lg border border-border p-3 bg-muted/20">
                            <h4 className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Behavioral Flags</h4>
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs font-semibold">Terminal Status</p>
                                    <p className="text-[11px] text-muted-foreground">Marks an end state (e.g. closed, cancelled)</p>
                                </div>
                                <Switch
                                    checked={editStatusForm.data.is_terminal}
                                    onCheckedChange={(checked) => editStatusForm.setData('is_terminal', checked)}
                                />
                            </div>
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs font-semibold">Closed Status</p>
                                    <p className="text-[11px] text-muted-foreground">Marks entity as closed/read-only</p>
                                </div>
                                <Switch
                                    checked={editStatusForm.data.is_closed}
                                    onCheckedChange={(checked) => editStatusForm.setData('is_closed', checked)}
                                />
                            </div>
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs font-semibold">Requires Reason</p>
                                    <p className="text-[11px] text-muted-foreground">User must supply reason when moving here</p>
                                </div>
                                <Switch
                                    checked={editStatusForm.data.requires_reason}
                                    onCheckedChange={(checked) => editStatusForm.setData('requires_reason', checked)}
                                />
                            </div>
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs font-semibold">Gates Dependencies</p>
                                    <p className="text-[11px] text-muted-foreground">Blocks downstream items while in this status</p>
                                </div>
                                <Switch
                                    checked={editStatusForm.data.gates_dependencies}
                                    onCheckedChange={(checked) => editStatusForm.setData('gates_dependencies', checked)}
                                />
                            </div>
                            {(type === 'ticket' || type === 'bpo_ticket') && (
                                <>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-semibold">Resolves Ticket</p>
                                            <p className="text-[11px] text-muted-foreground">Sets resolved timestamp, unblocks tasks, eligible for auto-close</p>
                                        </div>
                                        <Switch
                                            checked={editStatusForm.data.is_resolved}
                                            onCheckedChange={(checked) => editStatusForm.setData('is_resolved', checked)}
                                        />
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-semibold">Pauses SLA Clock</p>
                                            <p className="text-[11px] text-muted-foreground">Freezes SLA timers while waiting on external response</p>
                                        </div>
                                        <Switch
                                            checked={editStatusForm.data.pauses_sla}
                                            onCheckedChange={(checked) => editStatusForm.setData('pauses_sla', checked)}
                                        />
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-semibold">Blocked State</p>
                                            <p className="text-[11px] text-muted-foreground">Sends blocked notification when entering this status</p>
                                        </div>
                                        <Switch
                                            checked={editStatusForm.data.is_blocked}
                                            onCheckedChange={(checked) => editStatusForm.setData('is_blocked', checked)}
                                        />
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-semibold">Auto-Reopen Target</p>
                                            <p className="text-[11px] text-muted-foreground">Target status when a resolved ticket reopens on reply</p>
                                        </div>
                                        <Switch
                                            checked={editStatusForm.data.is_reopen_target}
                                            onCheckedChange={(checked) => editStatusForm.setData('is_reopen_target', checked)}
                                        />
                                    </div>
                                </>
                            )}
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setEditingStatus(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={editStatusForm.processing}>
                                Save Changes
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
