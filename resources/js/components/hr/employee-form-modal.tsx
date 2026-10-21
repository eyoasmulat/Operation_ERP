import { FormEvent, useEffect, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';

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

type FormProps = {
    employee: EmployeeData | null;
    sensitive: { date_of_birth: string | null; home_address: string | null } | null;
    units: { id: number; name: string }[];
    managers: { id: number; label: string }[];
    statuses: string[];
    can: { editSensitive: boolean };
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
    date_of_birth?: string;
    home_address?: string;
};

const NONE = '__none__';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: 'create' | 'edit';
    employeeId?: number | null;
};

/**
 * Create / edit an employee in a dialog.
 *
 * The dialog loads the exact same data the full-page form uses by asking Laravel for the
 * /employees/create or /employees/{id}/edit Inertia response (JSON), so no controller change is needed
 * and permissions (including the sensitive-fields rule) are still decided by the server.
 */
export default function EmployeeFormModal({ open, onOpenChange, mode, employeeId }: Props) {
    const version = usePage().version;
    const [props, setProps] = useState<FormProps | null>(null);
    const [failed, setFailed] = useState(false);

    const url = mode === 'create' ? '/employees/create' : `/employees/${employeeId}/edit`;

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        setProps(null);
        setFailed(false);

        fetch(url, {
            credentials: 'same-origin',
            signal: controller.signal,
            headers: {
                Accept: 'text/html, application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Inertia': 'true',
                ...(version ? { 'X-Inertia-Version': version } : {}),
            },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json() as Promise<{ props: FormProps }>;
            })
            .then((page) => setProps(page.props))
            .catch((error: Error) => {
                if (error.name !== 'AbortError') {
                    setFailed(true);
                }
            });

        return () => controller.abort();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, url]);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[90vh] flex-col gap-0 p-0 sm:max-w-2xl">
                <DialogHeader className="border-b border-border px-7 pt-6 pb-5">
                    <DialogTitle>{mode === 'create' ? 'Add employee' : 'Edit employee'}</DialogTitle>
                    <DialogDescription>
                        {mode === 'create'
                            ? 'Create the record first; you can start onboarding from the profile.'
                            : props?.employee
                              ? `Update details for ${props.employee.full_name}.`
                              : 'Update this employee record.'}
                    </DialogDescription>
                </DialogHeader>

                {props ? (
                    <EmployeeFormBody key={`${mode}-${employeeId ?? 'new'}`} props={props} mode={mode} onCancel={() => onOpenChange(false)} />
                ) : failed ? (
                    <div className="space-y-3 px-7 py-10 text-sm">
                        <p className="text-muted-foreground">The form could not be loaded. Refresh the page and try again, or open the full form.</p>
                        <Link href={url} className="font-semibold text-primary hover:underline">
                            Open the full form
                        </Link>
                    </div>
                ) : (
                    <div className="flex items-center justify-center gap-2 px-7 py-16 text-sm text-muted-foreground" role="status">
                        <Loader2 className="size-4 animate-spin" /> Loading form...
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

function EmployeeFormBody({ props, mode, onCancel }: { props: FormProps; mode: 'create' | 'edit'; onCancel: () => void }) {
    const { employee, sensitive, units, managers, statuses, can } = props;
    const isCreate = mode === 'create' || employee === null;

    const initial: EmployeeFormData = {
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

    const form = useForm<EmployeeFormData>(initial);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (isCreate) {
            form.transform((data) => {
                const { employment_status: _status, ...payload } = data;
                return payload as EmployeeFormData;
            });
            form.post('/employees');
        } else if (employee) {
            form.put(`/employees/${employee.id}`);
        }
    }

    const text = (key: keyof EmployeeFormData, label: string, options: { type?: string; hint?: string; readOnly?: boolean } = {}) => (
        <div>
            <Label htmlFor={`emp_${String(key)}`}>{label}</Label>
            <Input
                id={`emp_${String(key)}`}
                type={options.type ?? 'text'}
                value={(form.data[key] as string | undefined) ?? ''}
                onChange={(event) => form.setData(key, event.target.value as never)}
                aria-invalid={Boolean(form.errors[key])}
            />
            {options.hint && !form.errors[key] && <p className="mt-1.5 text-xs text-muted-foreground">{options.hint}</p>}
            {form.errors[key] && (
                <p role="alert" className="mt-1.5 text-sm text-destructive">
                    {form.errors[key]}
                </p>
            )}
        </div>
    );

    const error = (key: keyof EmployeeFormData) =>
        form.errors[key] ? (
            <p role="alert" className="mt-1.5 text-sm text-destructive">
                {form.errors[key]}
            </p>
        ) : null;

    return (
        <form id="employee-form" onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
            <div className="grid flex-1 gap-5 overflow-y-auto px-7 py-6 sm:grid-cols-2">
                {text('full_name', 'Full name')}
                {text('employee_number', 'Employee number')}
                {text('work_email', 'Work email', { type: 'email' })}
                {text('phone', 'Phone')}
                {text('job_title', 'Job title', { hint: 'Required. Needed before onboarding can start or complete.' })}

                {isCreate ? (
                    <div>
                        <Label htmlFor="emp_employment_path">Employment path</Label>
                        <Select value={form.data.employment_path ?? 'active'} onValueChange={(value) => form.setData('employment_path', value as 'active' | 'onboarding')}>
                            <SelectTrigger id="emp_employment_path">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="active">Already hired, active now</SelectItem>
                                <SelectItem value="onboarding">Needs onboarding</SelectItem>
                            </SelectContent>
                        </Select>
                        {error('employment_path') ?? error('employment_status')}
                    </div>
                ) : (
                    <div>
                        <Label htmlFor="emp_employment_status">Employment status</Label>
                        <Input
                            id="emp_employment_status"
                            list="employee-statuses"
                            value={form.data.employment_status}
                            onChange={(event) => form.setData('employment_status', event.target.value)}
                            aria-invalid={Boolean(form.errors.employment_status)}
                        />
                        <datalist id="employee-statuses">
                            {statuses.map((status) => (
                                <option key={status} value={status} />
                            ))}
                        </datalist>
                        {error('employment_status')}
                    </div>
                )}

                <div>
                    <Label htmlFor="emp_unit">Primary unit</Label>
                    <Select value={form.data.organizational_unit_id || undefined} onValueChange={(value) => form.setData('organizational_unit_id', value)}>
                        <SelectTrigger id="emp_unit" aria-invalid={Boolean(form.errors.organizational_unit_id)}>
                            <SelectValue placeholder="Select a unit" />
                        </SelectTrigger>
                        <SelectContent>
                            {units.map((unit) => (
                                <SelectItem key={unit.id} value={String(unit.id)}>
                                    {unit.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {!form.errors.organizational_unit_id && <p className="mt-1.5 text-xs text-muted-foreground">Required. Record-level access and onboarding both use this unit.</p>}
                    {error('organizational_unit_id')}
                </div>

                <div>
                    <Label htmlFor="emp_manager">Reports to</Label>
                    <Select
                        value={form.data.reporting_manager_id || NONE}
                        onValueChange={(value) => form.setData('reporting_manager_id', value === NONE ? '' : value)}
                    >
                        <SelectTrigger id="emp_manager">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NONE}>No manager</SelectItem>
                            {managers.map((manager) => (
                                <SelectItem key={manager.id} value={String(manager.id)}>
                                    {manager.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {error('reporting_manager_id')}
                </div>

                {text('start_date', 'Start date', { type: 'date' })}
                {text('end_date', 'End date', { type: 'date' })}

                <div className="sm:col-span-2">
                    <Label htmlFor="emp_skills">Skills and qualifications</Label>
                    <Textarea id="emp_skills" rows={3} value={form.data.skills} onChange={(event) => form.setData('skills', event.target.value)} />
                    {error('skills')}
                </div>

                {can.editSensitive && (
                    <div className="grid gap-5 border-t border-border pt-5 sm:col-span-2 sm:grid-cols-2">
                        <p className="text-xs text-muted-foreground sm:col-span-2">
                            Sensitive HR information is stored encrypted. Only people with the separate sensitive-fields permission see or change it.
                        </p>
                        {text('date_of_birth', 'Date of birth', { type: 'date' })}
                        {text('home_address', 'Home address')}
                    </div>
                )}
            </div>

            <DialogFooter className="border-t border-border px-7 py-4">
                <Button type="button" variant="outline" onClick={onCancel}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Saving...' : isCreate ? 'Create employee' : 'Save changes'}
                </Button>
            </DialogFooter>
        </form>
    );
}
