import { FormEvent, Fragment, ReactNode, useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Activity, AlertTriangle, Building2, CalendarClock, Plus, ShieldAlert } from 'lucide-react';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../access/ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../shadcn/dialog';
import { humanize, type ProjectTone } from '../../lib/projects';
import { cn } from '@/lib/utils';

export type RiskHistoryEntry = { id: number; event: string; from: string | null; to: string | null; score: number | null; note: string | null; by: string | null; at: string | null };

export type ProjectRisk = {
    id: number;
    title: string;
    description: string | null;
    category: string | null;
    probability: number;
    impact: number;
    score: number;
    severity: string;
    status: string;
    owner: string | null;
    owner_user_id: number | null;
    mitigation_plan: string | null;
    contingency_plan: string | null;
    target_resolution_date: string | null;
    overdue: boolean;
    resolved: boolean;
    history: RiskHistoryEntry[];
};

export type RiskOptions = {
    categories: string[];
    statuses: string[];
    note_required: string[];
    scale: number[];
    owners: { id: number; label: string }[];
};

const severityTone = (severity: string): ProjectTone => {
    switch (severity) {
        case 'critical':
            return 'red';
        case 'high':
            return 'amber';
        case 'medium':
            return 'indigo';
        default:
            return 'slate';
    }
};

const statusTone = (status: string): ProjectTone => {
    switch (status) {
        case 'open':
            return 'amber';
        case 'monitoring':
            return 'indigo';
        case 'mitigated':
        case 'closed':
            return 'green';
        default:
            return 'slate';
    }
};

const blank = { title: '', description: '', category: '', probability: '3', impact: '3', status: 'open', owner_user_id: '', mitigation_plan: '', contingency_plan: '', target_resolution_date: '', note: '' };

const Th = ({ children }: { children?: ReactNode }) => <th className="px-4 py-2 text-left text-xs font-medium uppercase tracking-wide text-slate-500">{children}</th>;

type Props = { projectId: number; risks: ProjectRisk[]; options: RiskOptions; canManage: boolean; participating: string[] };

