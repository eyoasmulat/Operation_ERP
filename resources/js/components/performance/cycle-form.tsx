
import type { InertiaFormProps } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { FormRow, SelectBox } from '@/components/performance/form-controls';
import FormField from '@/components/ui/form-field';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Switch } from '@/components/shadcn/switch';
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

export type CycleOptions = { units: Option[]; employees: Option[]; criteria: Option[] };

/** "No criteria chosen" means "every active criterion" on the server, so the form shows every box ticked in that case. */
export const emptyCycle = (): CycleData => ({
    name: '',
    period_start: '',
    period_end: '',
    self_assessment_due: '',
    manager_due: '',
    approval_due: '',
    requires_self_assessment: true,
    scope_type: 'all',
    unit_ids: [],
    employee_ids: [],
    criteria_ids: [],
});

/** What the server gets: all boxes ticked is sent as "none chosen" (= every active criterion, also future ones). */
export const submitCriteria = (chosen: string[], options: Option[]): string[] =>
    chosen.length === 0 || chosen.length >= options.length ? [] : chosen;

type FormProps = { form: InertiaFormProps<CycleData>; options: CycleOptions; locked?: boolean };

const set = (form: InertiaFormProps<CycleData>, key: keyof CycleData, value: unknown) =>
    form.setData(key, value as never);

const cycleError = (form: InertiaFormProps<CycleData>) =>
    (form.errors as Record<string, string>).cycle;

/** Searchable checkbox list for picking several units or employees. */
function OptionChecklist({
    id,
    options,
    value,
    onChange,
    disabled,
    searchPlaceholder,
}: {
    id: string;
    options: Option[];
    value: string[];
    onChange: (next: string[]) => void;
    disabled?: boolean;
    searchPlaceholder: string;
}) {
    const [query, setQuery] = useState('');
    const selected = useMemo(() => new Set(value), [value]);

    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();

        if (!needle) {
            return options;
        }

        return options.filter((option) => option.label.toLowerCase().includes(needle));
    }, [options, query]);

    const toggle = (optionValue: string, checked: boolean) => {
        onChange(checked ? [...value, optionValue] : value.filter((id) => id !== optionValue));
    };

    const visibleIds = filtered.map((option) => option.value);
    const allVisibleSelected = visibleIds.length > 0 && visibleIds.every((id) => selected.has(id));

    const selectVisible = () => {
        const next = new Set(value);
        visibleIds.forEach((id) => next.add(id));
        onChange([...next]);
    };

    const clearVisible = () => {
        const hide = new Set(visibleIds);
        onChange(value.filter((id) => !hide.has(id)));
    };

    return (
        <div className="overflow-hidden rounded-lg border border-input bg-card">
            <div className="space-y-2 border-b border-border p-2.5">
                <Input
                    id={id}
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder={searchPlaceholder}
                    disabled={disabled}
                    className="h-9"
                />

                <div className="flex items-center justify-between gap-2 px-0.5">
                    <p className="text-xs text-muted-foreground">
                        {value.length === 0 ? 'None selected' : `${value.length} selected`}
                        {query.trim() ? ` · ${filtered.length} shown` : ''}
                    </p>

                    <div className="flex gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="h-7 px-2 text-xs"
                            disabled={disabled || allVisibleSelected || filtered.length === 0}
                            onClick={selectVisible}
                        >
                            Select shown
                        </Button>

                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="h-7 px-2 text-xs"
                            disabled={disabled || value.length === 0}
                            onClick={query.trim() ? clearVisible : () => onChange([])}
                        >
                            Clear
                        </Button>
                    </div>
                </div>
            </div>

            <ul
                className="max-h-56 space-y-0.5 overflow-y-auto p-2"
                role="listbox"
                aria-multiselectable="true"
                aria-label="Options"
            >
                {filtered.length === 0 ? (
                    <li className="px-2 py-6 text-center text-sm text-muted-foreground">
                        No matches
                    </li>
                ) : (
                    filtered.map((option) => {
                        const checked = selected.has(option.value);
                        const optionId = `${id}-${option.value}`;

                        return (
                            <li
                                key={option.value}
                                className="flex items-center gap-3 rounded-md px-2 py-2 hover:bg-muted/60"
                            >
                                <Checkbox
                                    id={optionId}
                                    checked={checked}
                                    onCheckedChange={(next) => toggle(option.value, next === true)}
                                    disabled={disabled}
                                />

                                <Label
                                    htmlFor={optionId}
                                    className="mb-0 min-w-0 flex-1 cursor-pointer truncate font-normal"
                                >
                                    {option.label}
                                </Label>
                            </li>
                        );
                    })
                )}
            </ul>
        </div>
    );
}

