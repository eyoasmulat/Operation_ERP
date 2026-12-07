
import { useState, type FormEvent } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus, Trash2, X } from 'lucide-react';

import PayrollSectionHeader from '@/components/hr/payroll/payroll-section-header';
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

type CalculationType = 'fixed' | 'percentage';

type SalaryProfileOption = {
    id: number;
    label: string;
    currency_code: string;
    effective_from: string | null;
    effective_to: string | null;
};

type SalaryComponentOption = {
    id: number;
    name: string;
    code: string;
    type: string;
    calculation_type: CalculationType;
    default_amount: string | number;
    default_percentage: string | number | null;
    currency_code: string;
    is_taxable: boolean;
    is_pensionable: boolean;
};

type EmployeeSalaryComponentPageProps = {
    salaryProfiles: SalaryProfileOption[];
    salaryComponents: SalaryComponentOption[];
    calculationTypes: CalculationType[];
    currencies: string[];
    can: {
        manage: boolean;
    };
};

type ComponentRow = {
    salary_component_id: string;
    calculation_type: CalculationType;
    amount: string;
    percentage: string;
    currency_code: string;
    effective_from: string;
    effective_to: string;
    is_active: boolean;
    notes: string;
};

type BulkFormData = {
    employee_salary_id: string;
    components: ComponentRow[];
};

type AssignmentFormData = {
    employee_salary_id: string;
    salary_component_id: string;
    calculation_type: CalculationType;
    amount: string;
    percentage: string;
    currency_code: string;
    effective_from: string;
    effective_to: string;
    is_active: boolean;
    notes: string;
};

type AssignmentActionData = {
    id?: string;
    employeeSalaryId?: string;
    salaryComponentId?: string;
    calculationType?: CalculationType;
    amount?: string;
    percentage?: string;
    currencyCode?: string;
    effectiveFrom?: string;
    effectiveTo?: string;
    isActive?: string;
    notes?: string;
    active?: string;
};

const emptyRow: ComponentRow = {
    salary_component_id: '',
    calculation_type: 'fixed',
    amount: '0',
    percentage: '',
    currency_code: 'ETB',
    effective_from: '',
    effective_to: '',
    is_active: true,
    notes: '',
};

const emptyEditForm: AssignmentFormData = {
    employee_salary_id: '',
    salary_component_id: '',
    calculation_type: 'fixed',
    amount: '0',
    percentage: '',
    currency_code: 'ETB',
    effective_from: '',
    effective_to: '',
    is_active: true,
    notes: '',
};

