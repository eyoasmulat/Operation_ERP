import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useCallback, useEffect, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '@/components/access/ui';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import FormDialog from '@/components/performance/form-dialog';
import { goalTarget } from '@/components/performance/goal-list';
import type { GoalRow, Option } from '@/types/performance';

type Props = {
    filters: { type?: string; status?: string; cycle_id?: string; mine?: string; q?: string };
    options: { statuses: string[]; cycles: Option[]; employees: Option[]; units: Option[]; parents: Option[] };
    own_employee_id: number | null;
    can: { manage_employees: boolean; team: boolean };
};

type Detail = GoalRow & { can: { agree: boolean; progress: boolean; finish: boolean; propose: boolean; delete: boolean }; updates: { id: number; value: string | null; note: string | null; by: string | null; at: string | null }[] };

const columns: YajraColumn[] = [
    { data: 'goal', title: 'Goal', searchable: false, orderable: false },
    { data: 'target', title: 'Target', searchable: false, orderable: false },
    { data: 'progress', title: 'Progress', searchable: false, orderable: false },
    { data: 'deadline', title: 'Due', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'actions', title: '', searchable: false, orderable: false, className: 'text-right' },
];

export default function Goals() {
    const { filters, options, own_employee_id, can } = usePage<Props>().props;
    const [status, setStatus] = useState(filters.status ?? '');
    const [type, setType] = useState(filters.type ?? '');
    const [cycle, setCycle] = useState(filters.cycle_id ?? '');
    const [mine, setMine] = useState(filters.mine === '1');
    const [q, setQ] = useState(filters.q ?? '');
    const [selected, setSelected] = useState<number | null>(null);
    const [reload, setReload] = useState(0);
    const [creating, setCreating] = useState(false);

    const params: Record<string, string> = {};
    if (status) params.status = status;
    if (type) params.type = type;
    if (cycle) params.cycle_id = cycle;
    if (mine) params.mine = '1';
    if (q) params.q = q;

    const onAction = useCallback((action: string, data: DOMStringMap) => { if (action === 'open' && data.id) setSelected(Number(data.id)); }, []);

    return (
        <AccessShell title="Goals" description="Employee and team objectives with measurable targets. A goal counts once the other side has agreed it." actions={<button className={primaryButton} onClick={() => setCreating(true)}>New goal</button>}>
            <Link href="/performance" className="text-sm font-medium text-primary hover:underline">All performance</Link>
            <Card>
                <form className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" onSubmit={(e) => e.preventDefault()} aria-label="Goal filters">
                    <input aria-label="Search goals" className={inputClass} placeholder="Search title" value={q} onChange={(e) => setQ(e.target.value)} />
                    <select aria-label="Type" className={inputClass} value={type} onChange={(e) => setType(e.target.value)}><option value="">All types</option><option value="employee">Employee</option><option value="team">Team</option></select>
                    <select aria-label="Status" className={inputClass} value={status} onChange={(e) => setStatus(e.target.value)}><option value="">All statuses</option>{options.statuses.map((s) => <option key={s} value={s}>{s.replace(/_/g, ' ')}</option>)}</select>
                    <select aria-label="Cycle" className={inputClass} value={cycle} onChange={(e) => setCycle(e.target.value)}><option value="">All cycles</option>{options.cycles.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}</select>
                    {own_employee_id !== null && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={mine} onChange={(e) => setMine(e.target.checked)} /> Only mine</label>}
                </form>
            </Card>
            <div className="overflow-x-auto"><YajraTable ajaxUrl="/performance/goals/data" columns={columns} order={null} params={params} reloadKey={reload} emptyMessage="No goals match." onAction={onAction} /></div>
            <GoalDialog id={selected} onClose={() => setSelected(null)} onChanged={() => setReload((n) => n + 1)} />
            <CreateGoal open={creating} onClose={() => setCreating(false)} options={options} ownId={own_employee_id} can={can} onDone={() => setReload((n) => n + 1)} />
        </AccessShell>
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
        response.ok ? setGoal((await response.json()) as Detail) : setError('This goal is not available to you.');
    }, [id]);

    useEffect(() => { setGoal(null); setError(null); setValue(''); setNote(''); void load(); }, [load]);

    const act = (path: string, data: Record<string, unknown> = {}) => router.post(`/performance/goals/${id}/${path}`, data, { preserveScroll: true, onSuccess: () => { onChanged(); void load(); } });

    return (
        <FormDialog open={id !== null} title={goal?.title ?? 'Goal'} description={goal ? `${goalTarget(goal)} · due ${goal.deadline ?? '—'}` : 'Loading…'} confirmLabel="Close" onConfirm={onClose} onCancel={onClose}>
            {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
            {goal && (
                <div className="space-y-4 text-sm">
                    <p><Badge tone="slate">{goal.status.replace(/_/g, ' ')}</Badge> {goal.progress_percent !== null && <span className="ml-2">{goal.progress_percent}% of target</span>}</p>
                    {goal.description && <p className="whitespace-pre-wrap">{goal.description}</p>}
                    <div className="flex flex-wrap gap-3">
                        {goal.can.propose && <button className={linkButton} onClick={() => act('propose')}>Propose for agreement</button>}
                        {goal.can.agree && <button className={primaryButton} onClick={() => act('agree')}>Agree this goal</button>}
                        {goal.can.finish && ['achieved', 'partially_achieved', 'missed', 'cancelled'].map((o) => <button key={o} className={linkButton} onClick={() => act('finish', { outcome: o })}>Mark {o.replace(/_/g, ' ')}</button>)}
                    </div>
                    {goal.can.progress && (
                        <form className="space-y-2" onSubmit={(e: FormEvent) => { e.preventDefault(); act('progress', { value, note }); setValue(''); setNote(''); }}>
                            <Field label={goal.measure_type === 'boolean' ? 'Done? (1 = yes, 0 = no)' : goal.measure_type === 'milestone' ? 'Percent complete' : 'Current value'} htmlFor="progress-value"><input id="progress-value" type="number" step="any" className={inputClass} value={value} onChange={(e) => setValue(e.target.value)} /></Field>
                            <Field label="Note" htmlFor="progress-note"><input id="progress-note" className={inputClass} value={note} onChange={(e) => setNote(e.target.value)} /></Field>
                            <button className={primaryButton} disabled={value === ''}>Record progress</button>
                        </form>
                    )}
                    <div><p className="font-semibold">Progress history</p>
                        {goal.updates.length === 0 ? <p className="text-muted-foreground">No updates yet.</p> : <ul className="mt-1 space-y-1">{goal.updates.map((u) => <li key={u.id}>{u.at ? new Date(u.at).toLocaleDateString() : ''} · {u.value} · {u.by}{u.note && ` — ${u.note}`}</li>)}</ul>}</div>
                </div>
            )}
        </FormDialog>
    );
}

