import { Link, useForm, usePage } from '@inertiajs/react';
import { FormRow, SelectBox } from '@/components/performance/form-controls';
import PerformancePage from '@/components/performance/performance-page';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';

type CreateProps = {
    employees: { id: number; label: string }[];
    selected_employee: number | null;
    today: string;
};

export default function PerformanceCreate() {
    const { employees, selected_employee, today } = usePage<CreateProps>().props;
    const form = useForm({
        employee_profile_id: selected_employee === null ? '' : String(selected_employee),
        title: `${today.slice(0, 4)} performance review`,
        period_start: '',
        period_end: '',
        due_date: '',
    });

    return (
        <PerformancePage
            crumb="New review"
            title="New performance review"
            description="The review starts as a draft. You rate the employee and set goals on the next page."
            actions={
                <Button asChild variant="outline">
                    <Link href="/performance">Cancel</Link>
                </Button>
            }
        >
            <form
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/performance');
                }}
            >
                <section className="rounded-2xl border border-border bg-card p-6" aria-labelledby="details-title">
                    <h2 id="details-title" className="mb-4 text-lg font-bold text-foreground">
                        Review details
                    </h2>
                    <div className="space-y-4">
                        <FormRow label="Employee" htmlFor="employee_profile_id" error={form.errors.employee_profile_id}>
                            <SelectBox
                                id="employee_profile_id"
                                value={form.data.employee_profile_id}
                                onChange={(value) => form.setData('employee_profile_id', value)}
                                options={employees.map((e) => ({ value: String(e.id), label: e.label }))}
                                placeholder="Select an employee…"
                                invalid={!!form.errors.employee_profile_id}
                            />
                        </FormRow>
                        <FormRow label="Title" htmlFor="title" error={form.errors.title}>
                            <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} aria-invalid={!!form.errors.title} />
                        </FormRow>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <FormRow label="Period start" htmlFor="period_start" error={form.errors.period_start}>
                                <Input id="period_start" type="date" value={form.data.period_start} onChange={(e) => form.setData('period_start', e.target.value)} aria-invalid={!!form.errors.period_start} />
                            </FormRow>
                            <FormRow label="Period end" htmlFor="period_end" error={form.errors.period_end}>
                                <Input id="period_end" type="date" value={form.data.period_end} onChange={(e) => form.setData('period_end', e.target.value)} aria-invalid={!!form.errors.period_end} />
                            </FormRow>
                            <FormRow label="Review due date" htmlFor="due_date" error={form.errors.due_date}>
                                <Input id="due_date" type="date" value={form.data.due_date} onChange={(e) => form.setData('due_date', e.target.value)} aria-invalid={!!form.errors.due_date} />
                            </FormRow>
                        </div>
                    </div>
                    <div className="mt-6 flex justify-end gap-2">
                        <Button asChild variant="outline">
                            <Link href="/performance">Cancel</Link>
                        </Button>
                        <Button disabled={form.processing}>Create draft</Button>
                    </div>
                </section>
            </form>
        </PerformancePage>
    );
}
