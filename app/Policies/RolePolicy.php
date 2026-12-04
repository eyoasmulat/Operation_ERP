<?php

namespace App\Policies;

use App\Authorization\UnitLeadScope;
use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function __construct(private readonly UnitLeadScope $leadScope) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('roles.view');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->can('roles.view')
            && $this->canManageRoleScope($actor, $role);
    }

    public function create(User $actor): bool
    {
        return $actor->can('roles.create');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->can('roles.update')
            && $this->canManageRoleScope($actor, $role);
    }

    public function managePermissions(User $actor, Role $role): bool
    {
        return $actor->can('roles.manage_permissions')
            && $this->canManageRoleScope($actor, $role);
    }

    public function assign(User $actor, Role $role): bool
    {
        return $actor->can('roles.assign')
            && $this->canManageRoleScope($actor, $role);
    }

    private function canManageRoleScope(User $actor, Role $role): bool
    {
        if (! $this->leadScope->hasLeadScope($actor)) {
            return true;
        }

        $unit = $role->organizationalUnit;

        return $unit !== null && $this->leadScope->isInLedSubtree($actor, $unit);
    }
}
