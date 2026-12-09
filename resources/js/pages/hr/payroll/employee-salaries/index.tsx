
import { useState, type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';

import AccessShell from '@/components/access/access-shell';
import YajraTable, {
    type YajraColumn,
} from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';

type EmployeeOption = {
    id: number;
    label: string;
};

type SalaryPageProps = {
    employees: EmployeeOption[];
    filters: {
        status: string;
    };
    currencies: string[];
    statuses: string[];
    can: {
        manage: boolean;
    };
};

type SalaryFormData = {
    employee_profile_id: string;
    basic_salary: string;
    currency_code: string;
    effective_from: string;
    effective_to: string;
    status: string;
    notes: string;
};

type SalaryActionData = {
    id?: string | number;
    employeeProfileId?: string;
    basicSalary?: string;
    currencyCode?: string;
    effectiveFrom?: string;
    effectiveTo?: string;
    employeeLabel?: string;
    status?: string;
    notes?: string;
};

const emptyForm: SalaryFormData = {
    employee_profile_id: '',
    basic_salary: '',
    currency_code: 'ETB',
    effective_from: '',
    effective_to: '',
    status: 'draft',
    notes: '',
};

const columns: YajraColumn[] = [
    {
        data: 'employee',
        title: 'Employee',
        searchable: true,
    },
    {
        data: 'basic_salary',
        title: 'Basic salary',
        searchable: false,
    },
    {
        data: 'currency_code',
        title: 'Currency',
        searchable: false,
    },
    {
        data: 'effective_from',
        title: 'Effective from',
        searchable: false,
    },
    {
        data: 'effective_to',
        title: 'Effective to',
        searchable: false,
    },
    {
        data: 'status',
        title: 'Status',
        searchable: false,
    },
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right',
    },
];

function ErrorText({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p className="mt-1 text-sm text-destructive" role="alert">
            {message}
        </p>
    );
}

function RequiredMark() {
    return (
        <span className="ml-1 text-destructive" aria-hidden="true">
            *
        </span>
    );
}

