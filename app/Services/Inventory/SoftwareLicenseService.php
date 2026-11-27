<?php

namespace App\Services\Inventory;

use App\Models\Employee;
use App\Models\InventoryAsset;
use App\Models\InventorySoftwareLicense;
use App\Models\InventorySoftwareLicenseAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * SoftwareLicenseService
 *
 * Manages software license seat allocation with business rule enforcement.
 */
class SoftwareLicenseService
{
    /**
     * Assign a license seat to an employee or asset.
     */
    public function assignSeat(
        InventorySoftwareLicense $license,
        User $assignedBy,
        ?Employee $employee = null,
        ?InventoryAsset $asset = null,
        ?string $notes = null
    ): InventorySoftwareLicenseAssignment {
        // Validate at least one assignee is provided
        if (! $employee && ! $asset) {
            throw new InvalidArgumentException('License must be assigned to either an employee or an asset.');
        }

        // Check if license is active
        if (! $license->isActive()) {
            throw new InvalidArgumentException(
                "License [{$license->name}] is not active. Current status: {$license->status}"
            );
        }

        // Check if seats are available
        if (! $license->hasAvailableSeats()) {
            throw new InvalidArgumentException(
                "No available seats for license [{$license->name}]. ".
                "Purchased: {$license->purchased_seats}, Assigned: {$license->assigned_seats}"
            );
        }

        // Check for duplicate assignment
        if ($employee) {
            $existing = $license->activeAssignments()
                ->where('employee_id', $employee->id)
                ->exists();

            if ($existing) {
                throw new InvalidArgumentException(
                    "Employee [{$employee->name}] already has an active assignment for license [{$license->name}]."
                );
            }
        }

        if ($asset) {
            $existing = $license->activeAssignments()
                ->where('asset_id', $asset->id)
                ->exists();

            if ($existing) {
                throw new InvalidArgumentException(
                    "Asset [{$asset->asset_tag}] already has an active assignment for license [{$license->name}]."
                );
            }
        }

        return DB::transaction(function () use ($license, $employee, $asset, $assignedBy, $notes) {
            $assignment = InventorySoftwareLicenseAssignment::create([
                'license_id' => $license->id,
                'employee_id' => $employee?->id,
                'asset_id' => $asset?->id,
                'assigned_at' => now(),
                'assigned_by' => $assignedBy->id,
                'notes' => $notes,
            ]);

            return $assignment->fresh(['license', 'employee', 'asset', 'assigner']);
        });
    }

    /**
     * Revoke a license seat assignment.
     */
    public function revokeSeat(
        InventorySoftwareLicenseAssignment $assignment,
        User $revokedBy,
        ?string $notes = null
    ): InventorySoftwareLicenseAssignment {
        // Validate assignment is active
        if (! $assignment->isActive()) {
            throw new InvalidArgumentException('Assignment is already revoked.');
        }

        $assignment->update([
            'revoked_at' => now(),
            'revoked_by' => $revokedBy->id,
            'notes' => $notes ? ($assignment->notes."\nRevocation: ".$notes) : $assignment->notes,
        ]);

        return $assignment->fresh(['license', 'employee', 'asset', 'revoker']);
    }

    /**
     * Get all licenses assigned to an employee.
     */
    public function getEmployeeLicenses(Employee $employee): Collection
    {
        return InventorySoftwareLicenseAssignment::with(['license', 'assigner'])
            ->where('employee_id', $employee->id)
            ->whereNull('revoked_at')
            ->get();
    }

    /**
     * Get all licenses assigned to an asset.
     */
    public function getAssetLicenses(InventoryAsset $asset): Collection
    {
        return InventorySoftwareLicenseAssignment::with(['license', 'assigner'])
            ->where('asset_id', $asset->id)
            ->whereNull('revoked_at')
            ->get();
    }

    /**
     * Get licenses that are expiring soon.
     */
    public function getExpiringSoon(int $days = 30): Collection
    {
        return InventorySoftwareLicense::where('status', 'active')
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [now(), now()->addDays($days)])
            ->withCount('activeAssignments')
            ->get();
    }

    /**
     * Get expired licenses that are still active.
     */
    public function getExpired(): Collection
    {
        return InventorySoftwareLicense::where('status', 'active')
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<', now())
            ->withCount('activeAssignments')
            ->get();
    }

    /**
     * Get licenses with no available seats.
     */
    public function getFullyAllocated(): Collection
    {
        return InventorySoftwareLicense::where('status', 'active')
            ->withCount('activeAssignments')
            ->get()
            ->filter(fn ($license) => ! $license->hasAvailableSeats());
    }

    /**
     * Revoke all license assignments for an employee (for offboarding).
     */
    public function revokeAllEmployeeLicenses(Employee $employee, User $revokedBy): int
    {
        $assignments = InventorySoftwareLicenseAssignment::where('employee_id', $employee->id)
            ->whereNull('revoked_at')
            ->get();

        $count = 0;
        foreach ($assignments as $assignment) {
            $this->revokeSeat($assignment, $revokedBy, 'Employee offboarding');
            $count++;
        }

        return $count;
    }
}
