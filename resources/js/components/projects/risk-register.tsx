import { FormEvent, Fragment, ReactNode, useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../access/ui';
import { humanize, type ProjectTone } from '../../lib/projects';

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
    const [open, setOpen] = useState<number | null>(null);
    const [severity, setSeverity] = useState('');
    const [status, setStatus] = useState('');

    const editingRisk = risks.find((risk) => risk.id === editing) ?? null;
    const [min, max] = options.scale;
    const scale = Array.from({ length: max - min + 1 }, (_, index) => String(min + index));
    const liveScore = Number(form.data.probability) * Number(form.data.impact);

    const summary = useMemo(
        () => ({
            active: risks.filter((risk) => !risk.resolved).length,
            critical: risks.filter((risk) => !risk.resolved && risk.severity === 'critical').length,
            high: risks.filter((risk) => !risk.resolved && risk.severity === 'high').length,
            overdue: risks.filter((risk) => risk.overdue).length,
        }),
        [risks],
    );

    const visible = risks.filter((risk) => (severity === '' || risk.severity === severity) && (status === '' || risk.status === status));

    // A note is needed to accept or close a risk, and is welcome whenever the assessment changes.
    const noteNeeded = options.note_required.includes(form.data.status) && form.data.status !== editingRisk?.status;
    const reassessing = editingRisk !== null && (Number(form.data.probability) !== editingRisk.probability || Number(form.data.impact) !== editingRisk.impact);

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
    }

    function reset() {
        setEditing(null);
        form.setData({ ...blank });
        form.clearErrors();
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

    return (
        <Card title="Project risks" description="Risks are managed inside the project. Score = probability × impact; severity follows the score. Every change is kept in the risk's history.">
            {participating.length > 0 && <p className="mb-3 text-sm text-slate-600">Participating organizations: {participating.join(', ')}</p>}

            <div className="mb-4 grid gap-3 sm:grid-cols-4">
                {[
                    ['Active risks', summary.active],
                    ['Critical', summary.critical],
                    ['High', summary.high],
                    ['Past target date', summary.overdue],
                ].map(([label, value]) => (
                    <div key={label} className="rounded-lg bg-slate-50 px-4 py-3 ring-1 ring-slate-200">
                        <div className="text-xs uppercase tracking-wide text-slate-500">{label}</div>
                        <div className="text-xl font-semibold text-slate-900">{value}</div>
                    </div>
                ))}
            </div>

            <div className="mb-3 flex flex-wrap gap-3">
                <select aria-label="Filter by severity" className={`${inputClass} max-w-[11rem]`} value={severity} onChange={(event) => setSeverity(event.target.value)}>
                    <option value="">All severities</option>
                    {['critical', 'high', 'medium', 'low'].map((item) => (
                        <option key={item} value={item}>
                            {humanize(item)}
                        </option>
                    ))}
                </select>
                <select aria-label="Filter by status" className={`${inputClass} max-w-[11rem]`} value={status} onChange={(event) => setStatus(event.target.value)}>
                    <option value="">All statuses</option>
                    {options.statuses.map((item) => (
                        <option key={item} value={item}>
                            {humanize(item)}
                        </option>
                    ))}
                </select>
            </div>

            <Table>
                <thead className="bg-slate-50">
                    <tr>
                        <Th>Risk</Th>
                        <Th>Score</Th>
                        <Th>Status</Th>
                        <Th>Owner</Th>
                        <Th>Target</Th>
                        <Th />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {visible.length === 0 && (
                        <tr>
                            <td colSpan={6} className="px-4 py-3 text-slate-500">
                                {risks.length === 0 ? 'No risks logged yet.' : 'No risks match these filters.'}
                            </td>
                        </tr>
                    )}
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
                                    <td colSpan={6} className="bg-slate-50 px-4 py-3">
                                        <dl className="grid gap-3 text-sm sm:grid-cols-3">
                                            <div className="sm:col-span-3">
                                                <dt className="text-xs uppercase tracking-wide text-slate-500">Description</dt>
                                                <dd className="text-slate-800">{risk.description ?? '—'}</dd>
                                            </div>
                                            <div className="sm:col-span-3 sm:grid sm:grid-cols-2 sm:gap-3">
                                                <div>
                                                    <dt className="text-xs uppercase tracking-wide text-slate-500">Mitigation plan</dt>
                                                    <dd className="text-slate-800">{risk.mitigation_plan ?? '—'}</dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs uppercase tracking-wide text-slate-500">Contingency plan</dt>
                                                    <dd className="text-slate-800">{risk.contingency_plan ?? '—'}</dd>
                                                </div>
                                            </div>
                                        </dl>
                                        <h4 className="mt-4 text-xs font-medium uppercase tracking-wide text-slate-500">History</h4>
                                        <ul className="mt-1 space-y-1 text-sm text-slate-700">
                                            {risk.history.map((entry) => (
                                                <li key={entry.id}>
                                                    <span className="text-xs text-slate-500">{entry.at}</span> · <strong>{humanize(entry.event)}</strong>
                                                    {entry.event === 'status_changed' && entry.from && entry.to && ` (${humanize(entry.from)} → ${humanize(entry.to)})`}
                                                    {entry.score !== null && ` · score ${entry.score}`}
                                                    {entry.by && ` · ${entry.by}`}
                                                    {entry.note && <span className="block text-slate-600">“{entry.note}”</span>}
                                                </li>
                                            ))}
                                        </ul>
                                    </td>
                                </tr>
                            )}
                        </Fragment>
                    ))}
                </tbody>
            </Table>

            {canManage && (
                <form onSubmit={submit} className="mt-4 grid gap-4 sm:grid-cols-4" noValidate>
                    <div className="sm:col-span-2">
                        <Field label={editing === null ? 'Log a risk' : 'Edit risk'} htmlFor="risk_title" error={form.errors.title}>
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
                    <p className="text-sm text-slate-600 sm:col-span-4">
                        Score {liveScore} → <strong>{liveScore >= 16 ? 'Critical' : liveScore >= 10 ? 'High' : liveScore >= 5 ? 'Medium' : 'Low'}</strong>
                    </p>
                    <div className="sm:col-span-2">
                        <Field label="Description" htmlFor="risk_description" error={form.errors.description}>
                            <textarea id="risk_description" rows={2} className={inputClass} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                        </Field>
                    </div>
                    <div className="sm:col-span-2">
                        <Field label="Mitigation plan" htmlFor="risk_mitigation" error={form.errors.mitigation_plan}>
                            <textarea id="risk_mitigation" rows={2} className={inputClass} value={form.data.mitigation_plan} onChange={(event) => form.setData('mitigation_plan', event.target.value)} />
                        </Field>
                    </div>
                    <div className="sm:col-span-2">
                        <Field label="Contingency plan" htmlFor="risk_contingency" error={form.errors.contingency_plan}>
                            <textarea id="risk_contingency" rows={2} className={inputClass} value={form.data.contingency_plan} onChange={(event) => form.setData('contingency_plan', event.target.value)} />
                        </Field>
                    </div>
                    {(noteNeeded || reassessing || editing !== null) && (
                        <div className="sm:col-span-2">
                            <Field
                                label={noteNeeded ? 'Why is this risk ' + form.data.status + '? (required)' : 'Note for the history (optional)'}
                                htmlFor="risk_note"
                                error={form.errors.note}
                            >
                                <input id="risk_note" className={inputClass} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
                            </Field>
                        </div>
                    )}
                    <div className="flex gap-3 sm:col-span-4">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {editing === null ? 'Log risk' : 'Save risk'}
                        </button>
                        {editing !== null && (
                            <button type="button" className={linkButton} onClick={reset}>
                                Cancel
                            </button>
                        )}
                    </div>
                </form>
            )}
        </Card>
    );
}