export default function EmployeeSalariesIndex() {
    const {
        employees,
        filters,
        currencies,
        statuses,
        can,
    } = usePage<SalaryPageProps>().props;

    const [statusFilter, setStatusFilter] = useState(
        filters.status ?? '',
    );

    const [formOpen, setFormOpen] = useState(false);
    const [editingSalary, setEditingSalary] = useState<number | null>(
        null,
    );
    const [tableReload, setTableReload] = useState(0);

    const form = useForm<SalaryFormData>(emptyForm);

    function openCreateForm() {
        setEditingSalary(null);
        form.clearErrors();
        form.setData({ ...emptyForm });
        setFormOpen(true);
    }

    function openEditForm(data: SalaryActionData) {
        const salaryId = Number(data.id);

        if (!Number.isInteger(salaryId) || salaryId <= 0) {
            return;
        }

        setEditingSalary(salaryId);
        form.clearErrors();

        form.setData({
            employee_profile_id: String(data.employeeProfileId ?? ''),
            basic_salary: String(data.basicSalary ?? ''),
            currency_code: String(data.currencyCode ?? 'ETB'),
            effective_from: String(data.effectiveFrom ?? ''),
            effective_to: String(data.effectiveTo ?? ''),
            status: String(data.status ?? 'draft'),
            notes: String(data.notes ?? ''),
        });

        setFormOpen(true);
    }

    function closeForm() {
        if (form.processing) {
            return;
        }

        setFormOpen(false);
        setEditingSalary(null);
        form.clearErrors();
    }

    function submitForm(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setFormOpen(false);
                setEditingSalary(null);
                form.reset();
                setTableReload((value) => value + 1);
            },
        };

        if (editingSalary !== null) {
            form.put(
                `/hr/payroll/employee-salaries/${editingSalary}`,
                options,
            );
        } else {
            form.post('/hr/payroll/employee-salaries', options);
        }
    }

    function handleTableAction(
        action: string,
        data: SalaryActionData,
    ) {
        if (action === 'salary-edit' && can.manage) {
            openEditForm(data);
        }
    }

    const tableToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <Select
                value={statusFilter || 'all'}
                onValueChange={(value) =>
                    setStatusFilter(value === 'all' ? '' : value)
                }
            >
                <SelectTrigger
                    size="sm"
                    className="w-[160px]"
                    aria-label="Filter salary profiles by status"
                >
                    <SelectValue placeholder="All statuses" />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value="all">All statuses</SelectItem>

                    {statuses.map((status) => (
                        <SelectItem key={status} value={status}>
                            {status.charAt(0).toUpperCase() +
                                status.slice(1)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );

    return (
        <AccessShell>
            <div className="space-y-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Employee Salaries
                        </h1>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Manage employee basic salary profiles,
                            currencies and effective dates.
                        </p>
                    </div>

                    {can.manage && (
                        <Button onClick={openCreateForm}>
                            <Plus className="size-4" />
                            Add Salary
                        </Button>
                    )}
                </div>

                <section className="overflow-hidden rounded-xl border bg-card">
                    <div className="border-b p-4">
                        <div className="flex flex-col gap-1">
                            <h2 className="font-semibold">
                                Salary profiles
                            </h2>

                            <p className="text-sm text-muted-foreground">
                                Employee salary history and effective periods.
                            </p>
                        </div>
                    </div>

                    <YajraTable
                        ajaxUrl="/hr/payroll/employee-salaries/data"
                        columns={columns}
                        order={null}
                        pageLength={15}
                        params={{
                            status: statusFilter,
                        }}
                        reloadKey={tableReload}
                        toolbar={tableToolbar}
                        emptyMessage="No salary profiles found."
                        searchPlaceholder="Search employee name or number"
                        onAction={handleTableAction}
                    />
                </section>

                {formOpen && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">
                        <div
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="salary-form-title"
                            className="my-8 w-full max-w-2xl rounded-xl border bg-card shadow-xl"
                        >
                            <div className="flex items-center justify-between border-b p-5">
                                <div>
                                    <h2
                                        id="salary-form-title"
                                        className="text-lg font-semibold"
                                    >
                                        {editingSalary
                                            ? 'Edit salary profile'
                                            : 'Add employee salary'}
                                    </h2>

                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Enter the employee's basic salary
                                        and effective period.
                                    </p>
                                </div>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={closeForm}
                                    disabled={form.processing}
                                    aria-label="Close form"
                                >
                                    <X className="size-4" />
                                </Button>
                            </div>

                            <form
                                onSubmit={submitForm}
                                className="space-y-5 p-5"
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-2 sm:col-span-2">
                                        <Label htmlFor="employee_profile_id">
                                            Employee
                                            <RequiredMark />
                                        </Label>

                                        <Select
                                            value={form.data.employee_profile_id}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'employee_profile_id',
                                                    value,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="employee_profile_id"
                                                aria-required="true"
                                                aria-invalid={Boolean(
                                                    form.errors.employee_profile_id,
                                                )}
                                            >
                                                <SelectValue placeholder="Select employee" />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {employees.map((employee) => (
                                                    <SelectItem
                                                        key={employee.id}
                                                        value={String(employee.id)}
                                                    >
                                                        {employee.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>

                                        <ErrorText
                                            message={form.errors.employee_profile_id}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="basic_salary">
                                            Basic salary
                                            <RequiredMark />
                                        </Label>

                                        <Input
                                            id="basic_salary"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            required
                                            value={form.data.basic_salary}
                                            onChange={(event) =>
                                                form.setData(
                                                    'basic_salary',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Enter amount"
                                        />

                                        <ErrorText
                                            message={form.errors.basic_salary}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="currency_code">
                                            Currency
                                            <RequiredMark />
                                        </Label>

                                        <Select
                                            value={form.data.currency_code}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'currency_code',
                                                    value,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="currency_code"
                                                aria-required="true"
                                                aria-invalid={Boolean(
                                                    form.errors.currency_code,
                                                )}
                                            >
                                                <SelectValue placeholder="Select currency" />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {currencies.map((currency) => (
                                                    <SelectItem
                                                        key={currency}
                                                        value={currency}
                                                    >
                                                        {currency}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>

                                        <ErrorText
                                            message={form.errors.currency_code}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="effective_from">
                                            Effective from
                                            <RequiredMark />
                                        </Label>

                                        <Input
                                            id="effective_from"
                                            type="date"
                                            required
                                            value={form.data.effective_from}
                                            onChange={(event) =>
                                                form.setData(
                                                    'effective_from',
                                                    event.target.value,
                                                )
                                            }
                                        />

                                        <ErrorText
                                            message={form.errors.effective_from}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="effective_to">
                                            Effective to
                                        </Label>

                                        <Input
                                            id="effective_to"
                                            type="date"
                                            min={
                                                form.data.effective_from ||
                                                undefined
                                            }
                                            value={form.data.effective_to}
                                            onChange={(event) =>
                                                form.setData(
                                                    'effective_to',
                                                    event.target.value,
                                                )
                                            }
                                        />

                                        <ErrorText
                                            message={form.errors.effective_to}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="salary_status">
                                            Status
                                            <RequiredMark />
                                        </Label>

                                        <Select
                                            value={form.data.status}
                                            onValueChange={(value) =>
                                                form.setData('status', value)
                                            }
                                        >
                                            <SelectTrigger
                                                id="salary_status"
                                                aria-required="true"
                                                aria-invalid={Boolean(
                                                    form.errors.status,
                                                )}
                                            >
                                                <SelectValue placeholder="Select status" />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {statuses.map((status) => (
                                                    <SelectItem
                                                        key={status}
                                                        value={status}
                                                    >
                                                        {status.charAt(0).toUpperCase() +
                                                            status.slice(1)}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>

                                        <ErrorText
                                            message={form.errors.status}
                                        />
                                    </div>

                                    <div className="space-y-2 sm:col-span-2">
                                        <Label htmlFor="notes">Notes</Label>

                                        <Textarea
                                            id="notes"
                                            value={form.data.notes}
                                            onChange={(event) =>
                                                form.setData(
                                                    'notes',
                                                    event.target.value,
                                                )
                                            }
                                            rows={3}
                                            placeholder="Optional notes"
                                        />

                                        <ErrorText
                                            message={form.errors.notes}
                                        />
                                    </div>
                                </div>

                                <div className="flex justify-end gap-2 border-t pt-4">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={closeForm}
                                        disabled={form.processing}
                                    >
                                        Cancel
                                    </Button>

                                    <Button
                                        type="submit"
                                        disabled={
                                            form.processing ||
                                            !form.data.employee_profile_id
                                        }
                                    >
                                        {form.processing
                                            ? 'Saving...'
                                            : editingSalary
                                              ? 'Save changes'
                                              : 'Create salary profile'}
                                    </Button>
                                </div>
                            </form>
                        </div>
                    </div>
                )}
            </div>
        </AccessShell>
    );
}
