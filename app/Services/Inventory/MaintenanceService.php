<?php

namespace App\Services\Inventory;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use App\Enums\MaintenanceStatus;
use App\Enums\MaintenanceType;
use App\Models\InventoryItem;
use App\Models\InventoryMaintenance;
use App\Models\User;
use App\Services\IdSequenceService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Maintenance workflow: reported -> pending -> in progress -> completed, or
 * cancelled.
 *
 * Starting maintenance sets the item to Under Maintenance and blocks
 * assignment; completion returns it to Available (or Retired).
 */
class MaintenanceService
{
    public function __construct(
        protected readonly IdSequenceService $idSequenceService,
        protected readonly InventoryNotifier $notifier,
    ) {}

    /**
     * @param  array{type?: string|null, issue: string, reported_at?: string|null, technician?: string|null, technician_email?: string|null, estimated_cost?: string|float|null, notes?: string|null}  $attributes
     */
    public function create(InventoryItem $item, array $attributes, User $actor): InventoryMaintenance
    {
        return DB::transaction(function () use ($item, $attributes, $actor): InventoryMaintenance {
            $locked = InventoryItem::query()
                ->with('category')
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isIndividuallyTracked()) {
                throw new InvalidArgumentException('Maintenance records only apply to individually managed items.');
            }

            if ($locked->item_status === ItemStatus::Assigned) {
                throw new InvalidArgumentException('Return the item before recording maintenance.');
            }

            if (in_array($locked->item_status, [ItemStatus::Disposed, ItemStatus::Retired], true)) {
                throw new InvalidArgumentException('Disposed or retired items cannot receive maintenance.');
            }

            $type = $attributes['type'] ?? MaintenanceType::Corrective;
            $type = $type instanceof MaintenanceType ? $type : MaintenanceType::from((string) $type);

            $maintenance = InventoryMaintenance::create([
                'maintenance_no' => $this->idSequenceService->next('inventory_maintenance'),
                'item_id' => $locked->id,
                'type' => $type,
                'issue' => $attributes['issue'],
                'reported_at' => $attributes['reported_at'] ?? now(),
                'reported_by' => $actor->id,
                'technician' => $attributes['technician'] ?? null,
                'technician_email' => $attributes['technician_email'] ?? null,
                'estimated_cost' => $attributes['estimated_cost'] ?? null,
                'status' => MaintenanceStatus::Reported,
                'notes' => $attributes['notes'] ?? null,
            ]);

            $this->notifier->maintenanceRequested($maintenance);

            return $maintenance;
        });
    }

    public function start(InventoryMaintenance $maintenance, User $actor): InventoryMaintenance
    {
        return DB::transaction(function () use ($maintenance): InventoryMaintenance {
            $locked = $this->lock($maintenance);

            if (! in_array($locked->status, [MaintenanceStatus::Reported, MaintenanceStatus::Pending], true)) {
                throw new InvalidArgumentException('Only reported or pending maintenance can be started.');
            }

            $item = InventoryItem::query()
                ->whereKey($locked->item_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($item->item_status === ItemStatus::Assigned) {
                throw new InvalidArgumentException('Return the item before starting maintenance.');
            }

            $locked->status = MaintenanceStatus::InProgress;
            $locked->started_at = now();
            $locked->save();

            $item->item_status = ItemStatus::UnderMaintenance;
            $item->save();

            return $locked;
        });
    }

    /**
     * @param  array{work_performed?: string|null, condition?: string|null, retire?: bool}  $attributes
     */
    public function complete(InventoryMaintenance $maintenance, User $actor, array $attributes = []): InventoryMaintenance
    {
        return DB::transaction(function () use ($maintenance, $attributes): InventoryMaintenance {
            $locked = $this->lock($maintenance);

            if (! in_array($locked->status, [MaintenanceStatus::Reported, MaintenanceStatus::Pending, MaintenanceStatus::InProgress], true)) {
                throw new InvalidArgumentException('Only open maintenance can be completed.');
            }

            $locked->status = MaintenanceStatus::Completed;
            $locked->completed_at = now();
            $locked->work_performed = $attributes['work_performed'] ?? $locked->work_performed;
            $locked->save();

            $item = InventoryItem::query()
                ->whereKey($locked->item_id)
                ->lockForUpdate()
                ->firstOrFail();

            $condition = $attributes['condition'] ?? $item->condition?->value ?? ItemCondition::Good->value;
            $item->condition = $condition instanceof ItemCondition ? $condition : ItemCondition::from((string) $condition);
            $item->item_status = ($attributes['retire'] ?? false)
                ? ItemStatus::Retired
                : ItemStatus::Available;
            $item->save();

            $this->notifier->maintenanceCompleted($locked);

            return $locked;
        });
    }

    public function cancel(InventoryMaintenance $maintenance, User $actor): InventoryMaintenance
    {
        return DB::transaction(function () use ($maintenance): InventoryMaintenance {
            $locked = $this->lock($maintenance);

            if (! $locked->status->isOpen()) {
                throw new InvalidArgumentException('Only open maintenance can be cancelled.');
            }

            $locked->status = MaintenanceStatus::Cancelled;
            $locked->save();

            $item = InventoryItem::query()
                ->whereKey($locked->item_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($item->item_status === ItemStatus::UnderMaintenance) {
                $item->item_status = ItemStatus::Available;
                $item->save();
            }

            return $locked;
        });
    }

    private function lock(InventoryMaintenance $maintenance): InventoryMaintenance
    {
        return InventoryMaintenance::query()
            ->whereKey($maintenance->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }
}
