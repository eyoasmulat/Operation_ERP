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
    items: Array<{
        inventory_item_id: number;
        item_code: string;
        item_name: string;
        tracking_mode: string;
        description: string;
        accepted_quantity: number;
        unit: string;
        asset_tags: Array<{ asset_tag: string; serial_number: string | null }>;
    }>;
};

type PageProps = {
    items: InventoryCatalogOption[];
    warehouses: WarehouseOption[];
    reasons: string[];
    grn_options: GrnOption[];
};

export default function InventoryStockInCreate() {
    const { items, warehouses, reasons, grn_options = [] } = usePage<PageProps>().props;
    const today = new Date().toISOString().slice(0, 10);

    const [selectedGrn, setSelectedGrn] = useState('');
    const form = useForm({
        grn_id: '',
        item_id: '',
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        quantity: '1',
        reason: reasons[0] ?? 'Return from Department',
        reference: '',
        moved_at: today,
        notes: '',
    });

    const selectedItem = items.find((i) => String(i.id) === form.data.item_id) ?? null;
    const selectedGrnOption = grn_options.find((grn) => String(grn.id) === selectedGrn) ?? null;

    function handleSelectGrn(grnId: string) {
        setSelectedGrn(grnId);
        const grn = grn_options.find((g) => String(g.id) === grnId);
        if (!grn) {
            form.setData('grn_id', '');
            return;
        }
        form.setData((prev) => ({
            ...prev,
            grn_id: grnId,
            reason: reasons.includes('PO Receipt (GRN)') ? 'PO Receipt (GRN)' : prev.reason,
            reference: grn.receipt_number,
            item_id: '',
            quantity: String(grn.quantity),
            notes: `${grn.po_number} · ${grn.vendor_name}${grn.description ? ` — ${grn.description}` : ''}`,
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
            description="Confirm accepted quantities from a Goods Receipt Note, or record stock from an approved non-GRN source."
            onSubmit={handleSubmit}
            errors={form.errors}
            cancelHref="/inventory/stock-in"
            submitLabel={form.processing ? 'Posting…' : selectedGrnOption ? 'Confirm GRN Stock In' : 'Post Stock In'}
            processing={form.processing}
        >
            {grn_options.length > 0 && (
                <FormSection
                    title="Goods Receipt Note"
                    description="Select a received GRN to review its accepted items before confirming Stock In."
                >
                    <FormField label="GRN Number" error={form.errors.grn_id}>
                        <SearchableSelect
                            options={grn_options.map((grn) => ({ value: String(grn.id), label: grn.label }))}
                            value={selectedGrn}
                            onChange={handleSelectGrn}
                            placeholder="Search by GRN number..."
                            clearable
                        />
                    </FormField>
                    {selectedGrnOption && (
                        <div className="mt-3 overflow-x-auto rounded-lg border border-border">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead><tr className="bg-muted/50 text-left text-xs text-muted-foreground"><th className="p-2.5">Item / Code</th><th className="p-2.5">Accepted</th><th className="p-2.5">Asset Tags</th></tr></thead>
                                <tbody>{selectedGrnOption.items.map((receivedItem, index) => <tr key={`${receivedItem.inventory_item_id}-${index}`} className="border-t border-border align-top">
                                    <td className="p-2.5"><span className="font-semibold">{receivedItem.item_name}</span><div className="font-mono text-xs text-muted-foreground">{receivedItem.item_code}</div></td>
                                    <td className="p-2.5 font-mono">{receivedItem.accepted_quantity} {receivedItem.unit}</td>
                                    <td className="p-2.5">{receivedItem.asset_tags.length > 0 ? <div className="flex flex-wrap gap-1">{receivedItem.asset_tags.map((unit) => <span key={unit.asset_tag} className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs" title={unit.serial_number ?? 'Manufacturer serial unavailable'}>{unit.asset_tag}</span>)}</div> : <span className="text-xs text-muted-foreground">Quantity tracked</span>}</td>
                                </tr>)}</tbody>
                            </table>
                        </div>
                    )}
                </FormSection>
            )}

            {selectedGrnOption ? (
                <FormSection title="Confirm Stock In" description="This posts one aggregate Stock IN movement per catalog item, referenced by the selected GRN number.">
                    <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Confirming this action increases on-hand stock for {selectedGrnOption.receipt_number}. This GRN cannot be posted twice.</p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Stock In Date" error={form.errors.moved_at}><Input type="date" value={form.data.moved_at} onChange={(e) => form.setData('moved_at', e.target.value)} /></FormField>
                        <FormField label="Notes" error={form.errors.notes}><Textarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} /></FormField>
                    </div>
                </FormSection>
            ) : (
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
            )}
        </FormPage>
    );
}
