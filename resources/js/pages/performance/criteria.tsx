import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '@/components/access/ui';

type Criterion = { id: number; name: string; description: string | null; sort_order: number; is_active: boolean; applies_to_self: boolean };

export default function Criteria() {
    const { criteria } = usePage<{ criteria: Criterion[] }>().props;
    const form = useForm({ name: '', description: '', applies_to_self: true });
    const save = (c: Criterion, changes: Partial<Criterion>) => router.put(`/performance/criteria/${c.id}`, { name: c.name, description: c.description, is_active: c.is_active, applies_to_self: c.applies_to_self, sort_order: c.sort_order, ...changes }, { preserveScroll: true });

    return (
        <AccessShell title="Rating criteria" description="What managers (and employees, in self-assessments) rate. Criteria are switched off, never deleted, so past ratings keep their meaning.">
            <Link href="/performance/cycles" className="text-sm font-medium text-primary hover:underline">Cycles</Link>
            <Card title="Criteria">
                <ul className="divide-y divide-border">
                    {criteria.map((c) => (
                        <li key={c.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                            <span><strong>{c.name}</strong>{c.description && <span className="block text-muted-foreground">{c.description}</span>}</span>
                            <span className="flex items-center gap-4">
                                {!c.is_active && <Badge tone="slate">Inactive</Badge>}
                                <label className="flex items-center gap-1"><input type="checkbox" checked={c.applies_to_self} onChange={(e) => save(c, { applies_to_self: e.target.checked })} /> In self-assessment</label>
                                <button className={linkButton} onClick={() => save(c, { is_active: !c.is_active })}>{c.is_active ? 'Switch off' : 'Switch on'}</button>
                            </span>
                        </li>
                    ))}
                </ul>
            </Card>
            <Card title="Add a criterion">
                <form className="space-y-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/performance/criteria', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                    <Field label="Name" htmlFor="crit-name" error={form.errors.name}><input id="crit-name" className={inputClass} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                    <Field label="Description" htmlFor="crit-desc"><input id="crit-desc" className={inputClass} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                    <button className={primaryButton} disabled={form.processing}>Add criterion</button>
                </form>
            </Card>
        </AccessShell>
    );
}
