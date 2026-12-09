
import { useState, type FormEvent } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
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

type ComponentType =
    | 'earning'
    | 'deduction'
    | 'employer_contribution';

type CalculationType = 'fixed' | 'percentage';

type ComponentNameOption = {
    id: number;
    name: string;
    code: string;
    is_active: boolean;
};

type SalaryComponentPageProps = {
    components: {
        data: unknown[];
    };
    componentNames: ComponentNameOption[];
    types: ComponentType[];
    calculationTypes: CalculationType[];
    currencies: string[];
    can: {
        manage: boolean;
    };
};

type SalaryComponentFormData = {
    component_name_id: string;
    type: ComponentType;
    calculation_type: CalculationType;
    default_amount: string;
    default_percentage: string;
    currency_code: string;
    is_taxable: boolean;
    is_pensionable: boolean;
    is_active: boolean;
    description: string;
};

type SalaryComponentActionData = {
    id?: string | number;
    componentNameId?: string;
    type?: ComponentType;
    calculationType?: CalculationType;
    defaultAmount?: string;
    defaultPercentage?: string;
    currencyCode?: string;
    isTaxable?: string;
    isPensionable?: string;
    isActive?: string;
    description?: string;
};

const emptyForm: SalaryComponentFormData = {
    component_name_id: '',
    type: 'earning',
    calculation_type: 'fixed',
    default_amount: '0',
    default_percentage: '',
    currency_code: 'ETB',
    is_taxable: true,
    is_pensionable: false,
    is_active: true,
    description: '',
};

