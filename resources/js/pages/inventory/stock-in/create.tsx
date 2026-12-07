import { type FormEvent, useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import FormPage, { FormSection } from '@/components/common/form-page';
import { SearchableSelect } from '@/components/common/searchable-select';
import type { InventoryCatalogOption, WarehouseOption } from '@/components/inventory/movement-columns';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type GrnOption = {
    id: number;
    receipt_number: string;
    po_number: string;
    vendor_name: string;
    label: string;
    inventory_item_id: number | null;
    quantity: number;
    description: string;
};

type PoOption = {
    id: number;
    po_number: string;
    label: string;
    inventory_item_id: number | null;
    quantity: number;
};

type PageProps = {
    items: InventoryCatalogOption[];
    warehouses: WarehouseOption[];
    reasons: string[];
    grn_options: GrnOption[];
    po_options: PoOption[];
};

export default function InventoryStockInCreate() {
    const { items, warehouses, reasons, grn_options = [], po_options = [] } = usePage<PageProps>().props;
    const today = new Date().toISOString().slice(0, 10);

    const [selectedGrn, setSelectedGrn] = useState('');
    const [selectedPo, setSelectedPo] = useState('');

    const form = useForm({
        item_id: '',
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        quantity: '1',
        reason: reasons[0] ?? 'Return from Department',
        reference: '',
        moved_at: today,
        notes: '',
    });

    const selectedItem = items.find((i) => String(i.id) === form.data.item_id) ?? null;

    function handleSelectGrn(grnId: string) {
        setSelectedGrn(grnId);
        const grn = grn_options.find((g) => String(g.id) === grnId);
        if (!grn) {
            return;
        }
        setSelectedPo('');
        form.setData((prev) => ({
            ...prev,
            reason: reasons.includes('PO Receipt (GRN)') ? 'PO Receipt (GRN)' : prev.reason,
            reference: grn.receipt_number,
            quantity: grn.quantity > 0 ? String(grn.quantity) : prev.quantity,
            item_id: grn.inventory_item_id ? String(grn.inventory_item_id) : prev.item_id,
            notes: `${grn.po_number} · ${grn.vendor_name}${grn.description ? ` — ${grn.description}` : ''}`,
        }));
    }

    function handleSelectPo(poId: string) {
        setSelectedPo(poId);
        const po = po_options.find((p) => String(p.id) === poId);
        if (!po) {
            return;
        }
        setSelectedGrn('');
        form.setData((prev) => ({
            ...prev,
            reason: reasons.includes('PO Receipt (GRN)') ? 'PO Receipt (GRN)' : prev.reason,
            reference: po.po_number,
            quantity: po.quantity > 0 ? String(po.quantity) : prev.quantity,
            item_id: po.inventory_item_id ? String(po.inventory_item_id) : prev.item_id,
        }));
    }

    function handleItemChange(itemId: string) {
        const picked = items.find((i) => String(i.id) === itemId);
        form.setData((prev) => ({
            ...prev,
            item_id: itemId,
            warehouse_id: picked ? String(picked.warehouse_id) : prev.warehouse_id,
        }));
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        form.post('/inventory/stock-in');
    }

    return (
        <FormPage
            breadcrumbs={[
                { label: 'Inventory', href: '/inventory/items' },
                { label: 'Stock In', href: '/inventory/stock-in' },
                { label: 'New Stock In' },
            ]}
            title="Post Stock In"
            description="Receive stock into a warehouse from an existing GRN/PO or non-PO source (Opening Balance, Return, Donation)."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref="/inventory/stock-in"
            submitLabel={form.processing ? 'Posting…' : 'Post Stock In'}
            processing={form.processing}
        >
            {(grn_options.length > 0 || po_options.length > 0) && (
                <FormSection
                    title="Optional Procurement Reference (GRN / PO)"
                    description="Link this stock receipt to an existing Goods Receipt Note or Purchase Order without changing GRN records."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Posted GRN">
                            <SearchableSelect
                                options={grn_options.map((g) => ({ value: String(g.id), label: g.label }))}
                                value={selectedGrn}
                                onChange={handleSelectGrn}
                                placeholder="Select posted GRN (optional)"
                                clearable
                            />
                        </FormField>

                        <FormField label="Purchase Order (PO)">
                            <SearchableSelect
                                options={po_options.map((p) => ({ value: String(p.id), label: p.label }))}
                                value={selectedPo}
                                onChange={handleSelectPo}
                                placeholder="Select Purchase Order (optional)"
                                clearable
                            />
                        </FormField>
                    </div>
                </FormSection>
            )}

            <FormSection title="Stock In Details" description="Select an item from the central Item Catalog and target warehouse.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField label="Inventory Item" required error={form.errors.item_id}>
                        <SearchableSelect
                            options={items.map((i) => ({
                                value: String(i.id),
                                label: i.label,
                                sublabel: `${i.warehouse_name} · On hand ${i.quantity} ${i.unit}`,
                            }))}
                            value={form.data.item_id}
                            onChange={handleItemChange}
                            placeholder="Search item by code or name..."
                        />
                        {selectedItem && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                Unit: <span className="font-mono font-semibold">{selectedItem.unit}</span> · Current Stock:{' '}
                                <span className="font-mono font-semibold">{selectedItem.quantity}</span>
                            </p>
                        )}
                    </FormField>

                    <FormField label="Receiving Warehouse" required error={form.errors.warehouse_id}>
                        <SearchableSelect
                            options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                            value={form.data.warehouse_id}
                            onChange={(val) => form.setData('warehouse_id', val)}
                            placeholder="Select warehouse"
                        />
                    </FormField>

                    <FormField label="Reason" required error={form.errors.reason}>
                        <Select value={form.data.reason} onValueChange={(val) => form.setData('reason', val)}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {reasons.map((r) => (
                                    <SelectItem key={r} value={r}>
                                        {r}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField label="Quantity" required error={form.errors.quantity}>
                        <Input
                            type="number"
                            step="0.01"
                            min="0.01"
                            value={form.data.quantity}
                            onChange={(e) => form.setData('quantity', e.target.value)}
                        />
                    </FormField>

                    <FormField label="Reference / Source" error={form.errors.reference}>
                        <Input
                            value={form.data.reference}
                            onChange={(e) => form.setData('reference', e.target.value)}
                            placeholder="e.g. GRN-2026-00001, OB, or Donor name"
                        />
                    </FormField>

                    <FormField label="Receipt Date" error={form.errors.moved_at}>
                        <Input
                            type="date"
                            value={form.data.moved_at}
                            onChange={(e) => form.setData('moved_at', e.target.value)}
                        />
                    </FormField>

                    <FormField label="Notes" error={form.errors.notes} className="sm:col-span-2">
                        <Textarea
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Optional delivery or inspection remarks..."
                        />
                    </FormField>
                </div>
            </FormSection>
        </FormPage>
    );
}
