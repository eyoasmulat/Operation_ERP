<?php

namespace App\Services\Crm;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;

final class CrmUnitResolver
{
    /**
     * Resolve the primary active OrganizationalUnit ID for a single user.
     */
    public function resolveForUser(?int $userId): ?int
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }

        $profile = EmployeeProfile::query()
            ->where('user_id', $userId)
            ->first(['id', 'organizational_unit_id']);

        if ($profile === null) {
            return null;
        }

        $membershipUnitId = OrganizationalMembership::query()
            ->where('employee_profile_id', $profile->id)
            ->whereNull('ended_at')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->value('organizational_unit_id');

        if ($membershipUnitId !== null) {
            return (int) $membershipUnitId;
        }

        return $profile->organizational_unit_id !== null
            ? (int) $profile->organizational_unit_id
            : null;
    }

    /**
     * Resolve the owning team/unit ID in priority order: assignee -> owner -> actor.
     */
    public function resolve(?int $assigneeId, ?int $ownerId = null, ?int $actorId = null): ?int
    {
        foreach ([$assigneeId, $ownerId, $actorId] as $candidate) {
            $unitId = $this->resolveForUser($candidate);
            if ($unitId !== null) {
                return $unitId;
            }
        }

        return null;
    }
}
