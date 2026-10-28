import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { CycleCriteriaFields, CycleDetailsFields, CycleScopeFields, submitCriteria, type CycleData, type CycleOptions } from '@/components/performance/cycle-form';
import FormDialog from '@/components/performance/form-dialog';
import { periodText, shortDate } from '@/components/performance/format';
import PerformancePage from '@/components/performance/performance-page';
import { ProgressRow } from '@/components/performance/progress-row';
import { reviewStatusLabel } from '@/components/performance/review-status';
import { Button } from '@/components/shadcn/button';

type Props = {
    cycle: CycleData & { id: number; status: string };
    counts: Record<string, number>;
    preview: { eligible: number; blocked: { employee: string; reason: string }[] } | null;
    can: { manage: boolean };
    options: CycleOptions;
};

// The four stages of the design always show; the others only when a review is in them.
const CORE = ['self_assessment', 'manager_assessment', 'pending_approval', 'released'];
const EXTRA = ['draft', 'returned', 'approved', 'cancelled'];

export default function CycleShow() {
    const { cycle, counts, preview, can, options } = usePage<Props>().props;
    const [editing, setEditing] = useState(false);
    const form = useForm<CycleData>({
        name: cycle.name,
        period_start: cycle.period_start,
        period_end: cycle.period_end,
        self_assessment_due: cycle.self_assessment_due ?? '',
        manager_due: cycle.manager_due,
        approval_due: cycle.approval_due,
        requires_self_assessment: cycle.requires_self_assessment,
        scope_type: cycle.scope_type,
        unit_ids: cycle.unit_ids.map(String),
        employee_ids: cycle.employee_ids.map(String),
        criteria_ids: cycle.criteria_ids.map(String),
    });

    const blocked = preview?.blocked ?? [];
    const total = Object.values(counts).reduce((sum, n) => sum + n, 0);
    const stages = [...CORE, ...EXTRA.filter((s) => (counts[s] ?? 0) > 0)];
    const isOpen = cycle.status === 'open';
    const cycleError = (form.errors as Record<string, string>).cycle;
    const post = (path: string) => router.post(`/performance/cycles/${cycle.id}/${path}`, {}, { preserveScroll: true });

    const save = () => {
        form.transform((d) => ({ ...d, criteria_ids: submitCriteria(d.criteria_ids, options.criteria) }));
        form.put(`/performance/cycles/${cycle.id}`, { preserveScroll: true, onSuccess: () => setEditing(false) });
    };

    return (
        <PerformancePage
            crumb={cycle.name}
            title={cycle.name}
            description={`${periodText(cycle.period_start, cycle.period_end)} · ${cycle.status.charAt(0).toUpperCase()}${cycle.status.slice(1)}`}
            actions={
                can.manage && cycle.status !== 'closed' ? (
                    <>
                        <Button variant="outline" onClick={() => setEditing(true)}>
                            Edit dates
                        </Button>
                        {isOpen && (
                            <>
                                <Button asChild variant="outline">
                                    <Link href={`/performance/create?cycle_id=${cycle.id}`}>Add review</Link>
                                </Button>
                                <Button variant="outline" onClick={() => post('open')}>
                                    Create missing reviews
                                </Button>
                            </>
                        )}
                        {isOpen ? <Button onClick={() => post('close')}>Close cycle</Button> : <Button onClick={() => post('open')}>Open cycle</Button>}
                    </>
                ) : undefined
            }
        >
            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                <section className="rounded-2xl border border-border bg-card p-6" aria-labelledby="progress-title">
                    <h2 id="progress-title" className="mb-4 text-lg font-bold text-foreground">
                        Progress
                    </h2>
                    {total === 0 ? (
                        <p className="text-sm text-muted-foreground">No reviews created yet.</p>
                    ) : (
                        <div className="space-y-3">
                            {stages.map((status) => (
                                <ProgressRow key={status} label={reviewStatusLabel(status)} value={counts[status] ?? 0} total={total} />
                            ))}
                        </div>
                    )}
                    <Link href={`/performance?cycle_id=${cycle.id}`} className="mt-4 inline-block text-sm font-semibold text-primary hover:underline">
                        Open the reviews of this cycle
                    </Link>
                </section>

                <section className="rounded-2xl border border-border bg-card p-6" aria-labelledby="settings-title">
                    <h2 id="settings-title" className="mb-4 text-lg font-bold text-foreground">
                        Settings
                    </h2>
                    <dl className="space-y-2 text-sm">
                        {[
                            ...(cycle.requires_self_assessment ? [['Self-assessment due', shortDate(cycle.self_assessment_due)]] : []),
                            ['Manager due', shortDate(cycle.manager_due)],
                            ['Approval due', shortDate(cycle.approval_due)],
                            ['Participants', `${preview ? preview.eligible : total} employees`],
                        ].map(([label, value]) => (
                            <div key={label} className="flex items-center justify-between rounded-lg bg-muted/60 px-4 py-2.5">
                                <dt>{label}</dt>
                                <dd className="font-bold">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </section>
            </div>

            {blocked.length > 0 && (
                <section className="rounded-2xl border border-border bg-card p-6" aria-labelledby="blocked-title">
                    <h2 id="blocked-title" className="text-lg font-bold text-foreground">
                        Employees without a review
                    </h2>
                    <p className="mt-1 mb-4 text-sm text-foreground">They need a reporting manager or unit lead (reviewer), and an account if self-assessment is on. Fix this and press the button again.</p>
                    <ul className="space-y-2 text-sm">
                        {blocked.map((b) => (
                            <li key={b.employee} className="flex items-center justify-between gap-3 rounded-lg bg-muted/60 px-4 py-2.5">
                                <span>{b.employee}</span>
                                <span className="text-destructive">{b.reason}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <FormDialog
                open={editing}
                title="Edit cycle"
                description={isOpen ? 'The cycle is open: dates can change, but who takes part is fixed.' : 'Change the dates, participants or criteria of this draft cycle.'}
                confirmLabel="Save cycle"
                confirmDisabled={form.processing}
                onCancel={() => setEditing(false)}
                onConfirm={save}
                className="sm:max-w-[640px]"
            >
                <div className="space-y-5 pb-2">
                    <CycleDetailsFields form={form} />
                    <CycleScopeFields form={form} options={options} locked={isOpen} />
                    <div>
                        <p className="mb-2 text-sm font-semibold text-foreground">Rating criteria</p>
                        <CycleCriteriaFields form={form} options={options} locked={isOpen} />
                    </div>
                    {cycleError && (
                        <p role="alert" className="text-sm text-destructive">
                            {cycleError}
                        </p>
                    )}
                </div>
            </FormDialog>
        </PerformancePage>
    );
}
