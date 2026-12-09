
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

type TaxBracket = {
    id: number;
    tax_schedule_id: number;
    minimum_income: string | number;
    maximum_income: string | number | null;
    tax_rate: string | number;
    deductible_amount: string | number;
    sort_order: number;
};

type CalculationBase = {
    id: number;
    name: string;
    code: string;
};

type PageProps = {
    calculationBases: CalculationBase[];
    can: {
        manageTax: boolean;
        managePension: boolean;
    };
};

type TaxScheduleForm = {
    name: string;
    code: string;
    country_code: string;
    currency_code: string;
    effective_from: string;
    effective_to: string;
    is_active: boolean;
    notes: string;
};

type BracketForm = {
    minimum_income: string;
    maximum_income: string;
    tax_rate: string;
    deductible_amount: string;
    sort_order: string;
};

type PensionForm = {
    name: string;
    code: string;
    country_code: string;
    currency_code: string;
    employee_contribution_rate: string;
    employer_contribution_rate: string;
    calculation_base_id: string;
    effective_from: string;
    effective_to: string;
    is_active: boolean;
    notes: string;
};

const emptyTax: TaxScheduleForm = {
    name: '',
    code: '',
    country_code: 'ET',
    currency_code: 'ETB',
    effective_from: '',
    effective_to: '',
    is_active: true,
    notes: '',
};

const emptyBracket: BracketForm = {
    minimum_income: '',
    maximum_income: '',
    tax_rate: '',
    deductible_amount: '0',
    sort_order: '1',
};

const emptyPension: PensionForm = {
    name: '',
    code: '',
    country_code: 'ET',
    currency_code: 'ETB',
    employee_contribution_rate: '',
    employer_contribution_rate: '',
    calculation_base_id: '',
    effective_from: '',
    effective_to: '',
    is_active: true,
    notes: '',
};

function ErrorText({ message }: { message?: string }) {
    if (!message) return null;

    return (
        <p className="text-sm text-destructive" role="alert">
            {message}
        </p>
    );
}

function Field({
    label,
    value,
    onChange,
    error,
    type = 'text',
    required = false,
    placeholder,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    type?: string;
    required?: boolean;
    placeholder?: string;
}) {
    return (
        <div className="space-y-1.5">
            <Label>
                {label}
                {required && (
                    <span className="ml-1 text-destructive">*</span>
                )}
            </Label>

            <Input
                type={type}
                value={value}
                placeholder={placeholder}
                required={required}
                onChange={(event) => onChange(event.target.value)}
            />

            <ErrorText message={error} />
        </div>
    );
}

function FormActions({
    processing,
    onCancel,
    label,
}: {
    processing: boolean;
    onCancel: () => void;
    label: string;
}) {
    return (
        <div className="flex justify-end gap-2 border-t pt-4">
            <Button
                type="button"
                variant="outline"
                onClick={onCancel}
            >
                Cancel
            </Button>

            <Button type="submit" disabled={processing}>
                {processing ? 'Saving...' : label}
            </Button>
        </div>
    );
}

