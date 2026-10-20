<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

/**
 * Attendance access follows the EMPLOYEE record the attendance belongs to.
 */
class AttendanceRecordPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('attendance.view');
    }

    public function view(User $actor, AttendanceRecord $record): bool
    {
        return $actor->can('attendance.view', $record->employee);
    }

    /** Adding records for others: the person needs attendance.manage somewhere (the target is checked per employee). */
    public function create(User $actor): bool
    {
        return $actor->can('attendance.manage');
    }

    /** Correcting a record: inside your reach, and never your own. */
    public function update(User $actor, AttendanceRecord $record): bool
    {
        $owner = $record->employee?->user_id;

        return ($owner === null || (int) $owner !== (int) $actor->getKey())
            && $actor->can('attendance.manage', $record->employee);
    }

    /** Asking for a correction: only to your own record, and only if you may clock in and out yourself. */
    public function requestCorrection(User $actor, AttendanceRecord $record): bool
    {
        $employee = $record->employee;

        return $employee !== null
            && ! $employee->trashed()
            && $employee->user_id !== null
            && (int) $employee->user_id === (int) $actor->getKey()
            && $actor->can('attendance.record');
    }
}
