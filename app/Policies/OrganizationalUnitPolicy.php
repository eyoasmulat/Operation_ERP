<?php

namespace App\Policies;

use App\Authorization\UnitLeadScope;
use App\Models\OrganizationalUnit;
use App\Models\User;

class OrganizationalUnitPolicy
{
    public function __construct(private readonly UnitLeadScope $leadScope) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('organizational_units.view')
            || $actor->can('own_organizational_units.view');
    }

    public function view(User $actor, OrganizationalUnit $unit): bool
    {
        if ($actor->can('organizational_units.view')) {
            return true;
        }

        return $actor->can('own_organizational_units.view')
            && $this->leadScope->isInLedSubtree($actor, $unit);
    }

    public function create(User $actor): bool
    {
        return $actor->can('organizational_units.create')
            || (
                $actor->can('own_organizational_units.create')
                && $this->leadScope->hasLeadScope($actor)
            );
    }

    public function update(User $actor, OrganizationalUnit $unit): bool
    {
        if ($actor->can('organizational_units.update')) {
            return $this->leadScope->canManageUnit($actor, $unit);
        }

        return $actor->can('own_organizational_units.update')
            && $this->leadScope->hasLeadScope($actor)
            && $this->leadScope->canManageUnit($actor, $unit);
    }

    public function deactivate(User $actor, OrganizationalUnit $unit): bool
    {
        return $actor->can('organizational_units.deactivate')
            && $this->leadScope->canManageUnit($actor, $unit);
    }

    public function assignRoles(User $actor, OrganizationalUnit $unit): bool
    {
        return $this->leadScope->canAssignRoles($actor, $unit);
    }
}
