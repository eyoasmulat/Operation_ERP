import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Card, Field, inputClass, primaryButton } from '../../components/access/ui';

type EmployeeData = {
    id: number;
    employee_number: string;
    full_name: string;
    work_email: string | null;
    phone: string | null;
    job_title: string | null;
    employment_status: string;
    organizational_unit_id: number | null;
    reporting_manager_id: number | null;
    start_date: string | null;
    end_date: string | null;
    skills: string | null;
};

type EmployeeFormProps = {
    employee: EmployeeData | null;
    sensitive: { date_of_birth: string | null; home_address: string | null } | null;
    units: { id: number; name: string }[];
    managers: { id: number; label: string }[];
    statuses: string[];
    can: { editSensitive: boolean };
};

type FormData = {
    employee_number: string;
    full_name: string;
    work_email: string;
    phone: string;
    job_title: string;
    employment_path?: 'active' | 'onboarding';
    employment_status: string;
    organizational_unit_id: string;
    reporting_manager_id: string;
    start_date: string;
    end_date: string;
    skills: string;
    // Only sent when the person may edit sensitive HR fields; the server refuses them otherwise.
    date_of_birth?: string;
    home_address?: string;
};

export default function EmployeeForm() {
    const { employee, sensitive, units, managers, statuses, can } = usePage<EmployeeFormProps>().props;

    const isCreate = employee === null;

    const initial: FormData = {
        employee_number: employee?.employee_number ?? '',
        full_name: employee?.full_name ?? '',
        work_email: employee?.work_email ?? '',
        phone: employee?.phone ?? '',
        job_title: employee?.job_title ?? '',
        ...(isCreate ? { employment_path: 'active' as const } : {}),
        employment_status: employee?.employment_status ?? 'active',
        organizational_unit_id: employee?.organizational_unit_id ? String(employee.organizational_unit_id) : '',
        reporting_manager_id: employee?.reporting_manager_id ? String(employee.reporting_manager_id) : '',
        start_date: employee?.start_date ?? '',
        end_date: employee?.end_date ?? '',
        skills: employee?.skills ?? '',
    };

    if (can.editSensitive) {
        initial.date_of_birth = sensitive?.date_of_birth ?? '';
        initial.home_address = sensitive?.home_address ?? '';
    }

    const form = useForm<FormData>(initial);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isCreate) {
            form.transform((data) => {
                const { employment_status: _status, ...payload } = data;
                return payload;
            });
            form.post('/employees');
        } else {
            form.put(`/employees/${employee.id}`);
        }
    }

    const text = (key: keyof FormData, label: string, props: { type?: string; hint?: string } = {}) => (
        <Field label={label} htmlFor={String(key)} error={form.errors[key]} hint={props.hint}>
            <input
                id={String(key)}
                type={props.type ?? 'text'}
                className={inputClass}
                value={(form.data[key] as string | undefined) ?? ''}
                onChange={(event) => form.setData(key, event.target.value)}
            />
        </Field>
    );

    return (
        <AccessShell title={employee === null ? 'New employee' : `Edit: ${employee.full_name}`}>
            <Link href={employee === null ? '/employees' : `/employees/${employee.id}`} className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back
            </Link>

            <form onSubmit={submit} className="space-y-6" noValidate>
                <Card title="Employee">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {text('employee_number', 'Employee number')}
                        {text('full_name', 'Full name')}
                        {text('work_email', 'Work email', { type: 'email' })}
                        {text('phone', 'Phone')}
                        {text('job_title', 'Job title', { hint: 'Required. Needed before onboarding can start or complete.' })}

                        {isCreate ? (
                            <Field
                                label="Employment path"
                                htmlFor="employment_path"
                                error={form.errors.employment_path ?? form.errors.employment_status}
                                hint="Already working: mark active. Still being set up: mark needs onboarding (start the checklist on their profile after create)."
                            >
                                <select
                                    id="employment_path"
                                    className={inputClass}
                                    value={form.data.employment_path ?? 'active'}
                                    onChange={(event) => form.setData('employment_path', event.target.value as 'active' | 'onboarding')}
                                >
                                    <option value="active">Already hired — active now</option>
                                    <option value="onboarding">Needs onboarding</option>
                                </select>
                            </Field>
                        ) : (
                            <Field label="Employment status" htmlFor="employment_status" error={form.errors.employment_status} hint="Pick a suggestion or type your own.">
                                <input id="employment_status" list="employee-statuses" className={inputClass} value={form.data.employment_status} onChange={(event) => form.setData('employment_status', event.target.value)} />
                                <datalist id="employee-statuses">
                                    {statuses.map((status) => (
                                        <option key={status} value={status} />
                                    ))}
                                </datalist>
                            </Field>
                        )}

                        <Field
                            label="Primary unit"
                            htmlFor="organizational_unit_id"
                            error={form.errors.organizational_unit_id}
                            hint="Required. Record-level access and onboarding both use this unit."
                        >
                            <select id="organizational_unit_id" className={inputClass} value={form.data.organizational_unit_id} onChange={(event) => form.setData('organizational_unit_id', event.target.value)}>
                                <option value="">Select a unit</option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Reports to" htmlFor="reporting_manager_id" error={form.errors.reporting_manager_id}>
                            <select id="reporting_manager_id" className={inputClass} value={form.data.reporting_manager_id} onChange={(event) => form.setData('reporting_manager_id', event.target.value)}>
                                <option value="">No manager</option>
                                {managers.map((manager) => (
                                    <option key={manager.id} value={manager.id}>
                                        {manager.label}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        {text('start_date', 'Start date', { type: 'date' })}
                        {text('end_date', 'End date', { type: 'date' })}

                        <div className="sm:col-span-2">
                            <Field label="Skills and qualifications" htmlFor="skills" error={form.errors.skills}>
                                <textarea id="skills" rows={3} className={inputClass} value={form.data.skills} onChange={(event) => form.setData('skills', event.target.value)} />
                            </Field>
                        </div>
                    </div>
                </Card>

                {can.editSensitive && (
                    <Card title="Sensitive HR information" description="Stored encrypted. Only people with the separate sensitive-fields permission see or change this.">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {text('date_of_birth', 'Date of birth', { type: 'date' })}
                            {text('home_address', 'Home address')}
                        </div>
                    </Card>
                )}

                <button type="submit" className={primaryButton} disabled={form.processing}>
                    {form.processing ? 'Saving...' : employee === null ? 'Create employee' : 'Save changes'}
                </button>
            </form>
        </AccessShell>
    );
}