export default function RiskRegister({ projectId, risks, options, canManage, participating }: Props) {
    const base = `/projects/${projectId}/risks`;
    const form = useForm({ ...blank });
    const [editing, setEditing] = useState<number | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [open, setOpen] = useState<number | null>(null);
    const [severity, setSeverity] = useState('');
    const [status, setStatus] = useState('');

    const editingRisk = risks.find((risk) => risk.id === editing) ?? null;
    const [min, max] = options.scale;
    const scale = Array.from({ length: max - min + 1 }, (_, index) => String(min + index));
    const liveScore = Number(form.data.probability) * Number(form.data.impact);
    const liveSeverity = liveScore >= 16 ? 'critical' : liveScore >= 10 ? 'high' : liveScore >= 5 ? 'medium' : 'low';

    const summary = useMemo(
        () => ({
            active: risks.filter((risk) => !risk.resolved).length,
            critical: risks.filter((risk) => !risk.resolved && risk.severity === 'critical').length,
            high: risks.filter((risk) => !risk.resolved && risk.severity === 'high').length,
            overdue: risks.filter((risk) => risk.overdue).length,
        }),
        [risks],
    );

    const tiles = [
        { label: 'Active risks', value: summary.active, icon: Activity, tone: 'bg-[#E8F1FF] text-[#003F94]' },
        { label: 'Critical', value: summary.critical, icon: ShieldAlert, tone: 'bg-[#FEF3F2] text-[#B42318]' },
        { label: 'High', value: summary.high, icon: AlertTriangle, tone: 'bg-[#FFF1CF] text-[#6B4200]' },
        { label: 'Past target date', value: summary.overdue, icon: CalendarClock, tone: 'bg-[#FEF3F2] text-[#B42318]' },
    ];

    const visible = useMemo(() => risks.filter((risk) => (severity === '' || risk.severity === severity) && (status === '' || risk.status === status)), [risks, severity, status]);
    const filtersActive = severity !== '' || status !== '';

    // A note is needed to accept or close a risk, and is welcome whenever the assessment changes.
    const noteNeeded = options.note_required.includes(form.data.status) && form.data.status !== editingRisk?.status;
    const reassessing = editingRisk !== null && (Number(form.data.probability) !== editingRisk.probability || Number(form.data.impact) !== editingRisk.impact);

    function startCreate() {
        setEditing(null);
        form.setData({ ...blank });
        form.clearErrors();
        setDialogOpen(true);
    }

    function edit(risk: ProjectRisk) {
        setEditing(risk.id);
        form.setData({
            title: risk.title,
            description: risk.description ?? '',
            category: risk.category ?? '',
            probability: String(risk.probability),
            impact: String(risk.impact),
            status: risk.status,
            owner_user_id: risk.owner_user_id === null ? '' : String(risk.owner_user_id),
            mitigation_plan: risk.mitigation_plan ?? '',
            contingency_plan: risk.contingency_plan ?? '',
            target_resolution_date: risk.target_resolution_date ?? '',
            note: '',
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function reset() {
        setEditing(null);
        form.setData({ ...blank });
        form.clearErrors();
        setDialogOpen(false);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const visit = { preserveScroll: true, onSuccess: reset };

        if (editing === null) {
            form.post(base, visit);
        } else {
            form.put(`${base}/${editing}`, visit);
        }
    }

    function clearFilters() {
        setSeverity('');
        setStatus('');
    }

    return (
        <>
            <Card
                title="Risk register"
                description="Score = probability × impact, and severity follows the score. Every assessment change is kept in the risk's history."
                actions={
                    canManage ? (
                        <button type="button" className={primaryButton} onClick={startCreate}>
                            <Plus className="mr-1.5 size-3.5" aria-hidden />
                            Log risk
                        </button>
                    ) : undefined
                }
            >
                {participating.length > 0 && (
                    <p className="mb-5 flex flex-wrap items-center gap-x-1.5 gap-y-1 rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm text-muted-foreground">
                        <Building2 className="size-4 shrink-0 text-primary" aria-hidden />
                        <span className="font-semibold text-foreground">Participating organizations:</span>
                        <span>{participating.join(', ')}</span>
                    </p>
                )}

                <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {tiles.map((tile) => (
                        <div key={tile.label} className="rounded-xl border border-border bg-background p-4">
                            <div className="flex items-center gap-2">
                                <span className={cn('grid size-7 shrink-0 place-items-center rounded-lg', tile.tone)} aria-hidden>
                                    <tile.icon className="size-4" />
                                </span>
                                <span className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{tile.label}</span>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-foreground">{tile.value}</p>
                        </div>
                    ))}
                </div>

                {risks.length > 0 && (
                    <div className="mb-4 flex flex-wrap items-center gap-3">
                        <select aria-label="Filter by severity" className={`${inputClass} h-10 max-w-[11rem]`} value={severity} onChange={(event) => setSeverity(event.target.value)}>
                            <option value="">All severities</option>
                            {['critical', 'high', 'medium', 'low'].map((item) => (
                                <option key={item} value={item}>
                                    {humanize(item)}
                                </option>
                            ))}
                        </select>
                        <select aria-label="Filter by status" className={`${inputClass} h-10 max-w-[11rem]`} value={status} onChange={(event) => setStatus(event.target.value)}>
                            <option value="">All statuses</option>
                            {options.statuses.map((item) => (
                                <option key={item} value={item}>
                                    {humanize(item)}
                                </option>
                            ))}
                        </select>
                        {filtersActive && (
                            <button type="button" className={linkButton} onClick={clearFilters}>
                                Clear filters
                            </button>
                        )}
                        <span className="ml-auto text-xs font-medium text-muted-foreground">
                            {filtersActive ? `${visible.length} of ${risks.length} risks` : `${risks.length} ${risks.length === 1 ? 'risk' : 'risks'}`}
                        </span>
                    </div>
                )}

                {risks.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-border bg-background px-6 py-10 text-center">
                        <ShieldAlert className="mx-auto size-8 text-muted-foreground" aria-hidden />
                        <p className="mt-3 text-sm font-bold text-foreground">No risks logged yet</p>
                        <p className="mx-auto mt-1 max-w-md text-sm text-muted-foreground">Log a risk as soon as it is identified, so it gets an owner, a score and a plan.</p>
                        {canManage && (
                            <button type="button" className={cn(primaryButton, 'mt-4')} onClick={startCreate}>
                                Log the first risk
                            </button>
                        )}
                    </div>
                ) : visible.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-border bg-background px-6 py-8 text-center">
                        <p className="text-sm font-bold text-foreground">No risks match these filters.</p>
                        <button type="button" className={cn(linkButton, 'mt-2 inline-block')} onClick={clearFilters}>
                            Clear filters
                        </button>
                    </div>
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>Risk</Th>
                                <Th>Score</Th>
                                <Th>Status</Th>
                                <Th>Owner</Th>
                                <Th>Target</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {visible.map((risk) => (
                                <Fragment key={risk.id}>
                                    <tr>
                                        <td className="px-4 py-2">
                                            <span className="font-medium text-slate-900">{risk.title}</span>
                                            {risk.category && <span className="block text-xs text-slate-500">{humanize(risk.category)}</span>}
                                        </td>
                                        <td className="px-4 py-2">
                                            <Badge tone={severityTone(risk.severity)}>
                                                {humanize(risk.severity)} · {risk.score}
                                            </Badge>
                                            <span className="block text-xs text-slate-500">
                                                P{risk.probability} × I{risk.impact}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2">
                                            <Badge tone={statusTone(risk.status)}>{humanize(risk.status)}</Badge>
                                        </td>
                                        <td className="px-4 py-2">{risk.owner ?? '—'}</td>
                                        <td className="px-4 py-2">
                                            {risk.target_resolution_date ?? '—'} {risk.overdue && <Badge tone="red">overdue</Badge>}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            <span className="inline-flex gap-3">
                                                <button type="button" className={linkButton} onClick={() => setOpen(open === risk.id ? null : risk.id)}>
                                                    {open === risk.id ? 'Hide' : 'Details'}
                                                </button>
                                                {canManage && (
                                                    <>
                                                        <button type="button" className={linkButton} onClick={() => edit(risk)}>
                                                            Edit
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className={dangerButton}
                                                            onClick={() => {
                                                                if (window.confirm('Archive this risk? Its history is kept.')) {
                                                                    router.delete(`${base}/${risk.id}`, { preserveScroll: true });
                                                                }
                                                            }}
                                                        >
                                                            Archive
                                                        </button>
                                                    </>
                                                )}
                                            </span>
                                        </td>
                                    </tr>
                                    {open === risk.id && (
                                        <tr>
                                            <td colSpan={6} className="bg-[#F3F8FE] px-4 py-4">
                                                <div className="grid gap-5 lg:grid-cols-3">
                                                    <div>
                                                        <h4 className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Description</h4>
                                                        <p className="mt-1.5 text-sm text-slate-800">{risk.description ?? '—'}</p>
                                                    </div>
                                                    <div>
                                                        <h4 className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Mitigation plan</h4>
                                                        <p className="mt-1.5 text-sm text-slate-800">{risk.mitigation_plan ?? '—'}</p>
                                                    </div>
                                                    <div>
                                                        <h4 className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Contingency plan</h4>
                                                        <p className="mt-1.5 text-sm text-slate-800">{risk.contingency_plan ?? '—'}</p>
                                                    </div>
                                                    <div className="lg:col-span-3">
                                                        <h4 className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">History</h4>
                                                        {risk.history.length === 0 ? (
                                                            <p className="mt-1.5 text-sm text-slate-500">No changes recorded yet.</p>
                                                        ) : (
                                                            <ol className="mt-2 divide-y divide-border rounded-xl border border-border bg-card">
                                                                {risk.history.map((entry) => (
                                                                    <li key={entry.id} className="px-4 py-2.5">
                                                                        <p className="text-sm text-slate-700">
                                                                            <span className="text-xs text-slate-500">{entry.at}</span> · <strong>{humanize(entry.event)}</strong>
                                                                            {entry.event === 'status_changed' && entry.from && entry.to && ` (${humanize(entry.from)} → ${humanize(entry.to)})`}
                                                                            {entry.score !== null && ` · score ${entry.score}`}
                                                                            {entry.by && ` · ${entry.by}`}
                                                                        </p>
                                                                        {entry.note && <p className="mt-0.5 text-sm text-slate-600">“{entry.note}”</p>}
                                                                    </li>
                                                                ))}
                                                            </ol>
                                                        )}
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    )}
                                </Fragment>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>

            <Dialog
                open={dialogOpen}
                onOpenChange={(next) => {
                    if (!next) {
                        reset();
                    }
                }}
            >
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editing === null ? 'Log a risk' : 'Edit risk'}</DialogTitle>
                        <DialogDescription>
                            Score = probability × impact. {editing === null ? 'The risk appears in the register as soon as it is saved.' : 'Changes are recorded in the risk history.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                        <div className="sm:col-span-2">
                            <Field label="Risk title" htmlFor="risk_title" error={form.errors.title}>
                                <input id="risk_title" className={inputClass} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                            </Field>
                        </div>

                        <Field label="Category" htmlFor="risk_category" error={form.errors.category}>
                            <select id="risk_category" className={inputClass} value={form.data.category} onChange={(event) => form.setData('category', event.target.value)}>
                                <option value="">No category</option>
                                {options.categories.map((item) => (
                                    <option key={item} value={item}>
                                        {humanize(item)}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Status" htmlFor="risk_status" error={form.errors.status}>
                            <select id="risk_status" className={inputClass} value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
                                {options.statuses.map((item) => (
                                    <option key={item} value={item}>
                                        {humanize(item)}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label={`Probability (${min}–${max})`} htmlFor="risk_probability" error={form.errors.probability}>
                            <select id="risk_probability" className={inputClass} value={form.data.probability} onChange={(event) => form.setData('probability', event.target.value)}>
                                {scale.map((item) => (
                                    <option key={item}>{item}</option>
                                ))}
                            </select>
                        </Field>

                        <Field label={`Impact (${min}–${max})`} htmlFor="risk_impact" error={form.errors.impact}>
                            <select id="risk_impact" className={inputClass} value={form.data.impact} onChange={(event) => form.setData('impact', event.target.value)}>
                                {scale.map((item) => (
                                    <option key={item}>{item}</option>
                                ))}
                            </select>
                        </Field>

                        <div className="flex flex-wrap items-center gap-3 rounded-xl border border-border bg-background px-4 py-3 sm:col-span-2">
                            <span className="text-sm text-muted-foreground">Score</span>
                            <span className="font-mono text-lg font-bold text-foreground">{liveScore}</span>
                            <Badge tone={severityTone(liveSeverity)}>{humanize(liveSeverity)}</Badge>
                            <span className="text-xs text-muted-foreground">
                                Probability {form.data.probability} × Impact {form.data.impact}
                            </span>
                        </div>

                        <Field label="Owner" htmlFor="risk_owner" error={form.errors.owner_user_id} hint="Owner, lead, a member or someone from a participating organization.">
                            <select id="risk_owner" className={inputClass} value={form.data.owner_user_id} onChange={(event) => form.setData('owner_user_id', event.target.value)}>
                                <option value="">No owner yet</option>
                                {options.owners.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Target resolution date" htmlFor="risk_target" error={form.errors.target_resolution_date}>
                            <input id="risk_target" type="date" className={inputClass} value={form.data.target_resolution_date} onChange={(event) => form.setData('target_resolution_date', event.target.value)} />
                        </Field>

                        <div className="sm:col-span-2">
                            <Field label="Description" htmlFor="risk_description" error={form.errors.description}>
                                <textarea id="risk_description" rows={3} className={inputClass} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                            </Field>
                        </div>

                        <div className="sm:col-span-2">
                            <Field label="Mitigation plan" htmlFor="risk_mitigation" error={form.errors.mitigation_plan}>
                                <textarea id="risk_mitigation" rows={3} className={inputClass} value={form.data.mitigation_plan} onChange={(event) => form.setData('mitigation_plan', event.target.value)} />
                            </Field>
                        </div>

                        <div className="sm:col-span-2">
                            <Field label="Contingency plan" htmlFor="risk_contingency" error={form.errors.contingency_plan}>
                                <textarea id="risk_contingency" rows={3} className={inputClass} value={form.data.contingency_plan} onChange={(event) => form.setData('contingency_plan', event.target.value)} />
                            </Field>
                        </div>

                        {(noteNeeded || reassessing || editing !== null) && (
                            <div className="sm:col-span-2">
                                <Field
                                    label={noteNeeded ? `Why is this risk ${form.data.status}? (required)` : 'Note for the history (optional)'}
                                    htmlFor="risk_note"
                                    error={form.errors.note}
                                >
                                    <input id="risk_note" className={inputClass} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
                                </Field>
                            </div>
                        )}

                        <DialogFooter className="border-t border-border pt-4 sm:col-span-2">
                            <button type="button" className={linkButton} onClick={reset}>
                                Cancel
                            </button>
                            <button type="submit" className={primaryButton} disabled={form.processing}>
                                {editing === null ? 'Log risk' : 'Save risk'}
                            </button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