function CreateGoal({ open, onClose, options, ownId, can, onDone }: { open: boolean; onClose: () => void; options: Props['options']; ownId: number | null; can: Props['can']; onDone: () => void }) {
    const form = useForm({ goal_type: 'employee', employee_profile_id: ownId === null ? '' : String(ownId), organizational_unit_id: '', performance_cycle_id: '', parent_goal_id: '', title: '', description: '', measure_type: 'numeric', unit: '', baseline: '', target_value: '', weight: '', start_date: '', deadline: '' });
    const set = (k: keyof typeof form.data, v: string) => form.setData(k, v as never);
    const numeric = form.data.measure_type === 'numeric' || form.data.measure_type === 'percentage';

    function submit() {
        form.transform((d) => Object.fromEntries(Object.entries({ ...d, employee_profile_id: d.goal_type === 'employee' ? d.employee_profile_id : '', organizational_unit_id: d.goal_type === 'team' ? d.organizational_unit_id : '' }).map(([k, v]) => [k, v === '' ? null : v])) as never).post('/performance/goals', { preserveScroll: true, onSuccess: () => { form.reset(); onDone(); onClose(); } });
    }

    return (
        <FormDialog open={open} title="New goal" description="It is proposed to the other side and only counts once agreed." confirmLabel="Propose goal" onConfirm={submit} onCancel={onClose}>
            <div className="max-h-[60vh] space-y-3 overflow-y-auto pr-1">
                <Field label="Type" htmlFor="g-type" error={form.errors.goal_type}><select id="g-type" className={inputClass} value={form.data.goal_type} onChange={(e) => set('goal_type', e.target.value)}><option value="employee">Employee objective</option>{can.team && <option value="team">Team objective</option>}</select></Field>
                {form.data.goal_type === 'employee' ? (
                    <Field label="Employee" htmlFor="g-emp" error={form.errors.employee_profile_id}><select id="g-emp" className={inputClass} value={form.data.employee_profile_id} onChange={(e) => set('employee_profile_id', e.target.value)}>
                        {ownId !== null && <option value={String(ownId)}>Me</option>}{options.employees.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
                ) : (
                    <Field label="Unit" htmlFor="g-unit" error={form.errors.organizational_unit_id}><select id="g-unit" className={inputClass} value={form.data.organizational_unit_id} onChange={(e) => set('organizational_unit_id', e.target.value)}><option value="">Choose a unit</option>{options.units.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
                )}
                <Field label="Title" htmlFor="g-title" error={form.errors.title}><input id="g-title" className={inputClass} value={form.data.title} onChange={(e) => set('title', e.target.value)} /></Field>
                <Field label="Description" htmlFor="g-desc"><textarea id="g-desc" className={`${inputClass} h-auto min-h-20 py-2`} value={form.data.description} onChange={(e) => set('description', e.target.value)} /></Field>
                <Field label="How it is measured" htmlFor="g-measure" error={form.errors.measure_type}><select id="g-measure" className={inputClass} value={form.data.measure_type} onChange={(e) => set('measure_type', e.target.value)}><option value="numeric">A number</option><option value="percentage">A percentage</option><option value="boolean">Done / not done</option><option value="milestone">Milestones (% complete)</option></select></Field>
                {numeric && <div className="grid grid-cols-3 gap-2">
                    <Field label="Baseline" htmlFor="g-base"><input id="g-base" type="number" step="any" className={inputClass} value={form.data.baseline} onChange={(e) => set('baseline', e.target.value)} /></Field>
                    <Field label="Target" htmlFor="g-target" error={form.errors.target_value}><input id="g-target" type="number" step="any" className={inputClass} value={form.data.target_value} onChange={(e) => set('target_value', e.target.value)} /></Field>
                    <Field label="Unit" htmlFor="g-unit-label"><input id="g-unit-label" className={inputClass} value={form.data.unit} onChange={(e) => set('unit', e.target.value)} /></Field></div>}
                <div className="grid grid-cols-2 gap-2">
                    <Field label="Cycle" htmlFor="g-cycle"><select id="g-cycle" className={inputClass} value={form.data.performance_cycle_id} onChange={(e) => set('performance_cycle_id', e.target.value)}><option value="">No cycle</option>{options.cycles.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
                    <Field label="Weight %" htmlFor="g-weight" error={form.errors.weight}><input id="g-weight" type="number" min={0} max={100} className={inputClass} value={form.data.weight} onChange={(e) => set('weight', e.target.value)} /></Field>
                </div>
                <Field label="Aligns with team goal" htmlFor="g-parent"><select id="g-parent" className={inputClass} value={form.data.parent_goal_id} onChange={(e) => set('parent_goal_id', e.target.value)}><option value="">None</option>{options.parents.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
                <Field label="Due date" htmlFor="g-due" error={form.errors.deadline}><input id="g-due" type="date" className={inputClass} value={form.data.deadline} onChange={(e) => set('deadline', e.target.value)} /></Field>
                {(form.errors as Record<string, string>).goal && <p role="alert" className="text-sm text-destructive">{(form.errors as Record<string, string>).goal}</p>}
            </div>
        </FormDialog>
    );
}
