import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '@/components/access/ui';
import type { Option } from '@/types/performance';

type Item = { id: number; area: string; action: string; item_type: string; target_date: string | null; status: string; notes: string | null };
type Plan = { id: number; employee: { id: number; name: string; own: boolean }; title: string; status: string; summary: string | null; created_by_me: boolean; can: { update: boolean; agree: boolean }; items: Item[] };
type Rec = { id: number; employee: string; title: string; provider: string | null; priority: string; status: string; rationale: string | null; mine: boolean };
type Props = {
    plans: { data: Plan[]; next_page_url: string | null; prev_page_url: string | null };
    recommendations: Rec[];
    own_employee_id: number | null;
    employees: Option[];
    cycles: Option[];
    options: { item_types: string[]; item_statuses: string[]; priorities: string[] };
};

function ItemForm({ plan, types }: { plan: Plan; types: string[] }) {
    const form = useForm({ area: '', action: '', item_type: 'training', target_date: '' });

    return (
        <form className="mt-3 grid gap-2 sm:grid-cols-5" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post(`/performance/development/plans/${plan.id}/items`, { preserveScroll: true, onSuccess: () => form.reset() }); }}>
            <input aria-label="Area" placeholder="Area (skill)" className={inputClass} value={form.data.area} onChange={(e) => form.setData('area', e.target.value)} />
            <input aria-label="Action" placeholder="Action" className={`${inputClass} sm:col-span-2`} value={form.data.action} onChange={(e) => form.setData('action', e.target.value)} />
            <select aria-label="Type" className={inputClass} value={form.data.item_type} onChange={(e) => form.setData('item_type', e.target.value)}>{types.map((t) => <option key={t} value={t}>{t}</option>)}</select>
            <input aria-label="Target date" type="date" className={inputClass} value={form.data.target_date} onChange={(e) => form.setData('target_date', e.target.value)} />
            {(form.errors.area || form.errors.action) && <p role="alert" className="text-sm text-destructive sm:col-span-5">{form.errors.area ?? form.errors.action}</p>}
            <button className={primaryButton} disabled={form.processing}>Add action</button>
        </form>
    );
}

function RecommendForm({ employees, priorities }: { employees: Option[]; priorities: string[] }) {
    const form = useForm({ employee_profile_id: '', title: '', provider: '', rationale: '', priority: 'medium' });

    return (
        <form className="space-y-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/performance/development/recommendations', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
            <Field label="For" htmlFor="rec-emp" error={form.errors.employee_profile_id}><select id="rec-emp" className={inputClass} value={form.data.employee_profile_id} onChange={(e) => form.setData('employee_profile_id', e.target.value)}><option value="">Choose a person</option>{employees.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
            <div className="grid gap-3 sm:grid-cols-3">
                <Field label="Training" htmlFor="rec-title" error={form.errors.title}><input id="rec-title" className={inputClass} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
                <Field label="Provider" htmlFor="rec-provider"><input id="rec-provider" className={inputClass} value={form.data.provider} onChange={(e) => form.setData('provider', e.target.value)} /></Field>
                <Field label="Priority" htmlFor="rec-priority"><select id="rec-priority" className={inputClass} value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)}>{priorities.map((p) => <option key={p} value={p}>{p}</option>)}</select></Field>
            </div>
            <Field label="Why" htmlFor="rec-why"><textarea id="rec-why" className={`${inputClass} h-auto min-h-20 py-2`} value={form.data.rationale} onChange={(e) => form.setData('rationale', e.target.value)} /></Field>
            <button className={primaryButton} disabled={form.processing}>Recommend training</button>
        </form>
    );
}