const columns: YajraColumn[] = [
    {
        data: 'name',
        title: 'Component',
        searchable: true,
    },
    {
        data: 'code',
        title: 'Code',
        searchable: true,
    },
    {
        data: 'type',
        title: 'Type',
        searchable: false,
    },
    {
        data: 'calculation_type',
        title: 'Calculation',
        searchable: false,
    },
    {
        data: 'default_amount',
        title: 'Default amount',
        searchable: false,
    },
    {
        data: 'default_percentage',
        title: 'Percentage',
        searchable: false,
    },
    {
        data: 'currency_code',
        title: 'Currency',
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

export default function SalaryComponentsIndex() {
    const {
        componentNames,
        types,
        calculationTypes,
        currencies,
        can,
    } = usePage<SalaryComponentPageProps>().props;

    const [formOpen, setFormOpen] = useState(false);
    const [editingComponent, setEditingComponent] = useState<number | null>(
        null,
    );
    const [tableReload, setTableReload] = useState(0);

    const form = useForm<SalaryComponentFormData>({
        ...emptyForm,
    });

    const selectedComponentName = componentNames.find(
        (item) => String(item.id) === form.data.component_name_id,
    );

    const availableComponentNames = componentNames.filter(
        (item) =>
            item.is_active ||
            String(item.id) === form.data.component_name_id,
    );

    function openCreateForm() {
        setEditingComponent(null);
        form.clearErrors();
        form.setData({ ...emptyForm });
        setFormOpen(true);
    }

    function openEditForm(data: SalaryComponentActionData) {
        const componentId = Number(data.id);

        if (!Number.isInteger(componentId) || componentId <= 0) {
            return;
        }

        setEditingComponent(componentId);
        form.clearErrors();

        form.setData({
            component_name_id: String(data.componentNameId ?? ''),
            type: data.type ?? 'earning',
            calculation_type: data.calculationType ?? 'fixed',
            default_amount: String(data.defaultAmount ?? '0'),
            default_percentage: String(data.defaultPercentage ?? ''),
            currency_code: String(data.currencyCode ?? 'ETB'),
            is_taxable: data.isTaxable === '1',
            is_pensionable: data.isPensionable === '1',
            is_active: data.isActive === '1',
            description: String(data.description ?? ''),
        });

        setFormOpen(true);
    }

    function closeForm() {
        if (form.processing) {
            return;
        }

        setFormOpen(false);
        setEditingComponent(null);
        form.clearErrors();
    }

    function submitForm(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setFormOpen(false);
                setEditingComponent(null);
                form.reset();
                setTableReload((value) => value + 1);
            },
        };

        if (editingComponent !== null) {
            form.put(
                `/hr/payroll/salary-components/${editingComponent}`,
                options,
            );
        } else {
            form.post('/hr/payroll/salary-components', options);
        }
    }

    function handleTableAction(
        action: string,
        data: SalaryComponentActionData,
    ) {
        if (!can.manage) {
            return;
        }

        if (action === 'component-edit') {
            openEditForm(data);
            return;
        }

        if (action === 'component-toggle') {
            const componentId = Number(data.id);

            if (!Number.isInteger(componentId) || componentId <= 0) {
                return;
            }

            const currentlyActive = data.isActive === '1';

            const confirmed = window.confirm(
                `Are you sure you want to ${
                    currentlyActive ? 'deactivate' : 'activate'
                } this salary component?`,
            );

            if (!confirmed) {
                return;
            }

            router.patch(
                `/hr/payroll/salary-components/${componentId}/toggle`,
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

    const calculationIsPercentage =
        form.data.calculation_type === 'percentage';

    return (
        <AccessShell>
            <div className="space-y-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Salary Components
                        </h1>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Configure earnings, allowances, bonuses,
                            deductions and employer contributions.
                        </p>
                    </div>

                    {can.manage && (
                        <Button onClick={openCreateForm}>
                            <Plus className="size-4" />
                            Add Component
                        </Button>
                    )}
                </div>

                <section className="overflow-hidden rounded-xl border bg-card">
                    <div className="border-b p-4">
                        <div className="flex flex-col gap-1">
                            <h2 className="font-semibold">
                                Configured components
                            </h2>

                            <p className="text-sm text-muted-foreground">
                                Reusable salary items that can be associated
                                with employee salary profiles.
                            </p>
                        </div>
                    </div>

                    <YajraTable
                        ajaxUrl="/hr/payroll/salary-components/data"
                        columns={columns}
                        order={null}
                        pageLength={15}
                        reloadKey={tableReload}
                        emptyMessage="No salary components found."
                        searchPlaceholder="Search component name or code"
                        onAction={handleTableAction}
                    />
                </section>

                {formOpen && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">
                        <div
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="component-form-title"
                            className="my-8 w-full max-w-3xl rounded-xl border bg-card shadow-xl"
                        >
                            <div className="flex items-center justify-between border-b p-5">
                                <div>
                                    <h2
                                        id="component-form-title"
                                        className="text-lg font-semibold"
                                    >
                                        {editingComponent
                                            ? 'Edit salary component'
                                            : 'Add salary component'}
                                    </h2>

                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Select a registered component and
                                        define its default calculation settings.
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
                                    <div className="space-y-2">
                                        <Label htmlFor="component_name_id">
                                            Component name
                                            <RequiredMark />
                                        </Label>

                                        <Select
                                            value={form.data.component_name_id}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'component_name_id',
                                                    value,
                                                )
                                            }
                                        >
                                            <SelectTrigger id="component_name_id">
                                                <SelectValue placeholder="Select a registered component" />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {availableComponentNames.map(
                                                    (item) => (
                                                        <SelectItem
                                                            key={item.id}
                                                            value={String(item.id)}
                                                        >
                                                            {item.name} — {item.code}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>

                                        <ErrorText
                                            message={
                                                form.errors.component_name_id
                                            }
                                        />

                                        {componentNames.length === 0 && (
                                            <p className="text-sm text-destructive">
                                                No component names are registered.
                                                Add one in Component Names & Codes first.
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="component_code">
                                            Component code
                                        </Label>

                                        <Input
                                            id="component_code"
                                            type="text"
                                            value={selectedComponentName?.code ?? ''}
                                            readOnly
                                            tabIndex={-1}
                                            placeholder="Automatically fetched"
                                            className="cursor-not-allowed"
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="component_type">
                                            Component type
                                            <RequiredMark />
                                        </Label>

                                        <Select
                                            value={form.data.type}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'type',
                                                    value as ComponentType,
                                                )
                                            }
                                        >
                                            <SelectTrigger id="component_type">
                                                <SelectValue placeholder="Select type" />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {types.map((type) => (
                                                    <SelectItem
                                                        key={type}
                                                        value={type}
                                                    >
                                                        {formatType(type)}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>

                                        <ErrorText message={form.errors.type} />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="calculation_type">
                                            Calculation method
                                            <RequiredMark />
                                        </Label>

                                        <Select
                                            value={form.data.calculation_type}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'calculation_type',
                                                    value as CalculationType,
                                                )
                                            }
                                        >
                                            <SelectTrigger id="calculation_type">
                                                <SelectValue placeholder="Select calculation" />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {calculationTypes.map(
                                                    (calculationType) => (
                                                        <SelectItem
                                                            key={calculationType}
                                                            value={calculationType}
                                                        >
                                                            {formatType(
                                                                calculationType,
                                                            )}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    {calculationIsPercentage ? (
                                        <div className="space-y-2">
                                            <Label htmlFor="default_percentage">
                                                Default percentage (%)
                                                <RequiredMark />
                                            </Label>

                                            <Input
                                                id="default_percentage"
                                                type="number"
                                                min="0"
                                                max="100"
                                                step="0.0001"
                                                required
                                                value={
                                                    form.data.default_percentage
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'default_percentage',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="e.g. 10"
                                            />

                                            <ErrorText
                                                message={
                                                    form.errors.default_percentage
                                                }
                                            />
                                        </div>
                                    ) : (
                                        <div className="space-y-2">
                                            <Label htmlFor="default_amount">
                                                Default amount
                                                <RequiredMark />
                                            </Label>

                                            <Input
                                                id="default_amount"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                required
                                                value={form.data.default_amount}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'default_amount',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Enter amount"
                                            />

                                            <ErrorText
                                                message={
                                                    form.errors.default_amount
                                                }
                                            />
                                        </div>
                                    )}

                                    <div className="space-y-2">
                                        <Label htmlFor="component_currency">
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
                                            <SelectTrigger id="component_currency">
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
                                            message={
                                                form.errors.currency_code
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 rounded-lg border p-4 sm:grid-cols-3">
                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4 rounded border-input"
                                            checked={form.data.is_taxable}
                                            onChange={(event) =>
                                                form.setData(
                                                    'is_taxable',
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        Taxable
                                    </label>

                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4 rounded border-input"
                                            checked={form.data.is_pensionable}
                                            onChange={(event) =>
                                                form.setData(
                                                    'is_pensionable',
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        Pensionable
                                    </label>

                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4 rounded border-input"
                                            checked={form.data.is_active}
                                            onChange={(event) =>
                                                form.setData(
                                                    'is_active',
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        Active
                                    </label>
                                </div>

                                <ErrorText
                                    message={
                                        form.errors.is_taxable ||
                                        form.errors.is_pensionable ||
                                        form.errors.is_active
                                    }
                                />

                                <div className="space-y-2">
                                    <Label htmlFor="component_description">
                                        Description
                                    </Label>

                                    <Textarea
                                        id="component_description"
                                        rows={3}
                                        maxLength={5000}
                                        value={form.data.description}
                                        onChange={(event) =>
                                            form.setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Optional explanation of this salary component"
                                    />

                                    <ErrorText
                                        message={form.errors.description}
                                    />
                                </div>

                                <div className="flex flex-col-reverse justify-end gap-2 border-t pt-4 sm:flex-row">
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
                                            componentNames.length === 0
                                        }
                                    >
                                        {form.processing
                                            ? 'Saving...'
                                            : editingComponent
                                              ? 'Update Component'
                                              : 'Create Component'}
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
