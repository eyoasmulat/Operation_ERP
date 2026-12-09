import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, linkButton, primaryButton } from '../../../components/access/ui';
import { humanize } from '../../../lib/projects';

type PageProps = {
    report: { id: number; report_number: string; period_start: string; period_end: string; status: string; summary: string | null; review_notes: string | null; metrics_snapshot: Record<string, any>; plans: { id: number; plan_number: string; title: string | null }[]; owner: { name: string } | null; submitter: { name: string } | null; reviewer: { name: string } | null };
    can: { submit: boolean; review: boolean };
};

export default function MonthlyPlanReportShow() {
    const { report, can } = usePage<PageProps>().props;
    const [notes, setNotes] = useState('');
    const metric = report.metrics_snapshot;
    return (
        <AccessShell title={report.report_number} description={`Management report for ${report.period_start} → ${report.period_end}.`}>
            <div className="flex flex-wrap gap-3"><Link href="/monthly-plans/reports" className={linkButton}>All reports</Link><Badge tone={report.status === 'approved' ? 'green' : report.status === 'returned' ? 'red' : 'amber'}>{humanize(report.status)}</Badge></div>
            <Card title="Summary"><p className="whitespace-pre-wrap text-sm text-slate-700">{report.summary || 'No summary provided.'}</p><p className="mt-3 text-xs text-slate-500">Owner: {report.owner?.name || '—'} · Submitted by: {report.submitter?.name || '—'} · Reviewer: {report.reviewer?.name || '—'}</p></Card>
            <Card title="Performance metrics"><dl className="grid gap-4 sm:grid-cols-4 text-sm">{['planned', 'submitted', 'approved', 'returned', 'overdue', 'missed', 'carried'].map((key) => <div key={key}><dt className="text-xs uppercase text-slate-500">{humanize(key)}</dt><dd className="mt-1 font-medium text-slate-900">{metric[key] ?? 0}</dd></div>)}</dl></Card>
            <Card title="Included plans"><ul className="space-y-2 text-sm">{report.plans.map((plan) => <li key={plan.id}><Link href={`/monthly-plans/${plan.id}`} className="text-[#0057C6]">{plan.plan_number}{plan.title ? ` · ${plan.title}` : ''}</Link></li>)}</ul></Card>
            {can.submit && <button className={primaryButton} onClick={() => router.post(`/monthly-plans/reports/${report.id}/submit`)}>Submit to management</button>}
            {can.review && <Card title="Management review"><textarea className="mb-3 w-full rounded border border-slate-300 p-2 text-sm" rows={3} value={notes} onChange={(event) => setNotes(event.target.value)} placeholder="Review notes" /><div className="flex gap-2"><button className={primaryButton} onClick={() => router.post(`/monthly-plans/reports/${report.id}/review`, { status: 'approved', notes })}>Approve report</button><button className={linkButton} onClick={() => router.post(`/monthly-plans/reports/${report.id}/review`, { status: 'returned', notes })}>Return for changes</button></div></Card>}
            {report.review_notes && <Card title="Review notes"><p className="whitespace-pre-wrap text-sm text-slate-700">{report.review_notes}</p></Card>}
        </AccessShell>
    );
}
