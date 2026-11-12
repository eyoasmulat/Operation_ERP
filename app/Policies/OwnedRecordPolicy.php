<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Base policy for user-owned records.
 *
 * Enforces ownership access with role and permission escalation for administrators
 * and CRM/system managers.
 */
abstract class OwnedRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $record): bool
    {
        return $this->owns($user, $record) || $this->hasWiderAccess($user, 'view', $record);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->owns($user, $record) || $this->hasWiderAccess($user, 'update', $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->owns($user, $record) || $this->hasWiderAccess($user, 'delete', $record);
    }

    protected function owns(User $user, Model $record): bool
    {
        $userId = (int) $user->getKey();

        foreach (['owner_id', 'owner_user_id', 'user_id', 'created_by'] as $attribute) {
            $value = $record->getAttribute($attribute);
            if ($value !== null && (int) $value === $userId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Widen view, update, and delete access for authorized managers and administrators.
     */
    protected function hasWiderAccess(User $user, string $action, Model $record): bool
    {
        if ($user->hasRole(['Company Administrator', 'Super Admin'])) {
            return true;
        }

        if ($user->can('crm_settings.manage') || $user->can('crm.manage-all') || $user->can('system_settings.update')) {
            return true;
        }

        $module = $this->permissionModule($record);
        if ($module !== null && $user->can("{$module}.{$action}")) {
            return true;
        }

        return false;
    }

    /**
     * Permission module prefix for entity-specific overrides, if any.
     */
    protected function permissionModule(Model $record): ?string
    {
        return null;
    }
}
