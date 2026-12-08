<?php

namespace App\Services\Inventory;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use App\Models\InventoryAssignment;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Assign and return individually or quantity tracked inventory.
 *
 * Assignment transactions lock the inventory item before checking or moving stock.
 */
class AssignmentService
{
    public function __construct(
        protected readonly InventoryNotifier $notifier,
        protected readonly StockMovementService $stockMovements,
    ) {}

    /**
     * @param  array{warehouse_id?: int|null, employee_id?: int|null, assigned_at?: string|null, expected_return_at?: string|null, condition_before?: string|null, notes?: string|null, inventory_serial_id?: int|null, quantity_assigned?: string|int|float|null}  $attributes
     */
    public function assign(InventoryItem $item, array $attributes, User $actor): InventoryAssignment
    {
        return DB::transaction(function () use ($item, $attributes, $actor): InventoryAssignment {
            $locked = InventoryItem::query()
                ->with('category')
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $warehouseId = $attributes['warehouse_id'] ?? null;
            $serialId = $attributes['inventory_serial_id'] ?? null;

            if ($warehouseId !== null && (int) $locked->warehouse_id !== (int) $warehouseId) {
                throw new InvalidArgumentException('The selected item does not belong to the selected warehouse.');
            }

            $isQuantityBased = $locked->isQuantityBased();
            $quantityAssigned = '1.0000';

            if ($isQuantityBased) {
                $requestedQuantity = trim((string) ($attributes['quantity_assigned'] ?? ''));
                if (! preg_match('/^\d+(?:\.\d{1,4})?$/', $requestedQuantity) || (float) $requestedQuantity <= 0) {
                    throw new InvalidArgumentException('Enter a quantity greater than zero to assign.');
                }

                $quantityAssigned = bcadd($requestedQuantity, '0', StockMovementService::SCALE);
                $availableQuantity = $locked->availableQuantity();
                if (bccomp($quantityAssigned, $availableQuantity, StockMovementService::SCALE) > 0) {
                    throw new InvalidArgumentException("Only {$availableQuantity} units of [{$locked->code}] are available to assign.");
                }

                if ($serialId !== null) {
                    throw new InvalidArgumentException('Quantity tracked items cannot be assigned by serialized unit.');
                }
            }

            $serial = null;
            if ($serialId !== null) {
                $serial = InventorySerial::query()->whereKey($serialId)->lockForUpdate()->firstOrFail();
                if ((int) $serial->item_id !== (int) $locked->id
                    || ($warehouseId !== null && (int) $serial->warehouse_id !== (int) $warehouseId)
                    || $serial->status !== ItemStatus::Available) {
                    throw new InvalidArgumentException('The selected serialized unit is no longer available in this warehouse.');
                }
            } elseif ($locked->tracking_mode === 'serial_number'
                && ($locked->serials()->exists() || (float) $locked->quantity <= 0)) {
                throw new InvalidArgumentException('Select an available serialized unit to assign.');
            }

            if (! $isQuantityBased && $locked->item_status !== ItemStatus::Available) {
                throw new InvalidArgumentException("The item [{$locked->code}] is not available for assignment.");
            }

            if (! $isQuantityBased && $serial === null && $locked->activeAssignment()->exists()) {
                throw new InvalidArgumentException("The item [{$locked->code}] already has an active assignment.");
            }

            $assignment = InventoryAssignment::create([
                'item_id' => $locked->id,
                'inventory_serial_id' => $serial?->id,
                'quantity_assigned' => $quantityAssigned,
                'employee_id' => $attributes['employee_id'] ?? null,
                'issued_by' => $actor->id,
                'assigned_at' => $attributes['assigned_at'] ?? now(),
                'expected_return_at' => $attributes['expected_return_at'] ?? null,
                'condition_before' => $attributes['condition_before'] ?? $locked->condition?->value,
                'notes' => $attributes['notes'] ?? null,
            ]);

            if ($serial !== null) {
                $serial->status = ItemStatus::Assigned;
                $serial->save();
            } elseif ($isQuantityBased) {
                $this->stockMovements->issue(
                    $locked,
                    $quantityAssigned,
                    $actor,
                    "Assignment #{$assignment->id}",
                    reason: 'Assignment',
                );
            } else {
                $locked->item_status = ItemStatus::Assigned;
                $locked->save();
            }

            $this->notifier->assetAssigned($assignment);

            return $assignment;
        });
    }

    /**
     * @param  array{condition_after?: string|null, returned_at?: string|null, return_notes?: string|null}  $attributes
     */
    public function returnItem(InventoryAssignment $assignment, array $attributes, User $actor): InventoryAssignment
    {
        return DB::transaction(function () use ($assignment, $attributes, $actor): InventoryAssignment {
            $locked = InventoryAssignment::query()
                ->whereKey($assignment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isActive()) {
                throw new InvalidArgumentException('This assignment has already been returned.');
            }

            $condition = $attributes['condition_after'] ?? ItemCondition::Good;
            $condition = $condition instanceof ItemCondition ? $condition : ItemCondition::from((string) $condition);

            $locked->returned_at = $attributes['returned_at'] ?? now();
            $locked->condition_after = $condition;
            $locked->return_notes = $attributes['return_notes'] ?? null;
            $locked->received_by = $actor->id;
            $locked->save();

            $item = InventoryItem::query()
                ->whereKey($locked->item_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($item->isQuantityBased()) {
                $this->stockMovements->returnStock(
                    $item,
                    (string) $locked->quantity_assigned,
                    $actor,
                    "Assignment #{$locked->id}",
                    $locked->return_notes,
                    $locked->returned_at,
                );
            } elseif ($locked->inventory_serial_id !== null) {
                $serial = InventorySerial::query()->whereKey($locked->inventory_serial_id)->lockForUpdate()->firstOrFail();
                $serial->condition = $condition;
                $serial->status = match ($condition) {
                    ItemCondition::Damaged => ItemStatus::Damaged,
                    ItemCondition::Poor => ItemStatus::UnderMaintenance,
                    default => ItemStatus::Available,
                };
                $serial->save();
            } else {
                $item->condition = $condition;
                $item->item_status = $condition === ItemCondition::Damaged
                    ? ItemStatus::Damaged
                    : ItemStatus::Available;
                $item->save();
            }

            $this->notifier->assetReturned($locked);

            return $locked;
        });
    }
}
