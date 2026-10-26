import { Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Card, Field, inputClass, primaryButton } from '@/components/access/ui';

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

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/performance');
    }

    return (
        <AccessShell title="New performance review">
            <Link href="/performance" className="text-sm font-medium text-primary hover:underline">
                Back to performance
            </Link>

            <form onSubmit={submit} noValidate>
                <Card description="The review starts as a draft. You rate the employee and set goals on the next page.">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Field label="Employee" htmlFor="employee_profile_id" error={form.errors.employee_profile_id}>
                                <select
                                    id="employee_profile_id"
                                    className={inputClass}
                                    value={form.data.employee_profile_id}
                                    onChange={(event) => form.setData('employee_profile_id', event.target.value)}
                                >
                                    <option value="">Select an employee…</option>
                                    {employees.map((employee) => (
                                        <option key={employee.id} value={employee.id}>
                                            {employee.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>

                        <div className="sm:col-span-2">
                            <Field label="Title" htmlFor="title" error={form.errors.title}>
                                <input id="title" className={inputClass} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                            </Field>
                        </div>

                        <Field label="Period start" htmlFor="period_start" error={form.errors.period_start}>
                            <input id="period_start" type="date" className={inputClass} value={form.data.period_start} onChange={(event) => form.setData('period_start', event.target.value)} />
                        </Field>

                        <Field label="Period end" htmlFor="period_end" error={form.errors.period_end}>
                            <input id="period_end" type="date" className={inputClass} value={form.data.period_end} onChange={(event) => form.setData('period_end', event.target.value)} />
                        </Field>

                        <Field label="Review due date" htmlFor="due_date" error={form.errors.due_date}>
                            <input id="due_date" type="date" className={inputClass} value={form.data.due_date} onChange={(event) => form.setData('due_date', event.target.value)} />
                        </Field>
                    </div>

                    <div className="mt-6">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            Create review
                        </button>
                    </div>
                </Card>
            </form>
        </AccessShell>
    );
}
