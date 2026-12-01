<?php

namespace App\Services\Inventory;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use App\Models\InventoryAssignment;
use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Assign and return individually managed items.
 *
 * At most one active assignment per item is enforced by the unique
 * inventory_assignments.active_item_id column.
 */
class AssignmentService
{
    public function __construct(protected readonly InventoryNotifier $notifier) {}

    /**
     * @param  array{warehouse_id?: int|null, employee_id?: int|null, assigned_at?: string|null, expected_return_at?: string|null, condition_before?: string|null, notes?: string|null}  $attributes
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

            if ($warehouseId !== null && (int) $locked->warehouse_id !== (int) $warehouseId) {
                throw new InvalidArgumentException('The selected item does not belong to the selected warehouse.');
            }

            if (! $locked->isIndividuallyTracked()) {
                throw new InvalidArgumentException('Only individually managed items can be assigned.');
            }

            if ($locked->item_status !== ItemStatus::Available) {
                throw new InvalidArgumentException("The item [{$locked->code}] is not available for assignment.");
            }

            if ($locked->activeAssignment()->exists()) {
                throw new InvalidArgumentException("The item [{$locked->code}] already has an active assignment.");
            }

            $assignment = InventoryAssignment::create([
                'item_id' => $locked->id,
                'employee_id' => $attributes['employee_id'] ?? null,
                'issued_by' => $actor->id,
                'assigned_at' => $attributes['assigned_at'] ?? now(),
                'expected_return_at' => $attributes['expected_return_at'] ?? null,
                'condition_before' => $attributes['condition_before'] ?? $locked->condition?->value,
                'notes' => $attributes['notes'] ?? null,
            ]);

            $locked->item_status = ItemStatus::Assigned;
            $locked->save();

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

            $item->condition = $condition;
            $item->item_status = $condition === ItemCondition::Damaged
                ? ItemStatus::Damaged
                : ItemStatus::Available;
            $item->save();

            $this->notifier->assetReturned($locked);

            return $locked;
        });
    }
}
