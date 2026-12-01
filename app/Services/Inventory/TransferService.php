<?php

namespace App\Services\Inventory;

use App\Enums\ItemStatus;
use App\Enums\TransferStatus;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\User;
use App\Services\IdSequenceService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Single-item inter-warehouse transfers.
 *
 * Dispatch removes stock from the source warehouse; receipt adds it to the
 * destination. Quantity-based products are split/merged by product key, while
 * individually tracked items simply move to the destination warehouse.
 */
class TransferService
{
    public function __construct(
        protected readonly StockMovementService $stockMovementService,
        protected readonly ItemCodeGenerator $itemCodeGenerator,
        protected readonly IdSequenceService $idSequenceService,
        protected readonly InventoryNotifier $notifier,
    ) {}

    /**
     * @param  array{from_warehouse_id?: int, to_warehouse_id: int, item_id: int, quantity: string|float, transfer_date?: string|null, notes?: string|null}  $attributes
     */
    public function create(User $actor, array $attributes): InventoryTransfer
    {
        return DB::transaction(function () use ($attributes): InventoryTransfer {
            $item = InventoryItem::query()->with('category')->findOrFail($attributes['item_id']);
            $toWarehouseId = (int) $attributes['to_warehouse_id'];
            $quantity = (string) $attributes['quantity'];

            if ($item->warehouse_id === $toWarehouseId) {
                throw new InvalidArgumentException('The source and destination warehouses must be different.');
            }

            if (bccomp($quantity, '0', 4) <= 0) {
                throw new InvalidArgumentException('The transfer quantity must be greater than zero.');
            }

            if ($item->isIndividuallyTracked() && bccomp($quantity, '1', 4) !== 0) {
                throw new InvalidArgumentException('Individually tracked items are transferred one unit at a time.');
            }

            if (bccomp($quantity, (string) $item->quantity, 4) > 0) {
                throw new InvalidArgumentException('The transfer quantity exceeds the stock on hand.');
            }

            return InventoryTransfer::create([
                'transfer_no' => $this->idSequenceService->next('inventory_transfer'),
                'from_warehouse_id' => $item->warehouse_id,
                'to_warehouse_id' => $toWarehouseId,
                'item_id' => $item->id,
                'quantity' => $quantity,
                'status' => TransferStatus::Draft,
                'transfer_date' => $attributes['transfer_date'] ?? now()->toDateString(),
                'notes' => $attributes['notes'] ?? null,
            ]);
        });
    }

    public function dispatch(InventoryTransfer $transfer, User $actor): InventoryTransfer
    {
        return DB::transaction(function () use ($transfer, $actor): InventoryTransfer {
            $locked = $this->lock($transfer);

            if (! $locked->isDraft()) {
                throw new InvalidArgumentException('Only draft transfers can be dispatched.');
            }

            $item = InventoryItem::query()->with('category')->findOrFail($locked->item_id);

            $this->stockMovementService->transferOut(
                $item,
                $locked->quantity,
                $actor,
                $locked->transfer_no,
                'Transfer dispatch to warehouse '.$locked->to_warehouse_id
            );

            $locked->status = TransferStatus::InTransit;
            $locked->dispatched_by = $actor->id;
            $locked->dispatched_at = now();
            $locked->save();

            $this->notifier->transferDispatched($locked);

            return $locked;
        });
    }

    public function receive(
        InventoryTransfer $transfer,
        User $actor,
        string|float|null $quantityReceived = null
    ): InventoryTransfer {
        return DB::transaction(function () use ($transfer, $actor, $quantityReceived): InventoryTransfer {
            $locked = $this->lock($transfer);

            if (! $locked->isInTransit()) {
                throw new InvalidArgumentException('Only in-transit transfers can be received.');
            }

            $quantity = $quantityReceived === null ? (string) $locked->quantity : (string) $quantityReceived;

            if (bccomp($quantity, '0', 4) < 0 || bccomp($quantity, (string) $locked->quantity, 4) > 0) {
                throw new InvalidArgumentException('The received quantity must be between zero and the dispatched quantity.');
            }

            $source = InventoryItem::query()->with('category')->findOrFail($locked->item_id);

            if ($source->isIndividuallyTracked()) {
                if (bccomp($quantity, '1', 4) !== 0) {
                    throw new InvalidArgumentException('An individually tracked item must be received in full.');
                }

                $source->warehouse_id = $locked->to_warehouse_id;
                $source->quantity = '0.0000';
                $source->save();

                $destination = $source;
            } else {
                $destination = $this->destinationItem($source, $locked->to_warehouse_id, $actor);
            }

            $this->stockMovementService->transferIn(
                $destination,
                $quantity,
                $actor,
                $locked->transfer_no,
                'Transfer receipt from warehouse '.$locked->from_warehouse_id
            );

            $locked->destination_item_id = $destination->id;
            $locked->quantity_received = $quantity;
            $locked->status = TransferStatus::Received;
            $locked->received_by = $actor->id;
            $locked->received_at = now();
            $locked->save();

            $this->notifier->transferReceived($locked);

            $shortQuantity = bcsub((string) $locked->quantity, $quantity, 4);

            if (bccomp($shortQuantity, '0', 4) > 0) {
                $this->notifier->transferDiscrepancy($locked, bcadd($shortQuantity, '0', 4));
            }

            return $locked;
        });
    }

    public function cancel(InventoryTransfer $transfer, User $actor): InventoryTransfer
    {
        return DB::transaction(function () use ($transfer): InventoryTransfer {
            $locked = $this->lock($transfer);

            if (! $locked->isDraft()) {
                throw new InvalidArgumentException('Only draft transfers can be cancelled.');
            }

            $locked->status = TransferStatus::Cancelled;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Find the destination warehouse row for the same product, or create it
     * with its own generated code.
     */
    private function destinationItem(InventoryItem $source, int $warehouseId, User $actor): InventoryItem
    {
        $existing = InventoryItem::query()
            ->where('product_key', $source->product_key)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            return $existing;
        }

        return InventoryItem::create([
            'product_key' => $source->product_key,
            'name' => $source->name,
            'description' => $source->description,
            'brand' => $source->brand,
            'category_id' => $source->category_id,
            'warehouse_id' => $warehouseId,
            'unit' => $source->unit,
            'quantity' => '0.0000',
            'reserved_quantity' => '0.0000',
            'reorder_level' => $source->reorder_level,
            'expiry_date' => $source->expiry_date,
            'item_status' => ItemStatus::Available,
            'created_by' => $actor->id,
        ]);
    }

    private function lock(InventoryTransfer $transfer): InventoryTransfer
    {
        return InventoryTransfer::query()
            ->whereKey($transfer->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }
}
