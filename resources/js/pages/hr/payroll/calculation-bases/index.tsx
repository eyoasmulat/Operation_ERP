
import { useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
    Layers,
    CheckCircle2,
    Plus,
    Trash2,
    X,
    ArrowLeft,
    Calculator,
    Save,
    Search,
    CircleAlert,
    GripVertical,
    ArrowRight,
    ShieldCheck,
    Landmark,
} from 'lucide-react';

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

type SalaryComponentOption = {
    id: number;
    name: string;
    code: string;
    type: string;
    calculation_type: string;
    default_amount: string | number | null;
    default_percentage: string | number | null;
    currency_code: string | null;
};

type ComponentToken = {
    type: 'component';
    id: number;
    name: string;
    code: string;
};

type OperatorToken = {
    type: 'operator';
    value: '+' | '-' | '*' | '/';
};

type FormulaToken = ComponentToken | OperatorToken;

type CalculationBase = {
    id: number;
    name: string;
    code: string;
    description: string;
    definition: unknown;
    is_taxable: boolean | number | string;
    is_pensionable: boolean | number | string;
    is_active: boolean;
    effective_from: string | null;
    effective_to: string | null;
};

type Props = {
    can: {
        manage: boolean;
    };
    components: SalaryComponentOption[];
};

type FormData = {
    name: string;
    code: string;
    description: string;
    is_taxable: boolean;
    is_pensionable: boolean;
    is_active: boolean;
    effective_from: string;
    effective_to: string;
};

const operators: {
    value: OperatorToken['value'];
    label: string;
    description: string;
}[] = [
    { value: '+', label: '+', description: 'Addition' },
    { value: '-', label: '−', description: 'Subtraction' },
    { value: '*', label: '×', description: 'Multiplication' },
    { value: '/', label: '÷', description: 'Division' },
];

const columns: YajraColumn[] = [
    {
        data: 'name',
        name: 'name',
        title: 'Calculation Base',
        searchable: true,
        orderable: true,
    },
    {
        data: 'code',
        name: 'code',
        title: 'Code',
        searchable: true,
        orderable: true,
    },
    {
        data: 'salary_components_count',
        name: 'salary_components_count',
        title: 'Components',
        searchable: false,
        orderable: true,
    },
    {
        data: 'effective_from',
        name: 'effective_from',
        title: 'Effective From',
        searchable: false,
        orderable: true,
    },
    {
        data: 'effective_to',
        name: 'effective_to',
        title: 'Effective To',
        searchable: false,
        orderable: true,
    },
    {
        data: 'is_active',
        name: 'is_active',
        title: 'Status',
        searchable: false,
        orderable: true,
    },
    {
        data: 'actions',
        name: 'actions',
        title: 'Actions',
        searchable: false,
        orderable: false,
    },
];

function parseDefinition(value: unknown): FormulaToken[] {
    let parsed = value;

    if (typeof parsed === 'string') {
        try {
            parsed = JSON.parse(parsed);
        } catch {
            return [];
        }
    }

    if (
        !parsed ||
        typeof parsed !== 'object' ||
        !('tokens' in parsed)
    ) {
        return [];
    }

    const tokens = (parsed as { tokens?: unknown }).tokens;

    if (!Array.isArray(tokens)) {
        return [];
    }

    return tokens.filter((token): token is FormulaToken => {
        if (!token || typeof token !== 'object') {
            return false;
        }

        const item = token as Record<string, unknown>;

        if (item.type === 'component') {
            return (
                Number.isInteger(Number(item.id)) &&
                typeof item.name === 'string' &&
                typeof item.code === 'string'
            );
        }

        return (
            item.type === 'operator' &&
            ['+', '-', '*', '/'].includes(String(item.value))
        );
    });
}

function validFormula(tokens: FormulaToken[]): boolean {
    if (!tokens.length || tokens.length % 2 === 0) {
        return false;
    }

    return tokens.every((token, index) =>
        index % 2 === 0
            ? token.type === 'component'
            : token.type === 'operator',
    );
}

