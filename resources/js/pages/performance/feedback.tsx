import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Card, Field, inputClass, linkButton, primaryButton } from '@/components/access/ui';
import type { Option } from '@/types/performance';

type Props = {
    feedback: { data: { id: number; employee: { id: number | null; name: string | null }; giver: string | null; kind: string; visibility: string; body: string; at: string | null }[]; next_page_url: string | null; prev_page_url: string | null };
    requests: { id: number; employee: string; due_date: string | null }[];
    employees: Option[];
    can: { give: boolean };
};

export default function Feedback() {
    const { feedback, requests, employees, can } = usePage<Props>().props;
    const form = useForm({ employee_profile_id: '', kind: 'praise', visibility: 'shared', body: '' });
    const answer = useForm({ body: '' });

    return (
        <AccessShell title="Feedback" description="Praise and constructive feedback. Feedback never carries a rating.">
            <Link href="/performance" className="text-sm font-medium text-primary hover:underline">All performance</Link>

            {requests.length > 0 && (
                <Card title="Feedback you were asked for">
                    <ul className="space-y-4">
                        {requests.map((r) => (
                            <li key={r.id} className="text-sm"><strong>{r.employee}</strong>{r.due_date && ` · by ${r.due_date}`}
                                <form className="mt-2 space-y-2" onSubmit={(e: FormEvent) => { e.preventDefault(); answer.post(`/performance/feedback-requests/${r.id}/respond`, { preserveScroll: true, onSuccess: () => answer.reset() }); }}>
                                    <textarea aria-label={`Feedback about ${r.employee}`} className={`${inputClass} h-auto min-h-20 py-2`} value={answer.data.body} onChange={(e) => answer.setData('body', e.target.value)} />
                                    <div className="flex gap-3"><button className={primaryButton} disabled={answer.processing}>Send</button><button type="button" className={linkButton} onClick={() => router.post(`/performance/feedback-requests/${r.id}/decline`, {}, { preserveScroll: true })}>Decline</button></div>
                                </form>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {can.give && (
                <Card title="Give feedback">
                    <form className="space-y-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/performance/feedback', { preserveScroll: true, onSuccess: () => form.reset('body') }); }}>
                        <Field label="About" htmlFor="fb-emp" error={form.errors.employee_profile_id}><select id="fb-emp" className={inputClass} value={form.data.employee_profile_id} onChange={(e) => form.setData('employee_profile_id', e.target.value)}><option value="">Choose a colleague</option>{employees.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="Kind" htmlFor="fb-kind"><select id="fb-kind" className={inputClass} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}><option value="praise">Praise</option><option value="constructive">Constructive</option></select></Field>
                            <Field label="Who can read it" htmlFor="fb-vis" hint="Private: you and their manager. Manager only: their reviewers. Shared: also the employee."><select id="fb-vis" className={inputClass} value={form.data.visibility} onChange={(e) => form.setData('visibility', e.target.value)}><option value="shared">Shared with the employee</option><option value="manager_only">Their reviewers only</option><option value="private">Private (me and their manager)</option></select></Field>
                        </div>
                        <Field label="Feedback" htmlFor="fb-body" error={form.errors.body}><textarea id="fb-body" className={`${inputClass} h-auto min-h-24 py-2`} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} /></Field>
                        {(form.errors as Record<string, string>).feedback && <p role="alert" className="text-sm text-destructive">{(form.errors as Record<string, string>).feedback}</p>}
                        <button className={primaryButton} disabled={form.processing}>Send feedback</button>
                    </form>
                </Card>
            )}

            <Card title="Feedback you can see">
                {feedback.data.length === 0 ? <p className="text-sm text-muted-foreground">No feedback yet.</p> : (
                    <ul className="space-y-3">{feedback.data.map((f) => <li key={f.id} className="rounded-xl border border-border p-3 text-sm"><p className="text-xs text-muted-foreground">About {f.employee.name} · {f.kind} · {f.giver ?? 'A colleague'} · {f.visibility.replace('_', ' ')} · {f.at ? new Date(f.at).toLocaleDateString() : ''}</p><p className="mt-1 whitespace-pre-wrap">{f.body}</p></li>)}</ul>
                )}
                <div className="mt-3 flex gap-4 text-sm font-semibold">{feedback.prev_page_url && <Link href={feedback.prev_page_url} className="text-primary hover:underline">Newer</Link>}{feedback.next_page_url && <Link href={feedback.next_page_url} className="text-primary hover:underline">Older</Link>}</div>
            </Card>
        </AccessShell>
    );
}
