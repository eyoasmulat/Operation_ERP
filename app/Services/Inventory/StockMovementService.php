<?php

namespace App\Services\Inventory;

use App\Enums\ItemStatus;
use App\Enums\MovementType;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\InventoryStockMovement;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only writer of inventory quantities.
 *
 * Every change locks the item row, applies decimal arithmetic, updates the
 * item balance and appends an immutable ledger row inside one transaction.
 */
class StockMovementService
{
    public const SCALE = 4;

    public function __construct(
        protected readonly IdSequenceService $idSequenceService,
        protected readonly InventoryNotifier $notifier,
    ) {}

    public function stockIn(
        InventoryItem $item,
        string|float $quantity,
        ?User $performer = null,
        ?string $reference = null,
        ?string $notes = null,
        ?CarbonInterface $movedAt = null,
        ?string $reason = null
    ): InventoryStockMovement {
        if ($item->tracking_mode === 'serial_number' && $reason !== 'Goods Receipt') {
            throw new InvalidArgumentException('Serial tracked stock must be added through a posted Goods Receipt Note.');
        }

        $qty = $this->absolute($quantity);

        if (bccomp($qty, '0', self::SCALE) <= 0) {
            throw new InvalidArgumentException('Stock-in quantity must be greater than zero.');
        }

        return $this->apply($item, MovementType::Receipt, $qty, $performer, $reference, $notes, $movedAt, '0', $reason ?? 'Stock In');
    }

    public function issue(
        InventoryItem $item,
        string|float $quantity,
        ?User $performer = null,
        ?string $reference = null,
        ?string $notes = null,
        ?CarbonInterface $movedAt = null,
        ?string $reason = null,
        ?int $serialId = null
    ): InventoryStockMovement {
        $qty = $this->absolute($quantity);

        if (bccomp($qty, '0', self::SCALE) <= 0) {
            throw new InvalidArgumentException('Issue quantity must be greater than zero.');
        }

        return $this->apply($item, MovementType::Issue, '-'.$qty, $performer, $reference, $notes, $movedAt, '0', $reason ?? 'Issue', $serialId);
    }

    public function stockOutSerial(
        InventoryItem $item,
        int $serialId,
        bool $isDisposal,
        ItemStatus $finalStatus,
        ?User $performer,
        ?string $reference,
        ?string $notes,
        ?CarbonInterface $movedAt,
        string $reason,
    ): InventoryStockMovement {
        if (! in_array($finalStatus, [ItemStatus::Assigned, ItemStatus::Damaged, ItemStatus::Retired, ItemStatus::Disposed], true)) {
            throw new InvalidArgumentException('The selected stock-out status is invalid.');
        }

        return DB::transaction(function () use ($item, $serialId, $isDisposal, $finalStatus, $performer, $reference, $notes, $movedAt, $reason): InventoryStockMovement {
            $lockedItem = $this->lockItem($item);
            if (! $lockedItem->isIndividuallyTracked()) {
                throw new InvalidArgumentException('Select an item that is tracked by asset tag.');
            }

            $serial = InventorySerial::query()->whereKey($serialId)->lockForUpdate()->firstOrFail();
            if ((int) $serial->item_id !== (int) $lockedItem->id
                || (int) $serial->warehouse_id !== (int) $lockedItem->warehouse_id
                || $serial->status !== ItemStatus::Available) {
                throw new InvalidArgumentException('The selected Asset Tag is no longer available for this item.');
            }

            $movement = $this->apply(
                $lockedItem,
                $isDisposal ? MovementType::Disposal : MovementType::Issue,
                '-1.0000',
                $performer,
                $reference,
                $notes,
                $movedAt,
                '0',
                $reason,
                $serial->id,
            );

            $serial->status = $finalStatus;
            $serial->save();

            return $movement;
        });
    }

    /**
     * Issue stock that was reserved by an approved material request, releasing
     * the reservation in the same atomic update.
     */
    public function issueReserved(
        InventoryItem $item,
        string|float $quantity,
        ?User $performer = null,
        ?string $reference = null,
        ?string $notes = null,
        ?CarbonInterface $movedAt = null,
        ?string $reason = null
    ): InventoryStockMovement {
        $qty = $this->absolute($quantity);

        if (bccomp($qty, '0', self::SCALE) <= 0) {
            throw new InvalidArgumentException('Issue quantity must be greater than zero.');
        }

        return $this->apply($item, MovementType::Issue, '-'.$qty, $performer, $reference, $notes, $movedAt, '-'.$qty, $reason ?? 'Material Request Issue');
    }

