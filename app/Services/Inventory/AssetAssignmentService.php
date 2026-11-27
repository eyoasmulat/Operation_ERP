<?php

namespace App\Services\Inventory;

use App\Models\EmployeeProfile;
use App\Models\InventoryAsset;
use App\Models\InventoryAssetAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * AssetAssignmentService
 *
 * Manages asset assignments to employees with business rule enforcement.
 */
class AssetAssignmentService
{
    public function __construct(
        protected readonly AssetLifecycleService $lifecycleService
    ) {
    }

    /**
     * Assign an asset to an employee.
     */
    public function assignToEmployee(
        InventoryAsset $asset,
        EmployeeProfile $employee,
        User $assignedBy,
        ?\DateTime $expectedReturnAt = null,
        ?User $approvedBy = null,
        ?string $notes = null
    ): InventoryAssetAssignment {
        // Validate asset can be assigned
        if (!$asset->canBeAssigned()) {
            throw new InvalidArgumentException(
                "Asset [{$asset->asset_tag}] cannot be assigned. Current status: {$asset->status->value}. " .
                "Only 'available' or 'received' assets can be assigned."
            );
        }

        // Check if asset is already assigned
        if ($asset->currentAssignment()->exists()) {
            throw new InvalidArgumentException(
                "Asset [{$asset->asset_tag}] is already assigned. It must be returned before reassignment."
            );
        }

        return DB::transaction(function () use ($asset, $employee, $assignedBy, $expectedReturnAt, $approvedBy, $notes) {
            // Create assignment record
            $assignment = InventoryAssetAssignment::create([
                'asset_id' => $asset->id,
                'employee_id' => $employee->id,
                'department_id' => $employee->organizational_unit_id,
                'assigned_at' => now(),
                'expected_return_at' => $expectedReturnAt,
                'approved_by' => $approvedBy?->id,
                'issued_by' => $assignedBy->id,
                'notes' => $notes,
            ]);

            // Transition asset to Assigned status
            $this->lifecycleService->markAssigned(
                $asset,
                $assignedBy,
                "Assigned to {$employee->name}"
            );

            return $assignment->fresh(['asset', 'employee', 'approver', 'issuer']);
        });
    }

    /**
     * Return an asset from an employee.
     */
    public function returnFromEmployee(
        InventoryAssetAssignment $assignment,
        User $receivedBy,
        string $returnCondition,
        ?string $returnNotes = null
    ): InventoryAssetAssignment {
        // Validate assignment is active
        if (!$assignment->isActive()) {
            throw new InvalidArgumentException(
                "Assignment #{$assignment->id} is already returned."
            );
        }

        return DB::transaction(function () use ($assignment, $receivedBy, $returnCondition, $returnNotes) {
            // Update assignment record
            $assignment->update([
                'returned_at' => now(),
                'return_condition' => $returnCondition,
                'received_by' => $receivedBy->id,
                'return_notes' => $returnNotes,
            ]);

            $asset = $assignment->asset;

            // Transition asset based on return condition
            if ($returnCondition === 'good' || $returnCondition === 'fair') {
                $this->lifecycleService->markReturned(
                    $asset,
                    $receivedBy,
                    "Returned from {$assignment->employee?->full_name} in {$returnCondition} condition"
                );
            } elseif ($returnCondition === 'damaged') {
                $this->lifecycleService->markDamaged(
                    $asset,
                    $receivedBy,
                    "Returned damaged from {$assignment->employee?->full_name}"
                );
            } elseif ($returnCondition === 'unusable') {
                // Mark as damaged first, then retire
                $this->lifecycleService->markDamaged(
                    $asset,
                    $receivedBy,
                    "Returned unusable from {$assignment->employee?->full_name}"
                );
            }

            return $assignment->fresh(['asset', 'employee', 'receiver']);
        });
    }

    /**
     * Get all active assignments for an employee.
     */
    public function getEmployeeAssignments(EmployeeProfile $employee): Collection
    {
        return InventoryAssetAssignment::with(['asset.item', 'issuer'])
            ->where('employee_id', $employee->id)
            ->whereNull('returned_at')
            ->get();
    }

    /**
     * Get all overdue assignments.
     */
    public function getOverdueAssignments(): Collection
    {
        return InventoryAssetAssignment::with(['asset', 'employee', 'issuer'])
            ->whereNull('returned_at')
            ->whereNotNull('expected_return_at')
            ->where('expected_return_at', '<', now())
            ->get();
    }

    /**
     * Check if an employee has any unreturned assets (for offboarding clearance).
     */
    public function employeeHasUnreturnedAssets(EmployeeProfile $employee): bool
    {
        return InventoryAssetAssignment::where('employee_id', $employee->id)
            ->whereNull('returned_at')
            ->exists();
    }

    /**
     * Get all assets held by an employee (for HR integration).
     */
    public function getEmployeeAssetsList(EmployeeProfile $employee): Collection
    {
        return InventoryAsset::whereHas('currentAssignment', function ($query) use ($employee) {
            $query->where('employee_id', $employee->id);
        })->with(['item', 'currentAssignment'])->get();
    }
}
