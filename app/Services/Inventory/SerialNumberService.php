<?php

namespace App\Services\Inventory;

use App\Enums\SerialStatus;
use App\Models\InventorySerial;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * SerialNumberService
 *
 * Manages the lifecycle and holder assignments of individually tracked serialized units.
 */
class SerialNumberService
{
    /**
     * Assigns an in-stock serial unit to a holder (User, Employee, Project, or Department).
     */
    public function assignTo(InventorySerial $serial, Model $holder, User $performer): InventorySerial
    {
        if ($serial->status === SerialStatus::Disposed) {
            throw new InvalidArgumentException("Cannot assign serial [{$serial->serial_no}] because it is disposed.");
        }

        $serial->status = SerialStatus::Assigned;
        $serial->current_holder_type = $holder->getMorphClass();
        $serial->current_holder_id = $holder->getKey();
        $serial->save();

        return $serial;
    }

    /**
     * Returns an assigned or issued unit back to a warehouse.
     */
    public function returnToStock(InventorySerial $serial, int $warehouseId, User $performer): InventorySerial
    {
        $serial->status = SerialStatus::InStock;
        $serial->warehouse_id = $warehouseId;
        $serial->current_holder_type = null;
        $serial->current_holder_id = null;
        $serial->save();

        return $serial;
    }

    /**
     * Marks a serial unit as disposed or written off.
     */
    public function markDisposed(InventorySerial $serial, string $reason, User $performer): InventorySerial
    {
        $serial->status = SerialStatus::Disposed;
        $serial->warehouse_id = null;
        $serial->current_holder_type = null;
        $serial->current_holder_id = null;
        $serial->save();

        return $serial;
    }
}