    public function transferOut(
        InventoryItem $item,
        string|float $quantity,
        ?User $performer = null,
        ?string $reference = null,
        ?string $notes = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        $qty = $this->absolute($quantity);

        return $this->apply(
            $item,
            MovementType::TransferOut,
            '-'.$qty,
            $performer,
            $reference,
            $notes ?? 'Inter-warehouse transfer dispatch',
            $movedAt,
            '0',
            'Transfer Dispatch'
        );
    }

    public function transferIn(
        InventoryItem $item,
        string|float $quantity,
        ?User $performer = null,
        ?string $reference = null,
        ?string $notes = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        $qty = $this->absolute($quantity);

        return $this->apply(
            $item,
            MovementType::TransferIn,
            $qty,
            $performer,
            $reference,
            $notes ?? 'Inter-warehouse transfer arrival',
            $movedAt,
            '0',
            'Transfer Arrival'
        );
    }

    public function adjust(
        InventoryItem $item,
        string|float $variance,
        ?User $performer = null,
        ?string $reference = null,
        ?string $notes = null,
        ?CarbonInterface $movedAt = null,
        ?string $reason = null
    ): InventoryStockMovement {
        $delta = $this->normalize($variance);

        if (bccomp($delta, '0', self::SCALE) === 0) {
            throw new InvalidArgumentException('Adjustment variance cannot be zero.');
        }

        $type = bccomp($delta, '0', self::SCALE) > 0
            ? MovementType::AdjustmentIn
            : MovementType::AdjustmentOut;

        return $this->apply($item, $type, $delta, $performer, $reference, $notes ?? 'Stock adjustment', $movedAt, '0', $reason ?? ($type === MovementType::AdjustmentIn ? 'Positive Adjustment' : 'Negative Adjustment'));
    }

    public function returnStock(
        InventoryItem $item,
        string|float $quantity,
        ?User $performer = null,
        ?string $reference = null,
        ?string $notes = null,
        ?CarbonInterface $movedAt = null
    ): InventoryStockMovement {
        $qty = $this->absolute($quantity);

        return $this->apply($item, MovementType::Return, $qty, $performer, $reference, $notes, $movedAt, '0', 'Return');
    }

    public function dispose(
        InventoryItem $item,
        string|float $quantity,
        ?User $performer = null,
        ?string $reference = null,
        ?string $notes = null,
        ?CarbonInterface $movedAt = null,
        ?int $serialId = null
    ): InventoryStockMovement {
        $qty = $this->absolute($quantity);

        return $this->apply($item, MovementType::Disposal, '-'.$qty, $performer, $reference, $notes, $movedAt, '0', 'Disposal', $serialId);
    }

    /**
     * Reserve quantity for an approved request without moving stock.
     */
    public function reserve(InventoryItem $item, string|float $quantity): void
    {
        $qty = $this->absolute($quantity);

        if (bccomp($qty, '0', self::SCALE) <= 0) {
            throw new InvalidArgumentException('Reservation quantity must be greater than zero.');
        }

        DB::transaction(function () use ($item, $qty): void {
            $locked = $this->lockItem($item);
            $available = bcsub((string) $locked->quantity, (string) $locked->reserved_quantity, self::SCALE);

            if (bccomp($qty, $available, self::SCALE) > 0 && ! $this->allowsNegativeStock($locked)) {
                throw $this->insufficient($locked, $qty, $available, 'reserve');
            }

            $locked->reserved_quantity = bcadd((string) $locked->reserved_quantity, $qty, self::SCALE);
            $locked->save();

            $item->setAttribute('reserved_quantity', $locked->reserved_quantity);
        });
    }

    /**
     * Release a reservation without moving stock.
     */
    public function release(InventoryItem $item, string|float $quantity): void
    {
        $qty = $this->absolute($quantity);

        DB::transaction(function () use ($item, $qty): void {
            $locked = $this->lockItem($item);
            $newReserved = bcsub((string) $locked->reserved_quantity, $qty, self::SCALE);

            $locked->reserved_quantity = bccomp($newReserved, '0', self::SCALE) < 0
                ? '0.0000'
                : $newReserved;
            $locked->save();

            $item->setAttribute('reserved_quantity', $locked->reserved_quantity);
        });
    }

