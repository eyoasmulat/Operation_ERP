<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('roles.view');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->can('roles.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('roles.create');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->can('roles.update');
    }

    public function managePermissions(User $actor, Role $role): bool
    {
        return $actor->can('roles.manage_permissions');
    }

    public function assign(User $actor, Role $role): bool
    {
        return $actor->can('roles.assign');
    }
}
