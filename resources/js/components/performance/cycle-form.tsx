import type { InertiaFormProps } from '@inertiajs/react';
import { FormEvent } from 'react';
import { Field, inputClass, primaryButton } from '@/components/access/ui';
import type { Option } from '@/types/performance';

export type CycleData = {
    name: string;
    period_start: string;
    period_end: string;
    self_assessment_due: string;
    manager_due: string;
    approval_due: string;
    requires_self_assessment: boolean;
    scope_type: string;
    unit_ids: string[];
    employee_ids: string[];
    criteria_ids: string[];
};

export const emptyCycle = (): CycleData => ({ name: '', period_start: '', period_end: '', self_assessment_due: '', manager_due: '', approval_due: '', requires_self_assessment: true, scope_type: 'all', unit_ids: [], employee_ids: [], criteria_ids: [] });

type Props = {
    form: InertiaFormProps<CycleData>;
    options: { units: Option[]; employees: Option[]; criteria: Option[] };
    submitLabel: string;
    onSubmit: () => void;
    locked?: boolean;
};

const multi = (event: React.ChangeEvent<HTMLSelectElement>) => Array.from(event.target.selectedOptions).map((option) => option.value);

/** Shared by "new cycle" and "edit cycle". Once a cycle is open only dates can change; who takes part is fixed. */
export default function CycleForm({ form, options, submitLabel, onSubmit, locked }: Props) {
    const set = (key: keyof CycleData, value: unknown) => form.setData(key, value as never);

    return (
        <form className="space-y-4" onSubmit={(event: FormEvent) => { event.preventDefault(); onSubmit(); }}>
            <Field label="Name" htmlFor="c-name" error={form.errors.name}><input id="c-name" className={inputClass} value={form.data.name} onChange={(e) => set('name', e.target.value)} /></Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Period starts" htmlFor="c-start" error={form.errors.period_start}><input id="c-start" type="date" className={inputClass} value={form.data.period_start} onChange={(e) => set('period_start', e.target.value)} /></Field>
                <Field label="Period ends" htmlFor="c-end" error={form.errors.period_end}><input id="c-end" type="date" className={inputClass} value={form.data.period_end} onChange={(e) => set('period_end', e.target.value)} /></Field>
                <Field label="Self-assessment due" htmlFor="c-self" error={form.errors.self_assessment_due}><input id="c-self" type="date" className={inputClass} value={form.data.self_assessment_due} onChange={(e) => set('self_assessment_due', e.target.value)} /></Field>
                <Field label="Manager assessment due" htmlFor="c-mgr" error={form.errors.manager_due}><input id="c-mgr" type="date" className={inputClass} value={form.data.manager_due} onChange={(e) => set('manager_due', e.target.value)} /></Field>
                <Field label="Approval due" htmlFor="c-appr" error={form.errors.approval_due}><input id="c-appr" type="date" className={inputClass} value={form.data.approval_due} onChange={(e) => set('approval_due', e.target.value)} /></Field>
            </div>
            <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={form.data.requires_self_assessment} onChange={(e) => set('requires_self_assessment', e.target.checked)} /> Employees write a self-assessment</label>
            <fieldset disabled={locked} className="space-y-3">
                <Field label="Who takes part" htmlFor="c-scope" error={form.errors.scope_type}>
                    <select id="c-scope" className={inputClass} value={form.data.scope_type} onChange={(e) => set('scope_type', e.target.value)}><option value="all">Every active employee</option><option value="units">Chosen units</option><option value="employees">Chosen employees</option></select>
                </Field>
                {form.data.scope_type === 'units' && <Field label="Units" htmlFor="c-units" error={form.errors.unit_ids} hint="Hold Ctrl or Cmd to choose several."><select id="c-units" multiple className={`${inputClass} h-36`} value={form.data.unit_ids} onChange={(e) => set('unit_ids', multi(e))}>{options.units.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>}
                {form.data.scope_type === 'employees' && <Field label="Employees" htmlFor="c-emps" error={form.errors.employee_ids}><select id="c-emps" multiple className={`${inputClass} h-48`} value={form.data.employee_ids} onChange={(e) => set('employee_ids', multi(e))}>{options.employees.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>}
                <Field label="Rating criteria" htmlFor="c-criteria" error={form.errors.criteria_ids} hint="Leave empty to use every active criterion."><select id="c-criteria" multiple className={`${inputClass} h-36`} value={form.data.criteria_ids} onChange={(e) => set('criteria_ids', multi(e))}>{options.criteria.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></Field>
            </fieldset>
            {(form.errors as Record<string, string>).cycle && <p role="alert" className="text-sm text-destructive">{(form.errors as Record<string, string>).cycle}</p>}
            <button className={primaryButton} disabled={form.processing}>{submitLabel}</button>
        </form>
    );
}
