
import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import FormField from '@/components/ui/form-field';
import { SelectBox } from '@/components/performance/form-controls';
import { periodText, shortDate } from '@/components/performance/format';
import PerformancePage from '@/components/performance/performance-page';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';

type CycleContext = {
    id: number;
    name: string;
    status: string;
    period_start: string;
    period_end: string;
    self_assessment_due: string | null;
    manager_due: string;
    approval_due: string;
    requires_self_assessment: boolean;
};

type CreateProps = {
    employees: { id: number; label: string }[];
    selected_employee: number | null;
    today: string;
    cycle: CycleContext | null;
};

export default function PerformanceCreate() {
    const { employees, selected_employee, today, cycle } = usePage<CreateProps>().props;
    const forCycle = cycle !== null;

    const form = useForm({
        performance_cycle_id: forCycle ? String(cycle.id) : '',
        employee_profile_id: selected_employee === null ? '' : String(selected_employee),
        title: `${today.slice(0, 4)} performance review`,
        period_start: '',
        period_end: '',
        due_date: '',
    });

    const cancelHref = forCycle ? `/performance?cycle_id=${cycle.id}` : '/performance';
    const formErrors = form.errors as Record<string, string>;
    const generalError = formErrors.performance_cycle_id ?? formErrors.cycle ?? formErrors.review;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (forCycle) {
            form.transform(() => ({
                performance_cycle_id: form.data.performance_cycle_id,
                employee_profile_id: form.data.employee_profile_id,
            }));
        } else {
            form.transform(() => ({
                employee_profile_id: form.data.employee_profile_id,
                title: form.data.title,
                period_start: form.data.period_start,
                period_end: form.data.period_end,
                due_date: form.data.due_date,
            }));
        }

        form.post('/performance');
    };

    return (
        <PerformancePage
            crumb={forCycle ? cycle.name : 'New review'}
            title={forCycle ? 'Add cycle review' : 'New performance review'}
            description={
                forCycle
                    ? `Creates a review in “${cycle.name}” with the cycle’s dates, criteria and workflow — not an ad-hoc draft.`
                    : 'The review starts as a draft. You rate the employee and set goals on the next page.'
            }
            actions={
                <Button asChild variant="outline">
                    <Link href={cancelHref}>Cancel</Link>
                </Button>
            }
        >
            <form noValidate onSubmit={submit}>
                <section className="rounded-2xl border border-border bg-card p-6" aria-labelledby="details-title">
                    <h2 id="details-title" className="mb-4 text-lg font-bold text-foreground">
                        {forCycle ? 'Cycle review' : 'Review details'}
                    </h2>

                    {forCycle && (
                        <dl className="mb-5 grid gap-2 rounded-xl bg-muted/60 p-4 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-muted-foreground">Cycle</dt>
                                <dd className="font-semibold text-foreground">{cycle.name}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">Period</dt>
                                <dd className="font-semibold text-foreground">
                                    {periodText(cycle.period_start, cycle.period_end)}
                                </dd>
                            </div>
                            {cycle.requires_self_assessment && (
                                <div>
                                    <dt className="text-muted-foreground">Self-assessment due</dt>
                                    <dd className="font-semibold text-foreground">
                                        {shortDate(cycle.self_assessment_due)}
                                    </dd>
                                </div>
                            )}
                            <div>
                                <dt className="text-muted-foreground">Manager due</dt>
                                <dd className="font-semibold text-foreground">{shortDate(cycle.manager_due)}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">Approval due</dt>
                                <dd className="font-semibold text-foreground">{shortDate(cycle.approval_due)}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">Starts as</dt>
                                <dd className="font-semibold text-foreground">
                                    {cycle.requires_self_assessment ? 'Self-assessment' : 'Manager assessment'}
                                </dd>
                            </div>
                            {cycle.status === 'draft' && (
                                <div className="sm:col-span-2">
                                    <p className="text-sm text-muted-foreground">
                                        This cycle is still a draft. Creating the first review will open it.
                                    </p>
                                </div>
                            )}
                        </dl>
                    )}

                    <div className="space-y-4">
                        <FormField
                            label="Employee"
                            htmlFor="employee_profile_id"
                            required
                            error={form.errors.employee_profile_id}
                        >
                            <SelectBox
                                id="employee_profile_id"
                                value={form.data.employee_profile_id}
                                onChange={(value) => form.setData('employee_profile_id', value)}
                                options={employees.map((employee) => ({
                                    value: String(employee.id),
                                    label: employee.label,
                                }))}
                                placeholder={employees.length === 0 ? 'No employees left to add' : 'Select an employee…'}
                                invalid={!!form.errors.employee_profile_id}
                            />
                        </FormField>

                        {!forCycle && (
                            <>
                                <FormField
                                    label="Title"
                                    htmlFor="title"
                                    required
                                    error={form.errors.title}
                                >
                                    <Input
                                        id="title"
                                        value={form.data.title}
                                        onChange={(event) => form.setData('title', event.target.value)}
                                        aria-invalid={!!form.errors.title}
                                    />
                                </FormField>

                                <div className="grid gap-4 sm:grid-cols-3">
                                    <FormField
                                        label="Period start"
                                        htmlFor="period_start"
                                        required
                                        error={form.errors.period_start}
                                    >
                                        <Input
                                            id="period_start"
                                            type="date"
                                            value={form.data.period_start}
                                            onChange={(event) => form.setData('period_start', event.target.value)}
                                            aria-invalid={!!form.errors.period_start}
                                        />
                                    </FormField>

                                    <FormField
                                        label="Period end"
                                        htmlFor="period_end"
                                        required
                                        error={form.errors.period_end}
                                    >
                                        <Input
                                            id="period_end"
                                            type="date"
                                            value={form.data.period_end}
                                            onChange={(event) => form.setData('period_end', event.target.value)}
                                            aria-invalid={!!form.errors.period_end}
                                        />
                                    </FormField>

                                    <FormField
                                        label="Review due date"
                                        htmlFor="due_date"
                                        required
                                        error={form.errors.due_date}
                                    >
                                        <Input
                                            id="due_date"
                                            type="date"
                                            value={form.data.due_date}
                                            onChange={(event) => form.setData('due_date', event.target.value)}
                                            aria-invalid={!!form.errors.due_date}
                                        />
                                    </FormField>
                                </div>
                            </>
                        )}

                        {generalError && (
                            <p role="alert" className="text-sm text-destructive">
                                {generalError}
                            </p>
                        )}
                    </div>

                    <div className="mt-6 flex justify-end gap-2">
                        <Button asChild variant="outline">
                            <Link href={cancelHref}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing || employees.length === 0}>
                            {form.processing ? 'Creating…' : forCycle ? 'Create cycle review' : 'Create draft'}
                        </Button>
                    </div>
                </section>
            </form>
        </PerformancePage>
    );
}