export default function StatutoryConfigurationIndex() {
    const { calculationBases, can } = usePage<PageProps>().props;

    const [activeTab, setActiveTab] = useState<'tax' | 'pension'>('tax');

    const [taxStatus, setTaxStatus] = useState('all');
    const [pensionStatus, setPensionStatus] = useState('all');

    const [reloadKey, setReloadKey] = useState(0);

    const [taxFormOpen, setTaxFormOpen] = useState(false);
    const [editingTaxId, setEditingTaxId] = useState<number | null>(null);

    const [selectedSchedule, setSelectedSchedule] = useState<{
        id: number;
        name: string;
        brackets: TaxBracket[];
    } | null>(null);

    const [bracketFormOpen, setBracketFormOpen] = useState(false);
    const [editingBracketId, setEditingBracketId] = useState<number | null>(
        null,
    );

    const [pensionFormOpen, setPensionFormOpen] = useState(false);
    const [editingPensionId, setEditingPensionId] = useState<number | null>(
        null,
    );

    const taxForm = useForm<TaxScheduleForm>({ ...emptyTax });
    const bracketForm = useForm<BracketForm>({ ...emptyBracket });
    const pensionForm = useForm<PensionForm>({ ...emptyPension });

    const taxColumns: YajraColumn[] = [
        {
            data: 'name',
            name: 'name',
            title: 'Schedule',
        },
        {
            data: 'code',
            name: 'code',
            title: 'Code',
        },
        {
            data: 'country_code',
            name: 'country_code',
            title: 'Country',
        },
        {
            data: 'currency_code',
            name: 'currency_code',
            title: 'Currency',
        },
        {
            data: 'brackets_count',
            name: 'brackets_count',
            title: 'Brackets',
            searchable: false,
        },
        {
            data: 'effective_from',
            name: 'effective_from',
            title: 'Effective from',
        },
        {
            data: 'effective_to',
            name: 'effective_to',
            title: 'Effective to',
        },
        {
            data: 'is_active',
            name: 'is_active',
            title: 'Status',
        },
        {
            data: 'actions',
            name: 'actions',
            title: 'Actions',
            orderable: false,
            searchable: false,
            className: 'text-right',
        },
    ];

    const pensionColumns: YajraColumn[] = [
        {
            data: 'name',
            name: 'name',
            title: 'Setting',
        },
        {
            data: 'code',
            name: 'code',
            title: 'Code',
        },
        {
            data: 'country_code',
            name: 'country_code',
            title: 'Country',
        },
        {
            data: 'currency_code',
            name: 'currency_code',
            title: 'Currency',
        },
        {
            data: 'employee_contribution_rate',
            name: 'employee_contribution_rate',
            title: 'Employee rate',
            searchable: false,
        },
        {
            data: 'employer_contribution_rate',
            name: 'employer_contribution_rate',
            title: 'Employer rate',
            searchable: false,
        },
        {
            data: 'calculation_base_name',
            name: 'calculation_base_name',
            title: 'Calculation base',
        },
        {
            data: 'effective_from',
            name: 'effective_from',
            title: 'Effective from',
        },
        {
            data: 'effective_to',
            name: 'effective_to',
            title: 'Effective to',
        },
        {
            data: 'is_active',
            name: 'is_active',
            title: 'Status',
        },
        {
            data: 'actions',
            name: 'actions',
            title: 'Actions',
            orderable: false,
            searchable: false,
            className: 'text-right',
        },
    ];

    function refreshTables() {
        setReloadKey((value) => value + 1);
    }

    // ---------------------------------------------------------------------
    // TAX SCHEDULES
    // ---------------------------------------------------------------------

    function openCreateTax() {
        setEditingTaxId(null);
        taxForm.clearErrors();
        taxForm.setData({ ...emptyTax });
        setTaxFormOpen(true);
    }

    function openEditTax(data: Record<string, string>) {
        setEditingTaxId(Number(data.id));

        taxForm.clearErrors();

        taxForm.setData({
            name: data.name ?? '',
            code: data.code ?? '',
            country_code:
                data.countryCode ?? data['country-code'] ?? 'ET',
            currency_code:
                data.currencyCode ?? data['currency-code'] ?? 'ETB',
            effective_from:
                data.effectiveFrom ?? data['effective-from'] ?? '',
            effective_to:
                data.effectiveTo ?? data['effective-to'] ?? '',
            is_active:
                (data.isActive ?? data['is-active']) === '1' ||
                (data.isActive ?? data['is-active']) === 'true',
            notes: data.notes ?? '',
        });

        setTaxFormOpen(true);
    }

    function submitTax(event: FormEvent) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setTaxFormOpen(false);
                setEditingTaxId(null);
                taxForm.reset();
                refreshTables();
            },
        };

        if (editingTaxId !== null) {
            taxForm.put(
                `/hr/payroll/statutory-configuration/tax-schedules/${editingTaxId}`,
                options,
            );
        } else {
            taxForm.post(
                '/hr/payroll/statutory-configuration/tax-schedules',
                options,
            );
        }
    }

    // ---------------------------------------------------------------------
    // TAX BRACKETS
    // ---------------------------------------------------------------------

    function openCreateBracket() {
        if (!selectedSchedule) return;

        setEditingBracketId(null);
        bracketForm.clearErrors();
        bracketForm.setData({ ...emptyBracket });
        setBracketFormOpen(true);
    }

    function openEditBracket(bracket: TaxBracket) {
        setEditingBracketId(bracket.id);

        bracketForm.clearErrors();

        bracketForm.setData({
            minimum_income: String(bracket.minimum_income),
            maximum_income:
                bracket.maximum_income === null
                    ? ''
                    : String(bracket.maximum_income),
            tax_rate: String(bracket.tax_rate),
            deductible_amount: String(bracket.deductible_amount),
            sort_order: String(bracket.sort_order),
        });

        setBracketFormOpen(true);
    }

    function submitBracket(event: FormEvent) {
        event.preventDefault();

        if (!selectedSchedule) return;

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setBracketFormOpen(false);
                setEditingBracketId(null);
                bracketForm.reset();

                // Reload the page props so the selected schedule's
                // bracket information can be refreshed by the server.
                router.reload({
                    preserveScroll: true,
                    onSuccess: () => refreshTables(),
                });
            },
        };

        if (editingBracketId !== null) {
            bracketForm.put(
                `/hr/payroll/statutory-configuration/tax-brackets/${editingBracketId}`,
                options,
            );
        } else {
            bracketForm.post(
                `/hr/payroll/statutory-configuration/tax-schedules/${selectedSchedule.id}/brackets`,
                options,
            );
        }
    }

    function deleteBracket(bracket: TaxBracket) {
        if (!window.confirm('Delete this tax bracket?')) return;

        router.delete(
            `/hr/payroll/statutory-configuration/tax-brackets/${bracket.id}`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    router.reload({
                        preserveScroll: true,
                        onSuccess: () => refreshTables(),
                    });
                },
            },
        );
    }

    // ---------------------------------------------------------------------
    // PENSION SETTINGS
    // ---------------------------------------------------------------------

    function openCreatePension() {
        setEditingPensionId(null);
        pensionForm.clearErrors();
        pensionForm.setData({ ...emptyPension });
        setPensionFormOpen(true);
    }

    function openEditPension(data: Record<string, string>) {
        setEditingPensionId(Number(data.id));

        pensionForm.clearErrors();

        pensionForm.setData({
            name: data.name ?? '',
            code: data.code ?? '',
            country_code:
                data.countryCode ?? data['country-code'] ?? 'ET',
            currency_code:
                data.currencyCode ?? data['currency-code'] ?? 'ETB',
            employee_contribution_rate:
                data.employeeContributionRate ??
                data['employee-contribution-rate'] ??
                '',
            employer_contribution_rate:
                data.employerContributionRate ??
                data['employer-contribution-rate'] ??
                '',
            calculation_base_id:
                data.calculationBaseId ??
                data['calculation-base-id'] ??
                '',
            effective_from:
                data.effectiveFrom ?? data['effective-from'] ?? '',
            effective_to:
                data.effectiveTo ?? data['effective-to'] ?? '',
            is_active:
                (data.isActive ?? data['is-active']) === '1' ||
                (data.isActive ?? data['is-active']) === 'true',
            notes: data.notes ?? '',
        });

        setPensionFormOpen(true);
    }

    function submitPension(event: FormEvent) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setPensionFormOpen(false);
                setEditingPensionId(null);
                pensionForm.reset();
                refreshTables();
            },
        };

        if (editingPensionId !== null) {
            pensionForm.put(
                `/hr/payroll/statutory-configuration/pension-settings/${editingPensionId}`,
                options,
            );
        } else {
            pensionForm.post(
                '/hr/payroll/statutory-configuration/pension-settings',
                options,
            );
        }
    }

    // ---------------------------------------------------------------------
    // YAJRA TABLE ACTIONS
    // ---------------------------------------------------------------------

    function handleAction(
        action: string,
        data: Record<string, string>,
    ) {
        if (action === 'tax-schedule-edit') {
            openEditTax(data);
            return;
        }

        if (action === 'tax-schedule-brackets') {
            let brackets: TaxBracket[] = [];

            try {
                brackets = JSON.parse(
                    data.brackets ?? data.bracketsJson ?? '[]',
                ) as TaxBracket[];
            } catch {
                brackets = [];
            }

            setSelectedSchedule({
                id: Number(data.id),
                name: data.name ?? 'Selected schedule',
                brackets,
            });

            setBracketFormOpen(false);
            setEditingBracketId(null);
            return;
        }

        if (action === 'tax-schedule-toggle') {
            router.patch(
                `/hr/payroll/statutory-configuration/tax-schedules/${data.id}/toggle`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: refreshTables,
                },
            );
            return;
        }

        if (action === 'pension-setting-edit') {
            openEditPension(data);
            return;
        }

        if (action === 'pension-setting-toggle') {
            router.patch(
                `/hr/payroll/statutory-configuration/pension-settings/${data.id}/toggle`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: refreshTables,
                },
            );
        }
    }

    // ---------------------------------------------------------------------
    // PAGE
    // ---------------------------------------------------------------------

    return (
        <AccessShell>
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Statutory Payroll Configuration
                        </h1>

                        <p className="mt-1 text-sm text-muted-foreground">
                            Configure income tax schedules and pension
                            contribution rules used by payroll calculations.
                        </p>
                    </div>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap gap-2 border-b">
                    <button
                        type="button"
                        onClick={() => setActiveTab('tax')}
                        className={`border-b-2 px-4 py-3 text-sm font-medium ${
                            activeTab === 'tax'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        Income Tax
                    </button>

                    <button
                        type="button"
                        onClick={() => setActiveTab('pension')}
                        className={`border-b-2 px-4 py-3 text-sm font-medium ${
                            activeTab === 'pension'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        Pension
                    </button>
                </div>

                {/* ====================================================== */}
                {/* INCOME TAX */}
                {/* ====================================================== */}

                {activeTab === 'tax' && (
                    <section className="space-y-5">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold">
                                    Income Tax Schedules
                                </h2>

                                <p className="text-sm text-muted-foreground">
                                    Manage tax schedules and their progressive
                                    brackets.
                                </p>
                            </div>

                            {can.manageTax && (
                                <Button onClick={openCreateTax}>
                                    <Plus className="mr-2 size-4" />
                                    New Tax Schedule
                                </Button>
                            )}
                        </div>

                        {/* Tax schedule form */}
                        {taxFormOpen && can.manageTax && (
                            <form
                                onSubmit={submitTax}
                                className="space-y-4 rounded-lg border bg-card p-4"
                            >
                                <div className="flex items-center justify-between">
                                    <h3 className="font-semibold">
                                        {editingTaxId !== null
                                            ? 'Edit Tax Schedule'
                                            : 'Create Tax Schedule'}
                                    </h3>

                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        onClick={() => setTaxFormOpen(false)}
                                    >
                                        <X className="size-4" />
                                    </Button>
                                </div>

                                <div className="grid gap-4 md:grid-cols-2">
                                    <Field
                                        label="Schedule name"
                                        required
                                        value={taxForm.data.name}
                                        onChange={(value) =>
                                            taxForm.setData('name', value)
                                        }
                                        error={taxForm.errors.name}
                                    />

                                    <Field
                                        label="Code"
                                        required
                                        value={taxForm.data.code}
                                        onChange={(value) =>
                                            taxForm.setData('code', value)
                                        }
                                        error={taxForm.errors.code}
                                    />

                                    <Field
                                        label="Country code"
                                        required
                                        value={taxForm.data.country_code}
                                        onChange={(value) =>
                                            taxForm.setData(
                                                'country_code',
                                                value.toUpperCase(),
                                            )
                                        }
                                        error={taxForm.errors.country_code}
                                    />

                                    <Field
                                        label="Currency code"
                                        required
                                        value={taxForm.data.currency_code}
                                        onChange={(value) =>
                                            taxForm.setData(
                                                'currency_code',
                                                value.toUpperCase(),
                                            )
                                        }
                                        error={taxForm.errors.currency_code}
                                    />

                                    <Field
                                        label="Effective from"
                                        type="date"
                                        value={taxForm.data.effective_from}
                                        onChange={(value) =>
                                            taxForm.setData(
                                                'effective_from',
                                                value,
                                            )
                                        }
                                        error={taxForm.errors.effective_from}
                                    />

                                    <Field
                                        label="Effective to"
                                        type="date"
                                        value={taxForm.data.effective_to}
                                        onChange={(value) =>
                                            taxForm.setData(
                                                'effective_to',
                                                value,
                                            )
                                        }
                                        error={taxForm.errors.effective_to}
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label>Notes</Label>

                                    <Textarea
                                        rows={3}
                                        value={taxForm.data.notes}
                                        onChange={(event) =>
                                            taxForm.setData(
                                                'notes',
                                                event.target.value,
                                            )
                                        }
                                    />

                                    <ErrorText
                                        message={taxForm.errors.notes}
                                    />
                                </div>

                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={taxForm.data.is_active}
                                        onChange={(event) =>
                                            taxForm.setData(
                                                'is_active',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Active
                                </label>

                                <FormActions
                                    processing={taxForm.processing}
                                    onCancel={() => setTaxFormOpen(false)}
                                    label="Save Schedule"
                                />
                            </form>
                        )}

                        {/* Tax schedule register */}
                        <div className="space-y-3 rounded-lg border bg-card p-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h3 className="font-semibold">
                                        Tax Schedule Register
                                    </h3>

                                    <p className="text-sm text-muted-foreground">
                                        Search, filter, edit and manage tax
                                        schedules.
                                    </p>
                                </div>

                                <select
                                    aria-label="Filter tax schedules by status"
                                    className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                    value={taxStatus}
                                    onChange={(event) =>
                                        setTaxStatus(event.target.value)
                                    }
                                >
                                    <option value="all">All statuses</option>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>

                            <YajraTable
                                ajaxUrl="/hr/payroll/statutory-configuration"
                                columns={taxColumns}
                                order={null}
                                variant="table"
                                pageLength={15}
                                params={{
                                    table: 'tax',
                                    status: taxStatus,
                                }}
                                reloadKey={reloadKey}
                                onAction={handleAction}
                                emptyMessage="No tax schedules found."
                                searchPlaceholder="Search schedule, code, country or currency..."
                            />
                        </div>

                        {/* Tax bracket management */}
                        {selectedSchedule && (
                            <div className="space-y-4 rounded-lg border bg-card p-4">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <h3 className="font-semibold">
                                            Tax Brackets â€”{' '}
                                            {selectedSchedule.name}
                                        </h3>

                                        <p className="text-sm text-muted-foreground">
                                            Manage progressive tax rates for
                                            this schedule.
                                        </p>
                                    </div>

                                    <div className="flex gap-2">
                                        {can.manageTax && (
                                            <Button
                                                size="sm"
                                                onClick={openCreateBracket}
                                            >
                                                <Plus className="mr-2 size-4" />
                                                Add Bracket
                                            </Button>
                                        )}

                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            onClick={() => {
                                                setSelectedSchedule(null);
                                                setBracketFormOpen(false);
                                            }}
                                        >
                                            <X className="size-4" />
                                        </Button>
                                    </div>
                                </div>

                                {/* Bracket form */}
                                {bracketFormOpen && can.manageTax && (
                                    <form
                                        onSubmit={submitBracket}
                                        className="space-y-4 rounded-md border p-4"
                                    >
                                        <h4 className="font-medium">
                                            {editingBracketId !== null
                                                ? 'Edit Tax Bracket'
                                                : 'Add Tax Bracket'}
                                        </h4>

                                        <div className="grid gap-4 md:grid-cols-2">
                                            <Field
                                                label="Minimum income"
                                                type="number"
                                                required
                                                value={
                                                    bracketForm.data.minimum_income
                                                }
                                                onChange={(value) =>
                                                    bracketForm.setData(
                                                        'minimum_income',
                                                        value,
                                                    )
                                                }
                                                error={
                                                    bracketForm.errors
                                                        .minimum_income
                                                }
                                            />

                                            <Field
                                                label="Maximum income"
                                                type="number"
                                                value={
                                                    bracketForm.data.maximum_income
                                                }
                                                onChange={(value) =>
                                                    bracketForm.setData(
                                                        'maximum_income',
                                                        value,
                                                    )
                                                }
                                                error={
                                                    bracketForm.errors
                                                        .maximum_income
                                                }
                                                placeholder="Leave blank for no limit"
                                            />

                                            <Field
                                                label="Tax rate (%)"
                                                type="number"
                                                required
                                                value={
                                                    bracketForm.data.tax_rate
                                                }
                                                onChange={(value) =>
                                                    bracketForm.setData(
                                                        'tax_rate',
                                                        value,
                                                    )
                                                }
                                                error={
                                                    bracketForm.errors.tax_rate
                                                }
                                            />

                                            <Field
                                                label="Deductible amount"
                                                type="number"
                                                required
                                                value={
                                                    bracketForm.data.deductible_amount
                                                }
                                                onChange={(value) =>
                                                    bracketForm.setData(
                                                        'deductible_amount',
                                                        value,
                                                    )
                                                }
                                                error={
                                                    bracketForm.errors
                                                        .deductible_amount
                                                }
                                            />

                                            <Field
                                                label="Sort order"
                                                type="number"
                                                required
                                                value={
                                                    bracketForm.data.sort_order
                                                }
                                                onChange={(value) =>
                                                    bracketForm.setData(
                                                        'sort_order',
                                                        value,
                                                    )
                                                }
                                                error={
                                                    bracketForm.errors.sort_order
                                                }
                                            />
                                        </div>

                                        <FormActions
                                            processing={
                                                bracketForm.processing
                                            }
                                            onCancel={() =>
                                                setBracketFormOpen(false)
                                            }
                                            label="Save Bracket"
                                        />
                                    </form>
                                )}

                                {/* Bracket table */}
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50">
                                            <tr className="text-left">
                                                <th className="p-3">
                                                    Order
                                                </th>
                                                <th className="p-3">
                                                    Minimum income
                                                </th>
                                                <th className="p-3">
                                                    Maximum income
                                                </th>
                                                <th className="p-3">
                                                    Tax rate
                                                </th>
                                                <th className="p-3">
                                                    Deductible amount
                                                </th>

                                                {can.manageTax && (
                                                    <th className="p-3 text-right">
                                                        Actions
                                                    </th>
                                                )}
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {selectedSchedule.brackets.length ===
                                            0 ? (
                                                <tr>
                                                    <td
                                                        colSpan={
                                                            can.manageTax
                                                                ? 6
                                                                : 5
                                                        }
                                                        className="p-6 text-center text-muted-foreground"
                                                    >
                                                        No brackets configured
                                                        for this schedule.
                                                    </td>
                                                </tr>
                                            ) : (
                                                selectedSchedule.brackets
                                                    .slice()
                                                    .sort(
                                                        (a, b) =>
                                                            a.sort_order -
                                                            b.sort_order,
                                                    )
                                                    .map((bracket) => (
                                                        <tr
                                                            key={bracket.id}
                                                            className="border-t"
                                                        >
                                                            <td className="p-3">
                                                                {
                                                                    bracket.sort_order
                                                                }
                                                            </td>

                                                            <td className="p-3">
                                                                {Number(
                                                                    bracket.minimum_income,
                                                                ).toLocaleString()}
                                                            </td>

                                                            <td className="p-3">
                                                                {bracket.maximum_income ===
                                                                null
                                                                    ? 'No limit'
                                                                    : Number(
                                                                          bracket.maximum_income,
                                                                      ).toLocaleString()}
                                                            </td>

                                                            <td className="p-3">
                                                                {
                                                                    bracket.tax_rate
                                                                }
                                                                %
                                                            </td>

                                                            <td className="p-3">
                                                                {Number(
                                                                    bracket.deductible_amount,
                                                                ).toLocaleString()}
                                                            </td>

                                                            {can.manageTax && (
                                                                <td className="p-3">
                                                                    <div className="flex justify-end gap-1">
                                                                        <Button
                                                                            size="icon"
                                                                            variant="ghost"
                                                                            title="Edit bracket"
                                                                            onClick={() =>
                                                                                openEditBracket(
                                                                                    bracket,
                                                                                )
                                                                            }
                                                                        >
                                                                            <span className="sr-only">
                                                                                Edit
                                                                            </span>
                                                                            âœŽ
                                                                        </Button>

                                                                        <Button
                                                                            size="icon"
                                                                            variant="ghost"
                                                                            title="Delete bracket"
                                                                            onClick={() =>
                                                                                deleteBracket(
                                                                                    bracket,
                                                                                )
                                                                            }
                                                                        >
                                                                            <span className="sr-only">
                                                                                Delete
                                                                            </span>
                                                                            Ã—
                                                                        </Button>
                                                                    </div>
                                                                </td>
                                                            )}
                                                        </tr>
                                                    ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </section>
                )}

                {/* ====================================================== */}
                {/* PENSION */}
                {/* ====================================================== */}

                {activeTab === 'pension' && (
                    <section className="space-y-5">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold">
                                    Pension Settings
                                </h2>

                                <p className="text-sm text-muted-foreground">
                                    Configure employee and employer
                                    contribution percentages.
                                </p>
                            </div>

                            {can.managePension && (
                                <Button onClick={openCreatePension}>
                                    <Plus className="mr-2 size-4" />
                                    New Pension Setting
                                </Button>
                            )}
                        </div>

                        {/* Pension form */}
                        {pensionFormOpen && can.managePension && (
                            <form
                                onSubmit={submitPension}
                                className="space-y-4 rounded-lg border bg-card p-4"
                            >
                                <div className="flex items-center justify-between">
                                    <h3 className="font-semibold">
                                        {editingPensionId !== null
                                            ? 'Edit Pension Setting'
                                            : 'Create Pension Setting'}
                                    </h3>

                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        onClick={() =>
                                            setPensionFormOpen(false)
                                        }
                                    >
                                        <X className="size-4" />
                                    </Button>
                                </div>

                                <div className="grid gap-4 md:grid-cols-2">
                                    <Field
                                        label="Setting name"
                                        required
                                        value={pensionForm.data.name}
                                        onChange={(value) =>
                                            pensionForm.setData(
                                                'name',
                                                value,
                                            )
                                        }
                                        error={pensionForm.errors.name}
                                    />

                                    <Field
                                        label="Code"
                                        required
                                        value={pensionForm.data.code}
                                        onChange={(value) =>
                                            pensionForm.setData(
                                                'code',
                                                value,
                                            )
                                        }
                                        error={pensionForm.errors.code}
                                    />

                                    <Field
                                        label="Country code"
                                        required
                                        value={pensionForm.data.country_code}
                                        onChange={(value) =>
                                            pensionForm.setData(
                                                'country_code',
                                                value.toUpperCase(),
                                            )
                                        }
                                        error={
                                            pensionForm.errors.country_code
                                        }
                                    />

                                    <Field
                                        label="Currency code"
                                        required
                                        value={pensionForm.data.currency_code}
                                        onChange={(value) =>
                                            pensionForm.setData(
                                                'currency_code',
                                                value.toUpperCase(),
                                            )
                                        }
                                        error={
                                            pensionForm.errors.currency_code
                                        }
                                    />

                                    <Field
                                        label="Employee contribution (%)"
                                        type="number"
                                        required
                                        value={
                                            pensionForm.data
                                                .employee_contribution_rate
                                        }
                                        onChange={(value) =>
                                            pensionForm.setData(
                                                'employee_contribution_rate',
                                                value,
                                            )
                                        }
                                        error={
                                            pensionForm.errors
                                                .employee_contribution_rate
                                        }
                                    />

                                    <Field
                                        label="Employer contribution (%)"
                                        type="number"
                                        required
                                        value={
                                            pensionForm.data
                                                .employer_contribution_rate
                                        }
                                        onChange={(value) =>
                                            pensionForm.setData(
                                                'employer_contribution_rate',
                                                value,
                                            )
                                        }
                                        error={
                                            pensionForm.errors
                                                .employer_contribution_rate
                                        }
                                    />

                                    <div className="space-y-1.5">
                                        <Label>Calculation base</Label>

                                        <select
                                            className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                            value={
                                                pensionForm.data
                                                    .calculation_base_id
                                            }
                                            onChange={(event) =>
                                                pensionForm.setData(
                                                    'calculation_base_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                No calculation base selected
                                            </option>

                                            {calculationBases.map((base) => (
                                                <option
                                                    key={base.id}
                                                    value={base.id}
                                                >
                                                    {base.name} ({base.code})
                                                </option>
                                            ))}
                                        </select>

                                        <ErrorText
                                            message={
                                                pensionForm.errors
                                                    .calculation_base_id
                                            }
                                        />
                                    </div>

                                    <Field
                                        label="Effective from"
                                        type="date"
                                        value={
                                            pensionForm.data.effective_from
                                        }
                                        onChange={(value) =>
                                            pensionForm.setData(
                                                'effective_from',
                                                value,
                                            )
                                        }
                                        error={
                                            pensionForm.errors.effective_from
                                        }
                                    />

                                    <Field
                                        label="Effective to"
                                        type="date"
                                        value={
                                            pensionForm.data.effective_to
                                        }
                                        onChange={(value) =>
                                            pensionForm.setData(
                                                'effective_to',
                                                value,
                                            )
                                        }
                                        error={
                                            pensionForm.errors.effective_to
                                        }
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label>Notes</Label>

                                    <Textarea
                                        rows={3}
                                        value={pensionForm.data.notes}
                                        onChange={(event) =>
                                            pensionForm.setData(
                                                'notes',
                                                event.target.value,
                                            )
                                        }
                                    />

                                    <ErrorText
                                        message={pensionForm.errors.notes}
                                    />
                                </div>

                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={pensionForm.data.is_active}
                                        onChange={(event) =>
                                            pensionForm.setData(
                                                'is_active',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Active
                                </label>

                                <FormActions
                                    processing={pensionForm.processing}
                                    onCancel={() =>
                                        setPensionFormOpen(false)
                                    }
                                    label="Save Pension Setting"
                                />
                            </form>
                        )}

                        {/* Pension register */}
                        <div className="space-y-3 rounded-lg border bg-card p-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h3 className="font-semibold">
                                        Pension Settings Register
                                    </h3>

                                    <p className="text-sm text-muted-foreground">
                                        Search, filter and manage pension
                                        contribution rules.
                                    </p>
                                </div>

                                <select
                                    aria-label="Filter pension settings by status"
                                    className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                    value={pensionStatus}
                                    onChange={(event) =>
                                        setPensionStatus(event.target.value)
                                    }
                                >
                                    <option value="all">All statuses</option>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>

                            <YajraTable
                                ajaxUrl="/hr/payroll/statutory-configuration"
                                columns={pensionColumns}
                                order={null}
                                variant="table"
                                pageLength={15}
                                params={{
                                    table: 'pension',
                                    status: pensionStatus,
                                }}
                                reloadKey={reloadKey}
                                onAction={handleAction}
                                emptyMessage="No pension settings found."
                                searchPlaceholder="Search setting, code, country or currency..."
                            />
                        </div>
                    </section>
                )}
            </div>
        </AccessShell>
    );
}

