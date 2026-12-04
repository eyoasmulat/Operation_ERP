<?php

namespace App\Authorization;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\User;
use InvalidArgumentException;

final class UnitLeadScope
{
    /**
     * Units whose lead position is assigned to the user's employee profile.
     *
     * @return list<int>
     */
    public function ledUnitIds(User $user): array
    {
        $employeeProfileId = EmployeeProfile::query()
            ->where('user_id', $user->getKey())
            ->value('id');

        if ($employeeProfileId === null) {
            return [];
        }

        return OrganizationalUnit::query()
            ->where('lead_employee_profile_id', $employeeProfileId)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function isInLedSubtree(User $user, OrganizationalUnit $unit): bool
    {
        $ledUnitIds = $this->ledUnitIds($user);

        if ($ledUnitIds === []) {
            return false;
        }

        return array_intersect(
            OrganizationalUnit::expandWithAncestors([(int) $unit->getKey()]),
            $ledUnitIds,
        ) !== [];
    }

    public function hasLeadScope(User $user): bool
    {
        return $this->ledUnitIds($user) !== [];
    }

    public function isLedUnit(User $user, OrganizationalUnit $unit): bool
    {
        return in_array((int) $unit->getKey(), $this->ledUnitIds($user), true);
    }

    public function canManageUnit(User $user, OrganizationalUnit $unit): bool
    {
        if ($user->can('organizational_units.update')) {
            return true;
        }

        if (! $this->hasLeadScope($user)) {
            return ! $user->can('own_organizational_units.update');
        }

        return $this->isInLedSubtree($user, $unit)
            && (! $user->can('own_organizational_units.update') || ! $this->isLedUnit($user, $unit));
    }

    public function assertCanManageUnit(User $user, OrganizationalUnit $unit): void
    {
        if (! $this->canManageUnit($user, $unit)) {
            throw new InvalidArgumentException('You can only manage units in your led hierarchy.');
        }
    }

    public function assertCanCreateUnder(User $user, int|string|null $parentId): void
    {
        if (! $this->canCreateUnder($user, $parentId)) {
            throw new InvalidArgumentException('You can only create units under a unit in your led hierarchy.');
        }
    }

    public function assertEmployeeStaysWithinScope(
        User $actor,
        EmployeeProfile $employee,
        OrganizationalUnit $additionalUnit,
    ): void {
        if (! $this->hasLeadScope($actor)) {
            return;
        }

        $unitIds = OrganizationalMembership::query()
            ->where('employee_profile_id', $employee->getKey())
            ->whereNull('ended_at')
            ->pluck('organizational_unit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($employee->organizational_unit_id !== null) {
            $unitIds[] = (int) $employee->organizational_unit_id;
        }

        $unitIds[] = (int) $additionalUnit->getKey();

        $units = OrganizationalUnit::query()
            ->whereIn('id', array_unique($unitIds))
            ->get();

        if ($units->count() !== count(array_unique($unitIds))) {
            throw new InvalidArgumentException('This person belongs to a unit outside your led hierarchy.');
        }

        foreach ($units as $unit) {
            if (! $this->isInLedSubtree($actor, $unit)) {
                throw new InvalidArgumentException('This person belongs to a unit outside your led hierarchy.');
            }
        }
    }

    public function canCreateUnder(User $user, int|string|null $parentId): bool
    {
        if ($user->can('organizational_units.create')) {
            return true;
        }

        if (! $this->hasLeadScope($user)) {
            return ! $user->can('own_organizational_units.create');
        }

        $parent = $parentId === null || $parentId === ''
            ? null
            : OrganizationalUnit::query()->find($parentId);

        return $parent !== null && $this->isInLedSubtree($user, $parent);
    }

    /**
     * Lock the relevant hierarchy rows before rechecking lead scope in a transaction.
     *
     * @param  list<int|string>  $unitIds
     */
    public function lockScope(User $user, array $unitIds = []): void
    {
        $ids = [
            ...$this->ledUnitIds($user),
            ...OrganizationalUnit::expandWithAncestors(array_map('intval', $unitIds)),
        ];
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids !== []) {
            OrganizationalUnit::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
        }
    }

    /**
     * All units visible through the lead position, or null for the existing unrestricted path.
     *
     * @return list<int>|null
     */
    public function visibleUnitIds(User $user): ?array
    {
        $ledUnitIds = $this->ledUnitIds($user);

        return $ledUnitIds === []
            ? null
            : OrganizationalUnit::expandWithDescendants($ledUnitIds);
    }

    /**
     * Units a user may view in the organizational structure.
     *
     * @return list<int>|null Null means unrestricted; an empty list means no visible units.
     */
    public function viewableUnitIds(User $user): ?array
    {
        if ($user->can('organizational_units.view')) {
            return null;
        }

        if (! $user->can('own_organizational_units.view')) {
            return [];
        }

        return OrganizationalUnit::expandWithDescendants($this->ledUnitIds($user));
    }

    public function canAssignRoles(User $user, ?OrganizationalUnit $unit = null): bool
    {
        if ($user->can('roles.assign')) {
            return true;
        }

        if (! $user->can('own_roles.assign') || ! $this->hasLeadScope($user)) {
            return false;
        }

        return $unit === null || $this->isInLedSubtree($user, $unit);
    }
}
