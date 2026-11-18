
import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Card, inputClass, primaryButton } from '../../components/access/ui';
import FormField from '@/components/ui/form-field';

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
    units: { id: number; name: string }[];
    managers: {
        id: number;
        label: string;
        organizational_unit_id: number | null;
    }[];
    statuses: string[];
    jobTitles: string[];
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
};

export default function EmployeeForm() {
    const {
        employee,
        units,
        managers,
        statuses,
        jobTitles,
    } = usePage<EmployeeFormProps>().props;

    const isCreate = employee === null;

    const initial: FormData = {
        employee_number: employee?.employee_number ?? '',
        full_name: employee?.full_name ?? '',
        work_email: employee?.work_email ?? '',
        phone: employee?.phone ?? '',
        job_title: employee?.job_title ?? '',
        ...(isCreate ? { employment_path: 'active' as const } : {}),
        employment_status: employee?.employment_status ?? 'active',
        organizational_unit_id: employee?.organizational_unit_id
            ? String(employee.organizational_unit_id)
            : '',
        reporting_manager_id: employee?.reporting_manager_id
            ? String(employee.reporting_manager_id)
            : '',
        start_date: employee?.start_date ?? '',
        end_date: employee?.end_date ?? '',
        skills: employee?.skills ?? '',
    };

    const form = useForm<FormData>(initial);

    const selectedUnitId = form.data.organizational_unit_id
        ? Number(form.data.organizational_unit_id)
        : null;

    const employeesInSelectedUnit =
        selectedUnitId === null
            ? []
            : managers.filter(
                  (person) =>
                      person.organizational_unit_id !== null &&
                      Number(person.organizational_unit_id) === selectedUnitId,
              );

    function handleUnitChange(nextUnitId: string) {
        form.setData((data) => ({
            ...data,
            organizational_unit_id: nextUnitId,
            reporting_manager_id: '',
        }));
    }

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

    const text = (
        key: keyof FormData,
        label: string,
        props: {
            type?: string;
            hint?: string;
            required?: boolean;
        } = {},
    ) => (
        <FormField
            label={label}
            htmlFor={String(key)}
            error={form.errors[key]}
            required={props.required}
        >
            <>
                <input
                    id={String(key)}
                    type={props.type ?? 'text'}
                    className={inputClass}
                    value={(form.data[key] as string | undefined) ?? ''}
                    onChange={(event) =>
                        form.setData(
                            key,
                            event.target.value as FormData[typeof key],
                        )
                    }
                />

                {props.hint && !form.errors[key] && (
                    <p className="mt-1.5 text-xs text-muted-foreground">
                        {props.hint}
                    </p>
                )}
            </>
        </FormField>
    );

    return (
        <AccessShell
            title={employee === null ? 'New employee' : `Edit: ${employee.full_name}`}
        >
            <Link
                href={employee === null ? '/employees' : `/employees/${employee.id}`}
                className="text-sm font-medium text-[#0057C6] hover:text-[#004AAD]"
            >
                Back
            </Link>

            <form onSubmit={submit} className="space-y-6" noValidate>
                <Card title="Employee">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {text('employee_number', 'Employee number')}

                        {text('full_name', 'Full name', {
                            required: true,
                        })}

                        {text('work_email', 'Work email', {
                            type: 'email',
                        })}

                        {text('phone', 'Phone')}

                        <FormField
                            label="Job title"
                            htmlFor="job_title"
                            error={form.errors.job_title}
                            required
                        >
                            <>
                                <select
                                    id="job_title"
                                    className={inputClass}
                                    value={form.data.job_title}
                                    onChange={(event) =>
                                        form.setData('job_title', event.target.value)
                                    }
                                >
                                    <option value="">Select a job title</option>

                                    {jobTitles.map((title) => (
                                        <option key={title} value={title}>
                                            {title}
                                        </option>
                                    ))}
                                </select>

                                {!form.errors.job_title && (
                                    <p className="mt-1.5 text-xs text-muted-foreground">
                                        Select an active job title managed under
                                        HR → Job Titles.
                                    </p>
                                )}
                            </>
                        </FormField>

                        {isCreate ? (
                            <FormField
                                label="Employment path"
                                htmlFor="employment_path"
                                error={
                                    form.errors.employment_path ??
                                    form.errors.employment_status
                                }
                            >
                                <>
                                    <select
                                        id="employment_path"
                                        className={inputClass}
                                        value={form.data.employment_path ?? 'active'}
                                        onChange={(event) =>
                                            form.setData(
                                                'employment_path',
                                                event.target.value as
                                                    | 'active'
                                                    | 'onboarding',
                                            )
                                        }
                                    >
                                        <option value="active">
                                            Already hired — active now
                                        </option>
                                        <option value="onboarding">
                                            Needs onboarding
                                        </option>
                                    </select>

                                    {!form.errors.employment_path &&
                                        !form.errors.employment_status && (
                                            <p className="mt-1.5 text-xs text-muted-foreground">
                                                Already working: mark active.
                                                Still being set up: mark needs
                                                onboarding.
                                            </p>
                                        )}
                                </>
                            </FormField>
                        ) : (
                            <FormField
                                label="Employment status"
                                htmlFor="employment_status"
                                error={form.errors.employment_status}
                            >
                                <>
                                    <input
                                        id="employment_status"
                                        list="employee-statuses"
                                        className={inputClass}
                                        value={form.data.employment_status}
                                        onChange={(event) =>
                                            form.setData(
                                                'employment_status',
                                                event.target.value,
                                            )
                                        }
                                    />

                                    <datalist id="employee-statuses">
                                        {statuses.map((status) => (
                                            <option key={status} value={status} />
                                        ))}
                                    </datalist>

                                    {!form.errors.employment_status && (
                                        <p className="mt-1.5 text-xs text-muted-foreground">
                                            Pick a suggestion or type your own.
                                        </p>
                                    )}
                                </>
                            </FormField>
                        )}

                        <FormField
                            label="Primary unit"
                            htmlFor="organizational_unit_id"
                            error={form.errors.organizational_unit_id}
                            required
                        >
                            <>
                                <select
                                    id="organizational_unit_id"
                                    className={inputClass}
                                    value={form.data.organizational_unit_id}
                                    onChange={(event) =>
                                        handleUnitChange(event.target.value)
                                    }
                                >
                                    <option value="">Select a unit</option>

                                    {units.map((unit) => (
                                        <option key={unit.id} value={unit.id}>
                                            {unit.name}
                                        </option>
                                    ))}
                                </select>

                                {!form.errors.organizational_unit_id && (
                                    <p className="mt-1.5 text-xs text-muted-foreground">
                                        Record-level access and onboarding both
                                        use this unit.
                                    </p>
                                )}
                            </>
                        </FormField>

                        <FormField
                            label="Reports to"
                            htmlFor="reporting_manager_id"
                            error={form.errors.reporting_manager_id}
                        >
                            <select
                                id="reporting_manager_id"
                                className={inputClass}
                                value={form.data.reporting_manager_id}
                                disabled={selectedUnitId === null}
                                onChange={(event) =>
                                    form.setData(
                                        'reporting_manager_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">
                                    {selectedUnitId === null
                                        ? 'Select a unit first'
                                        : employeesInSelectedUnit.length === 0
                                          ? 'No employees in this unit'
                                          : 'Select an employee'}
                                </option>

                                {employeesInSelectedUnit.map((person) => (
                                    <option
                                        key={person.id}
                                        value={String(person.id)}
                                    >
                                        {person.label}
                                    </option>
                                ))}
                            </select>
                        </FormField>

                        {text('start_date', 'Start date', {
                            type: 'date',
                        })}

                        {text('end_date', 'End date', {
                            type: 'date',
                        })}

                        <div className="sm:col-span-2">
                            <FormField
                                label="Skills and qualifications"
                                htmlFor="skills"
                                error={form.errors.skills}
                            >
                                <textarea
                                    id="skills"
                                    rows={3}
                                    className={inputClass}
                                    value={form.data.skills}
                                    onChange={(event) =>
                                        form.setData('skills', event.target.value)
                                    }
                                />
                            </FormField>
                        </div>
                    </div>
                </Card>

                <button
                    type="submit"
                    className={primaryButton}
                    disabled={form.processing}
                >
                    {form.processing
                        ? 'Saving...'
                        : employee === null
                          ? 'Create employee'
                          : 'Save changes'}
                </button>
            </form>
        </AccessShell>
    );
}
