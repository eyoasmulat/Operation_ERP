import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { SearchableSelect } from '../../../components/common/searchable-select';
import { Card, Field, inputClass, linkButton, primaryButton } from '../../../components/access/ui';

type Plan = { id: number; label: string; period_start: string; period_end: string };
type User = { id: number; name: string };

export default function MonthlyPlanReportCreate() {
    const { plans, users } = usePage<{ plans: Plan[]; users: User[] }>().props;
    const form = useForm({ plan_ids: [] as number[], period_start: '', period_end: '', reviewer_user_id: '', summary: '' });
    const toggle = (id: number) => form.setData('plan_ids', form.data.plan_ids.includes(id) ? form.data.plan_ids.filter((value) => value !== id) : [...form.data.plan_ids, id]);
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/monthly-plans/reports');
    }

    return (
        <AccessShell title="Create monthly management report" description="Select the plans and reporting period to include. Metrics are snapshotted when the report is created.">
            <Link href="/monthly-plans/reports" className={linkButton}>Back to reports</Link>
            <Card title="Report details">
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Period start" htmlFor="period_start"><input required id="period_start" type="date" className={inputClass} value={form.data.period_start} onChange={(e) => form.setData('period_start', e.target.value)} /></Field>
                        <Field label="Period end" htmlFor="period_end"><input required id="period_end" type="date" className={inputClass} value={form.data.period_end} onChange={(e) => form.setData('period_end', e.target.value)} /></Field>
                    </div>
                    <Field label="Management reviewer" htmlFor="reviewer_user_id">
                        <SearchableSelect
                            id="reviewer_user_id"
                            options={users.map((user) => ({ value: String(user.id), label: user.name }))}
                            value={form.data.reviewer_user_id}
                            onChange={(val) => form.setData('reviewer_user_id', val)}
                            placeholder="Assign later"
                            searchPlaceholder="Search people…"
                            clearable
                        />
                    </Field>
                    <Field label="Executive summary" htmlFor="summary"><textarea id="summary" className={inputClass} rows={4} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} /></Field>
                    <fieldset className="grid gap-2"><legend className="text-sm font-medium text-slate-700">Plans to include</legend>{plans.map((plan) => <label key={plan.id} className="flex items-center gap-2 rounded border border-slate-200 p-3 text-sm"><input type="checkbox" checked={form.data.plan_ids.includes(plan.id)} onChange={() => toggle(plan.id)} />{plan.label} ({plan.period_start} → {plan.period_end})</label>)}</fieldset>
                    <button type="submit" disabled={form.processing} className={primaryButton}>{form.processing ? 'Creating...' : 'Create report'}</button>
                </form>
            </Card>
        </AccessShell>
    );
}
