import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '@/components/access/access-shell';
import { Badge, Card, primaryButton } from '@/components/access/ui';
import CycleForm, { type CycleData } from '@/components/performance/cycle-form';
import { reviewStatusLabel } from '@/components/performance/review-status';
import type { Option } from '@/types/performance';

type Props = {
    cycle: CycleData & { id: number; status: string };
    counts: Record<string, number>;
    preview: { eligible: number; blocked: { employee: string; reason: string }[] } | null;
    can: { manage: boolean };
    options: { units: Option[]; employees: Option[]; criteria: Option[] };
};

export default function CycleShow() {
    const { cycle, counts, preview, can, options } = usePage<Props>().props;
    const form = useForm<CycleData>({
        name: cycle.name, period_start: cycle.period_start, period_end: cycle.period_end, self_assessment_due: cycle.self_assessment_due ?? '', manager_due: cycle.manager_due, approval_due: cycle.approval_due,
        requires_self_assessment: cycle.requires_self_assessment, scope_type: cycle.scope_type, unit_ids: cycle.unit_ids.map(String), employee_ids: cycle.employee_ids.map(String), criteria_ids: cycle.criteria_ids.map(String),
    });
    const blocked = preview?.blocked ?? [];

    return (
        <AccessShell
            title={cycle.name}
            description={`${cycle.period_start} – ${cycle.period_end}`}
            actions={can.manage && (
                <>
                    {cycle.status !== 'closed' && <button className={primaryButton} onClick={() => router.post(`/performance/cycles/${cycle.id}/open`, {}, { preserveScroll: true })}>{cycle.status === 'open' ? 'Create missing reviews' : 'Open cycle'}</button>}
                    {cycle.status === 'open' && <button className="text-sm font-semibold text-destructive hover:underline" onClick={() => router.post(`/performance/cycles/${cycle.id}/close`, {}, { preserveScroll: true })}>Close cycle</button>}
                </>
            )}
        >
            <Link href="/performance/cycles" className="text-sm font-medium text-primary hover:underline">All cycles</Link>
            <p><Badge tone={cycle.status === 'open' ? 'green' : 'slate'}>{cycle.status}</Badge></p>

            <Card title="Progress">
                {Object.keys(counts).length === 0 ? <p className="text-sm text-muted-foreground">No reviews created yet.</p> : (
                    <ul className="grid gap-2 text-sm sm:grid-cols-3">{Object.entries(counts).map(([status, total]) => <li key={status}>{reviewStatusLabel(status)}: <strong>{total}</strong></li>)}</ul>
                )}
                <Link href={`/performance?cycle_id=${cycle.id}`} className="mt-3 inline-block text-sm font-semibold text-primary hover:underline">Open the reviews of this cycle</Link>
            </Card>

            {preview && <p className="text-sm text-muted-foreground">{preview.eligible} employee(s) will get a review when the cycle is opened.</p>}
            {blocked.length > 0 && (
                <Card title="Employees without a review" description="They need a reporting manager or unit lead (reviewer), and an account if self-assessment is on. Fix this and press the button again.">
                    <ul className="space-y-1 text-sm">{blocked.map((b) => <li key={b.employee}><strong>{b.employee}</strong>: {b.reason}</li>)}</ul>
                </Card>
            )}

            {can.manage && cycle.status !== 'closed' && (
                <Card title="Settings" description={cycle.status === 'open' ? 'The cycle is open: dates can change, but who takes part is fixed.' : undefined}>
                    <CycleForm form={form} options={options} submitLabel="Save cycle" locked={cycle.status === 'open'} onSubmit={() => form.put(`/performance/cycles/${cycle.id}`, { preserveScroll: true })} />
                </Card>
            )}
        </AccessShell>
    );
}