/** Name, period, the three deadlines and the self-assessment switch. */
export function CycleDetailsFields({ form }: { form: InertiaFormProps<CycleData> }) {
    const date = (
        id: string,
        label: string,
        key: keyof CycleData,
        required: boolean,
        className?: string,
    ) => (
        <div className={className}>
            <FormField
                label={label}
                htmlFor={id}
                error={form.errors[key]}
                required={required}
            >
                <Input
                    id={id}
                    type="date"
                    value={String(form.data[key])}
                    onChange={(e) => set(form, key, e.target.value)}
                    aria-invalid={!!form.errors[key]}
                />
            </FormField>
        </div>
    );

    return (
        <div className="space-y-4">
            <FormField label="Name" htmlFor="c-name" error={form.errors.name} required>
                <Input
                    id="c-name"
                    value={form.data.name}
                    onChange={(e) => set(form, 'name', e.target.value)}
                    placeholder="H1 2027 review"
                    aria-invalid={!!form.errors.name}
                />
            </FormField>

            <div className="grid gap-4 sm:grid-cols-2">
                {date('c-start', 'Period starts', 'period_start', true)}
                {date('c-end', 'Period ends', 'period_end', true)}
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
                {date(
                    'c-self',
                    'Self-assessment due',
                    'self_assessment_due',
                    form.data.requires_self_assessment,
                )}
                {date('c-mgr', 'Manager assessment due', 'manager_due', true)}
                {date('c-appr', 'Approval due', 'approval_due', true)}
            </div>

            <FormField
                label="Employees write a self-assessment"
                htmlFor="c-requires-self"
                error={form.errors.requires_self_assessment}
                required
            >
                <div className="flex items-center gap-3">
                    <Switch
                        id="c-requires-self"
                        checked={form.data.requires_self_assessment}
                        onCheckedChange={(checked) =>
                            set(form, 'requires_self_assessment', checked)
                        }
                    />
                </div>
            </FormField>
        </div>
    );
}

/** Who takes part. Fixed once the cycle is open. */
export function CycleScopeFields({
    form,
    options,
    locked,
    employeeCount,
}: FormProps & { employeeCount?: number }) {
    return (
        <fieldset disabled={locked} className="space-y-3">
            <FormField
                label="Scope"
                htmlFor="c-scope"
                error={form.errors.scope_type}
                required
            >
                <SelectBox
                    id="c-scope"
                    value={form.data.scope_type}
                    onChange={(value) => set(form, 'scope_type', value)}
                    disabled={locked}
                    options={[
                        { value: 'all', label: 'Every active employee' },
                        { value: 'units', label: 'Chosen units' },
                        { value: 'employees', label: 'Chosen employees' },
                    ]}
                />
            </FormField>

            {form.data.scope_type === 'all' && employeeCount !== undefined && (
                <p className="text-sm text-muted-foreground">
                    {employeeCount} employees. Those without a reporting manager are listed after opening.
                </p>
            )}

            {form.data.scope_type === 'units' && (
                <FormRow label="Units" htmlFor="c-units" error={form.errors.unit_ids}>
                    <OptionChecklist
                        id="c-units"
                        options={options.units}
                        value={form.data.unit_ids}
                        onChange={(next) => set(form, 'unit_ids', next)}
                        disabled={locked}
                        searchPlaceholder="Search units…"
                    />
                </FormRow>
            )}

            {form.data.scope_type === 'employees' && (
                <FormRow label="Employees" htmlFor="c-emps" error={form.errors.employee_ids}>
                    <OptionChecklist
                        id="c-emps"
                        options={options.employees}
                        value={form.data.employee_ids}
                        onChange={(next) => set(form, 'employee_ids', next)}
                        disabled={locked}
                        searchPlaceholder="Search by name or employee number…"
                    />
                </FormRow>
            )}
        </fieldset>
    );
}

/** Tick-list of rating criteria. Nothing chosen on the server = all active; here that shows as all ticked. */
export function CycleCriteriaFields({ form, options, locked }: FormProps) {
    const allTicked = form.data.criteria_ids.length === 0;
    const isChecked = (value: string) => allTicked || form.data.criteria_ids.includes(value);

    const toggle = (value: string, checked: boolean) => {
        const base = allTicked ? options.criteria.map((o) => o.value) : form.data.criteria_ids;
        const next = checked ? [...base, value] : base.filter((id) => id !== value);

        set(form, 'criteria_ids', next.length === options.criteria.length ? [] : next);
    };

    return (
        <fieldset disabled={locked} className="space-y-2.5">
            {options.criteria.map((option) => (
                <div key={option.value} className="flex items-center gap-3">
                    <Checkbox
                        id={`c-crit-${option.value}`}
                        checked={isChecked(option.value)}
                        onCheckedChange={(checked) => toggle(option.value, checked === true)}
                        disabled={locked}
                    />

                    <Label htmlFor={`c-crit-${option.value}`} className="mb-0 font-normal">
                        {option.label}
                    </Label>
                </div>
            ))}

            {form.errors.criteria_ids && (
                <p role="alert" className="text-sm text-destructive">
                    {form.errors.criteria_ids}
                </p>
            )}
        </fieldset>
    );
}

/** Stacked version (used by "Edit dates"): details, scope and criteria in one form. */
export default function CycleForm({
    form,
    options,
    submitLabel,
    onSubmit,
    locked,
}: FormProps & { submitLabel: string; onSubmit: () => void }) {
    return (
        <form
            className="space-y-5"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                onSubmit();
            }}
        >
            <CycleDetailsFields form={form} />
            <CycleScopeFields form={form} options={options} locked={locked} />

            <div>
                <p className="mb-2 text-sm font-semibold text-foreground">Rating criteria</p>
                <CycleCriteriaFields form={form} options={options} locked={locked} />
            </div>

            {cycleError(form) && (
                <p role="alert" className="text-sm text-destructive">
                    {cycleError(form)}
                </p>
            )}

            <Button disabled={form.processing}>{submitLabel}</Button>
        </form>
    );
}