    private function apply(
        InventoryItem $item,
        MovementType $type,
        string $quantity,
        ?User $performer,
        ?string $reference,
        ?string $notes,
        ?CarbonInterface $movedAt,
        string $reservationDelta = '0',
        ?string $reason = null,
        ?int $serialId = null
    ): InventoryStockMovement {
        return DB::transaction(function () use (
            $item,
            $type,
            $quantity,
            $performer,
            $reference,
            $notes,
            $movedAt,
            $reservationDelta,
            $reason,
            $serialId,
        ): InventoryStockMovement {
            $locked = $this->lockItem($item);
            $previousAvailable = bcsub((string) $locked->quantity, (string) $locked->reserved_quantity, self::SCALE);

            $newQuantity = bcadd((string) $locked->quantity, $quantity, self::SCALE);
            $newReserved = bcadd((string) $locked->reserved_quantity, $reservationDelta, self::SCALE);

            if (bccomp($newReserved, '0', self::SCALE) < 0) {
                $newReserved = '0.0000';
            }

            if (! $this->allowsNegativeStock($locked)) {
                if (bccomp($newQuantity, '0', self::SCALE) < 0) {
                    throw $this->insufficient($locked, ltrim($quantity, '-'), (string) $locked->quantity, $type->value);
                }

                if (bccomp($newQuantity, $newReserved, self::SCALE) < 0) {
                    throw new InsufficientStockException(
                        message: "Cannot reduce [{$locked->code}] below its reserved quantity of {$newReserved}.",
                        itemSku: $locked->code,
                        warehouseCode: $locked->warehouse?->code,
                        requestedQty: ltrim($quantity, '-'),
                        availableQty: (string) $locked->quantity
                    );
                }
            }

            $locked->quantity = $newQuantity;
            $locked->reserved_quantity = $newReserved;
            $locked->save();

            $movement = InventoryStockMovement::create([
                'movement_no' => $this->generateMovementNumber($movedAt),
                'item_id' => $locked->id,
                'serial_id' => $serialId,
                'warehouse_id' => $locked->warehouse_id,
                'type' => $type,
                'reason' => $reason,
                'quantity' => $quantity,
                'balance_after' => $newQuantity,
                'reference' => $reference,
                'notes' => $notes,
                'performed_by' => $performer?->id,
                'moved_at' => $movedAt ?? now(),
            ]);

            $item->setAttribute('quantity', $newQuantity);
            $item->setAttribute('reserved_quantity', $newReserved);

            $newAvailable = bcsub($newQuantity, $newReserved, self::SCALE);

            if (! $type->isInbound()
                && bccomp($previousAvailable, '0', self::SCALE) > 0
                && bccomp($newAvailable, '0', self::SCALE) <= 0) {
                $this->notifier->stockOut($item, $movement);
            }

            return $movement;
        });
    }

    private function lockItem(InventoryItem $item): InventoryItem
    {
        return InventoryItem::query()
            ->with('warehouse')
            ->whereKey($item->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function allowsNegativeStock(InventoryItem $item): bool
    {
        return (bool) $item->warehouse?->allow_negative_stock;
    }

    private function absolute(string|float $quantity): string
    {
        $value = $this->normalize($quantity);

        if (str_starts_with($value, '-')) {
            $value = substr($value, 1);
        }

        return bcadd($value, '0', self::SCALE);
    }

    /**
     * Normalise a quantity to a plain decimal string so bcmath never receives
     * scientific notation.
     */
    private function normalize(string|float $quantity): string
    {
        if (is_float($quantity)) {
            $quantity = rtrim(rtrim(number_format($quantity, self::SCALE, '.', ''), '0'), '.');

            if ($quantity === '' || $quantity === '-') {
                $quantity = '0';
            }
        }

        $value = trim((string) $quantity);

        if ($value === '' || ! is_numeric($value)) {
            throw new InvalidArgumentException('Quantity must be a valid number.');
        }

        return $value;
    }

    private function insufficient(
        InventoryItem $item,
        string $requested,
        string $available,
        string $action
    ): InsufficientStockException {
        return new InsufficientStockException(
            message: "Cannot {$action} {$requested} units of [{$item->code}] from [{$item->warehouse?->code}]. Available: {$available}.",
            itemSku: $item->code,
            warehouseCode: $item->warehouse?->code,
            requestedQty: $requested,
            availableQty: $available
        );
    }

    private function generateMovementNumber(?CarbonInterface $date = null): string
    {
        try {
            return $this->idSequenceService->next('inventory_movement', $date);
        } catch (\Throwable $e) {
            logger()->error('Failed to generate movement number from sequence service', [
                'error' => $e->getMessage(),
                'date' => $date?->toDateString(),
            ]);

            return 'MOV-'.($date ?? now())->format('Y').'-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
    }
}