function NewPlan({ props }: { props: Props }) {
    const form = useForm({ employee_profile_id: props.own_employee_id === null ? '' : String(props.own_employee_id), performance_cycle_id: '', title: '', summary: '' });

    return (
        <form className="space-y-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ ...d, performance_cycle_id: d.performance_cycle_id || null })).post('/performance/development/plans', { preserveScroll: true, onSuccess: () => form.reset('title', 'summary') }); }}>
            <div className="grid gap-3 sm:grid-cols-3">
                <Field label="For" htmlFor="plan-emp" error={form.errors.employee_profile_id}><select id="plan-emp" className={inputClass} value={form.data.employee_profile_id} onChange={(e) => form.setData('employee_profile_id', e.target.value)}>{props.own_employee_id !== null && <option value={String(props.own_employee_id)}>Me</option>}{props.employees.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
                <Field label="Cycle" htmlFor="plan-cycle"><select id="plan-cycle" className={inputClass} value={form.data.performance_cycle_id} onChange={(e) => form.setData('performance_cycle_id', e.target.value)}><option value="">No cycle</option>{props.cycles.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
                <Field label="Title" htmlFor="plan-title" error={form.errors.title}><input id="plan-title" className={inputClass} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
            </div>
            <Field label="Summary" htmlFor="plan-summary"><textarea id="plan-summary" className={`${inputClass} h-auto min-h-20 py-2`} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} /></Field>
            {(form.errors as Record<string, string>).plan && <p role="alert" className="text-sm text-destructive">{(form.errors as Record<string, string>).plan}</p>}
            <button className={primaryButton} disabled={form.processing}>Create plan</button>
        </form>
    );
}

export default function Development() {
    const props = usePage<Props>().props;
    const { plans, recommendations, employees, options } = props;
    const [openNew, setOpenNew] = useState(false);

    return (
        <AccessShell title="Development" description="Development plans and training recommendations." actions={<button className={primaryButton} onClick={() => setOpenNew((v) => !v)}>New plan</button>}>
            <Link href="/performance" className="text-sm font-medium text-primary hover:underline">All performance</Link>
            {openNew && <Card title="New development plan" description="The other side (employee or manager) needs to agree it."><NewPlan props={props} /></Card>}

            {plans.data.length === 0 ? <p className="rounded-2xl border border-border bg-card p-6 text-sm text-muted-foreground">No development plans yet.</p> : plans.data.map((plan) => (
                <Card key={plan.id} title={plan.title} description={`${plan.employee.name} · ${plan.status.replace('_', ' ')}`}>
                    {plan.summary && <p className="mb-3 text-sm whitespace-pre-wrap">{plan.summary}</p>}
                    <ul className="space-y-2 text-sm">
                        {plan.items.map((i) => (
                            <li key={i.id} className="flex flex-wrap items-center justify-between gap-2">
                                <span><strong>{i.area}</strong>: {i.action} <Badge tone="slate">{i.item_type}</Badge> {i.target_date && <span className="text-muted-foreground">by {i.target_date}</span>}</span>
                                {plan.can.update && <span className="flex gap-3">
                                    <select aria-label={`Status of ${i.area}`} className={`${inputClass} !h-9 !w-auto`} value={i.status} onChange={(e) => router.put(`/performance/development/plans/${plan.id}/items/${i.id}`, { status: e.target.value }, { preserveScroll: true })}>{options.item_statuses.map((s) => <option key={s} value={s}>{s.replace('_', ' ')}</option>)}</select>
                                    <button className="text-sm font-semibold text-destructive hover:underline" onClick={() => router.delete(`/performance/development/plans/${plan.id}/items/${i.id}`, { preserveScroll: true })}>Remove</button></span>}
                            </li>
                        ))}
                    </ul>
                    {plan.can.agree && <button className={`${primaryButton} mt-3`} onClick={() => router.post(`/performance/development/plans/${plan.id}/agree`, {}, { preserveScroll: true })}>Agree this plan</button>}
                    {plan.status === 'draft' && plan.created_by_me && <p className="mt-3 text-xs text-muted-foreground">Waiting for the other side to agree.</p>}
                    {plan.can.update && <ItemForm plan={plan} types={options.item_types} />}
                </Card>
            ))}
            <div className="flex gap-4 text-sm font-semibold">{plans.prev_page_url && <Link href={plans.prev_page_url} className="text-primary hover:underline">Newer</Link>}{plans.next_page_url && <Link href={plans.next_page_url} className="text-primary hover:underline">Older</Link>}</div>

            <Card title="Training recommendations">
                {recommendations.length === 0 ? <p className="text-sm text-muted-foreground">None.</p> : (
                    <ul className="space-y-2 text-sm">
                        {recommendations.map((r) => (
                            <li key={r.id}><strong>{r.title}</strong>{r.provider && ` (${r.provider})`} · {r.employee} · {r.priority} priority · {r.status}
                                {r.rationale && <span className="block text-muted-foreground">{r.rationale}</span>}
                                {r.mine && r.status === 'recommended' && <span className="mt-1 inline-flex gap-3"><button className={linkButton} onClick={() => router.post(`/performance/development/recommendations/${r.id}/respond`, { accept: true }, { preserveScroll: true })}>Accept</button><button className={linkButton} onClick={() => router.post(`/performance/development/recommendations/${r.id}/respond`, { accept: false }, { preserveScroll: true })}>Decline</button></span>}
                            </li>
                        ))}
                    </ul>
                )}
                {employees.length > 0 && <div className="mt-5 border-t border-border pt-5"><h3 className="mb-3 text-sm font-semibold">Recommend training</h3><RecommendForm employees={employees} priorities={options.priorities} /></div>}
            </Card>
        </AccessShell>
    );
}