const columns: YajraColumn[] = [
    {
        data: 'employee',
        title: 'Employee',
        searchable: true,
    },
    {
        data: 'component',
        title: 'Salary component',
        searchable: true,
    },
    {
        data: 'calculation_type',
        title: 'Calculation',
        searchable: false,
    },
    {
        data: 'amount',
        title: 'Amount',
        searchable: false,
    },
    {
        data: 'percentage',
        title: 'Percentage',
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
        data: 'is_active',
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

function formatType(value: string): string {
    return value
        .split('_')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

export default function EmployeeSalaryComponentsIndex() {
    const {
        salaryProfiles,
        salaryComponents,
        currencies,
        can,
    } = usePage<EmployeeSalaryComponentPageProps>().props;

    const [formOpen, setFormOpen] = useState(false);
    const [editingAssignment, setEditingAssignment] = useState<number | null>(
        null,
    );
    const [tableReload, setTableReload] = useState(0);
    const [statusFilter, setStatusFilter] = useState('all');

    const bulkForm = useForm<BulkFormData>({
        employee_salary_id: '',
        components: [{ ...emptyRow }],
    });

    const editForm = useForm<AssignmentFormData>({
        ...emptyEditForm,
    });

    const bulkErrors = bulkForm.errors as Record<string, string>;

    function getBulkError(index: number, field: keyof ComponentRow) {
        return bulkErrors[`components.${index}.${field}`];
    }

    function openCreateForm() {
        setEditingAssignment(null);

        bulkForm.clearErrors();
        editForm.clearErrors();

        bulkForm.setData({
            employee_salary_id: '',
            components: [{ ...emptyRow }],
        });

        setFormOpen(true);
    }

    function openEditForm(data: AssignmentActionData) {
        const assignmentId = Number(data.id);

        if (!Number.isInteger(assignmentId) || assignmentId <= 0) {
            return;
        }

        setEditingAssignment(assignmentId);
        editForm.clearErrors();

        editForm.setData({
            employee_salary_id: String(data.employeeSalaryId ?? ''),
            salary_component_id: String(data.salaryComponentId ?? ''),
            calculation_type: data.calculationType ?? 'fixed',
            amount: String(data.amount ?? '0'),
            percentage: String(data.percentage ?? ''),
            currency_code: String(data.currencyCode ?? 'ETB'),
            effective_from: String(data.effectiveFrom ?? ''),
            effective_to: String(data.effectiveTo ?? ''),
            is_active: data.isActive === '1',
            notes: String(data.notes ?? ''),
        });

        setFormOpen(true);
    }

    function closeForm() {
        if (bulkForm.processing || editForm.processing) {
            return;
        }

        setFormOpen(false);
        setEditingAssignment(null);
        bulkForm.clearErrors();
        editForm.clearErrors();
    }

    function handleProfileChange(profileId: string) {
        const profile = salaryProfiles.find(
            (item) => String(item.id) === profileId,
        );

        bulkForm.setData((current) => ({
            ...current,
            employee_salary_id: profileId,
            components: current.components.map((row) => ({
                ...row,
                effective_from:
                    row.effective_from || profile?.effective_from || '',
                effective_to: row.effective_to || profile?.effective_to || '',
                currency_code:
                    row.salary_component_id === ''
                        ? profile?.currency_code ?? row.currency_code
                        : row.currency_code,
            })),
        }));
    }

    function updateRow(index: number, changes: Partial<ComponentRow>) {
        bulkForm.setData((current) => ({
            ...current,
            components: current.components.map((row, rowIndex) =>
                rowIndex === index ? { ...row, ...changes } : row,
            ),
        }));
    }

    function handleBulkComponentChange(
        index: number,
        componentId: string,
    ) {
        const component = salaryComponents.find(
            (item) => String(item.id) === componentId,
        );

        const profile = salaryProfiles.find(
            (item) =>
                String(item.id) === bulkForm.data.employee_salary_id,
        );

        updateRow(index, {
            salary_component_id: componentId,
            calculation_type: component?.calculation_type ?? 'fixed',
            amount: String(component?.default_amount ?? '0'),
            percentage: String(component?.default_percentage ?? ''),
            currency_code:
                component?.currency_code ??
                profile?.currency_code ??
                'ETB',
        });
    }

    function addRow() {
        const profile = salaryProfiles.find(
            (item) =>
                String(item.id) === bulkForm.data.employee_salary_id,
        );

        bulkForm.setData('components', [
            ...bulkForm.data.components,
            {
                ...emptyRow,
                effective_from: profile?.effective_from ?? '',
                effective_to: profile?.effective_to ?? '',
                currency_code: profile?.currency_code ?? 'ETB',
            },
        ]);
    }

    function removeRow(index: number) {
        if (bulkForm.data.components.length <= 1) {
            return;
        }

        bulkForm.setData(
            'components',
            bulkForm.data.components.filter(
                (_, rowIndex) => rowIndex !== index,
            ),
        );
    }

    function submitBulkForm(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        bulkForm.post('/hr/payroll/employee-salary-components', {
            preserveScroll: true,
            onSuccess: () => {
                setFormOpen(false);
                setEditingAssignment(null);
                bulkForm.reset();
                setTableReload((value) => value + 1);
            },
        });
    }

    function submitEditForm(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (editingAssignment === null) {
            return;
        }

        editForm.put(
            `/hr/payroll/employee-salary-components/${editingAssignment}`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setFormOpen(false);
                    setEditingAssignment(null);
                    editForm.reset();
                    setTableReload((value) => value + 1);
                },
            },
        );
    }

    function handleEditComponentChange(componentId: string) {
        const component = salaryComponents.find(
            (item) => String(item.id) === componentId,
        );

        editForm.setData((current) => ({
            ...current,
            salary_component_id: componentId,
            calculation_type: component?.calculation_type ?? 'fixed',
            amount: String(component?.default_amount ?? '0'),
            percentage: String(component?.default_percentage ?? ''),
            currency_code:
                component?.currency_code ?? current.currency_code,
        }));
    }

    function handleTableAction(
        action: string,
        data: AssignmentActionData,
    ) {
        if (!can.manage) {
            return;
        }

        if (action === 'employee-component-edit') {
            openEditForm(data);
            return;
        }

        if (action === 'employee-component-toggle') {
            const assignmentId = Number(data.id);

            if (!Number.isInteger(assignmentId) || assignmentId <= 0) {
                return;
            }

            const currentlyActive = data.active === '1';

            const confirmed = window.confirm(
                `Are you sure you want to ${
                    currentlyActive ? 'deactivate' : 'activate'
                } this employee salary component assignment?`,
            );

            if (!confirmed) {
                return;
            }

            router.patch(
                `/hr/payroll/employee-salary-components/${assignmentId}/toggle`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setTableReload((value) => value + 1);
                    },
                },
            );
        }
    }

    const editCalculationIsPercentage =
        editForm.data.calculation_type === 'percentage';

    const isEditing = editingAssignment !== null;

    return (
        <AccessShell>
            <div className="space-y-6">
                <PayrollSectionHeader activeTab="employee-components" />

                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Employee Salary Components
                        </h1>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Assign configured earnings, allowances, deductions
                            and contributions to employee salary profiles.
                        </p>
                    </div>

                    {can.manage && (
                        <Button
                            onClick={openCreateForm}
                            disabled={
                                salaryProfiles.length === 0 ||
                                salaryComponents.length === 0
                            }
                        >
                            <Plus className="size-4" />
                            Assign Components
                        </Button>
                    )}
                </div>

                <section className="overflow-hidden rounded-xl border bg-card">
                    <div className="flex flex-col justify-between gap-3 border-b p-4 sm:flex-row sm:items-center">
                        <div>
                            <h2 className="font-semibold">
                                Employee component assignments
                            </h2>

                            <p className="mt-1 text-sm text-muted-foreground">
                                Manage the salary items assigned to each
                                employee salary profile.
                            </p>
                        </div>
                    </div>

                    <YajraTable
                        ajaxUrl="/hr/payroll/employee-salary-components/data"
                        columns={columns}
                        order={null}
                        pageLength={15}
                        reloadKey={tableReload}
                        params={{
                            status:
                                statusFilter === 'all' ? '' : statusFilter,
                        }}
                        emptyMessage="No employee salary component assignments found."
                        searchPlaceholder="Search employee or component"
                        onAction={handleTableAction}
                        toolbar={
                            <div className="flex items-center gap-2">
                                <Label
                                    htmlFor="assignment_status_filter"
                                    className="whitespace-nowrap text-sm"
                                >
                                    Status
                                </Label>

                                <Select
                                    value={statusFilter}
                                    onValueChange={setStatusFilter}
                                >
                                    <SelectTrigger
                                        id="assignment_status_filter"
                                        className="w-[140px]"
                                    >
                                        <SelectValue placeholder="All statuses" />
                                    </SelectTrigger>

                                    <SelectContent>
                                        <SelectItem value="all">
                                            All statuses
                                        </SelectItem>
                                        <SelectItem value="active">
                                            Active
                                        </SelectItem>
                                        <SelectItem value="inactive">
                                            Inactive
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        }
                    />
                </section>

                {formOpen && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">
                        <div
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="assignment-form-title"
                            className="my-8 max-h-[90vh] w-full max-w-5xl overflow-y-auto rounded-xl border bg-card shadow-xl"
                        >
                            <div className="sticky top-0 z-10 flex items-center justify-between border-b bg-card p-5">
                                <div>
                                    <h2
                                        id="assignment-form-title"
                                        className="text-lg font-semibold"
                                    >
                                        {isEditing
                                            ? 'Edit employee salary component'
                                            : 'Assign multiple salary components'}
                                    </h2>

                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {isEditing
                                            ? 'Update this employee salary component assignment.'
                                            : 'Select an employee salary profile and add all the components you need.'}
                                    </p>
                                </div>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={closeForm}
                                    disabled={
                                        bulkForm.processing ||
                                        editForm.processing
                                    }
                                    aria-label="Close form"
                                >
                                    <X className="size-4" />
                                </Button>
                            </div>

                            {isEditing ? (
                                <form
                                    onSubmit={submitEditForm}
                                    className="space-y-5 p-5"
                                >
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-2 sm:col-span-2">
                                            <Label htmlFor="edit_employee_salary_id">
                                                Employee salary profile
                                                <RequiredMark />
                                            </Label>

                                            <Select
                                                value={editForm.data.employee_salary_id}
                                                onValueChange={(value) =>
                                                    editForm.setData(
                                                        'employee_salary_id',
                                                        value,
                                                    )
                                                }
                                            >
                                                <SelectTrigger id="edit_employee_salary_id">
                                                    <SelectValue placeholder="Select employee salary profile" />
                                                </SelectTrigger>

                                                <SelectContent>
                                                    {salaryProfiles.map((profile) => (
                                                        <SelectItem
                                                            key={profile.id}
                                                            value={String(profile.id)}
                                                        >
                                                            {profile.label}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>

                                            <ErrorText
                                                message={editForm.errors.employee_salary_id}
                                            />
                                        </div>

                                        <div className="space-y-2 sm:col-span-2">
                                            <Label htmlFor="edit_salary_component_id">
                                                Salary component
                                                <RequiredMark />
                                            </Label>

                                            <Select
                                                value={editForm.data.salary_component_id}
                                                onValueChange={handleEditComponentChange}
                                            >
                                                <SelectTrigger id="edit_salary_component_id">
                                                    <SelectValue placeholder="Select configured salary component" />
                                                </SelectTrigger>

                                                <SelectContent>
                                                    {salaryComponents.map((component) => (
                                                        <SelectItem
                                                            key={component.id}
                                                            value={String(component.id)}
                                                        >
                                                            {component.name} — {component.code}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>

                                            <ErrorText
                                                message={editForm.errors.salary_component_id}
                                            />
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="edit_calculation">
                                                Calculation method
                                            </Label>

                                            <Input
                                                id="edit_calculation"
                                                value={formatType(editForm.data.calculation_type)}
                                                readOnly
                                            />

                                            <ErrorText
                                                message={editForm.errors.calculation_type}
                                            />
                                        </div>

                                        {editCalculationIsPercentage ? (
                                            <div className="space-y-2">
                                                <Label htmlFor="edit_percentage">
                                                    Percentage (%)
                                                    <RequiredMark />
                                                </Label>

                                                <Input
                                                    id="edit_percentage"
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="0.0001"
                                                    required
                                                    value={editForm.data.percentage}
                                                    onChange={(event) =>
                                                        editForm.setData(
                                                            'percentage',
                                                            event.target.value,
                                                        )
                                                    }
                                                />

                                                <ErrorText
                                                    message={editForm.errors.percentage}
                                                />
                                            </div>
                                        ) : (
                                            <div className="space-y-2">
                                                <Label htmlFor="edit_amount">
                                                    Amount
                                                    <RequiredMark />
                                                </Label>

                                                <Input
                                                    id="edit_amount"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    required
                                                    value={editForm.data.amount}
                                                    onChange={(event) =>
                                                        editForm.setData(
                                                            'amount',
                                                            event.target.value,
                                                        )
                                                    }
                                                />

                                                <ErrorText
                                                    message={editForm.errors.amount}
                                                />
                                            </div>
                                        )}

                                        <div className="space-y-2">
                                            <Label htmlFor="edit_currency">
                                                Currency
                                                <RequiredMark />
                                            </Label>

                                            <Select
                                                value={editForm.data.currency_code}
                                                onValueChange={(value) =>
                                                    editForm.setData(
                                                        'currency_code',
                                                        value,
                                                    )
                                                }
                                            >
                                                <SelectTrigger id="edit_currency">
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
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="edit_effective_from">
                                                Effective from
                                                <RequiredMark />
                                            </Label>

                                            <Input
                                                id="edit_effective_from"
                                                type="date"
                                                required
                                                value={editForm.data.effective_from}
                                                onChange={(event) =>
                                                    editForm.setData(
                                                        'effective_from',
                                                        event.target.value,
                                                    )
                                                }
                                            />

                                            <ErrorText
                                                message={editForm.errors.effective_from}
                                            />
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="edit_effective_to">
                                                Effective to
                                            </Label>

                                            <Input
                                                id="edit_effective_to"
                                                type="date"
                                                min={editForm.data.effective_from || undefined}
                                                value={editForm.data.effective_to}
                                                onChange={(event) =>
                                                    editForm.setData(
                                                        'effective_to',
                                                        event.target.value,
                                                    )
                                                }
                                            />

                                            <ErrorText
                                                message={editForm.errors.effective_to}
                                            />
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                className="size-4 rounded border-input"
                                                checked={editForm.data.is_active}
                                                onChange={(event) =>
                                                    editForm.setData(
                                                        'is_active',
                                                        event.target.checked,
                                                    )
                                                }
                                            />
                                            Active assignment
                                        </label>
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="edit_notes">
                                            Notes
                                        </Label>

                                        <Textarea
                                            id="edit_notes"
                                            rows={3}
                                            maxLength={5000}
                                            value={editForm.data.notes}
                                            onChange={(event) =>
                                                editForm.setData(
                                                    'notes',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Optional notes"
                                        />

                                        <ErrorText
                                            message={editForm.errors.notes}
                                        />
                                    </div>

                                    <div className="flex flex-col-reverse justify-end gap-2 border-t pt-4 sm:flex-row">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={closeForm}
                                            disabled={editForm.processing}
                                        >
                                            Cancel
                                        </Button>

                                        <Button
                                            type="submit"
                                            disabled={editForm.processing}
                                        >
                                            {editForm.processing
                                                ? 'Saving...'
                                                : 'Update Assignment'}
                                        </Button>
                                    </div>
                                </form>
                            ) : (
                                <form
                                    onSubmit={submitBulkForm}
                                    className="space-y-5 p-5"
                                >
                                    <div className="space-y-2">
                                        <Label htmlFor="bulk_employee_salary_id">
                                            Employee salary profile
                                            <RequiredMark />
                                        </Label>

                                        <Select
                                            value={bulkForm.data.employee_salary_id}
                                            onValueChange={handleProfileChange}
                                        >
                                            <SelectTrigger id="bulk_employee_salary_id">
                                                <SelectValue placeholder="Select employee salary profile" />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {salaryProfiles.map((profile) => (
                                                    <SelectItem
                                                        key={profile.id}
                                                        value={String(profile.id)}
                                                    >
                                                        {profile.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>

                                        <ErrorText
                                            message={bulkForm.errors.employee_salary_id}
                                        />

                                        {salaryProfiles.length === 0 && (
                                            <p className="text-sm text-destructive">
                                                No active salary profiles are available.
                                                Create an active employee salary profile first.
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                        <div>
                                            <h3 className="font-semibold">
                                                Salary component list
                                            </h3>

                                            <p className="text-sm text-muted-foreground">
                                                Add one or more components to this employee.
                                            </p>
                                        </div>

                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={addRow}
                                            disabled={
                                                bulkForm.data.components.length >= 50
                                            }
                                        >
                                            <Plus className="size-4" />
                                            Add Another Component
                                        </Button>
                                    </div>

                                    <div className="space-y-4">
                                        {bulkForm.data.components.map((row, index) => {
                                            const isPercentage =
                                                row.calculation_type === 'percentage';

                                            return (
                                                <div
                                                    key={index}
                                                    className="space-y-4 rounded-xl border bg-muted/20 p-4"
                                                >
                                                    <div className="flex items-center justify-between">
                                                        <h4 className="font-semibold">
                                                            Component {index + 1}
                                                        </h4>

                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            onClick={() => removeRow(index)}
                                                            disabled={
                                                                bulkForm.data.components.length <= 1
                                                            }
                                                            aria-label={`Remove component ${index + 1}`}
                                                            title="Remove component"
                                                        >
                                                            <Trash2 className="size-4 text-destructive" />
                                                        </Button>
                                                    </div>

                                                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                                        <div className="space-y-2 sm:col-span-2 lg:col-span-3">
                                                            <Label htmlFor={`component_${index}`}>
                                                                Salary component
                                                                <RequiredMark />
                                                            </Label>

                                                            <Select
                                                                value={row.salary_component_id}
                                                                onValueChange={(value) =>
                                                                    handleBulkComponentChange(index, value)
                                                                }
                                                            >
                                                                <SelectTrigger id={`component_${index}`}>
                                                                    <SelectValue placeholder="Select salary component" />
                                                                </SelectTrigger>

                                                                <SelectContent>
                                                                    {salaryComponents.map((component) => (
                                                                        <SelectItem
                                                                            key={component.id}
                                                                            value={String(component.id)}
                                                                        >
                                                                            {component.name} — {component.code}
                                                                        </SelectItem>
                                                                    ))}
                                                                </SelectContent>
                                                            </Select>

                                                            <ErrorText
                                                                message={getBulkError(index, 'salary_component_id')}
                                                            />
                                                        </div>

                                                        <div className="space-y-2">
                                                            <Label htmlFor={`calculation_${index}`}>
                                                                Calculation method
                                                            </Label>

                                                            <Input
                                                                id={`calculation_${index}`}
                                                                value={formatType(row.calculation_type)}
                                                                readOnly
                                                            />

                                                            <ErrorText
                                                                message={getBulkError(index, 'calculation_type')}
                                                            />
                                                        </div>

                                                        {isPercentage ? (
                                                            <div className="space-y-2">
                                                                <Label htmlFor={`percentage_${index}`}>
                                                                    Percentage (%)
                                                                    <RequiredMark />
                                                                </Label>

                                                                <Input
                                                                    id={`percentage_${index}`}
                                                                    type="number"
                                                                    min="0"
                                                                    max="100"
                                                                    step="0.0001"
                                                                    required
                                                                    value={row.percentage}
                                                                    onChange={(event) =>
                                                                        updateRow(index, {
                                                                            percentage: event.target.value,
                                                                        })
                                                                    }
                                                                    placeholder="Enter percentage"
                                                                />

                                                                <ErrorText
                                                                    message={getBulkError(index, 'percentage')}
                                                                />
                                                            </div>
                                                        ) : (
                                                            <div className="space-y-2">
                                                                <Label htmlFor={`amount_${index}`}>
                                                                    Amount
                                                                    <RequiredMark />
                                                                </Label>

                                                                <Input
                                                                    id={`amount_${index}`}
                                                                    type="number"
                                                                    min="0"
                                                                    step="0.01"
                                                                    required
                                                                    value={row.amount}
                                                                    onChange={(event) =>
                                                                        updateRow(index, {
                                                                            amount: event.target.value,
                                                                        })
                                                                    }
                                                                    placeholder="Enter amount"
                                                                />

                                                                <ErrorText
                                                                    message={getBulkError(index, 'amount')}
                                                                />
                                                            </div>
                                                        )}

                                                        <div className="space-y-2">
                                                            <Label htmlFor={`currency_${index}`}>
                                                                Currency
                                                                <RequiredMark />
                                                            </Label>

                                                            <Select
                                                                value={row.currency_code}
                                                                onValueChange={(value) =>
                                                                    updateRow(index, {
                                                                        currency_code: value,
                                                                    })
                                                                }
                                                            >
                                                                <SelectTrigger id={`currency_${index}`}>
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
                                                        </div>

                                                        <div className="space-y-2">
                                                            <Label htmlFor={`from_${index}`}>
                                                                Effective from
                                                                <RequiredMark />
                                                            </Label>

                                                            <Input
                                                                id={`from_${index}`}
                                                                type="date"
                                                                required
                                                                value={row.effective_from}
                                                                onChange={(event) =>
                                                                    updateRow(index, {
                                                                        effective_from: event.target.value,
                                                                    })
                                                                }
                                                            />

                                                            <ErrorText
                                                                message={getBulkError(index, 'effective_from')}
                                                            />
                                                        </div>

                                                        <div className="space-y-2">
                                                            <Label htmlFor={`to_${index}`}>
                                                                Effective to
                                                            </Label>

                                                            <Input
                                                                id={`to_${index}`}
                                                                type="date"
                                                                min={row.effective_from || undefined}
                                                                value={row.effective_to}
                                                                onChange={(event) =>
                                                                    updateRow(index, {
                                                                        effective_to: event.target.value,
                                                                    })
                                                                }
                                                            />

                                                            <ErrorText
                                                                message={getBulkError(index, 'effective_to')}
                                                            />
                                                        </div>

                                                        <div className="flex items-center pt-7">
                                                            <label className="flex items-center gap-2 text-sm">
                                                                <input
                                                                    type="checkbox"
                                                                    className="size-4 rounded border-input"
                                                                    checked={row.is_active}
                                                                    onChange={(event) =>
                                                                        updateRow(index, {
                                                                            is_active: event.target.checked,
                                                                        })
                                                                    }
                                                                />
                                                                Active assignment
                                                            </label>
                                                        </div>

                                                        <div className="space-y-2 sm:col-span-2 lg:col-span-3">
                                                            <Label htmlFor={`notes_${index}`}>
                                                                Notes
                                                            </Label>

                                                            <Textarea
                                                                id={`notes_${index}`}
                                                                rows={2}
                                                                maxLength={5000}
                                                                value={row.notes}
                                                                onChange={(event) =>
                                                                    updateRow(index, {
                                                                        notes: event.target.value,
                                                                    })
                                                                }
                                                                placeholder="Optional notes for this component"
                                                            />

                                                            <ErrorText
                                                                message={getBulkError(index, 'notes')}
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>

                                    <ErrorText
                                        message={bulkForm.errors.components}
                                    />

                                    <div className="flex flex-col-reverse justify-end gap-2 border-t pt-4 sm:flex-row">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={closeForm}
                                            disabled={bulkForm.processing}
                                        >
                                            Cancel
                                        </Button>

                                        <Button
                                            type="submit"
                                            disabled={
                                                bulkForm.processing ||
                                                salaryProfiles.length === 0 ||
                                                salaryComponents.length === 0
                                            }
                                        >
                                            {bulkForm.processing
                                                ? 'Saving Components...'
                                                : `Save ${bulkForm.data.components.length} Component(s)`}
                                        </Button>
                                    </div>
                                </form>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AccessShell>
    );
}
