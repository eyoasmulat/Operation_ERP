<?php

namespace App\Policies;

use App\Models\AttendanceCorrectionRequest;
use App\Models\User;

/**
 * Correction requests follow the EMPLOYEE record the attendance belongs to, like the attendance itself.
 * Deciding needs attendance.manage over that employee, and never applies to your own attendance or your
 * own request.
 */
class AttendanceCorrectionRequestPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('attendance.view');
    }

    public function view(User $actor, AttendanceCorrectionRequest $request): bool
    {
        return $actor->can('attendance.view', $request->record->employee);
    }

    public function review(User $actor, AttendanceCorrectionRequest $request): bool
    {
        $employee = $request->record->employee;
        $owner = $employee?->user_id;

        return $request->isPending()
            && ($owner === null || (int) $owner !== (int) $actor->getKey())
            && (int) $request->requested_by !== (int) $actor->getKey()
            && $actor->can('attendance.manage', $employee);
    }

    public function cancel(User $actor, AttendanceCorrectionRequest $request): bool
    {
        return $request->isPending() && (int) $request->requested_by === (int) $actor->getKey();
    }
}
