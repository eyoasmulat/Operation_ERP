<?php

namespace App\Policies;

use App\Models\OrganizationalUnit;
use App\Models\User;

class OrganizationalUnitPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('organizational_units.view');
    }

    public function view(User $actor, OrganizationalUnit $unit): bool
    {
        return $actor->can('organizational_units.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('organizational_units.create');
    }

    public function update(User $actor, OrganizationalUnit $unit): bool
    {
        return $actor->can('organizational_units.update');
    }

    public function deactivate(User $actor, OrganizationalUnit $unit): bool
    {
        return $actor->can('organizational_units.deactivate');
    }
}
