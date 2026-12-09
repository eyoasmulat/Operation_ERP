import { type FormEvent, useEffect } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { PackagePlus, Plus, Trash2 } from 'lucide-react';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type Option = { id: number; label: string };
type PriorityOption = { value: string; label: string };
type InventoryItemOption = {
    id: number;
    code: string;
    name: string;
    label: string;
    sublabel?: string;
    unit: string;
    warehouse_name: string;
    quantity: number;
    available_quantity: number;
};

type LineItem = {
    inventory_item_id: string;
    description: string;
    quantity: string;
    unit_of_measure: string;
    estimated_unit_price: string;
    expense_account_id: string;
    notes: string;
};

type ExistingRequisition = {
    id: number;
    requisition_number: string;
    title: string;
    organizational_unit_id: number | null;
    cost_center_id: number | null;
    project_id: number | null;
    preferred_vendor_id: number | null;
    needed_by_date: string;
    priority: string;
    currency: string;
    justification: string;
    items: {
        inventory_item_id: number | null;
        description: string;
        quantity: number;
        unit_of_measure: string;
        estimated_unit_price: number;
        expense_account_id: number | null;
        notes: string;
    }[];
};

type PrefillItem = {
    inventory_item_id: number;
    description: string;
    quantity: number;
    unit_of_measure: string;
} | null;

type PageProps = {
    requisition: ExistingRequisition | null;
    prefill_item?: PrefillItem;
    prefill_line_index?: number | null;
    can_create_inventory_item?: boolean;
    priority_options: PriorityOption[];
    unit_options: Option[];
    cost_center_options: Option[];
    project_options: Option[];
    vendor_options: Option[];
    expense_accounts: Option[];
    inventory_items: InventoryItemOption[];
};

type RequisitionFormValues = {
    title: string;
    organizational_unit_id: string;
    cost_center_id: string;
    project_id: string;
    preferred_vendor_id: string;
    needed_by_date: string;
    priority: string;
    currency: string;
    justification: string;
    items: LineItem[];
};

const DRAFT_TTL_MS = 30 * 60 * 1000;

const emptyLine = (): LineItem => ({
    inventory_item_id: '',
    description: '',
    quantity: '1',
    unit_of_measure: 'pcs',
    estimated_unit_price: '',
    expense_account_id: '',
    notes: '',
});

function readRequisitionDraft(storageKey: string): RequisitionFormValues | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const raw = window.sessionStorage.getItem(storageKey);
        if (!raw) {
            return null;
        }
        const parsed = JSON.parse(raw) as { savedAt?: number; data?: RequisitionFormValues };
        if (!parsed?.data || !parsed.savedAt || Date.now() - parsed.savedAt > DRAFT_TTL_MS) {
            return null;
        }
        return Array.isArray(parsed.data.items) && parsed.data.items.length > 0 ? parsed.data : null;
    } catch {
        return null;
    }
}

function saveRequisitionDraft(storageKey: string, data: RequisitionFormValues): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.sessionStorage.setItem(storageKey, JSON.stringify({ savedAt: Date.now(), data }));
    } catch {
        // Ignore storage quota errors
    }
}

function clearRequisitionDraft(storageKey: string): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.sessionStorage.removeItem(storageKey);
    } catch {
        // Ignore storage access errors
    }
}

const toSelectOptions = (list: Option[]) => list.map((o) => ({ value: String(o.id), label: o.label }));

