import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '../access/ui';
import { humanize, type ProjectTone } from '../../lib/projects';

export type ScopeChange = {
    id: number;
    title: string;
    description: string;
    business_justification: string;
    status: string;
    requested_planned_end_date: string | null;
    impacts: { label: string; text: string }[];
    requested_by: string | null;
    requested_by_id: number;
    requested_at: string | null;
    decided_by: string | null;
    decided_at: string | null;
    decision_note: string | null;
    applied: boolean;
};

const tone = (status: string): ProjectTone => (status === 'approved' ? 'green' : status === 'rejected' ? 'red' : status === 'pending' ? 'amber' : 'slate');

const impactFields = [
    ['schedule_impact', 'Schedule impact'],
    ['budget_impact', 'Budget impact'],
    ['deliverable_impact', 'Deliverable impact'],
    ['milestone_impact', 'Milestone impact'],
    ['resource_impact', 'Resource impact'],
    ['risk_impact', 'Risk impact'],
] as const;

type Props = { projectId: number; changes: ScopeChange[]; plannedEnd: string | null; originalPlannedEnd: string | null; canRequest: boolean; canApprove: boolean };

export default function ScopeChanges({ projectId, changes, plannedEnd, originalPlannedEnd, canRequest, canApprove }: Props) {
    const base = `/projects/${projectId}/scope-changes`;
    const me = usePage<{ auth: { user: { id: number } | null } }>().props.auth?.user?.id ?? null;
    const form = useForm({
        title: '',
        description: '',
        business_justification: '',
        requested_planned_end_date: '',
        schedule_impact: '',
        budget_impact: '',
        deliverable_impact: '',
        milestone_impact: '',
        resource_impact: '',
        risk_impact: '',
    });
    const [deciding, setDeciding] = useState<number | null>(null);
    const [note, setNote] = useState('');
    const [noteError, setNoteError] = useState<string | null>(null);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: () => form.reset() });
    }

    function decide(change: ScopeChange, decision: 'approved' | 'rejected') {
        if (decision === 'rejected' && note.trim() === '') {
            setNoteError('Please explain why the change is rejected.');

            return;
        }

        router.post(
            `${base}/${change.id}/decision`,
            { decision, decision_note: note },
            { preserveScroll: true, onSuccess: () => { setDeciding(null); setNote(''); setNoteError(null); }, onError: (errors) => setNoteError(errors.decision ?? errors.decision_note ?? 'Could not save the decision.') },
        );
    }

    return (
        <Card title="Scope changes" description="Changes to what the project delivers are requested, assessed and approved by someone else before they apply. An approved new end date moves the plan; the original is kept as the baseline.">
            {originalPlannedEnd && originalPlannedEnd !== plannedEnd && (
                <p className="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200">
                    Planned completion is {plannedEnd}; it was {originalPlannedEnd} when the project was baselined.
                </p>
            )}

            {changes.length === 0 && <p className="text-sm text-slate-500">No scope changes have been requested.</p>}

            <ul className="space-y-3">
                {changes.map((change) => (
                    <li key={change.id} className="rounded-lg p-4 ring-1 ring-slate-200">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-medium text-slate-900">{change.title}</span>
                            <Badge tone={tone(change.status)}>{humanize(change.status)}</Badge>
                            {change.applied && <Badge tone="green">end date applied</Badge>}
                            <span className="text-xs text-slate-500">
                                Requested by {change.requested_by ?? '—'} · {change.requested_at}
                            </span>
                        </div>
                        <p className="mt-2 text-sm text-slate-800">{change.description}</p>
                        <p className="mt-1 text-sm text-slate-600">
                            <strong>Why:</strong> {change.business_justification}
                        </p>
                        {change.requested_planned_end_date && (
                            <p className="mt-1 text-sm text-slate-600">
                                <strong>Requested new completion date:</strong> {change.requested_planned_end_date}
                            </p>
                        )}
                        {change.impacts.length > 0 && (
                            <dl className="mt-2 grid gap-2 text-sm sm:grid-cols-2">
                                {change.impacts.map((impact) => (
                                    <div key={impact.label}>
                                        <dt className="text-xs uppercase tracking-wide text-slate-500">{impact.label}</dt>
                                        <dd className="text-slate-800">{impact.text}</dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                        {change.decided_by && (
                            <p className="mt-2 text-sm text-slate-600">
                                {humanize(change.status)} by {change.decided_by} · {change.decided_at}
                                {change.decision_note && <span className="block">“{change.decision_note}”</span>}
                            </p>
                        )}

                        {change.status === 'pending' && (
                            <div className="mt-3 space-y-2">
                                {canApprove && change.requested_by_id !== me && (
                                    <>
                                        {deciding === change.id ? (
                                            <div className="space-y-2">
                                                <Field label="Decision note (required to reject)" htmlFor={`note_${change.id}`} error={noteError ?? undefined}>
                                                    <input id={`note_${change.id}`} className={inputClass} value={note} onChange={(event) => setNote(event.target.value)} />
                                                </Field>
                                                <div className="flex gap-3">
                                                    <button type="button" className={primaryButton} onClick={() => decide(change, 'approved')}>
                                                        Approve
                                                    </button>
                                                    <button type="button" className="text-sm font-semibold text-destructive hover:underline" onClick={() => decide(change, 'rejected')}>
                                                        Reject
                                                    </button>
                                                    <button type="button" className={linkButton} onClick={() => { setDeciding(null); setNote(''); setNoteError(null); }}>
                                                        Cancel
                                                    </button>
                                                </div>
                                            </div>
                                        ) : (
                                            <button type="button" className={linkButton} onClick={() => setDeciding(change.id)}>
                                                Decide…
                                            </button>
                                        )}
                                    </>
                                )}
                                {canApprove && change.requested_by_id === me && <p className="text-xs text-slate-500">You requested this change, so someone else has to decide on it.</p>}
                                {canRequest && change.requested_by_id === me && (
                                    <button
                                        type="button"
                                        className={linkButton}
                                        onClick={() => {
                                            if (window.confirm('Withdraw this scope change request?')) {
                                                router.post(`${base}/${change.id}/withdraw`, {}, { preserveScroll: true });
                                            }
                                        }}
                                    >
                                        Withdraw request
                                    </button>
                                )}
                            </div>
                        )}
                    </li>
                ))}
            </ul>

            {canRequest && (
                <form onSubmit={submit} className="mt-5 grid gap-4 sm:grid-cols-2" noValidate>
                    <div className="sm:col-span-2">
                        <Field label="Request a scope change" htmlFor="scope_title" error={form.errors.title}>
                            <input id="scope_title" className={inputClass} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                        </Field>
                    </div>
                    <Field label="What changes" htmlFor="scope_description" error={form.errors.description}>
                        <textarea id="scope_description" rows={3} className={inputClass} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                    </Field>
                    <Field label="Business justification" htmlFor="scope_justification" error={form.errors.business_justification}>
                        <textarea id="scope_justification" rows={3} className={inputClass} value={form.data.business_justification} onChange={(event) => form.setData('business_justification', event.target.value)} />
                    </Field>
                    <Field label="Requested new completion date (optional)" htmlFor="scope_end" error={form.errors.requested_planned_end_date} hint="Applied to the project when the change is approved.">
                        <input id="scope_end" type="date" className={inputClass} value={form.data.requested_planned_end_date} onChange={(event) => form.setData('requested_planned_end_date', event.target.value)} />
                    </Field>
                    <div className="hidden sm:block" />
                    {impactFields.map(([key, label]) => (
                        <Field key={key} label={label} htmlFor={`scope_${key}`} error={form.errors[key]}>
                            <textarea id={`scope_${key}`} rows={2} className={inputClass} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} />
                        </Field>
                    ))}
                    <div className="sm:col-span-2">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            Submit for approval
                        </button>
                    </div>
                </form>
            )}
        </Card>
    );
}