function operatorSymbol(value: string): string {
    return value === '*'
        ? '×'
        : value === '/'
            ? '÷'
            : value === '-'
                ? '−'
                : value;
}

function toBoolean(value: unknown, defaultValue = false): boolean {
    if (value === undefined || value === null || value === '') {
        return defaultValue;
    }

    return (
        value === true ||
        value === 1 ||
        value === '1' ||
        value === 'true'
    );
}

export default function CalculationBasesIndex({
    can,
    components,
}: Props) {
    const [workspaceOpen, setWorkspaceOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [formula, setFormula] = useState<FormulaToken[]>([]);
    const [componentSearch, setComponentSearch] = useState('');
    const [definitionError, setDefinitionError] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    const form = useForm<FormData>({
        name: '',
        code: '',
        description: '',
        is_taxable: true,
        is_pensionable: true,
        is_active: true,
        effective_from: '',
        effective_to: '',
    });

    const filteredComponents = components.filter((component) => {
        const search = componentSearch.toLowerCase();

        return (
            component.name.toLowerCase().includes(search) ||
            component.code.toLowerCase().includes(search)
        );
    });

    function resetWorkspace() {
        form.reset();
        form.clearErrors();

        setFormula([]);
        setComponentSearch('');
        setDefinitionError('');
        setEditingId(null);
    }

    function openCreate() {
        resetWorkspace();
        setWorkspaceOpen(true);
    }

    function closeWorkspace() {
        if (form.processing) return;

        setWorkspaceOpen(false);
        resetWorkspace();
    }

    function openEdit(base: CalculationBase) {
        resetWorkspace();

        setEditingId(base.id);

        form.setData({
            name: base.name ?? '',
            code: base.code ?? '',
            description: base.description ?? '',
            is_taxable: toBoolean(base.is_taxable, true),
            is_pensionable: toBoolean(base.is_pensionable, true),
            is_active: toBoolean(base.is_active, true),
            effective_from: base.effective_from ?? '',
            effective_to: base.effective_to ?? '',
        });

        setFormula(parseDefinition(base.definition));
        setWorkspaceOpen(true);
    }

    function addComponent(id: number) {
        const component = components.find(
            (item) => item.id === id,
        );

        if (!component) return;

        const lastToken = formula[formula.length - 1];

        if (lastToken?.type === 'component') {
            setDefinitionError(
                'Choose a mathematical operator before adding another component.',
            );
            return;
        }

        setFormula((current) => [
            ...current,
            {
                type: 'component',
                id: component.id,
                name: component.name,
                code: component.code,
            },
        ]);

        setDefinitionError('');
    }

    function addOperator(value: OperatorToken['value']) {
        const lastToken = formula[formula.length - 1];

        if (!lastToken || lastToken.type === 'operator') {
            setDefinitionError(
                'Add a salary component before choosing an operator.',
            );
            return;
        }

        setFormula((current) => [
            ...current,
            { type: 'operator', value },
        ]);

        setDefinitionError('');
    }

    function removeToken(index: number) {
        setFormula((current) =>
            current.filter((_, i) => i !== index),
        );

        setDefinitionError('');
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!validFormula(formula)) {
            setDefinitionError(
                'Your formula must start and end with a component, with one operator between each component.',
            );
            return;
        }

        setDefinitionError('');

        const payload = {
            ...form.data,
            definition: {
                type: 'formula',
                version: 1,
                tokens: formula,
            },
            effective_from: form.data.effective_from || null,
            effective_to: form.data.effective_to || null,
        };

        form.transform(() => payload);

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setWorkspaceOpen(false);
                resetWorkspace();
                setReloadKey((current) => current + 1);
            },
        };

        if (editingId !== null) {
            form.put(
                `/hr/payroll/calculation-bases/${editingId}`,
                options,
            );
        } else {
            form.post(
                '/hr/payroll/calculation-bases',
                options,
            );
        }
    }

    function handleAction(
        action: string,
        data: Record<string, string>,
    ) {
        const id = Number(data.id);

        if (!id) return;

        if (action === 'calculation-base-edit') {
            let definition: unknown = {};

            try {
                definition = data.definition
                    ? JSON.parse(data.definition)
                    : {};
            } catch {
                definition = {};
            }

            openEdit({
                id,
                name: data.name ?? '',
                code: data.code ?? '',
                description: data.description ?? '',
                definition,
                is_taxable: toBoolean(
                    data.isTaxable ?? data.is_taxable,
                    true,
                ),
                is_pensionable: toBoolean(
                    data.isPensionable ?? data.is_pensionable,
                    true,
                ),
                is_active: toBoolean(
                    data.isActive ?? data.is_active,
                    true,
                ),
                effective_from:
                    data.effectiveFrom ??
                    data.effective_from ??
                    '',
                effective_to:
                    data.effectiveTo ??
                    data.effective_to ??
                    '',
            });

            return;
        }

        if (action === 'calculation-base-toggle') {
            const active = toBoolean(data.active);

            const actionText = active
                ? 'deactivate'
                : 'activate';

            if (
                !window.confirm(
                    `Are you sure you want to ${actionText} this calculation base?`,
                )
            ) {
                return;
            }

            router.patch(
                `/hr/payroll/calculation-bases/${id}/toggle`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () =>
                        setReloadKey((current) => current + 1),
                },
            );
        }
    }

    const formulaIsValid = validFormula(formula);

    return (
        <AccessShell>
            <div className="space-y-6 pb-8">
                {/* PAGE HEADER */}
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-3">
                        {workspaceOpen && (
                            <Button
                                variant="outline"
                                size="icon"
                                onClick={closeWorkspace}
                                disabled={form.processing}
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Button>
                        )}

                        <div>
                            <div className="flex items-center gap-2">
                                <Calculator className="h-5 w-5 text-primary" />
                                <h1 className="text-2xl font-semibold tracking-tight">
                                    Payroll Calculation Bases
                                </h1>
                            </div>

                            <p className="mt-1 text-sm text-muted-foreground">
                                Design and configure a reusable payroll formula.
                            </p>
                        </div>
                    </div>

                    {!workspaceOpen && can.manage && (
                        <Button onClick={openCreate}>
                            <Plus className="mr-2 h-4 w-4" />
                            Create Calculation Base
                        </Button>
                    )}
                </div>

                {/* CALCULATION BASE TABLE */}
                {!workspaceOpen ? (
                    <section className="overflow-hidden rounded-xl border bg-card">
                        <div className="border-b p-4">
                            <h2 className="font-semibold">
                                Calculation Bases
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                View, search and manage your payroll calculation rules.
                            </p>
                        </div>

                        <div className="p-4">
                            <YajraTable
                                ajaxUrl="/hr/payroll/calculation-bases/data"
                                columns={columns}
                                order={null}
                                variant="table"
                                pageLength={15}
                                params={{}}
                                reloadKey={reloadKey}
                                onAction={handleAction}
                                emptyMessage="No calculation bases found."
                                searchPlaceholder="Search calculation base or code..."
                            />
                        </div>
                    </section>
                ) : (
                    <form
                        onSubmit={submit}
                        className="space-y-5"
                    >
                        {/* FORMULA STUDIO HEADER */}
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                            <div className="flex items-center gap-2">
                                <span className="rounded-lg bg-primary/10 p-2">
                                    <Calculator className="h-5 w-5 text-primary" />
                                </span>
                                <div>
                                    <p className="font-semibold">
                                        Formula Studio
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {editingId !== null
                                            ? `Editing calculation base #${editingId}`
                                            : 'New calculation base'}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={closeWorkspace}
                                    disabled={form.processing}
                                >
                                    Cancel
                                </Button>

                                <Button
                                    type="submit"
                                    disabled={form.processing || !formulaIsValid}
                                >
                                    <Save className="mr-2 h-4 w-4" />
                                    {form.processing
                                        ? 'Saving...'
                                        : editingId !== null
                                            ? 'Update Formula'
                                            : 'Save Formula'}
                                </Button>
                            </div>
                        </div>

                        <div className="grid items-start gap-5 xl:grid-cols-[280px_minmax(0,1fr)_320px]">
                            {/* COMPONENT LIBRARY */}
                            <aside className="overflow-hidden rounded-xl border bg-card">
                                <div className="border-b p-4">
                                    <div className="flex items-center gap-2">
                                        <Layers className="h-4 w-4 text-primary" />
                                        <h2 className="font-semibold">
                                            Component Library
                                        </h2>
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Add existing components to your formula.
                                    </p>

                                    <div className="relative mt-4">
                                        <Search className="absolute left-3 top-2.5 h-4 w-4 text-muted-foreground" />
                                        <Input
                                            value={componentSearch}
                                            onChange={(event) =>
                                                setComponentSearch(event.target.value)
                                            }
                                            placeholder="Search components..."
                                            className="pl-9"
                                        />
                                    </div>
                                </div>

                                <div className="max-h-[520px] space-y-2 overflow-y-auto p-3">
                                    {filteredComponents.length === 0 ? (
                                        <div className="py-8 text-center">
                                            <Layers className="mx-auto h-7 w-7 text-muted-foreground" />
                                            <p className="mt-2 text-sm font-medium">
                                                No components found
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Create active salary components first.
                                            </p>
                                        </div>
                                    ) : (
                                        filteredComponents.map((component) => (
                                            <button
                                                key={component.id}
                                                type="button"
                                                onClick={() => addComponent(component.id)}
                                                className="group w-full rounded-lg border p-3 text-left transition-colors hover:border-primary hover:bg-primary/5"
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <div className="min-w-0">
                                                        <p className="truncate text-sm font-medium">
                                                            {component.name}
                                                        </p>
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {component.code}
                                                        </p>
                                                    </div>
                                                    <Plus className="h-4 w-4 shrink-0 text-muted-foreground group-hover:text-primary" />
                                                </div>

                                                <div className="mt-2 flex flex-wrap gap-1">
                                                    <span className="rounded bg-muted px-2 py-0.5 text-[10px]">
                                                        {component.type}
                                                    </span>
                                                    <span className="rounded bg-muted px-2 py-0.5 text-[10px]">
                                                        {component.calculation_type}
                                                    </span>
                                                </div>
                                            </button>
                                        ))
                                    )}
                                </div>

                                <div className="border-t p-3">
                                    <p className="text-xs text-muted-foreground">
                                        {components.length} active component(s) available
                                    </p>
                                </div>
                            </aside>

                            {/* FORMULA CANVAS */}
                            <main className="min-w-0 space-y-5">
                                <section className="rounded-xl border bg-card">
                                    <div className="border-b p-5">
                                        <div className="flex items-center justify-between gap-3">
                                            <div>
                                                <h2 className="font-semibold">
                                                    Formula Canvas{' '}
                                                    <span className="text-destructive">*</span>
                                                </h2>
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    Build your calculation sequence visually.
                                                </p>
                                            </div>

                                            <span className="rounded-md bg-muted px-2.5 py-1 text-xs">
                                                {formula.length} tokens
                                            </span>
                                        </div>
                                    </div>

                                    <div className="space-y-5 p-5">
                                        <div className="flex flex-wrap gap-2">
                                            {operators.map((operator) => (
                                                <Button
                                                    key={operator.value}
                                                    type="button"
                                                    variant="outline"
                                                    className="h-11 min-w-12 text-lg"
                                                    disabled={
                                                        formula.length === 0 ||
                                                        formula[formula.length - 1]?.type !== 'component'
                                                    }
                                                    onClick={() =>
                                                        addOperator(operator.value)
                                                    }
                                                    title={operator.description}
                                                >
                                                    {operator.label}
                                                </Button>
                                            ))}

                                            <div className="ml-auto">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => setFormula([])}
                                                    disabled={formula.length === 0}
                                                >
                                                    <Trash2 className="mr-2 h-4 w-4" />
                                                    Clear formula
                                                </Button>
                                            </div>
                                        </div>

                                        <div className="min-h-44 rounded-xl border-2 border-dashed bg-muted/20 p-4">
                                            {formula.length === 0 ? (
                                                <div className="flex min-h-36 flex-col items-center justify-center text-center">
                                                    <Calculator className="h-9 w-9 text-muted-foreground" />
                                                    <p className="mt-3 font-medium">
                                                        Your formula starts here
                                                    </p>
                                                    <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                                                        Select a component from the library, then add an operator and another component.
                                                    </p>
                                                </div>
                                            ) : (
                                                <div className="flex flex-wrap items-center gap-3">
                                                    {formula.map((token, index) => (
                                                        <div
                                                            key={`${token.type}-${index}`}
                                                            className="flex items-center gap-2"
                                                        >
                                                            {token.type === 'component' ? (
                                                                <div className="group relative rounded-lg border bg-card p-3 shadow-sm">
                                                                    <div className="flex items-center gap-2">
                                                                        <GripVertical className="h-4 w-4 text-muted-foreground" />
                                                                        <div>
                                                                            <p className="text-sm font-semibold">
                                                                                {token.name}
                                                                            </p>
                                                                            <p className="text-xs text-muted-foreground">
                                                                                {token.code}
                                                                            </p>
                                                                        </div>
                                                                    </div>

                                                                    <button
                                                                        type="button"
                                                                        onClick={() => removeToken(index)}
                                                                        className="absolute -right-2 -top-2 rounded-full border bg-background p-1 text-muted-foreground shadow-sm hover:text-destructive"
                                                                        title="Remove component"
                                                                    >
                                                                        <X className="h-3 w-3" />
                                                                    </button>
                                                                </div>
                                                            ) : (
                                                                <div className="flex h-11 w-11 items-center justify-center rounded-lg bg-primary/10 text-xl font-bold text-primary">
                                                                    {operatorSymbol(token.value)}
                                                                </div>
                                                            )}
                                                        </div>
                                                    ))}
                                                </div>
                                            )}
                                        </div>

                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2 text-sm">
                                                {formulaIsValid ? (
                                                    <>
                                                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                                        <span className="text-emerald-700 dark:text-emerald-400">
                                                            Formula structure is valid
                                                        </span>
                                                    </>
                                                ) : (
                                                    <>
                                                        <CircleAlert className="h-4 w-4 text-amber-600" />
                                                        <span className="text-muted-foreground">
                                                            Complete the formula to save
                                                        </span>
                                                    </>
                                                )}
                                            </div>

                                            <span className="text-xs text-muted-foreground">
                                                Component → Operator → Component
                                            </span>
                                        </div>

                                        {definitionError && (
                                            <p className="rounded-lg bg-destructive/10 p-3 text-sm text-destructive">
                                                {definitionError}
                                            </p>
                                        )}
                                    </div>
                                </section>

                                {/* FORMULA EXPRESSION */}
                                <section className="rounded-xl border bg-card p-5">
                                    <h3 className="font-semibold">
                                        Formula Expression
                                    </h3>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Review the sequence before saving.
                                    </p>

                                    <div className="mt-4 rounded-lg bg-muted p-4">
                                        <p className="break-words font-mono text-sm leading-8">
                                            {formula.length
                                                ? formula.map((token) =>
                                                    token.type === 'component'
                                                        ? token.code
                                                        : ` ${operatorSymbol(token.value)} `,
                                                ).join('')
                                                : 'No formula defined'}
                                        </p>
                                    </div>
                                </section>
                            </main>

                            {/* BASE PROPERTIES */}
                            <aside className="space-y-5">
                                <section className="rounded-xl border bg-card">
                                    <div className="border-b p-4">
                                        <h2 className="font-semibold">
                                            Base Properties
                                        </h2>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Identify and configure this formula.
                                        </p>
                                    </div>

                                    <div className="space-y-4 p-4">
                                        <div className="space-y-2">
                                            <Label>
                                                Name <span className="text-destructive">*</span>
                                            </Label>
                                            <Input
                                                value={form.data.name}
                                                onChange={(event) =>
                                                    form.setData('name', event.target.value)
                                                }
                                                placeholder="Gross Earnings"
                                                maxLength={150}
                                                required
                                            />
                                            {form.errors.name && (
                                                <p className="text-xs text-destructive">
                                                    {form.errors.name}
                                                </p>
                                            )}
                                        </div>

                                        <div className="space-y-2">
                                            <Label>
                                                Code <span className="text-destructive">*</span>
                                            </Label>
                                            <Input
                                                value={form.data.code}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'code',
                                                        event.target.value
                                                            .toUpperCase()
                                                            .replace(/\s+/g, '_'),
                                                    )
                                                }
                                                placeholder="GROSS_EARNINGS"
                                                maxLength={80}
                                                required
                                            />
                                            {form.errors.code && (
                                                <p className="text-xs text-destructive">
                                                    {form.errors.code}
                                                </p>
                                            )}
                                        </div>

                                        <div className="space-y-2">
                                            <Label>Description</Label>
                                            <Textarea
                                                value={form.data.description}
                                                onChange={(event) =>
                                                    form.setData('description', event.target.value)
                                                }
                                                placeholder="Describe this calculation base..."
                                                rows={3}
                                            />
                                            {form.errors.description && (
                                                <p className="text-xs text-destructive">
                                                    {form.errors.description}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                </section>

                                {/* TAX AND PENSION */}
                                <section className="overflow-hidden rounded-xl border bg-card">
                                    <div className="border-b p-4">
                                        <div className="flex items-center gap-2">
                                            <ShieldCheck className="h-4 w-4 text-primary" />
                                            <h2 className="font-semibold">
                                                Tax & Pension Configuration
                                            </h2>
                                        </div>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Define how this calculation base is classified for payroll.
                                        </p>
                                    </div>

                                    <div className="space-y-3 p-4">
                                        <label className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors hover:bg-muted/40">
                                            <input
                                                type="checkbox"
                                                checked={form.data.is_taxable}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'is_taxable',
                                                        event.target.checked,
                                                    )
                                                }
                                                className="mt-1 h-4 w-4 rounded border-input accent-primary"
                                            />

                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-center gap-2">
                                                    <ShieldCheck className="h-4 w-4 text-emerald-600" />
                                                    <span className="text-sm font-semibold">
                                                        Taxable
                                                    </span>
                                                </div>
                                                <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                                    Include this base in the income tax calculation base when payroll is calculated.
                                                </p>
                                                <span className={`mt-2 inline-flex rounded-full px-2 py-0.5 text-[10px] font-medium ${
                                                    form.data.is_taxable
                                                        ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                                                        : 'bg-muted text-muted-foreground'
                                                }`}>
                                                    {form.data.is_taxable ? 'Taxable enabled' : 'Not taxable'}
                                                </span>
                                            </div>
                                        </label>

                                        <label className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors hover:bg-muted/40">
                                            <input
                                                type="checkbox"
                                                checked={form.data.is_pensionable}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'is_pensionable',
                                                        event.target.checked,
                                                    )
                                                }
                                                className="mt-1 h-4 w-4 rounded border-input accent-primary"
                                            />

                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-center gap-2">
                                                    <Landmark className="h-4 w-4 text-blue-600" />
                                                    <span className="text-sm font-semibold">
                                                        Pensionable
                                                    </span>
                                                </div>
                                                <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                                    Include this base in the pension contribution calculation base when payroll is calculated.
                                                </p>
                                                <span className={`mt-2 inline-flex rounded-full px-2 py-0.5 text-[10px] font-medium ${
                                                    form.data.is_pensionable
                                                        ? 'bg-blue-500/10 text-blue-700 dark:text-blue-400'
                                                        : 'bg-muted text-muted-foreground'
                                                }`}>
                                                    {form.data.is_pensionable ? 'Pensionable enabled' : 'Not pensionable'}
                                                </span>
                                            </div>
                                        </label>

                                        <p className="text-xs leading-5 text-muted-foreground">
                                            Tax and pension eligibility are configured independently. A calculation base can be taxable without being pensionable, or pensionable without being taxable.
                                        </p>

                                        {form.errors.is_taxable && (
                                            <p className="text-xs text-destructive">
                                                {form.errors.is_taxable}
                                            </p>
                                        )}

                                        {form.errors.is_pensionable && (
                                            <p className="text-xs text-destructive">
                                                {form.errors.is_pensionable}
                                            </p>
                                        )}
                                    </div>
                                </section>

                                {/* VALIDITY AND STATUS */}
                                <section className="rounded-xl border bg-card">
                                    <div className="border-b p-4">
                                        <h2 className="font-semibold">
                                            Validity & Status
                                        </h2>
                                    </div>

                                    <div className="space-y-4 p-4">
                                        <div className="space-y-2">
                                            <Label>Effective From</Label>
                                            <Input
                                                type="date"
                                                value={form.data.effective_from}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'effective_from',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>

                                        <div className="space-y-2">
                                            <Label>Effective To</Label>
                                            <Input
                                                type="date"
                                                value={form.data.effective_to}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'effective_to',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            {form.errors.effective_to && (
                                                <p className="text-xs text-destructive">
                                                    {form.errors.effective_to}
                                                </p>
                                            )}
                                        </div>

                                        <div className="space-y-2">
                                            <Label>Status</Label>
                                            <Select
                                                value={
                                                    form.data.is_active
                                                        ? 'active'
                                                        : 'inactive'
                                                }
                                                onValueChange={(value) =>
                                                    form.setData(
                                                        'is_active',
                                                        value === 'active',
                                                    )
                                                }
                                            >
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="active">
                                                        Active
                                                    </SelectItem>
                                                    <SelectItem value="inactive">
                                                        Inactive
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>
                                </section>

                                {/* FORMULA USAGE */}
                                <section className="rounded-xl border bg-muted/30 p-4">
                                    <div className="flex items-center gap-2">
                                        <ArrowRight className="h-4 w-4 text-primary" />
                                        <p className="text-sm font-semibold">
                                            Formula usage
                                        </p>
                                    </div>
                                    <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                        After saving, this calculation base can be selected by salary components that use a configured calculation base.
                                    </p>
                                </section>
                            </aside>
                        </div>

                        {/* FORM ACTIONS */}
                        <div className="sticky bottom-0 z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card/95 p-4 shadow-lg backdrop-blur">
                            <p className="text-sm text-muted-foreground">
                                {formula.length} formula item(s)
                                {formulaIsValid
                                    ? ' · Ready to save'
                                    : ' · Formula incomplete'}
                            </p>

                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={closeWorkspace}
                                    disabled={form.processing}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={form.processing || !formulaIsValid}
                                >
                                    <Save className="mr-2 h-4 w-4" />
                                    {form.processing
                                        ? 'Saving...'
                                        : editingId !== null
                                            ? 'Update Calculation Base'
                                            : 'Save Calculation Base'}
                                </Button>
                            </div>
                        </div>
                    </form>
                )}
            </div>
        </AccessShell>
    );
}
