<?php

namespace App\Services\Inventory;

use App\Enums\AssetStatus;
use App\Models\InventoryAsset;
use App\Models\InventoryAssetStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * AssetLifecycleService
 *
 * Manages asset status transitions and enforces business rules
 * according to the allowed state machine in section 5.2 of the requirements.
 */
class AssetLifecycleService
{
    /**
     * Allowed status transitions per the requirements document.
     */
    private const ALLOWED_TRANSITIONS = [
        AssetStatus::Received->value => [
            AssetStatus::Available->value,
        ],
        AssetStatus::Available->value => [
            AssetStatus::Assigned->value,
            AssetStatus::UnderMaintenance->value,
            AssetStatus::Lost->value,
            AssetStatus::Damaged->value,
            AssetStatus::Retired->value,
        ],
        AssetStatus::Assigned->value => [
            AssetStatus::Available->value, // After return
            AssetStatus::Lost->value,
            AssetStatus::Damaged->value,
        ],
        AssetStatus::UnderMaintenance->value => [
            AssetStatus::Available->value,
            AssetStatus::Damaged->value,
            AssetStatus::Retired->value,
        ],
        AssetStatus::Damaged->value => [
            AssetStatus::UnderMaintenance->value,
            AssetStatus::Retired->value,
        ],
        AssetStatus::Lost->value => [
            AssetStatus::Available->value, // If found
            AssetStatus::Retired->value,
        ],
        AssetStatus::Retired->value => [
            AssetStatus::Disposed->value,
        ],
        AssetStatus::Disposed->value => [], // Final state
    ];

    /**
     * Transition asset to a new status with validation and history recording.
     */
    public function transitionTo(
        InventoryAsset $asset,
        AssetStatus $newStatus,
        User $changedBy,
        ?string $reason = null
    ): InventoryAsset {
        $currentStatus = $asset->status;

        // Validate transition is allowed
        if (! $this->isTransitionAllowed($currentStatus, $newStatus)) {
            throw new InvalidArgumentException(
                "Cannot transition asset [{$asset->asset_tag}] from {$currentStatus->value} to {$newStatus->value}. ".
                'This transition is not allowed by the asset lifecycle rules.'
            );
        }

        return DB::transaction(function () use ($asset, $currentStatus, $newStatus, $changedBy, $reason) {
            // Record status history
            InventoryAssetStatusHistory::create([
                'asset_id' => $asset->id,
                'from_status' => $currentStatus->value,
                'to_status' => $newStatus->value,
                'changed_by' => $changedBy->id,
                'reason' => $reason,
                'changed_at' => now(),
            ]);

            // Update asset status
            $asset->update(['status' => $newStatus]);

            return $asset->fresh(['statusHistory', 'currentAssignment']);
        });
    }

    /**
     * Mark asset as received (from goods receipt).
     */
    public function markReceived(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        // New assets start as Received, but we may need to record this explicitly
        if ($asset->status !== AssetStatus::Received) {
            return $this->transitionTo($asset, AssetStatus::Received, $user, $reason ?? 'Asset received from supplier');
        }

        return $asset;
    }

    /**
     * Make asset available for assignment.
     */
    public function makeAvailable(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        return $this->transitionTo($asset, AssetStatus::Available, $user, $reason ?? 'Asset inspected and ready for use');
    }

    /**
     * Mark asset as assigned (called from assignment workflow).
     */
    public function markAssigned(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        return $this->transitionTo($asset, AssetStatus::Assigned, $user, $reason ?? 'Asset assigned to employee');
    }

    /**
     * Return asset to available after assignment return.
     */
    public function markReturned(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        // Can return to Available from Assigned
        if ($asset->status === AssetStatus::Assigned) {
            return $this->transitionTo($asset, AssetStatus::Available, $user, $reason ?? 'Asset returned from assignment');
        }

        throw new InvalidArgumentException("Only assigned assets can be returned. Current status: {$asset->status->value}");
    }

    /**
     * Send asset for maintenance.
     */
    public function sendToMaintenance(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        return $this->transitionTo($asset, AssetStatus::UnderMaintenance, $user, $reason ?? 'Asset sent for maintenance');
    }

    /**
     * Return asset from maintenance to available.
     */
    public function returnFromMaintenance(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        if ($asset->status !== AssetStatus::UnderMaintenance) {
            throw new InvalidArgumentException('Only assets under maintenance can be returned to service.');
        }

        return $this->transitionTo($asset, AssetStatus::Available, $user, $reason ?? 'Maintenance completed, asset ready for use');
    }

    /**
     * Mark asset as lost.
     */
    public function markLost(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        return $this->transitionTo($asset, AssetStatus::Lost, $user, $reason ?? 'Asset reported lost');
    }

    /**
     * Mark asset as damaged.
     */
    public function markDamaged(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        return $this->transitionTo($asset, AssetStatus::Damaged, $user, $reason ?? 'Asset damaged');
    }

    /**
     * Retire asset (before disposal).
     */
    public function retire(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        return $this->transitionTo($asset, AssetStatus::Retired, $user, $reason ?? 'Asset retired from active use');
    }

    /**
     * Mark asset as disposed (final state).
     */
    public function markDisposed(InventoryAsset $asset, User $user, ?string $reason = null): InventoryAsset
    {
        if ($asset->status !== AssetStatus::Retired) {
            throw new InvalidArgumentException('Only retired assets can be disposed. Asset must be retired first.');
        }

        return $this->transitionTo($asset, AssetStatus::Disposed, $user, $reason ?? 'Asset formally disposed');
    }

    /**
     * Check if a status transition is allowed.
     */
    public function isTransitionAllowed(AssetStatus $from, AssetStatus $to): bool
    {
        $allowedNextStates = self::ALLOWED_TRANSITIONS[$from->value] ?? [];

        return in_array($to->value, $allowedNextStates, true);
    }

    /**
     * Get all allowed next states for an asset's current status.
     */
    public function getAllowedNextStates(InventoryAsset $asset): array
    {
        $currentStatus = $asset->status->value;
        $allowedValues = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];

        return array_map(fn ($value) => AssetStatus::from($value), $allowedValues);
    }
}
