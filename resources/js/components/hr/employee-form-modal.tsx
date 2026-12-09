
import { FormEvent, useEffect, useRef, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Loader2 } from 'lucide-react';

import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';
import ValidationSummary from '@/components/ui/validation-summary';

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

type UnitOption = {
    id: number;
    name: string;
    lead_employee_profile_id: number | null;
    lead_label: string | null;
};

type ManagerOption = {
    id: number;
    label: string;
    organizational_unit_id: number | null;
};

type FormProps = {
    employee: EmployeeData | null;
    units: UnitOption[];
    managers: ManagerOption[];
    statuses: string[];
    jobTitles: string[];
    reportingManagerMode: 'manual' | 'automatic';
};

type EmployeeFormData = {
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

const NONE = '__none__';

/** Keys whose messages render inline under their own input in this dialog. */
const INLINE_ERROR_KEYS = new Set([
    'full_name',
    'employee_number',
    'work_email',
    'phone',
    'job_title',
    'employment_path',
    'employment_status',
    'organizational_unit_id',
    'reporting_manager_id',
    'start_date',
    'end_date',
    'skills',
]);

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: 'create' | 'edit';
    employeeId?: number | null;
};

export default function EmployeeFormModal({
    open,
    onOpenChange,
    mode,
    employeeId,
}: Props) {
    const version = usePage().version;

    const [props, setProps] = useState<FormProps | null>(null);
    const [failed, setFailed] = useState(false);

    const url =
        mode === 'create'
            ? '/employees/create'
            : `/employees/${employeeId}/edit`;

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();

        setProps(null);
        setFailed(false);

        async function loadForm() {
            try {
                const response = await fetch(url, {
                    method: 'GET',
                    credentials: 'same-origin',
                    signal: controller.signal,
                    headers: {
                        Accept: 'text/html, application/xhtml+xml',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Inertia': 'true',
                        ...(version
                            ? { 'X-Inertia-Version': version }
                            : {}),
                    },
                });

                if (!response.ok) {
                    throw new Error(
                        `Unable to load employee form: ${response.status}`,
                    );
                }

                const page = await response.json();

                if (!page.props) {
                    throw new Error(
                        'Employee form properties were not returned.',
                    );
                }

                const formProps = page.props as FormProps;

                console.log('REPORTING MODE:', formProps.reportingManagerMode);
                console.log('UNIT LEADS:', formProps.units);

                if (
                    !Array.isArray(formProps.units) ||
                    !Array.isArray(formProps.managers) ||
                    !Array.isArray(formProps.jobTitles) ||
                    !Array.isArray(formProps.statuses) ||
                    !['manual', 'automatic'].includes(
                        formProps.reportingManagerMode,
                    )
                ) {
                    throw new Error('Employee form data is incomplete.');
                }

                setProps(formProps);
            } catch (error) {
                if (
                    error instanceof Error &&
                    error.name !== 'AbortError'
                ) {
                    console.error('Employee form loading failed:', error);
                    setFailed(true);
                }
            }
        }

        loadForm();

        return () => controller.abort();
    }, [open, url, version]);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[90vh] flex-col gap-0 p-0 sm:max-w-2xl">
                <DialogHeader className="border-b border-border px-7 pt-6 pb-5">
                    <DialogTitle>
                        {mode === 'create' ? 'Add employee' : 'Edit employee'}
                    </DialogTitle>

                    <DialogDescription>
                        {mode === 'create'
                            ? 'Create the record first; you can start onboarding from the profile.'
                            : props?.employee
                                ? `Update details for ${props.employee.full_name}.`
                                : 'Update this employee record.'}
                    </DialogDescription>
                </DialogHeader>

                {props ? (
                    <EmployeeFormBody
                        key={`${mode}-${employeeId ?? 'new'}`}
                        props={props}
                        mode={mode}
                        onCancel={() => onOpenChange(false)}
                    />
                ) : failed ? (
                    <div className="space-y-3 px-7 py-10 text-sm">
                        <p className="text-muted-foreground">
                            The form could not be loaded. Refresh the page and
                            try again, or open the full form.
                        </p>

                        <Link
                            href={url}
                            className="font-semibold text-primary hover:underline"
                        >
                            Open the full form
                        </Link>
                    </div>
                ) : (
                    <div
                        className="flex items-center justify-center gap-2 px-7 py-16 text-sm text-muted-foreground"
                        role="status"
                    >
                        <Loader2 className="size-4 animate-spin" />
                        Loading form...
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

function EmployeeFormBody({
    props,
    mode,
    onCancel,
}: {
    props: FormProps;
    mode: 'create' | 'edit';
    onCancel: () => void;
}) {
    const {
        employee,
        units,
        managers,
        statuses,
        jobTitles,
        reportingManagerMode,
    } = props;

    const isCreate = mode === 'create' || employee === null;
    const isAutomatic = reportingManagerMode === 'automatic';

    const initial: EmployeeFormData = {
        employee_number: employee?.employee_number ?? '',
        full_name: employee?.full_name ?? '',
        work_email: employee?.work_email ?? '',
        phone: employee?.phone ?? '',
        job_title: employee?.job_title ?? '',
        ...(isCreate ? { employment_path: 'active' as const } : {}),
        employment_status: employee?.employment_status ?? 'active',
        organizational_unit_id:
            employee?.organizational_unit_id != null
                ? String(employee.organizational_unit_id)
                : '',
        reporting_manager_id:
            employee?.reporting_manager_id != null
                ? String(employee.reporting_manager_id)
                : '',
        start_date: employee?.start_date ?? '',
        end_date: employee?.end_date ?? '',
        skills: employee?.skills ?? '',
    };

    const form = useForm<EmployeeFormData>(initial);

    const selectedUnitId = form.data.organizational_unit_id
        ? Number(form.data.organizational_unit_id)
        : null;

    const selectedUnit =
        units.find((unit) => unit.id === selectedUnitId) ?? null;

    const employeesInSelectedUnit = managers.filter((person) => {
        return (
            selectedUnitId !== null &&
            person.organizational_unit_id !== null &&
            Number(person.organizational_unit_id) === selectedUnitId &&
            person.id !== employee?.id
        );
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.transform((data) => {
            const {
                reporting_manager_id: managerId,
                employment_status: status,
                ...rest
            } = data;

            return {
                ...rest,
                // On create the server derives the status from employment_path;
                // on edit employment_status is required, so it must be sent.
                ...(isCreate ? {} : { employment_status: status }),
                ...(isAutomatic ? {} : { reporting_manager_id: managerId }),
            };
        });

        if (isCreate) {
            form.post('/employees');
        } else if (employee) {
            form.put(`/employees/${employee.id}`);
        }
    }

    // Confirmation: after a successful save show a short success panel, then close.
    const [saved, setSaved] = useState(false);
    const wasProcessing = useRef(false);

    useEffect(() => {
        if (wasProcessing.current && !form.processing && form.wasSuccessful) {
            wasProcessing.current = false;
            setSaved(true);

            const timer = window.setTimeout(() => {
                setSaved(false);
                onCancel();
            }, 900);

            return () => window.clearTimeout(timer);
        }

        wasProcessing.current = form.processing;
        // onCancel intentionally omitted: it is recreated on every parent render,
        // and re-running this effect would cancel the close timer.
    }, [form.processing, form.wasSuccessful]);

    const text = (
        key: keyof EmployeeFormData,
        label: string,
        options: {
            type?: string;
            hint?: string;
            readOnly?: boolean;
            required?: boolean;
        } = {},
    ) => (
        <FormField
            label={label}
            htmlFor={`emp_${String(key)}`}
            error={form.errors[key]}
            required={options.required}
        >
            <>
                <Input
                    id={`emp_${String(key)}`}
                    type={options.type ?? 'text'}
                    value={(form.data[key] as string | undefined) ?? ''}
                    onChange={(event) =>
                        form.setData(key, event.target.value as never)
                    }
                    aria-invalid={Boolean(form.errors[key])}
                    readOnly={options.readOnly}
                />

                {options.hint && !form.errors[key] && (
                    <p className="mt-1.5 text-xs text-muted-foreground">
                        {options.hint}
                    </p>
                )}
            </>
        </FormField>
    );

    // Errors that are not attached to a field rendered in this dialog (server-side
    // domain errors, fields only present on the full page). Field errors already show
    // inline under their input, so they are excluded to avoid repeating them.
    const generalErrors = Object.fromEntries(
        Object.entries(form.errors).filter(
            ([key, message]) =>
                Boolean(message) && !INLINE_ERROR_KEYS.has(key),
        ),
    );

    if (saved) {
        return (
            <div
                className="flex flex-col items-center justify-center gap-3 px-7 py-16 text-center"
                role="status"
            >
                <CheckCircle2 className="size-10 text-emerald-600" aria-hidden="true" />
                <p className="text-base font-semibold text-foreground">
                    {isCreate ? 'Employee created.' : 'Changes saved.'}
                </p>
                <p className="text-sm text-muted-foreground">Closing…</p>
            </div>
        );
    }

    return (
        <form
            id="employee-form"
            onSubmit={submit}
            noValidate
            className="flex min-h-0 flex-1 flex-col"
        >
            <div className="grid flex-1 gap-5 overflow-y-auto px-7 py-6 sm:grid-cols-2">
                {/* Errors that are not attached to a visible field (e.g. a server-side
                    domain error) would otherwise never be shown inside the dialog. */}
                {Object.keys(generalErrors).length > 0 && (
                    <div className="sm:col-span-2">
                        <ValidationSummary errors={generalErrors} />
                    </div>
                )}

                {text('full_name', 'Full name', {
                    required: true,
                })}

                {text('employee_number', 'Employee number')}

                {text('work_email', 'Work email', {
                    type: 'email',
                    required: true
                })}

                {text('phone', 'Phone')}

                <FormField
                    label="Job title"
                    htmlFor="emp_job_title"
                    error={form.errors.job_title}
                    required
                >
                    <>
                        <Select
                            value={form.data.job_title || NONE}
                            onValueChange={(value) =>
                                form.setData(
                                    'job_title',
                                    value === NONE ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                id="emp_job_title"
                                aria-invalid={Boolean(form.errors.job_title)}
                            >
                                <SelectValue placeholder="Select a job title" />
                            </SelectTrigger>

                            <SelectContent>
                                <SelectItem value={NONE}>
                                    Select a job title
                                </SelectItem>

                                {jobTitles.map((title) => (
                                    <SelectItem key={title} value={title}>
                                        {title}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        {!form.errors.job_title && (
                            <p className="mt-1.5 text-xs text-muted-foreground">
                                Manage job titles under HR → Job Titles.
                            </p>
                        )}
                    </>
                </FormField>

                {isCreate ? (
                    <FormField
                        label="Employment path"
                        htmlFor="emp_employment_path"
                        error={
                            form.errors.employment_path ??
                            form.errors.employment_status
                        }
                    >
                        <Select
                            value={form.data.employment_path ?? 'active'}
                            onValueChange={(value) =>
                                form.setData(
                                    'employment_path',
                                    value as 'active' | 'onboarding',
                                )
                            }
                        >
                            <SelectTrigger id="emp_employment_path">
                                <SelectValue />
                            </SelectTrigger>

                            <SelectContent>
                                <SelectItem value="active">
                                    Already hired, active now
                                </SelectItem>
                                <SelectItem value="onboarding">
                                    Needs onboarding
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                ) : (
                    <FormField
                        label="Employment status"
                        htmlFor="emp_employment_status"
                        error={form.errors.employment_status}
                    >
                        <Select
                            value={form.data.employment_status || NONE}
                            onValueChange={(value) =>
                                form.setData(
                                    'employment_status',
                                    value === NONE ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                id="emp_employment_status"
                                aria-invalid={Boolean(
                                    form.errors.employment_status,
                                )}
                            >
                                <SelectValue placeholder="Select a status" />
                            </SelectTrigger>

                            <SelectContent>
                                <SelectItem value={NONE}>
                                    Select a status
                                </SelectItem>

                                {statuses.map((status) => (
                                    <SelectItem key={status} value={status}>
                                        {status}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                )}

                <FormField
                    label="Primary unit"
                    htmlFor="emp_unit"
                    error={form.errors.organizational_unit_id}
                    required
                >
                    <>
                        <Select
                            value={
                                form.data.organizational_unit_id || undefined
                            }
                            onValueChange={(value) => {
                                form.setData('organizational_unit_id', value);
                                form.setData('reporting_manager_id', '');
                            }}
                        >
                            <SelectTrigger
                                id="emp_unit"
                                aria-invalid={Boolean(
                                    form.errors.organizational_unit_id,
                                )}
                            >
                                <SelectValue placeholder="Select a unit" />
                            </SelectTrigger>

                            <SelectContent>
                                {units.map((unit) => (
                                    <SelectItem
                                        key={unit.id}
                                        value={String(unit.id)}
                                    >
                                        {unit.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        {!form.errors.organizational_unit_id && (
                            <p className="mt-1.5 text-xs text-muted-foreground">
                                Record-level access and onboarding both use
                                this unit.
                            </p>
                        )}
                    </>
                </FormField>

                {isAutomatic ? (
                    <FormField
                        label="Reports to"
                        htmlFor="emp_manager"
                    >
                        <>
                            <div
                                id="emp_manager"
                                className="mt-2 min-h-10 rounded-md border border-input bg-muted/40 px-3 py-2 text-sm"
                            >
                                {selectedUnitId === null ? (
                                    <span className="text-muted-foreground">
                                        Select a unit first.
                                    </span>
                                ) : selectedUnit?.lead_label ? (
                                    <span>
                                        Automatically assigned to{' '}
                                        <strong>
                                            {selectedUnit.lead_label}
                                        </strong>
                                    </span>
                                ) : (
                                    <span className="text-muted-foreground">
                                        No Unit Lead configured for this unit.
                                    </span>
                                )}
                            </div>

                            <p className="mt-1.5 text-xs text-muted-foreground">
                                Reporting manager is assigned automatically
                                using the selected unit's Unit Lead.
                            </p>
                        </>
                    </FormField>
                ) : (
                    <FormField
                        label="Reports to"
                        htmlFor="emp_manager"
                        error={form.errors.reporting_manager_id}
                    >
                        <>
                            <Select
                                value={
                                    form.data.reporting_manager_id || NONE
                                }
                                onValueChange={(value) =>
                                    form.setData(
                                        'reporting_manager_id',
                                        value === NONE ? '' : value,
                                    )
                                }
                                disabled={selectedUnitId === null}
                            >
                                <SelectTrigger
                                    id="emp_manager"
                                    aria-invalid={Boolean(
                                        form.errors.reporting_manager_id,
                                    )}
                                >
                                    <SelectValue
                                        placeholder={
                                            selectedUnitId === null
                                                ? 'Select a unit first'
                                                : 'Select an employee'
                                        }
                                    />
                                </SelectTrigger>

                                <SelectContent>
                                    <SelectItem value={NONE}>
                                        No manager
                                    </SelectItem>

                                    {employeesInSelectedUnit.map((person) => (
                                        <SelectItem
                                            key={person.id}
                                            value={String(person.id)}
                                        >
                                            {person.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            {selectedUnitId !== null &&
                                employeesInSelectedUnit.length === 0 && (
                                    <p className="mt-1.5 text-xs text-muted-foreground">
                                        No other employees found in this unit.
                                    </p>
                                )}
                        </>
                    </FormField>
                )}

                {text('start_date', 'Start date', {
                    type: 'date',
                })}

                {text('end_date', 'End date', {
                    type: 'date',
                })}

                <div className="sm:col-span-2">
                    <FormField
                        label="Skills and qualifications"
                        htmlFor="emp_skills"
                        error={form.errors.skills}
                    >
                        <Textarea
                            id="emp_skills"
                            rows={3}
                            value={form.data.skills}
                            onChange={(event) =>
                                form.setData('skills', event.target.value)
                            }
                        />
                    </FormField>
                </div>
            </div>

            <DialogFooter className="border-t border-border px-7 py-4">
                <Button type="button" variant="outline" onClick={onCancel}>
                    Cancel
                </Button>

                <Button type="submit" disabled={form.processing}>
                    {form.processing
                        ? 'Saving...'
                        : isCreate
                            ? 'Create employee'
                            : 'Save changes'}
                </Button>
            </DialogFooter>
        </form>
    );
}
