<?php

namespace App\Services\Inventory;

use App\Enums\MovementType;
use App\Enums\SerialStatus;
use App\Enums\TrackingType;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventorySerial;
use App\Models\InventoryStockLevel;
use App\Models\InventoryStockMovement;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockMovementService
{
    public function __construct(
        protected readonly CostingService $costingService,
        protected readonly IdSequenceService $idSequenceService
    ) {}

    public function recordReceipt(
        InventoryItem $item,
        InventoryWarehouse $warehouse,
        string|float $quantity,
        string|float $unitCost,
        User $performer,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null,
        ?InventorySerial $serial = null,
        ?Model $reference = null,
        ?string $reason = null,
        ?User $approver = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        $qty = (string) abs((float) $quantity);

        if (bccomp($qty, '0', CostingService::PRECISION) <= 0) {
            throw new InvalidArgumentException('Receipt quantity must be greater than zero.');
        }

        $cost = (string) max(0, (float) $unitCost);

        return $this->executeMovement(
            item: $item,
            warehouse: $warehouse,
            type: MovementType::Receipt,
            quantity: $qty,
            unitCost: $cost,
            performer: $performer,
            location: $location,
            batch: $batch,
            serial: $serial,
            reference: $reference,
            reason: $reason,
            approver: $approver,
            movedAt: $movedAt
        );
    }

    public function recordIssue(
        InventoryItem $item,
        InventoryWarehouse $warehouse,
        string|float $quantity,
        User $performer,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null,
        ?InventorySerial $serial = null,
        ?Model $reference = null,
        ?int $projectId = null,
        ?int $ticketId = null,
        ?string $reason = null,
        ?User $approver = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        $qty = (string) -abs((float) $quantity);

        if (bccomp($qty, '0', CostingService::PRECISION) >= 0) {
            throw new InvalidArgumentException('Issue quantity must be greater than zero.');
        }

        return $this->executeMovement(
            item: $item,
            warehouse: $warehouse,
            type: MovementType::Issue,
            quantity: $qty,
            unitCost: null,
            performer: $performer,
            location: $location,
            batch: $batch,
            serial: $serial,
            reference: $reference,
            projectId: $projectId,
            ticketId: $ticketId,
            reason: $reason,
            approver: $approver,
            movedAt: $movedAt
        );
    }

    public function recordTransferOut(
        InventoryItem $item,
        InventoryWarehouse $sourceWarehouse,
        string|float $quantity,
        User $performer,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null,
        ?Model $reference = null,
        ?string $reason = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        $qty = (string) -abs((float) $quantity);

        return $this->executeMovement(
            item: $item,
            warehouse: $sourceWarehouse,
            type: MovementType::TransferOut,
            quantity: $qty,
            unitCost: null,
            performer: $performer,
            location: $location,
            batch: $batch,
            reference: $reference,
            reason: $reason ?? 'Inter-warehouse transfer dispatch',
            movedAt: $movedAt
        );
    }

    public function recordTransferIn(
        InventoryItem $item,
        InventoryWarehouse $destWarehouse,
        string|float $quantity,
        string|float $unitCost,
        User $performer,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null,
        ?Model $reference = null,
        ?string $reason = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        $qty = (string) abs((float) $quantity);

        return $this->executeMovement(
            item: $item,
            warehouse: $destWarehouse,
            type: MovementType::TransferIn,
            quantity: $qty,
            unitCost: (string) $unitCost,
            performer: $performer,
            location: $location,
            batch: $batch,
            reference: $reference,
            reason: $reason ?? 'Inter-warehouse transfer arrival',
            movedAt: $movedAt
        );
    }

    public function recordAdjustment(
        InventoryItem $item,
        InventoryWarehouse $warehouse,
        string|float $varianceQty,
        User $performer,
        ?string $unitCost = null,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null,
        ?Model $reference = null,
        ?string $reason = null,
        ?User $approver = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        $variance = (float) $varianceQty;
        if ($variance === 0.0) {
            throw new InvalidArgumentException('Adjustment variance cannot be zero.');
        }

        $type = $variance > 0 ? MovementType::AdjustmentIn : MovementType::AdjustmentOut;
        $qty = (string) $variance;

        return $this->executeMovement(
            item: $item,
            warehouse: $warehouse,
            type: $type,
            quantity: $qty,
            unitCost: $unitCost,
            performer: $performer,
            location: $location,
            batch: $batch,
            reference: $reference,
            reason: $reason ?? 'Physical stocktake count adjustment',
            approver: $approver,
            movedAt: $movedAt
        );
    }

    public function reserveStock(
        InventoryItem $item,
        InventoryWarehouse $warehouse,
        string|float $quantity,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null
    ): void {
        DB::transaction(function () use ($item, $warehouse, $quantity, $location, $batch) {
            $stockLevel = $this->getOrCreateStockLevel($item, $warehouse, $location, $batch, lock: true);

            $available = bcsub(
                (string) $stockLevel->quantity_on_hand,
                (string) $stockLevel->quantity_reserved,
                CostingService::PRECISION
            );

            $reqQty = (string) abs((float) $quantity);

            if (bccomp($reqQty, $available, CostingService::PRECISION) > 0 && ! $warehouse->allow_negative_stock) {
                throw new InsufficientStockException(
                    message: "Cannot reserve {$reqQty} units of [{$item->sku}]. Available: {$available}.",
                    itemSku: $item->sku,
                    warehouseCode: $warehouse->code,
                    requestedQty: $reqQty,
                    availableQty: $available
                );
            }

            $stockLevel->quantity_reserved = bcadd(
                (string) $stockLevel->quantity_reserved,
                $reqQty,
                CostingService::PRECISION
            );
            $stockLevel->save();
        });
    }

    public function releaseReservation(
        InventoryItem $item,
        InventoryWarehouse $warehouse,
        string|float $quantity,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null
    ): void {
        DB::transaction(function () use ($item, $warehouse, $quantity, $location, $batch) {
            $stockLevel = $this->getOrCreateStockLevel($item, $warehouse, $location, $batch, lock: true);

            $relQty = (string) abs((float) $quantity);
            $newReserved = bcsub((string) $stockLevel->quantity_reserved, $relQty, CostingService::PRECISION);

            $stockLevel->quantity_reserved = (string) max(0, (float) $newReserved);
            $stockLevel->save();
        });
    }

    protected function executeMovement(
        InventoryItem $item,
        InventoryWarehouse $warehouse,
        MovementType $type,
        string $quantity,
        ?string $unitCost,
        User $performer,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null,
        ?InventorySerial $serial = null,
        ?Model $reference = null,
        ?int $projectId = null,
        ?int $ticketId = null,
        ?string $reason = null,
        ?User $approver = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        return DB::transaction(function () use (
            $item,
            $warehouse,
            $type,
            $quantity,
            $unitCost,
            $performer,
            $location,
            $batch,
            $serial,
            $reference,
            $projectId,
            $ticketId,
            $reason,
            $approver,
            $movedAt
        ): InventoryStockMovement {
            $stockLevel = $this->getOrCreateStockLevel($item, $warehouse, $location, $batch, lock: true);

            $currentOnHand = (string) $stockLevel->quantity_on_hand;
            $currentReserved = (string) $stockLevel->quantity_reserved;
            $currentAvgCost = (string) $stockLevel->average_cost;

            $isOutbound = bccomp($quantity, '0', CostingService::PRECISION) < 0;

            if ($isOutbound) {
                $available = bcsub($currentOnHand, $currentReserved, CostingService::PRECISION);
                $absRequired = (string) abs((float) $quantity);

                if (bccomp($absRequired, $available, CostingService::PRECISION) > 0 && ! $warehouse->allow_negative_stock) {
                    throw new InsufficientStockException(
                        message: "Cannot issue {$absRequired} units of [{$item->sku}] from [{$warehouse->code}]. Available: {$available}.",
                        itemSku: $item->sku,
                        warehouseCode: $warehouse->code,
                        requestedQty: $absRequired,
                        availableQty: $available
                    );
                }
            }

            $appliedUnitCost = $unitCost !== null
                ? (string) max(0, (float) $unitCost)
                : $currentAvgCost;

            if ($type === MovementType::Receipt || $type === MovementType::TransferIn || ($type === MovementType::AdjustmentIn && $unitCost !== null)) {
                $newAvgCost = $this->costingService->calculateNewAverageCost(
                    existingQty: $currentOnHand,
                    existingAvgCost: $currentAvgCost,
                    receivedQty: $quantity,
                    receivedUnitCost: $appliedUnitCost
                );
            } else {
                $newAvgCost = $currentAvgCost;
            }

            $newOnHand = bcadd($currentOnHand, $quantity, CostingService::PRECISION);
            $stockLevel->quantity_on_hand = $newOnHand;
            $stockLevel->average_cost = $newAvgCost;
            $stockLevel->save();

            if ($item->tracking_type === TrackingType::Serial && $serial) {
                if ($isOutbound) {
                    $serial->status = SerialStatus::Issued;
                    $serial->warehouse_id = null;
                } else {
                    $serial->status = SerialStatus::InStock;
                    $serial->warehouse_id = $warehouse->id;
                }
                $serial->save();
            }

            $movementNo = $this->generateMovementNumber($movedAt);

            return InventoryStockMovement::create([
                'movement_no' => $movementNo,
                'item_id' => $item->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location?->id,
                'batch_id' => $batch?->id,
                'serial_id' => $serial?->id,
                'type' => $type,
                'quantity' => $quantity,
                'unit_cost' => $appliedUnitCost,
                'balance_after' => $newOnHand,
                'average_cost_after' => $newAvgCost,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'project_id' => $projectId,
                'ticket_id' => $ticketId,
                'performed_by' => $performer->id,
                'approved_by' => $approver?->id,
                'reason' => $reason,
                'moved_at' => $movedAt ?? now(),
            ]);
        });
    }

    protected function getOrCreateStockLevel(
        InventoryItem $item,
        InventoryWarehouse $warehouse,
        ?InventoryLocation $location = null,
        ?InventoryBatch $batch = null,
        bool $lock = false
    ): InventoryStockLevel {
        $query = InventoryStockLevel::query()
            ->where('item_id', $item->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('location_id', $location?->id)
            ->where('batch_id', $batch?->id);

        if ($lock) {
            $query->lockForUpdate();
        }

        $stockLevel = $query->first();

        if (! $stockLevel) {
            $stockLevel = InventoryStockLevel::create([
                'item_id' => $item->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location?->id,
                'batch_id' => $batch?->id,
                'quantity_on_hand' => '0.0000',
                'quantity_reserved' => '0.0000',
                'average_cost' => '0.0000',
            ]);

            if ($lock) {
                $stockLevel = InventoryStockLevel::query()
                    ->where('id', $stockLevel->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
        }

        return $stockLevel;
    }

    protected function generateMovementNumber(?CarbonInterface $date = null): string
    {
        try {
            return $this->idSequenceService->next('inventory_movement', $date);
        } catch (\Throwable) {
            return 'MOV-' . ($date ?? now())->format('Y') . '-' . str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
    }
}
