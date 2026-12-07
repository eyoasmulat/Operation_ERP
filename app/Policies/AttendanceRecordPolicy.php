<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;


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

    /**
     * Adding records for others requires attendance.manage.
     * Access to the target employee is checked separately.
     */
    public function create(User $actor): bool
    {
        return $actor->can('attendance.manage');
    }
    
    /**
     * Directly correcting a record:
     * inside the manager's access scope, and never their own record.
     */
    public function update(User $actor, AttendanceRecord $record): bool
    {
        $owner = $record->employee?->user_id;

        return ($owner === null || (int) $owner !== (int) $actor->getKey())
            && $actor->can('attendance.manage', $record->employee);
    }

    /**
     * Employees may request corrections for their own records.
     * Managers may request corrections for employees within their access scope.
     */
    public function requestCorrection(User $actor, AttendanceRecord $record): bool
    {
        $employee = $record->employee;

        if ($employee === null || $employee->trashed()) {
            return false;
        }

        $isOwnRecord = $employee->user_id !== null
            && (int) $employee->user_id === (int) $actor->getKey()
            && $actor->can('attendance.record');

        $canManageEmployee = $actor->can('attendance.manage', $employee);

        return $isOwnRecord || $canManageEmployee;
    }
}
