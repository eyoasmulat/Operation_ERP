import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { CalendarClock, Plus, Scale } from 'lucide-react';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '../access/ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../shadcn/dialog';
import { humanize, type ProjectTone } from '../../lib/projects';
import { cn } from '@/lib/utils';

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
    const [dialogOpen, setDialogOpen] = useState(false);
    const [deciding, setDeciding] = useState<number | null>(null);
    const [note, setNote] = useState('');
    const [noteError, setNoteError] = useState<string | null>(null);

    function openRequest() {
        form.clearErrors();
        setDialogOpen(true);
    }

    function closeRequest() {
        form.reset();
        form.clearErrors();
        setDialogOpen(false);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: closeRequest });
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
        <>
            <Card
                title="Scope changes"
                description="Changes to what the project delivers are requested, assessed and approved by someone else before they apply. An approved new end date moves the plan; the original is kept as the baseline."
                actions={
                    canRequest ? (
                        <button type="button" className={primaryButton} onClick={openRequest}>
                            <Plus className="mr-1.5 size-3.5" aria-hidden />
                            Request a change
                        </button>
                    ) : undefined
                }
            >
                {originalPlannedEnd && originalPlannedEnd !== plannedEnd && (
                    <p className="mb-5 flex items-start gap-2.5 rounded-xl border border-amber-200 bg-[#FFF1CF] px-4 py-3 text-sm text-[#6B4200]">
                        <CalendarClock className="mt-0.5 size-4 shrink-0" aria-hidden />
                        <span>
                            Planned completion is <strong>{plannedEnd}</strong>; it was <strong>{originalPlannedEnd}</strong> when the project was baselined.
                        </span>
                    </p>
                )}

                {changes.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-border bg-background px-6 py-10 text-center">
                        <Scale className="mx-auto size-8 text-muted-foreground" aria-hidden />
                        <p className="mt-3 text-sm font-bold text-foreground">No scope changes have been requested</p>
                        <p className="mx-auto mt-1 max-w-md text-sm text-muted-foreground">
                            When the project needs to deliver something different, request a change so someone else can approve or reject it.
                        </p>
                        {canRequest && (
                            <button type="button" className={cn(primaryButton, 'mt-4')} onClick={openRequest}>
                                Request a change
                            </button>
                        )}
                    </div>
                ) : (
                    <ul className="space-y-4">
                        {changes.map((change) => (
                            <li key={change.id} className="rounded-xl border border-border bg-background p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="font-semibold text-foreground">{change.title}</p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            Requested by {change.requested_by ?? '—'}
                                            {change.requested_at ? ` · ${change.requested_at}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge tone={tone(change.status)}>{humanize(change.status)}</Badge>
                                        {change.applied && <Badge tone="green">end date applied</Badge>}
                                    </div>
                                </div>

                                <p className="mt-3 text-sm text-foreground">{change.description}</p>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    <span className="font-semibold text-foreground">Why: </span>
                                    {change.business_justification}
                                </p>
                                {change.requested_planned_end_date && (
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        <span className="font-semibold text-foreground">Requested new completion date: </span>
                                        {change.requested_planned_end_date}
                                    </p>
                                )}

                                {change.impacts.length > 0 && (
                                    <dl className="mt-3 grid gap-3 rounded-xl border border-border bg-card p-3.5 sm:grid-cols-2">
                                        {change.impacts.map((impact) => (
                                            <div key={impact.label}>
                                                <dt className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">{impact.label}</dt>
                                                <dd className="mt-0.5 text-sm text-foreground">{impact.text}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                )}

                                {change.decided_by && (
                                    <p className="mt-3 rounded-xl bg-muted px-3.5 py-2.5 text-sm text-muted-foreground">
                                        <strong className="text-foreground">{humanize(change.status)}</strong> by {change.decided_by} · {change.decided_at}
                                        {change.decision_note && <span className="mt-0.5 block text-foreground">“{change.decision_note}”</span>}
                                    </p>
                                )}

                                {change.status === 'pending' && (
                                    <div className="mt-3 border-t border-border pt-3">
                                        {canApprove && change.requested_by_id !== me && (
                                            <>
                                                {deciding === change.id ? (
                                                    <div className="space-y-2">
                                                        <Field label="Decision note (required to reject)" htmlFor={`note_${change.id}`} error={noteError ?? undefined}>
                                                            <input id={`note_${change.id}`} className={inputClass} value={note} onChange={(event) => setNote(event.target.value)} />
                                                        </Field>
                                                        <div className="flex flex-wrap gap-3">
                                                            <button type="button" className={primaryButton} onClick={() => decide(change, 'approved')}>
                                                                Approve
                                                            </button>
                                                            <button type="button" className="text-sm font-semibold text-destructive hover:underline" onClick={() => decide(change, 'rejected')}>
                                                                Reject
                                                            </button>
                                                            <button
                                                                type="button"
                                                                className={linkButton}
                                                                onClick={() => {
                                                                    setDeciding(null);
                                                                    setNote('');
                                                                    setNoteError(null);
                                                                }}
                                                            >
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
                                        {canApprove && change.requested_by_id === me && (
                                            <p className="text-xs text-slate-500">You requested this change, so someone else has to decide on it.</p>
                                        )}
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
                )}
            </Card>

            <Dialog
                open={dialogOpen}
                onOpenChange={(next) => {
                    if (!next) {
                        closeRequest();
                    }
                }}
            >
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Request a scope change</DialogTitle>
                        <DialogDescription>
                            Describe what changes and why. Someone else decides, and the project keeps its original baseline.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                        <div className="sm:col-span-2">
                            <Field label="Title" htmlFor="scope_title" error={form.errors.title}>
                                <input id="scope_title" className={inputClass} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                            </Field>
                        </div>

                        <Field label="What changes" htmlFor="scope_description" error={form.errors.description}>
                            <textarea id="scope_description" rows={3} className={inputClass} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                        </Field>

                        <Field label="Business justification" htmlFor="scope_justification" error={form.errors.business_justification}>
                            <textarea id="scope_justification" rows={3} className={inputClass} value={form.data.business_justification} onChange={(event) => form.setData('business_justification', event.target.value)} />
                        </Field>

                        <div className="sm:col-span-2">
                            <Field
                                label="Requested new completion date (optional)"
                                htmlFor="scope_end"
                                error={form.errors.requested_planned_end_date}
                                hint="Applied to the project when the change is approved."
                            >
                                <input
                                    id="scope_end"
                                    type="date"
                                    className={inputClass}
                                    value={form.data.requested_planned_end_date}
                                    onChange={(event) => form.setData('requested_planned_end_date', event.target.value)}
                                />
                            </Field>
                        </div>

                        <div className="sm:col-span-2 border-t border-border pt-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Impacts (optional)</p>
                        </div>

                        {impactFields.map(([key, label]) => (
                            <Field key={key} label={label} htmlFor={`scope_${key}`} error={form.errors[key]}>
                                <textarea id={`scope_${key}`} rows={2} className={inputClass} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} />
                            </Field>
                        ))}

                        <DialogFooter className="border-t border-border pt-4 sm:col-span-2">
                            <button type="button" className={linkButton} onClick={closeRequest}>
                                Cancel
                            </button>
                            <button type="submit" className={primaryButton} disabled={form.processing}>
                                Submit for approval
                            </button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
