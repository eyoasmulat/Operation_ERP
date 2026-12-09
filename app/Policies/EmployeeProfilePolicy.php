<?php

namespace App\Policies;

use App\Models\EmployeeProfile;
use App\Models\User;

class EmployeeProfilePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('employees.view')
            || $actor->can('own_employees.view');
    }

    public function view(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.view', $profile);
    }

    public function viewSensitive(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.view_sensitive', $profile);
    }

    public function create(User $actor): bool
    {
        return $actor->can('employees.create');
    }

    public function update(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.update', $profile);
    }

    public function delete(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.delete', $profile);
    }

    public function export(User $actor): bool
    {
        return $actor->can('employees.export');
    }

    public function restore(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.delete', $profile);
    }

    public function updateSensitive(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.update_sensitive', $profile);
    }

    public function onboard(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.onboard', $profile);
    }

    public function offboard(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.offboard', $profile);
    }

    public function viewDepartureReason(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.view_departure_reason', $profile);
    }

    public function manageTraining(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.manage_training', $profile);
    }

    public function viewDocuments(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.view_documents', $profile);
    }

    public function manageDocuments(User $actor, EmployeeProfile $profile): bool
    {
        return $actor->can('employees.manage_documents', $profile);
    }
}
