
import { router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, Download, Plus, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Badge } from '../../components/access/ui';
import { FilterCheck, FilterSelect } from '../../components/common/filter-select';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { FormRow, SelectBox } from '../../components/performance/form-controls';
import FormDialog from '../../components/performance/form-dialog';
import { goalTarget } from '../../components/performance/goal-list';
import PerformancePage from '../../components/performance/performance-page';
import { PercentBar } from '../../components/performance/progress-row';
import FormField from '@/components/ui/form-field';
import { Button } from '../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../components/shadcn/dropdown-menu';
import { Input } from '../../components/shadcn/input';
import { Textarea } from '../../components/shadcn/textarea';
import type { GoalRow, Option } from '../../types/performance';

type Props = {
    filters: { type?: string; status?: string; cycle_id?: string; mine?: string; q?: string };
    options: { statuses: string[]; cycles: Option[]; employees: Option[]; units: Option[]; parents: Option[] };
    own_employee_id: number | null;
    can: { manage_employees: boolean; team: boolean };
};

type Detail = GoalRow & {
    can: { agree: boolean; progress: boolean; finish: boolean; propose: boolean; delete: boolean };
    updates: { id: number; value: string | null; note: string | null; by: string | null; at: string | null }[];
};

const columns: YajraColumn[] = [
    { data: 'goal', title: 'Goal', searchable: false, orderable: false },
    { data: 'type', title: 'Type', searchable: false, orderable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'target', title: 'Target', searchable: false, orderable: false },
    { data: 'progress', title: 'Progress', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'weight', title: 'Weight', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right w-20' },
];

const humanize = (value: string) => value.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

export default function Goals() {
    const { filters, options, own_employee_id, can } = usePage<Props>().props;
    const [status, setStatus] = useState(filters.status ?? '');
    const [type, setType] = useState(filters.type ?? '');
    const [cycle, setCycle] = useState(filters.cycle_id ?? '');
    const [mine, setMine] = useState(filters.mine === '1');
    const [selected, setSelected] = useState<number | null>(null);
    const [reload, setReload] = useState(0);
    const [creating, setCreating] = useState(false);

    const params: Record<string, string> = {};
    if (status) params.status = status;
    if (type) params.type = type;
    if (cycle) params.cycle_id = cycle;
    if (mine) params.mine = '1';

    const hasActiveFilters = Boolean(status || type || cycle || mine);

    function clearFilters() {
        setStatus('');
        setType('');
        setCycle('');
        setMine(false);
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>('.dataTables_filter input, input[type="search"]');
        const currentSearch = searchInput?.value || '';

        const exportParams = new URLSearchParams({
            format,
            ...(type ? { type } : {}),
            ...(status ? { status } : {}),
            ...(cycle ? { cycle_id: cycle } : {}),
            ...(mine ? { mine: '1' } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/performance/goals/export?${exportParams.toString()}`;
    }

    const onAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'open' && data.id) setSelected(Number(data.id));
    }, []);

    const goalToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <FilterSelect label="Type" value={type} onChange={setType} options={[{ value: 'employee', label: 'Employee' }, { value: 'team', label: 'Team' }]} />
            <FilterSelect label="Status" value={status} onChange={setStatus} options={options.statuses.map((s) => ({ value: s, label: humanize(s) }))} />
            <FilterSelect label="Cycle" value={cycle} onChange={setCycle} options={options.cycles} />
            {own_employee_id !== null && <FilterCheck id="goals-mine" label="Only mine" checked={mine} onChange={setMine} />}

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
        <PerformancePage
            section="goals"
            title="Goals"
            description="Employee and team objectives with measurable targets. A goal counts once the other side has agreed it."
            actions={
                <Button onClick={() => setCreating(true)}>
                    <Plus aria-hidden /> New goal
                </Button>
            }
        >
            <YajraTable
                ajaxUrl="/performance/goals/data"
                columns={columns}
                order={null}
                params={params}
                toolbar={goalToolbar}
                reloadKey={reload}
                variant="table"
                itemsLabel="goals"
                searchPlaceholder="Search goals by title, employee or team"
                emptyMessage="No goals match."
                onAction={onAction}
            />

            <GoalDialog id={selected} onClose={() => setSelected(null)} onChanged={() => setReload((n) => n + 1)} />
            <CreateGoal open={creating} onClose={() => setCreating(false)} options={options} ownId={own_employee_id} can={can} onDone={() => setReload((n) => n + 1)} />
        </PerformancePage>
    );
}

function GoalDialog({ id, onClose, onChanged }: { id: number | null; onClose: () => void; onChanged: () => void }) {
    const [goal, setGoal] = useState<Detail | null>(null);
    const [value, setValue] = useState('');
    const [note, setNote] = useState('');
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        if (id === null) return;
        const response = await fetch(`/performance/goals/${id}`, { headers: { Accept: 'application/json' } });
        if (response.ok) {
            setGoal((await response.json()) as Detail);
        } else {
            setError('This goal is not available to you.');
        }
    }, [id]);

    useEffect(() => {
        setGoal(null);
        setError(null);
        setValue('');
        setNote('');
        void load();
    }, [load]);

    const act = (path: string, data: Record<string, any> = {}) =>
        router.post(`/performance/goals/${id}/${path}`, data, {
            preserveScroll: true,
            onSuccess: () => {
                onChanged();
                void load();
            },
        });

    return (
        <FormDialog
            open={id !== null}
            title={goal?.title ?? 'Goal'}
            description={goal ? `${goalTarget(goal)} · due ${goal.deadline ?? '—'}` : 'Loading…'}
            confirmLabel="Close"
            hideCancel
            onConfirm={onClose}
            onCancel={onClose}
        >
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            {goal && (
                <div className="space-y-4 pb-2 text-sm">
                    <div className="flex flex-wrap items-center gap-3">
                        <Badge tone="slate">{humanize(goal.status)}</Badge>
                        {goal.progress_percent !== null && <PercentBar percent={goal.progress_percent} className="w-40" />}
                    </div>
                    {goal.description && <p className="whitespace-pre-wrap">{goal.description}</p>}
                    <div className="flex flex-wrap gap-2">
                        {goal.can.propose && (
                            <Button size="sm" variant="outline" onClick={() => act('propose')}>
                                Propose for agreement
                            </Button>
                        )}
                        {goal.can.agree && (
                            <Button size="sm" onClick={() => act('agree')}>
                                Agree this goal
                            </Button>
                        )}
                        {goal.can.finish &&
                            ['achieved', 'partially_achieved', 'missed', 'cancelled'].map((o) => (
                                <Button key={o} size="sm" variant="outline" onClick={() => act('finish', { outcome: o })}>
                                    Mark {o.replace(/_/g, ' ')}
                                </Button>
                            ))}
                    </div>
                    {goal.can.progress && (
                        <form
                            className="space-y-3 rounded-xl bg-muted/60 p-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                act('progress', { value, note });
                                setValue('');
                                setNote('');
                            }}
                        >
                            <FormRow label={goal.measure_type === 'boolean' ? 'Done? (1 = yes, 0 = no)' : goal.measure_type === 'milestone' ? 'Percent complete' : 'Current value'} htmlFor="progress-value">
                                <Input id="progress-value" type="number" step="any" value={value} onChange={(e) => setValue(e.target.value)} />
                            </FormRow>
                            <FormRow label="Note" htmlFor="progress-note">
                                <Input id="progress-note" value={note} onChange={(e) => setNote(e.target.value)} />
                            </FormRow>
                            <Button size="sm" disabled={value === ''}>
                                Record progress
                            </Button>
                        </form>
                    )}
                    <div>
                        <p className="font-semibold">Progress history</p>
                        {goal.updates.length === 0 ? (
                            <p className="text-muted-foreground">No updates yet.</p>
                        ) : (
                            <ul className="mt-1 space-y-1">
                                {goal.updates.map((u) => (
                                    <li key={u.id}>
                                        {u.at ? new Date(u.at).toLocaleDateString() : ''} · {u.value} · {u.by}
                                        {u.note && ` — ${u.note}`}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>
            )}
        </FormDialog>
    );
}

function CreateGoal({ open, onClose, options, ownId, can, onDone }: { open: boolean; onClose: () => void; options: Props['options']; ownId: number | null; can: Props['can']; onDone: () => void }) {
    const form = useForm({
        goal_type: 'employee',
        employee_profile_id: ownId === null ? '' : String(ownId),
        organizational_unit_id: '',
        performance_cycle_id: '',
        parent_goal_id: '',
        title: '',
        description: '',
        measure_type: 'numeric',
        unit: '',
        baseline: '',
        target_value: '',
        weight: '',
        start_date: '',
        deadline: '',
    });

    const set = (k: keyof typeof form.data, v: string) => form.setData(k, v as never);
    const numeric = form.data.measure_type === 'numeric' || form.data.measure_type === 'percentage';
    const goalError = (form.errors as Record<string, string>).goal;

    function close() {
        form.clearErrors();
        onClose();
    }

    function submit() {
        form.transform(
            (d) =>
                Object.fromEntries(
                    Object.entries({
                        ...d,
                        employee_profile_id: d.goal_type === 'employee' ? d.employee_profile_id : '',
                        organizational_unit_id: d.goal_type === 'team' ? d.organizational_unit_id : '',
                    }).map(([k, v]) => [k, v === '' ? null : v]),
                ) as never,
        );

        form.post('/performance/goals', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onDone();
                onClose();
            },
        });
    }

    return (
        <FormDialog
            open={open}
            title="New goal"
            description="It is proposed to the other side and only counts once agreed."
            confirmLabel="Propose goal"
            confirmDisabled={form.processing}
            onConfirm={submit}
            onCancel={close}
        >
            <div className="space-y-4 pb-2">
                <FormField label="Title" htmlFor="g-title" required error={form.errors.title}>
                    <Input
                        id="g-title"
                        value={form.data.title}
                        onChange={(e) => set('title', e.target.value)}
                        aria-invalid={!!form.errors.title}
                    />
                </FormField>

                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField label="Type" htmlFor="g-type" required error={form.errors.goal_type}>
                        <SelectBox
                            id="g-type"
                            value={form.data.goal_type}
                            onChange={(v) => set('goal_type', v)}
                            options={[
                                { value: 'employee', label: 'Employee' },
                                ...(can.team ? [{ value: 'team', label: 'Team' }] : []),
                            ]}
                        />
                    </FormField>

                    <FormRow label="Cycle" htmlFor="g-cycle" error={form.errors.performance_cycle_id}>
                        <SelectBox
                            id="g-cycle"
                            value={form.data.performance_cycle_id}
                            onChange={(v) => set('performance_cycle_id', v)}
                            options={options.cycles}
                            allowEmpty
                            placeholder="No cycle"
                        />
                    </FormRow>
                </div>

                {form.data.goal_type === 'employee' ? (
                    <FormField label="Employee" htmlFor="g-emp" required error={form.errors.employee_profile_id}>
                        <SelectBox
                            id="g-emp"
                            value={form.data.employee_profile_id}
                            onChange={(v) => set('employee_profile_id', v)}
                            options={[
                                ...(ownId !== null ? [{ value: String(ownId), label: 'Me' }] : []),
                                ...options.employees,
                            ]}
                            placeholder="Choose an employee"
                        />
                    </FormField>
                ) : (
                    <FormField label="Unit" htmlFor="g-unit" required error={form.errors.organizational_unit_id}>
                        <SelectBox
                            id="g-unit"
                            value={form.data.organizational_unit_id}
                            onChange={(v) => set('organizational_unit_id', v)}
                            options={options.units}
                            placeholder="Choose a unit"
                        />
                    </FormField>
                )}

                <FormField label="How it is measured" htmlFor="g-measure" required error={form.errors.measure_type}>
                    <SelectBox
                        id="g-measure"
                        value={form.data.measure_type}
                        onChange={(v) => set('measure_type', v)}
                        options={[
                            { value: 'numeric', label: 'A number' },
                            { value: 'percentage', label: 'A percentage' },
                            { value: 'boolean', label: 'Done / not done' },
                            { value: 'milestone', label: 'Milestones (% complete)' },
                        ]}
                    />
                </FormField>

                {numeric && (
                    <div className="grid gap-4 sm:grid-cols-3">
                        <FormRow label="Baseline" htmlFor="g-base">
                            <Input
                                id="g-base"
                                type="number"
                                step="any"
                                value={form.data.baseline}
                                onChange={(e) => set('baseline', e.target.value)}
                            />
                        </FormRow>

                        <FormRow label="Target" htmlFor="g-target" error={form.errors.target_value}>
                            <Input
                                id="g-target"
                                type="number"
                                step="any"
                                value={form.data.target_value}
                                onChange={(e) => set('target_value', e.target.value)}
                                aria-invalid={!!form.errors.target_value}
                            />
                        </FormRow>

                        <FormRow label="Unit" htmlFor="g-unit-label">
                            <Input
                                id="g-unit-label"
                                value={form.data.unit}
                                onChange={(e) => set('unit', e.target.value)}
                                placeholder="days"
                            />
                        </FormRow>
                    </div>
                )}

                <div className="grid gap-4 sm:grid-cols-2">
                    <FormRow label="Weight %" htmlFor="g-weight" error={form.errors.weight}>
                        <Input
                            id="g-weight"
                            type="number"
                            min={0}
                            max={100}
                            value={form.data.weight}
                            onChange={(e) => set('weight', e.target.value)}
                            aria-invalid={!!form.errors.weight}
                        />
                    </FormRow>

                    <FormField label="Due date" htmlFor="g-due" required error={form.errors.deadline}>
                        <Input
                            id="g-due"
                            type="date"
                            value={form.data.deadline}
                            onChange={(e) => set('deadline', e.target.value)}
                            aria-invalid={!!form.errors.deadline}
                        />
                    </FormField>
                </div>

                <FormRow label="Aligns with team goal" htmlFor="g-parent">
                    <SelectBox
                        id="g-parent"
                        value={form.data.parent_goal_id}
                        onChange={(v) => set('parent_goal_id', v)}
                        options={options.parents}
                        allowEmpty
                        placeholder="None"
                    />
                </FormRow>

                <FormRow label="Description" htmlFor="g-desc">
                    <Textarea
                        id="g-desc"
                        rows={3}
                        value={form.data.description}
                        onChange={(e) => set('description', e.target.value)}
                    />
                </FormRow>

                {goalError && (
                    <p role="alert" className="text-sm text-destructive">
                        {goalError}
                    </p>
                )}
            </div>
        </FormDialog>
    );
}