export default function ProcurementRequisitionForm() {
    const {
        requisition,
        prefill_item,
        prefill_line_index = null,
        can_create_inventory_item = false,
        priority_options,
        unit_options,
        cost_center_options,
        project_options,
        vendor_options,
        expense_accounts,
        inventory_items = [],
    } = usePage<PageProps>().props;

    const isEditing = requisition !== null;
    const storageKey = `ait:pr-form-draft:${isEditing && requisition ? requisition.id : 'create'}`;
    const inventorySelectOptions = inventory_items.map((item) => ({
        value: String(item.id),
        label: item.label,
        sublabel: `${item.warehouse_name} · On hand ${item.quantity} ${item.unit}`,
    }));

    const isReplenishmentPrefill = !isEditing && Boolean(prefill_item) && prefill_line_index === null;
    const savedDraft = isReplenishmentPrefill ? null : readRequisitionDraft(storageKey);

    const baseInitialValues: RequisitionFormValues = requisition
        ? {
            title: requisition.title,
            organizational_unit_id: requisition.organizational_unit_id ? String(requisition.organizational_unit_id) : '',
            cost_center_id: requisition.cost_center_id ? String(requisition.cost_center_id) : '',
            project_id: requisition.project_id ? String(requisition.project_id) : '',
            preferred_vendor_id: requisition.preferred_vendor_id ? String(requisition.preferred_vendor_id) : '',
            needed_by_date: requisition.needed_by_date ?? '',
            priority: requisition.priority ?? 'normal',
            currency: requisition.currency ?? 'ETB',
            justification: requisition.justification ?? '',
            items: requisition.items.map((item) => ({
                inventory_item_id: item.inventory_item_id ? String(item.inventory_item_id) : '',
                description: item.description,
                quantity: String(item.quantity),
                unit_of_measure: item.unit_of_measure ?? '',
                estimated_unit_price: String(item.estimated_unit_price),
                expense_account_id: item.expense_account_id ? String(item.expense_account_id) : '',
                notes: item.notes ?? '',
            })),
        }
        : {
            title: prefill_item && isReplenishmentPrefill ? `Replenish ${prefill_item.description}` : '',
            organizational_unit_id: '',
            cost_center_id: '',
            project_id: '',
            preferred_vendor_id: '',
            needed_by_date: '',
            priority: 'normal',
            currency: 'ETB',
            justification: '',
            items: [
                {
                    inventory_item_id: prefill_item ? String(prefill_item.inventory_item_id) : '',
                    description: prefill_item?.description ?? '',
                    quantity: prefill_item ? String(prefill_item.quantity) : '1',
                    unit_of_measure: prefill_item?.unit_of_measure ?? 'pcs',
                    estimated_unit_price: '',
                    expense_account_id: '',
                    notes: '',
                },
            ],
        };

    const initialFormValues: RequisitionFormValues = (() => {
        if (!savedDraft) {
            return baseInitialValues;
        }

        if (!prefill_item) {
            return savedDraft;
        }

        const nextItems = [...savedDraft.items];
        const targetIdx = prefill_line_index !== null ? prefill_line_index : nextItems.length;
        while (nextItems.length <= targetIdx) {
            nextItems.push(emptyLine());
        }
        nextItems[targetIdx] = {
            ...nextItems[targetIdx],
            inventory_item_id: String(prefill_item.inventory_item_id),
            description: prefill_item.description,
            unit_of_measure: prefill_item.unit_of_measure || 'pcs',
        };

        return {
            ...savedDraft,
            items: nextItems,
        };
    })();

    const form = useForm<RequisitionFormValues>(initialFormValues);

    useEffect(() => {
        clearRequisitionDraft(storageKey);
    }, [storageKey]);

    function goToCreateInventoryItem(lineIndex: number, initialName?: string) {
        saveRequisitionDraft(storageKey, form.data);
        const returnPath = isEditing && requisition
            ? `/procurement/requisitions/${requisition.id}/edit`
            : '/procurement/requisitions/create';
        const query = new URLSearchParams({
            return_to: returnPath,
            line_index: String(lineIndex),
        });
        if (initialName && initialName.trim() !== '') {
            query.set('name', initialName.trim());
        }
        router.visit(`/inventory/items/create?${query.toString()}`);
    }

    function nextAddItemLineIndex(): number {
        const emptyIdx = form.data.items.findIndex(
            (row) => !row.inventory_item_id && row.description.trim() === '',
        );
        return emptyIdx >= 0 ? emptyIdx : form.data.items.length;
    }

    function addLine() {
        form.setData('items', [...form.data.items, emptyLine()]);
    }

    function selectCatalogItem(index: number, nextItemId: string) {
        const selected = inventory_items.find((i) => String(i.id) === nextItemId);
        if (!selected) {
            updateLine(index, { inventory_item_id: '' });
            return;
        }
        updateLine(index, {
            inventory_item_id: nextItemId,
            description: selected.name,
            unit_of_measure: selected.unit || 'pcs',
        });
    }

    function removeLine(index: number) {
        if (form.data.items.length <= 1) {
            return;
        }
        form.setData(
            'items',
            form.data.items.filter((_, idx) => idx !== index),
        );
    }

    function updateLine(index: number, patch: Partial<LineItem>) {
        form.setData(
            'items',
            form.data.items.map((row, idx) => (idx === index ? { ...row, ...patch } : row)),
        );
    }

    const estimatedTotal = form.data.items.reduce((acc, row) => {
        const qty = Number.parseFloat(row.quantity) || 0;
        const price = Number.parseFloat(row.estimated_unit_price) || 0;
        return acc + qty * price;
    }, 0);

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        clearRequisitionDraft(storageKey);
        if (isEditing && requisition) {
            form.put(`/procurement/requisitions/${requisition.id}`);
        } else {
            form.post('/procurement/requisitions');
        }
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Procurement', href: '/procurement/requisitions' },
                { label: 'Purchase Requisitions', href: '/procurement/requisitions' },
                { label: isEditing ? requisition.requisition_number : 'New Requisition' },
            ]}
            title={isEditing ? `Edit ${requisition.requisition_number}` : 'New Purchase Requisition'}
            description="Specify requested items, Cost Center allocation, and business justification before submitting for approval."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref={isEditing ? `/procurement/requisitions/${requisition.id}` : '/procurement/requisitions'}
            submitLabel={isEditing ? 'Save Changes' : 'Save Draft Requisition'}
            processing={form.processing}
        >
            <FormSection title="Requisition Details" description="Identify what is needed, when it is needed, and which Cost Center funds it.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField label="Requisition Title" required error={form.errors.title} className="sm:col-span-2">
                        <Input
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                            placeholder="e.g. Q4 Engineering Workstations & Monitors"
                        />
                    </FormField>

                    <FormField label="Department" error={form.errors.organizational_unit_id}>
                        <SearchableSelect
                            options={toSelectOptions(unit_options)}
                            value={form.data.organizational_unit_id}
                            onChange={(val) => form.setData('organizational_unit_id', val)}
                            placeholder="Select department (optional)"
                            clearable
                        />
                    </FormField>

                    <FormField label="Cost Center" error={form.errors.cost_center_id}>
                        <SearchableSelect
                            options={toSelectOptions(cost_center_options)}
                            value={form.data.cost_center_id}
                            onChange={(val) => form.setData('cost_center_id', val)}
                            placeholder="Select cost center for budget check"
                            clearable
                        />
                    </FormField>

                    <FormField label="Project" error={form.errors.project_id}>
                        <SearchableSelect
                            options={toSelectOptions(project_options)}
                            value={form.data.project_id}
                            onChange={(val) => form.setData('project_id', val)}
                            placeholder="Link to project (optional)"
                            clearable
                        />
                    </FormField>

                    <FormField label="Preferred Vendor" error={form.errors.preferred_vendor_id}>
                        <SearchableSelect
                            options={toSelectOptions(vendor_options)}
                            value={form.data.preferred_vendor_id}
                            onChange={(val) => form.setData('preferred_vendor_id', val)}
                            placeholder="Suggest preferred vendor (optional)"
                            clearable
                        />
                    </FormField>

                    <FormField label="Needed By Date" error={form.errors.needed_by_date}>
                        <FinanceDateInput
                            value={form.data.needed_by_date}
                            onChange={(val) => form.setData('needed_by_date', val)}
                        />
                    </FormField>

                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="Priority" required error={form.errors.priority}>
                            <Select value={form.data.priority} onValueChange={(val) => form.setData('priority', val)}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {priority_options.map((p) => (
                                        <SelectItem key={p.value} value={p.value}>
                                            {p.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>

                        <FormField label="Currency" required error={form.errors.currency}>
                            <Input
                                value={form.data.currency}
                                onChange={(e) => form.setData('currency', e.target.value.toUpperCase().slice(0, 3))}
                                maxLength={3}
                            />
                        </FormField>
                    </div>

                    <FormField label="Business Justification" error={form.errors.justification} className="sm:col-span-2">
                        <Textarea
                            rows={3}
                            value={form.data.justification}
                            onChange={(e) => form.setData('justification', e.target.value)}
                            placeholder="Explain why this purchase is required..."
                        />
                    </FormField>
                </div>
            </FormSection>

            <FormSection title="Requested Line Items" description="List each good or service with quantity and estimated unit price.">
                {form.errors.items && <p className="mb-3 text-xs text-destructive">{form.errors.items}</p>}

                <div className="space-y-3">
                    {form.data.items.map((item, idx) => {
                        const lineTotal = (Number.parseFloat(item.quantity) || 0) * (Number.parseFloat(item.estimated_unit_price) || 0);
                        const errPrefix = `items.${idx}` as const;
                        const errorsRecord = form.errors as Record<string, string | undefined>;

                        return (
                            <div key={idx} className="rounded-lg border border-border bg-muted/20 p-3">
                                <div className="grid gap-3 md:grid-cols-12">
                                    <div className="md:col-span-3">
                                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Inventory Item</label>
                                        <SearchableSelect
                                            options={inventorySelectOptions}
                                            value={item.inventory_item_id}
                                            onChange={(val) => selectCatalogItem(idx, val)}
                                            placeholder="Search item code or name..."
                                            searchPlaceholder="Search by code or name..."
                                            clearable
                                            footerAction={
                                                can_create_inventory_item
                                                    ? {
                                                        label: 'Add New Item',
                                                        onClick: (query) => goToCreateInventoryItem(idx, query),
                                                    }
                                                    : undefined
                                            }
                                        />
                                    </div>

                                    <div className="md:col-span-3">
                                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Description *</label>
                                        <Input
                                            value={item.description}
                                            onChange={(e) => updateLine(idx, { description: e.target.value })}
                                            placeholder="Item or service description"
                                        />
                                        {errorsRecord[`${errPrefix}.description`] && (
                                            <p className="mt-1 text-xs text-destructive">{errorsRecord[`${errPrefix}.description`]}</p>
                                        )}
                                    </div>

                                    <div className="md:col-span-1">
                                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Qty *</label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            value={item.quantity}
                                            onChange={(e) => updateLine(idx, { quantity: e.target.value })}
                                        />
                                    </div>

                                    <div className="md:col-span-1">
                                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Unit</label>
                                        <Input
                                            value={item.unit_of_measure}
                                            onChange={(e) => updateLine(idx, { unit_of_measure: e.target.value })}
                                            placeholder="pcs"
                                        />
                                    </div>

                                    <div className="md:col-span-2">
                                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Est. Unit Price *</label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            value={item.estimated_unit_price}
                                            onChange={(e) => updateLine(idx, { estimated_unit_price: e.target.value })}
                                            placeholder="0.00"
                                        />
                                    </div>

                                    <div className="md:col-span-2">
                                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Expense Account</label>
                                        <SearchableSelect
                                            options={toSelectOptions(expense_accounts)}
                                            value={item.expense_account_id}
                                            onChange={(val) => updateLine(idx, { expense_account_id: val })}
                                            placeholder="Optional"
                                            clearable
                                        />
                                    </div>

                                    <div className="flex flex-col items-end justify-between md:col-span-1">
                                        <span className="text-[11px] text-muted-foreground">Est. Total</span>
                                        <div className="flex items-center gap-1">
                                            <span className="font-mono text-xs font-semibold">
                                                {lineTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                            </span>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-7 text-muted-foreground hover:text-destructive"
                                                disabled={form.data.items.length <= 1}
                                                onClick={() => removeLine(idx)}
                                            >
                                                <Trash2 className="size-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>

                <div className="mt-4 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-4">
                    <Button type="button" variant="outline" size="sm" onClick={addLine}>
                        <Plus className="size-4" /> Add Line Item
                    </Button>

                    <div className="text-right">
                        <p className="text-xs text-muted-foreground">Estimated Requisition Total</p>
                        <p className="font-mono text-lg font-bold text-foreground">
                            {estimatedTotal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}{' '}
                            {form.data.currency || 'ETB'}
                        </p>
                    </div>
                </div>
            </FormSection>
        </FormPage>
    );
}
