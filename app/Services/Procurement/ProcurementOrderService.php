<?php

namespace App\Services\Procurement;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use App\Enums\Procurement\PurchaseOrderStatus;
use App\Enums\Procurement\RequisitionStatus;
use App\Models\FinanceBill;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\ProcurementOrder;
use App\Models\ProcurementOrderItem;
use App\Models\ProcurementReceipt;
use App\Models\ProcurementReceiptItem;
use App\Models\ProcurementRequisition;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Finance\FinanceBillService;
use App\Services\IdSequenceService;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProcurementOrderService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly AuditTrail $audit,
        private readonly FinanceBillService $bills,
        private readonly ProcurementNotificationService $notifications,
        private readonly StockMovementService $stockMovements,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, User $actor): ProcurementOrder
    {
        return DB::transaction(function () use ($data, $actor): ProcurementOrder {
            $order = ProcurementOrder::query()->create([
                'po_number' => $this->ids->next('procurement_order'),
                'requisition_id' => ! empty($data['requisition_id']) ? (int) $data['requisition_id'] : null,
                'vendor_id' => (int) $data['vendor_id'],
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'order_date' => $data['order_date'],
                'expected_delivery_date' => ! empty($data['expected_delivery_date']) ? $data['expected_delivery_date'] : null,
                'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
                'status' => PurchaseOrderStatus::Draft->value,
                'delivery_address' => isset($data['delivery_address']) ? trim((string) $data['delivery_address']) ?: null : null,
                'terms' => isset($data['terms']) ? trim((string) $data['terms']) ?: null : null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'created_by' => $actor->getKey(),
            ]);

            $this->syncItemsAndTotals($order, $data['items']);

            return $order->fresh(['items', 'vendor', 'costCenter', 'project']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(ProcurementOrder $order, array $data): ProcurementOrder
    {
        return DB::transaction(function () use ($order, $data): ProcurementOrder {
            $locked = ProcurementOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'order' => 'Only draft purchase orders can be edited.',
                ]);
            }

            $locked->update([
                'vendor_id' => (int) $data['vendor_id'],
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'order_date' => $data['order_date'],
                'expected_delivery_date' => ! empty($data['expected_delivery_date']) ? $data['expected_delivery_date'] : null,
                'currency' => strtoupper(trim((string) ($data['currency'] ?? $locked->currency ?? 'ETB'))),
                'delivery_address' => isset($data['delivery_address']) ? trim((string) $data['delivery_address']) ?: null : null,
                'terms' => isset($data['terms']) ? trim((string) $data['terms']) ?: null : null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            ]);

            $this->syncItemsAndTotals($locked, $data['items']);

            return $locked->fresh(['items', 'vendor', 'costCenter', 'project']);
        });
    }

    /**
     * Convert an approved Purchase Requisition into a draft Purchase Order.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function createFromRequisition(ProcurementRequisition $requisition, array $overrides, User $actor): ProcurementOrder
    {
        return DB::transaction(function () use ($requisition, $overrides, $actor): ProcurementOrder {
            $lockedPr = ProcurementRequisition::query()
                ->lockForUpdate()
                ->with('items')
                ->findOrFail($requisition->id);

            if (! $lockedPr->isApproved()) {
                throw ValidationException::withMessages([
                    'requisition' => 'Only approved purchase requisitions can be converted to a purchase order.',
                ]);
            }

            $vendorId = ! empty($overrides['vendor_id'])
                ? (int) $overrides['vendor_id']
                : ($lockedPr->preferred_vendor_id ? (int) $lockedPr->preferred_vendor_id : null);

            if ($vendorId === null) {
                throw ValidationException::withMessages([
                    'vendor_id' => 'Please select a vendor to create the purchase order.',
                ]);
            }

            $vendor = FinanceVendor::query()->findOrFail($vendorId);
            $defaultTaxRateId = ! empty($overrides['tax_rate_id']) ? (int) $overrides['tax_rate_id'] : null;

            $items = $lockedPr->items->map(fn ($item): array => [
                'requisition_item_id' => $item->id,
                'inventory_item_id' => $item->inventory_item_id,
                'description' => $item->description,
                'quantity_ordered' => (float) $item->quantity,
                'unit_of_measure' => $item->unit_of_measure,
                'unit_price' => (float) $item->estimated_unit_price,
                'tax_rate_id' => $defaultTaxRateId,
                'account_id' => $item->expense_account_id ?? $vendor->default_expense_account_id,
            ])->all();

            $order = ProcurementOrder::query()->create([
                'po_number' => $this->ids->next('procurement_order'),
                'requisition_id' => $lockedPr->id,
                'vendor_id' => $vendor->id,
                'cost_center_id' => $lockedPr->cost_center_id,
                'project_id' => $lockedPr->project_id,
                'order_date' => ! empty($overrides['order_date']) ? $overrides['order_date'] : now()->toDateString(),
                'expected_delivery_date' => ! empty($overrides['expected_delivery_date'])
                    ? $overrides['expected_delivery_date']
                    : $lockedPr->needed_by_date?->toDateString(),
                'currency' => $lockedPr->currency ?: $vendor->currency ?: 'ETB',
                'status' => PurchaseOrderStatus::Draft->value,
                'delivery_address' => isset($overrides['delivery_address']) ? trim((string) $overrides['delivery_address']) ?: null : null,
                'terms' => isset($overrides['terms']) ? trim((string) $overrides['terms']) ?: null : "Net {$vendor->payment_terms_days} days",
                'notes' => isset($overrides['notes']) && trim((string) $overrides['notes']) !== ''
                    ? trim((string) $overrides['notes'])
                    : "Converted from {$lockedPr->requisition_number}: {$lockedPr->title}",
                'created_by' => $actor->getKey(),
            ]);

            $this->syncItemsAndTotals($order, $items);

            $lockedPr->update([
                'status' => RequisitionStatus::Converted->value,
            ]);

            $this->audit->record(
                'procurement_requisition.converted',
                $lockedPr,
                ['status' => RequisitionStatus::Approved->value],
                ['status' => RequisitionStatus::Converted->value, 'purchase_order_id' => $order->id, 'po_number' => $order->po_number],
                null,
                $actor,
            );

            return $order->fresh(['items', 'vendor', 'requisition']);
        });
    }

    public function issue(ProcurementOrder $order, User $actor): ProcurementOrder
    {
        return DB::transaction(function () use ($order, $actor): ProcurementOrder {
            $locked = ProcurementOrder::query()->lockForUpdate()->with('items')->findOrFail($order->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'order' => 'Only draft purchase orders can be issued to a vendor.',
                ]);
            }

            if ($locked->items->isEmpty() || (float) $locked->total <= 0) {
                throw ValidationException::withMessages([
                    'order' => 'Purchase order must have at least one line item with a positive total.',
                ]);
            }

            $locked->update([
                'status' => PurchaseOrderStatus::Issued->value,
                'issued_at' => now(),
                'issued_by' => $actor->getKey(),
            ]);

            $this->audit->record(
                'procurement_order.issued',
                $locked,
                ['status' => PurchaseOrderStatus::Draft->value],
                ['status' => PurchaseOrderStatus::Issued->value, 'issued_by' => $actor->getKey()],
                null,
                $actor,
            );

            $fresh = $locked->fresh();
            DB::afterCommit(fn () => $this->notifications->notifyOrderIssued($fresh));

            return $fresh;
        });
    }

    /**
     * Record a Goods/Service Receipt Note (GRN) against an issued or partially received PO.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordReceipt(ProcurementOrder $order, array $data, User $actor): ProcurementReceipt
    {
        try {
            return DB::transaction(function () use ($order, $data, $actor): ProcurementReceipt {
                $locked = ProcurementOrder::query()->lockForUpdate()->with('items')->findOrFail($order->id);

                if (! $locked->isReceivable()) {
                    throw ValidationException::withMessages([
                        'order' => 'Receipts can only be recorded against issued or partially received purchase orders.',
                    ]);
                }

                $orderItemsById = $locked->items->keyBy('id');
                $receivedLines = [];

                foreach ($data['items'] as $index => $row) {
                    $itemId = (int) $row['purchase_order_item_id'];
                    $qty = round((float) ($row['quantity_received'] ?? 0), 2);
                    $delivered = round((float) ($row['quantity_delivered'] ?? $qty), 2);
                    $rejected = round((float) ($row['quantity_rejected'] ?? 0), 2);

                    if ($qty <= 0 && $delivered <= 0) {
                        continue;
                    }

                    /** @var ProcurementOrderItem|null $orderItem */
                    $orderItem = $orderItemsById->get($itemId);
                    if ($orderItem === null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.purchase_order_item_id" => 'Selected line item does not belong to this purchase order.',
                        ]);
                    }

                    $remaining = $orderItem->remainingQuantity();
                    if ($qty > round($remaining + 0.005, 2)) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity_received" => "Received quantity ({$qty}) exceeds remaining open quantity ({$remaining}) for \"{$orderItem->description}\".",
                        ]);
                    }
                    if (abs($delivered - $qty - $rejected) > 0.0001) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity_received" => 'Delivered quantity must equal accepted plus rejected quantity.',
                        ]);
                    }

                    $receivedLines[] = [
                        'order_item' => $orderItem,
                        'quantity_received' => $qty,
                        'quantity_delivered' => $delivered,
                        'quantity_rejected' => $rejected,
                        'serial_units' => $row['serial_units'] ?? [],
                        'condition_notes' => isset($row['condition_notes']) ? trim((string) $row['condition_notes']) ?: null : null,
                    ];
                }

                if ($receivedLines === []) {
                    throw ValidationException::withMessages([
                        'items' => 'Enter a received quantity greater than zero for at least one line item.',
                    ]);
                }

                $receipt = ProcurementReceipt::query()->create([
                    'receipt_number' => $this->ids->next('procurement_receipt'),
                    'purchase_order_id' => $locked->id,
                    'received_date' => $data['received_date'],
                    'received_by_user_id' => $actor->getKey(),
                    'delivery_note_reference' => isset($data['delivery_note_reference']) ? trim((string) $data['delivery_note_reference']) ?: null : null,
                    'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                ]);

                foreach ($receivedLines as $line) {
                    /** @var ProcurementOrderItem $orderItem */
                    $orderItem = $line['order_item'];
                    $qty = $line['quantity_received'];

                    $receiptItem = ProcurementReceiptItem::query()->create([
                        'receipt_id' => $receipt->id,
                        'purchase_order_item_id' => $orderItem->id,
                        'quantity_received' => $qty,
                        'quantity_delivered' => $line['quantity_delivered'],
                        'quantity_rejected' => $line['quantity_rejected'],
                        'condition_notes' => $line['condition_notes'],
                    ]);

                    $inventoryItem = $orderItem->inventoryItem;
                    if ($inventoryItem !== null) {
                        if ($inventoryItem->tracking_mode === 'serial_number') {
                            if (count($line['serial_units']) !== (int) $qty) {
                                throw ValidationException::withMessages([
                                    'items' => "Enter identification details for all {$qty} accepted units of {$inventoryItem->code}.",
                                ]);
                            }

                            foreach ($line['serial_units'] as $serialIndex => $serial) {
                                $assetTag = $this->nextAssetTag($inventoryItem);
                                $serialNumber = trim((string) ($serial['serial_number'] ?? ''));
                                InventorySerial::query()->create([
                                    'item_id' => $inventoryItem->id,
                                    'warehouse_id' => $inventoryItem->warehouse_id,
                                    'receipt_id' => $receipt->id,
                                    'receipt_item_id' => $receiptItem->id,
                                    'asset_tag' => $assetTag,
                                    'serial_number' => $serialNumber !== '' ? $serialNumber : null,
                                    'condition' => $serial['condition'],
                                    'status' => ItemStatus::Received,
                                    'notes' => $serial['notes'] ?? null,
                                ]);
                            }
                        }

                    }

                    $orderItem->update([
                        'quantity_received' => round((float) $orderItem->quantity_received + $qty, 2),
                    ]);
                }

                $refreshedItems = $locked->items()->get();
                $allReceived = $refreshedItems->every(fn (ProcurementOrderItem $i): bool => $i->remainingQuantity() <= 0.0);

                $locked->update([
                    'status' => $allReceived
                        ? PurchaseOrderStatus::Received->value
                        : PurchaseOrderStatus::PartiallyReceived->value,
                ]);

                return $receipt->fresh(['items.orderItem', 'receiver']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'items' => 'An Asset Tag is already registered, or this manufacturer Serial Number is already registered for the selected inventory item. Check the identification details and try again.',
            ]);
        }
    }

    public function stockInReceipt(
        ProcurementReceipt $receipt,
        User $actor,
        ?CarbonInterface $movedAt = null,
        ?string $notes = null,
    ): ProcurementReceipt {
        return DB::transaction(function () use ($receipt, $actor, $movedAt, $notes): ProcurementReceipt {
            $locked = ProcurementReceipt::query()
                ->with(['items.orderItem.inventoryItem', 'items.serials'])
                ->lockForUpdate()
                ->findOrFail($receipt->getKey());

            if ($locked->stocked_in_at !== null) {
                throw ValidationException::withMessages([
                    'grn_id' => "Goods Receipt {$locked->receipt_number} has already been stocked in.",
                ]);
            }

            $stockByItem = [];
            foreach ($locked->items as $receiptItem) {
                $inventoryItem = $receiptItem->orderItem?->inventoryItem;
                $quantity = (float) $receiptItem->quantity_received;
                if ($inventoryItem === null || $quantity <= 0) {
                    continue;
                }

                $serials = $receiptItem->serials;
                if ($inventoryItem->tracking_mode === 'serial_number') {
                    if (floor($quantity) !== $quantity || $serials->count() !== (int) $quantity
                        || $serials->contains(fn (InventorySerial $serial): bool => $serial->status !== ItemStatus::Received)) {
                        throw ValidationException::withMessages([
                            'grn_id' => "The serialized units for {$inventoryItem->code} are incomplete or have already been stocked in.",
                        ]);
                    }
                }

                $stockByItem[$inventoryItem->id] ??= [
                    'item' => $inventoryItem,
                    'quantity' => 0.0,
                    'line_count' => 0,
                    'serials' => [],
                ];
                $stockByItem[$inventoryItem->id]['quantity'] += $quantity;
                $stockByItem[$inventoryItem->id]['line_count']++;
                $stockByItem[$inventoryItem->id]['serials'] = array_merge(
                    $stockByItem[$inventoryItem->id]['serials'],
                    $serials->all(),
                );
            }

            if ($stockByItem === []) {
                throw ValidationException::withMessages([
                    'grn_id' => 'This GRN has no accepted inventory quantities to stock in.',
                ]);
            }

            foreach ($stockByItem as $stock) {
                $this->stockMovements->stockIn(
                    $stock['item'],
                    $stock['quantity'],
                    $actor,
                    $locked->receipt_number,
                    trim(implode(' ', array_filter([
                        "Accepted quantity aggregated from {$stock['line_count']} GRN line(s).",
                        $notes,
                    ]))),
                    $movedAt,
                    reason: 'Goods Receipt',
                );

                foreach ($stock['serials'] as $serial) {
                    $serial->status = match ($serial->condition) {
                        ItemCondition::Damaged => ItemStatus::Damaged,
                        ItemCondition::Poor => ItemStatus::UnderMaintenance,
                        default => ItemStatus::Available,
                    };
                    $serial->save();
                }
            }

            $locked->stocked_in_at = now();
            $locked->stocked_in_by_user_id = $actor->getKey();
            $locked->save();

            return $locked->fresh(['items.orderItem', 'items.serials', 'stockInUser']);
        });
    }

    private function nextAssetTag(InventoryItem $item): string
    {
        $namePrefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $item->name) ?? '');
        $namePrefix = str_pad(substr($namePrefix, 0, 3) ?: 'ITM', 3, 'X');

        return $this->ids->nextWithDefinition(
            "inventory_asset_tag_{$namePrefix}",
            ['prefix' => "AIT-{$namePrefix}", 'padding' => 6, 'yearly' => false],
        );
    }

    public function cancel(ProcurementOrder $order, string $reason, User $actor): ProcurementOrder
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => 'A cancellation reason is required.',
            ]);
        }

        return DB::transaction(function () use ($order, $trimmedReason, $actor): ProcurementOrder {
            $locked = ProcurementOrder::query()->lockForUpdate()->with('items')->findOrFail($order->id);

            if (! in_array($locked->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Issued], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Only draft or unreceived issued purchase orders can be cancelled.',
                ]);
            }

            $totalReceived = $locked->items->sum(fn (ProcurementOrderItem $i): float => (float) $i->quantity_received);
            if ($totalReceived > 0) {
                throw ValidationException::withMessages([
                    'order' => 'Purchase orders with recorded goods receipts cannot be cancelled.',
                ]);
            }

            $previousStatus = $locked->status->value;
            $locked->update([
                'status' => PurchaseOrderStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancel_reason' => $trimmedReason,
            ]);

            $this->audit->record(
                'procurement_order.cancelled',
                $locked,
                ['status' => $previousStatus],
                ['status' => PurchaseOrderStatus::Cancelled->value, 'cancel_reason' => $trimmedReason],
                null,
                $actor,
            );

            return $locked->fresh();
        });
    }

    /**
     * 3-Way Match conversion: create a Finance Draft Vendor Bill strictly for received quantities.
     */
    public function convertToVendorBill(ProcurementOrder $order, User $actor, ?string $billDate = null): FinanceBill
    {
        return DB::transaction(function () use ($order, $actor, $billDate): FinanceBill {
            $locked = ProcurementOrder::query()
                ->lockForUpdate()
                ->with(['items', 'vendor'])
                ->findOrFail($order->id);

            if (! $locked->isBillable()) {
                throw ValidationException::withMessages([
                    'order' => $locked->finance_bill_id !== null
                        ? 'This purchase order has already been converted to a vendor bill.'
                        : 'At least one goods/service receipt must be recorded before creating a vendor bill.',
                ]);
            }

            $billItems = $locked->items
                ->filter(fn (ProcurementOrderItem $item): bool => (float) $item->quantity_received > 0)
                ->map(fn (ProcurementOrderItem $item): array => [
                    'description' => $item->description,
                    'quantity' => (float) $item->quantity_received,
                    'unit_price' => (float) $item->unit_price,
                    'tax_rate_id' => $item->tax_rate_id,
                    'account_id' => $item->account_id ?? $locked->vendor?->default_expense_account_id,
                ])
                ->values()
                ->all();

            if ($billItems === []) {
                throw ValidationException::withMessages([
                    'order' => 'No received line items found to bill.',
                ]);
            }

            $resolvedBillDate = $billDate ?: now()->toDateString();
            $termsDays = max(0, (int) ($locked->vendor?->payment_terms_days ?? 30));
            $dueDate = CarbonImmutable::parse($resolvedBillDate)->addDays($termsDays)->toDateString();

            $bill = $this->bills->createDraft([
                'vendor_id' => $locked->vendor_id,
                'vendor_reference' => $locked->po_number,
                'cost_center_id' => $locked->cost_center_id,
                'project_id' => $locked->project_id,
                'bill_date' => $resolvedBillDate,
                'due_date' => $dueDate,
                'currency' => $locked->currency,
                'notes' => "3-way match from Purchase Order {$locked->po_number}".($locked->requisition_id ? " (PR #{$locked->requisition_id})" : ''),
                'items' => $billItems,
            ], $actor);

            $previousStatus = $locked->status->value;
            $locked->update([
                'finance_bill_id' => $bill->id,
                'status' => PurchaseOrderStatus::Billed->value,
            ]);

            $this->audit->record(
                'procurement_order.converted_to_bill',
                $locked,
                ['status' => $previousStatus, 'finance_bill_id' => null],
                ['status' => PurchaseOrderStatus::Billed->value, 'finance_bill_id' => $bill->id, 'bill_number' => $bill->bill_number],
                null,
                $actor,
            );

            return $bill;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItemsAndTotals(ProcurementOrder $order, array $items): void
    {
        $order->items()->delete();

        $taxRateIds = collect($items)->pluck('tax_rate_id')->filter()->map(fn ($id): int => (int) $id)->unique()->all();
        $taxRates = $taxRateIds !== []
            ? FinanceTaxRate::query()->whereIn('id', $taxRateIds)->get()->keyBy('id')
            : collect();

        $subtotal = 0.0;
        $taxTotal = 0.0;

        foreach (array_values($items) as $index => $row) {
            $qty = round((float) $row['quantity_ordered'], 2);
            $unitPrice = round((float) $row['unit_price'], 2);
            $lineSubtotal = round($qty * $unitPrice, 2);

            /** @var FinanceTaxRate|null $taxRate */
            $taxRate = ! empty($row['tax_rate_id']) ? $taxRates->get((int) $row['tax_rate_id']) : null;
            $ratePercent = $taxRate ? (float) $taxRate->rate : 0.0;
            $lineTax = $ratePercent > 0 ? round($lineSubtotal * ($ratePercent / 100), 2) : 0.0;
            $lineTotal = round($lineSubtotal + $lineTax, 2);

            ProcurementOrderItem::query()->create([
                'purchase_order_id' => $order->id,
                'requisition_item_id' => ! empty($row['requisition_item_id']) ? (int) $row['requisition_item_id'] : null,
                'inventory_item_id' => ! empty($row['inventory_item_id']) ? (int) $row['inventory_item_id'] : null,
                'description' => trim((string) $row['description']),
                'quantity_ordered' => $qty,
                'quantity_received' => 0,
                'unit_of_measure' => isset($row['unit_of_measure']) && trim((string) $row['unit_of_measure']) !== ''
                    ? trim((string) $row['unit_of_measure'])
                    : 'pcs',
                'unit_price' => $unitPrice,
                'tax_rate_id' => $taxRate?->id,
                'tax_rate_snapshot' => $ratePercent,
                'account_id' => ! empty($row['account_id']) ? (int) $row['account_id'] : null,
                'line_subtotal' => $lineSubtotal,
                'line_tax' => $lineTax,
                'line_total' => $lineTotal,
                'sort_order' => $index,
            ]);

            $subtotal = round($subtotal + $lineSubtotal, 2);
            $taxTotal = round($taxTotal + $lineTax, 2);
        }

        $order->update([
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'total' => round($subtotal + $taxTotal, 2),
        ]);
    }
}
