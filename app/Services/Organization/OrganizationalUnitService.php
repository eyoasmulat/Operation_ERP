<?php

namespace App\Services\Organization;

use App\Authorization\LastAdministratorGuard;
use App\Authorization\UnitLeadScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\RecordsAccessChanges;
use App\Services\Access\RoleService;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class OrganizationalUnitService
{
    use RecordsAccessChanges;

    public function __construct(
        private readonly LastAdministratorGuard $guard,
        private readonly SettingsService $settings,
        private readonly UnitLeadScope $leadScope,
        private readonly RoleService $roles,
    ) {}

    /**
     * @param  array{name: string, code?: ?string, type?: ?string, parent_id?: int|string|null, starts_on?: ?string, ends_on?: ?string, lead_employee_profile_id?: int|string|null}  $data
     */
    public function create(array $data, ?User $actor = null): OrganizationalUnit
    {
        $this->assertParentIsValid(null, $data['parent_id'] ?? null);
        $this->assertWindowIsValid($data['starts_on'] ?? null, $data['ends_on'] ?? null);

        return DB::transaction(function () use ($data, $actor): OrganizationalUnit {
            if ($actor !== null) {
                $this->leadScope->lockScope($actor, array_filter([(int) ($data['parent_id'] ?? 0)]));
                $this->leadScope->assertCanCreateUnder($actor, $data['parent_id'] ?? null);
            }

            $this->assertParentIsValid(null, $data['parent_id'] ?? null);

            $unit = OrganizationalUnit::create([
                'name' => $data['name'],
                'code' => $data['code'] ?? null,
                'type' => $data['type'] ?? 'department',
                'parent_id' => $data['parent_id'] ?? null,
                'starts_on' => $this->blankToNull($data['starts_on'] ?? null),
                'ends_on' => $this->blankToNull($data['ends_on'] ?? null),
                'lead_employee_profile_id' => $this->blankToNull($data['lead_employee_profile_id'] ?? null),
                'is_active' => true,
            ]);

            if ($unit->lead_employee_profile_id !== null) {
                $this->ensureLeadMembership($unit, (int) $unit->lead_employee_profile_id, $actor);
            }

            $this->record('unit.created', $actor, $unit, [
                'parent_id' => $unit->parent_id,
            ]);

            return $unit;
        });
    }

    /**
     * @param  array{name?: string, code?: ?string, type?: ?string, parent_id?: int|string|null, starts_on?: ?string, ends_on?: ?string, lead_employee_profile_id?: int|string|null}  $data
     */
    public function update(OrganizationalUnit $unit, array $data, ?User $actor = null): OrganizationalUnit
    {
        if (array_key_exists('parent_id', $data)) {
            $this->assertParentIsValid($unit, $data['parent_id']);
        }

        $this->assertWindowIsValid(
            array_key_exists('starts_on', $data) ? $data['starts_on'] : $unit->plainDateValue('starts_on'),
            array_key_exists('ends_on', $data) ? $data['ends_on'] : $unit->plainDateValue('ends_on'),
        );

        return $this->guard->protect(function () use ($unit, $data, $actor): OrganizationalUnit {
            if ($actor !== null) {
                $this->leadScope->lockScope($actor, [
                    (int) $unit->getKey(),
                    ...array_filter([(int) ($data['parent_id'] ?? 0)]),
                ]);
            }

            $unit = OrganizationalUnit::query()
                ->lockForUpdate()
                ->findOrFail($unit->getKey());

            if ($actor !== null) {
                $this->leadScope->assertCanManageUnit($actor, $unit);

                if (array_key_exists('parent_id', $data)) {
                    $this->leadScope->assertCanCreateUnder($actor, $data['parent_id']);
                }
            }

            if (array_key_exists('parent_id', $data)) {
                $this->assertParentIsValid($unit, $data['parent_id']);
            }

            $fields = Arr::only($data, [
                'name',
                'code',
                'type',
                'parent_id',
                'starts_on',
                'ends_on',
                'lead_employee_profile_id',
            ]);

            foreach (['starts_on', 'ends_on', 'lead_employee_profile_id'] as $nullable) {
                if (array_key_exists($nullable, $fields)) {
                    $fields[$nullable] = $this->blankToNull($fields[$nullable]);
                }
            }

            $unit->fill($fields);

            $parentChanged = $unit->isDirty('parent_id');
            $leadChanged = $unit->isDirty('lead_employee_profile_id');

            $unit->save();

            if ($unit->lead_employee_profile_id !== null) {
                $this->ensureLeadMembership($unit, (int) $unit->lead_employee_profile_id, $actor);
            }

            $this->record(
                $parentChanged ? 'unit.moved' : 'unit.updated',
                $actor,
                $unit,
                ['parent_id' => $unit->parent_id],
            );

            if ($leadChanged) {
                $this->record('unit.lead_changed', $actor, $unit, [
                    'lead_employee_profile_id' => $unit->lead_employee_profile_id,
                ]);

                if ($this->automaticReportingEnabled()) {
                    $this->syncAutomaticReportingManagersForUnit($unit);
                }
            }

            return $unit;
        });
    }

    public function deactivate(OrganizationalUnit $unit, ?User $actor = null): OrganizationalUnit
    {
        if ($unit->children()->where('is_active', true)->exists()) {
            throw new InvalidArgumentException('Deactivate or move this unit\'s active sub-units first.');
        }

        return $this->guard->protect(function () use ($unit, $actor): OrganizationalUnit {
            if ($actor !== null) {
                $this->leadScope->lockScope($actor, [(int) $unit->getKey()]);
            }

            $unit = OrganizationalUnit::query()
                ->lockForUpdate()
                ->findOrFail($unit->getKey());

            if ($actor !== null) {
                $this->leadScope->assertCanManageUnit($actor, $unit);
            }

            $unit->forceFill(['is_active' => false])->save();

            $this->record('unit.deactivated', $actor, $unit);

            return $unit;
        });
    }

    public function activate(OrganizationalUnit $unit, ?User $actor = null): OrganizationalUnit
    {
        if ($unit->parent_id !== null && ! OrganizationalUnit::query()
            ->whereKey($unit->parent_id)
            ->where('is_active', true)
            ->exists()) {
            throw new InvalidArgumentException('Reactivate the parent unit first.');
        }

        return DB::transaction(function () use ($unit, $actor): OrganizationalUnit {
            if ($actor !== null) {
                $this->leadScope->lockScope($actor, [(int) $unit->getKey()]);
            }

            $unit = OrganizationalUnit::query()
                ->lockForUpdate()
                ->findOrFail($unit->getKey());

            if ($actor !== null) {
                $this->leadScope->assertCanManageUnit($actor, $unit);
            }

            $unit->forceFill(['is_active' => true])->save();

            $this->record('unit.activated', $actor, $unit);

            return $unit;
        });
    }

    /**
     * @param  list<int|string>  $roleIds
     */
    public function addMember(
        OrganizationalUnit $unit,
        EmployeeProfile $employee,
        bool $primary = false,
        array $roleIds = [],
        ?User $actor = null,
    ): OrganizationalMembership {
        if ($actor !== null && $this->leadScope->hasLeadScope($actor)) {
            throw new InvalidArgumentException('Unit leads can only move members from a parent unit.');
        }

        $cleanRoleIds = array_values(array_unique(array_map('intval', $roleIds)));

        return DB::transaction(function () use ($unit, $employee, $primary, $cleanRoleIds, $actor): OrganizationalMembership {
            if ($actor !== null) {
                $this->leadScope->lockScope($actor, [(int) $unit->getKey()]);
            }

            $unit = OrganizationalUnit::query()
                ->lockForUpdate()
                ->findOrFail($unit->getKey());

            if ($actor !== null) {
                $this->leadScope->assertCanManageUnit($actor, $unit);
            }

            if (! $unit->isOperating()) {
                throw new InvalidArgumentException('People cannot be added to an inactive unit or one whose dates are outside today.');
            }

            $this->assertRolesAssignedToUnit($unit, $cleanRoleIds, $actor);

            if ($actor !== null && $cleanRoleIds !== []) {
                $this->leadScope->assertEmployeeStaysWithinScope($actor, $employee, $unit);
            }

            $membership = $this->openMembership($unit, $employee, failIfActive: true);

            if ($primary) {
                $this->makePrimary($membership, $employee);

                if ($this->automaticReportingEnabled()) {
                    $this->syncAutomaticReportingManagerForEmployee($employee, $unit);
                }
            }

            if (! empty($cleanRoleIds)) {
                $membership->roles()->sync($cleanRoleIds);

                $employee->loadMissing('user');
                if ($employee->user !== null) {
                    $rolesToAssign = Role::query()->whereIn('id', $cleanRoleIds)->where('is_active', true)->get();
                    foreach ($rolesToAssign as $role) {
                        if (! $employee->user->hasRole($role)) {
                            $employee->user->assignRole($role);
                        }
                    }
                }
            }

            $this->record('unit.member_added', $actor, $unit, [
                'employee_profile_id' => $employee->getKey(),
                'primary' => $primary,
                'role_ids' => $cleanRoleIds,
            ]);

            return $membership;
        });
    }

    public function endMembership(OrganizationalMembership $membership, ?User $actor = null): void
    {
        $this->guard->protect(function () use ($membership, $actor): void {
            $membership->loadMissing('organizationalUnit');
            $unit = $membership->organizationalUnit;

            if ($unit === null) {
                throw new InvalidArgumentException('The membership unit no longer exists.');
            }

            if ($actor !== null) {
                $this->leadScope->lockScope($actor, [(int) $unit->getKey()]);
                $this->leadScope->assertCanManageUnit($actor, $unit);

                if ($this->leadScope->isLedUnit($actor, $unit)) {
                    throw new InvalidArgumentException('Parent unit memberships are managed by the unit owner.');
                }
            }

            $this->closeMembership($membership, $actor);
        });
    }

    /**
     * Move an active member of the parent unit into a child unit.
     *
     * @param  list<int|string>  $roleIds
     */
    public function moveMemberToChild(
        OrganizationalUnit $unit,
        OrganizationalMembership $sourceMembership,
        array $roleIds,
        User $actor,
    ): OrganizationalMembership {
        if (! $this->leadScope->hasLeadScope($actor)) {
            throw new InvalidArgumentException('Only unit leads can move parent members into child units.');
        }

        return $this->guard->protect(fn (): OrganizationalMembership => $this->moveMemberToChildWithinTransaction(
            $unit,
            $sourceMembership,
            $roleIds,
            $actor,
        ));
    }

    /**
     * Update the roles assigned to a specific active organizational membership.
     *
     * @param  list<int|string>  $roleIds
     */
    public function updateMemberRoles(
        OrganizationalMembership $membership,
        array $roleIds,
        ?User $actor = null,
    ): OrganizationalMembership {
        $unit = $membership->organizationalUnit;

        if ($unit === null) {
            throw new InvalidArgumentException('Roles can only be updated for an active organizational unit.');
        }

        if (! $unit->isOperating()) {
            throw new InvalidArgumentException('Roles can only be updated for an active organizational unit.');
        }

        $cleanRoleIds = array_values(array_unique(array_map('intval', $roleIds)));

        return $this->guard->protect(fn (): OrganizationalMembership => DB::transaction(function () use ($membership, $unit, $cleanRoleIds, $actor): OrganizationalMembership {
            if ($actor !== null) {
                $this->leadScope->lockScope($actor, [(int) $unit->getKey()]);
                $this->leadScope->assertCanManageUnit($actor, $unit);

                if ($this->leadScope->isLedUnit($actor, $unit)) {
                    throw new InvalidArgumentException('Assign members to a child unit before changing their roles.');
                }
            }

            $lockedMembership = OrganizationalMembership::query()
                ->lockForUpdate()
                ->findOrFail($membership->getKey());

            if ($lockedMembership->ended_at !== null) {
                throw new InvalidArgumentException('Roles can only be updated on an active membership.');
            }

            $this->assertRolesAssignedToUnit($unit, $cleanRoleIds, $actor);

            $employee = $lockedMembership->employeeProfile;

            if ($actor !== null && $cleanRoleIds !== [] && $employee !== null) {
                $this->leadScope->assertEmployeeStaysWithinScope($actor, $employee, $unit);
            }

            $membership = $lockedMembership;

            $previousRoleIds = $membership->roles()
                ->pluck('roles.id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $addedRoleIds = array_values(array_diff($cleanRoleIds, $previousRoleIds));
            $removedRoleIds = array_values(array_diff($previousRoleIds, $cleanRoleIds));

            $membership->roles()->sync($cleanRoleIds);

            $employee = $membership->employeeProfile;
            if ($employee !== null) {
                $employee->loadMissing('user');
                $user = $employee->user;

                if ($user !== null) {
                    if ($addedRoleIds !== []) {
                        $rolesToAssign = Role::query()
                            ->whereIn('id', $addedRoleIds)
                            ->where('is_active', true)
                            ->get();

                        foreach ($rolesToAssign as $role) {
                            if (! $user->hasRole($role)) {
                                $user->assignRole($role);
                            }
                        }
                    }

                    if ($removedRoleIds !== []) {
                        $otherActiveRoleIds = DB::table('organizational_membership_roles as omr')
                            ->join('organizational_memberships as om', 'om.id', '=', 'omr.organizational_membership_id')
                            ->where('om.employee_profile_id', $employee->id)
                            ->where('om.id', '!=', $membership->id)
                            ->whereNull('om.ended_at')
                            ->pluck('omr.role_id')
                            ->map(fn ($id) => (int) $id)
                            ->all();

                        $rolesToRevoke = Role::query()
                            ->whereIn('id', $removedRoleIds)
                            ->get();

                        foreach ($rolesToRevoke as $role) {
                            if (! in_array((int) $role->id, $otherActiveRoleIds, true)) {
                                $user->removeRole($role);
                            }
                        }
                    }
                }
            }

            $this->record('unit.member_roles_updated', $actor, $unit, [
                'employee_profile_id' => $membership->employee_profile_id,
                'role_ids' => $cleanRoleIds,
                'added_role_ids' => $addedRoleIds,
                'removed_role_ids' => $removedRoleIds,
            ]);

            return $membership;
        }));
    }

    /**
     * Put an employee in exactly one primary unit (or none), keeping the old membership as history.
     */
    public function assignPrimaryUnit(
        EmployeeProfile $employee,
        ?OrganizationalUnit $unit,
        ?User $actor = null
    ): void {
        $this->guard->protect(function () use ($employee, $unit, $actor): void {
            OrganizationalMembership::query()
                ->where('employee_profile_id', $employee->getKey())
                ->where('is_primary', true)
                ->whereNull('ended_at')
                ->get()
                ->each(function (OrganizationalMembership $current) use ($unit, $actor): void {
                    if ($unit === null || (int) $current->organizational_unit_id !== (int) $unit->getKey()) {
                        $this->closeMembership($current, $actor);
                    }
                });

            if ($unit === null) {
                $employee->forceFill(['organizational_unit_id' => null])->save();

                if ($this->automaticReportingEnabled()) {
                    $employee->forceFill(['reporting_manager_id' => null])->save();
                }

                return;
            }

            if (! $unit->isOperating()) {
                throw new InvalidArgumentException('People cannot be placed in an inactive unit or one whose dates are outside today.');
            }

            $this->makePrimary($this->openMembership($unit, $employee), $employee);

            if ($this->automaticReportingEnabled()) {
                $this->syncAutomaticReportingManagerForEmployee($employee, $unit);
            }

            $this->record('unit.primary_unit_assigned', $actor, $unit, [
                'employee_profile_id' => $employee->getKey(),
            ]);
        });
    }

    /**
     * Check whether automatic Unit Lead reporting is enabled.
     */
    public function automaticReportingEnabled(): bool
    {
        return $this->settings->get('employees.reporting_manager_mode') === 'automatic';
    }

    /**
     * Update Reports To for every active employee in one unit.
     */
    public function syncAutomaticReportingManagersForUnit(OrganizationalUnit $unit): void
    {
        if (! $this->automaticReportingEnabled()) {
            return;
        }

        $lead = $unit->lead_employee_profile_id
            ? EmployeeProfile::query()->find($unit->lead_employee_profile_id)
            : null;

        EmployeeProfile::query()
            ->where('organizational_unit_id', $unit->getKey())
            ->orderBy('id')
            ->chunkById(100, function ($employees) use ($lead): void {
                foreach ($employees as $employee) {
                    $managerId = $lead !== null && (int) $lead->getKey() !== (int) $employee->getKey()
                        ? $lead->getKey()
                        : null;

                    if ((int) $employee->reporting_manager_id !== (int) $managerId) {
                        $employee->forceFill([
                            'reporting_manager_id' => $managerId,
                        ])->save();
                    }
                }
            });
    }

    /**
     * Update all units when the administrator switches to Automatic mode.
     */
    public function syncAllAutomaticReportingManagers(): void
    {
        if (! $this->automaticReportingEnabled()) {
            return;
        }

        OrganizationalUnit::query()
            ->orderBy('id')
            ->get()
            ->each(function (OrganizationalUnit $unit): void {
                $this->syncAutomaticReportingManagersForUnit($unit);
            });

        // Employees without a primary unit must not retain an old manager in Automatic mode.
        EmployeeProfile::query()
            ->whereNull('organizational_unit_id')
            ->whereNotNull('reporting_manager_id')
            ->update(['reporting_manager_id' => null]);
    }

    private function syncAutomaticReportingManagerForEmployee(
        EmployeeProfile $employee,
        OrganizationalUnit $unit
    ): void {
        $lead = $unit->lead_employee_profile_id
            ? EmployeeProfile::query()->find($unit->lead_employee_profile_id)
            : null;

        $managerId = $lead !== null && (int) $lead->getKey() !== (int) $employee->getKey()
            ? $lead->getKey()
            : null;

        $employee->forceFill([
            'reporting_manager_id' => $managerId,
        ])->save();
    }

    private function closeMembership(OrganizationalMembership $membership, ?User $actor): void
    {
        $employee = $membership->employeeProfile;
        $membership->loadMissing('roles');
        $grantedRoles = $membership->roles;

        $membership->forceFill([
            'ended_at' => now(),
            'is_primary' => false,
        ])->save();

        if ($employee !== null && (int) $employee->organizational_unit_id === (int) $membership->organizational_unit_id) {
            $employee->forceFill(['organizational_unit_id' => null])->save();

            if ($this->automaticReportingEnabled()) {
                $employee->forceFill(['reporting_manager_id' => null])->save();
            }
        }

        // Revoke roles assigned through this membership from the employee's user account,
        // unless they have another active membership that grants the same role.
        if ($employee !== null) {
            $employee->loadMissing('user');
            if ($employee->user !== null && $grantedRoles->isNotEmpty()) {
                $otherActiveRoleIds = DB::table('organizational_membership_roles as omr')
                    ->join('organizational_memberships as om', 'om.id', '=', 'omr.organizational_membership_id')
                    ->where('om.employee_profile_id', $employee->id)
                    ->where('om.id', '!=', $membership->id)
                    ->whereNull('om.ended_at')
                    ->pluck('omr.role_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                foreach ($grantedRoles as $role) {
                    if (! in_array((int) $role->id, $otherActiveRoleIds, true)) {
                        $employee->user->removeRole($role);
                    }
                }
            }
        }

        $this->record('unit.member_removed', $actor, $membership->organizationalUnit, [
            'employee_profile_id' => $membership->employee_profile_id,
        ]);
    }

    private function ensureLeadMembership(
        OrganizationalUnit $unit,
        int $employeeProfileId,
        ?User $actor,
    ): void {
        $unitId = (int) $unit->getKey();
        $parentId = $unit->parent_id === null ? null : (int) $unit->parent_id;

        if ($actor !== null) {
            $this->leadScope->lockScope($actor, array_values(array_filter([$unitId, $parentId])));
        } else {
            $unitIds = array_values(array_unique(array_filter([$unitId, $parentId])));
            sort($unitIds, SORT_NUMERIC);
            OrganizationalUnit::query()
                ->whereIn('id', $unitIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
        }

        $unit = OrganizationalUnit::query()->lockForUpdate()->findOrFail($unitId);
        $sourceUnit = $parentId === null
            ? null
            : OrganizationalUnit::query()->lockForUpdate()->findOrFail($parentId);
        $sourceMembership = $sourceUnit === null
            ? null
            : OrganizationalMembership::query()
                ->where('organizational_unit_id', $sourceUnit->getKey())
                ->where('employee_profile_id', $employeeProfileId)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->first();
        $employee = EmployeeProfile::query()->lockForUpdate()->findOrFail($employeeProfileId);

        if ($sourceUnit !== null && $sourceMembership !== null && (int) $sourceUnit->lead_employee_profile_id !== $employeeProfileId) {
            $this->moveMemberToChildWithinTransaction($unit, $sourceMembership, [], $actor);

            return;
        }

        $membership = OrganizationalMembership::query()
            ->where('organizational_unit_id', $unit->getKey())
            ->where('employee_profile_id', $employee->getKey())
            ->whereNull('ended_at')
            ->lockForUpdate()
            ->first();

        if ($membership !== null) {
            return;
        }

        if (! $unit->isOperating()) {
            throw new InvalidArgumentException('A unit lead can only be assigned to an active unit.');
        }

        $this->openMembership($unit, $employee, failIfActive: true);
        $this->record('unit.member_added', $actor, $unit, [
            'employee_profile_id' => $employee->getKey(),
            'primary' => false,
            'role_ids' => [],
        ]);
    }

    /**
     * @param  list<int|string>  $roleIds
     */
    private function moveMemberToChildWithinTransaction(
        OrganizationalUnit $unit,
        OrganizationalMembership $sourceMembership,
        array $roleIds,
        ?User $actor,
    ): OrganizationalMembership {
        $targetId = (int) $unit->getKey();
        $sourceMembershipId = (int) $sourceMembership->getKey();

        if ($actor !== null) {
            $this->leadScope->lockScope($actor, [$targetId, (int) $sourceMembership->organizational_unit_id]);
        } else {
            $unitIds = array_values(array_unique([
                $targetId,
                (int) $sourceMembership->organizational_unit_id,
            ]));
            sort($unitIds, SORT_NUMERIC);
            OrganizationalUnit::query()
                ->whereIn('id', $unitIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
        }

        $unit = OrganizationalUnit::query()->lockForUpdate()->findOrFail($targetId);
        $sourceMembership = OrganizationalMembership::query()
            ->lockForUpdate()
            ->findOrFail($sourceMembershipId);
        $sourceUnit = OrganizationalUnit::query()
            ->lockForUpdate()
            ->findOrFail($sourceMembership->organizational_unit_id);

        if (
            $sourceMembership->ended_at !== null
            || (int) $unit->parent_id !== (int) $sourceUnit->getKey()
        ) {
            throw new InvalidArgumentException('Choose an active member of this child unit\'s parent.');
        }

        if ($actor !== null && $this->leadScope->hasLeadScope($actor)) {
            if (! $this->leadScope->isInLedSubtree($actor, $sourceUnit)) {
                throw new InvalidArgumentException('You can only move members from a unit in your led hierarchy.');
            }

            $this->leadScope->assertCanManageUnit($actor, $unit);
        } elseif ($actor !== null) {
            $this->leadScope->assertCanManageUnit($actor, $sourceUnit);
            $this->leadScope->assertCanManageUnit($actor, $unit);
        }

        if (! $unit->isOperating() || ! $sourceUnit->isOperating()) {
            throw new InvalidArgumentException('People can only be moved between active units.');
        }

        $employee = EmployeeProfile::query()
            ->lockForUpdate()
            ->findOrFail($sourceMembership->employee_profile_id);

        if ((int) $sourceUnit->lead_employee_profile_id === (int) $employee->getKey()) {
            throw new InvalidArgumentException('Assign a replacement lead before moving the current unit lead.');
        }

        if ($actor !== null) {
            $this->leadScope->assertEmployeeStaysWithinScope($actor, $employee, $unit);
        }

        $targetMembership = $unit->memberships()
            ->where('employee_profile_id', $employee->getKey())
            ->whereNull('ended_at')
            ->lockForUpdate()
            ->first();

        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));
        $this->assertRolesAssignedToUnit($unit, $roleIds, $actor);

        $wasPrimary = $sourceMembership->is_primary;
        $sourceMembership->setRelation('employeeProfile', $employee);
        $sourceMembership->setRelation('organizationalUnit', $sourceUnit);
        $this->closeMembership($sourceMembership, $actor);

        $membership = $targetMembership ?? $this->openMembership($unit, $employee, failIfActive: true);

        if ($wasPrimary) {
            $this->makePrimary($membership, $employee);

            if ($this->automaticReportingEnabled()) {
                $this->syncAutomaticReportingManagerForEmployee($employee, $unit);
            }
        }

        if ($roleIds !== []) {
            $this->updateMemberRoles($membership, $roleIds, $actor);
        }

        $this->record('unit.member_moved', $actor, $unit, [
            'employee_profile_id' => $employee->getKey(),
            'from_unit_id' => $sourceUnit->getKey(),
            'to_unit_id' => $unit->getKey(),
            'role_ids' => $roleIds,
        ]);

        return $membership;
    }

    private function openMembership(
        OrganizationalUnit $unit,
        EmployeeProfile $employee,
        bool $failIfActive = false
    ): OrganizationalMembership {
        $membership = OrganizationalMembership::query()->firstOrNew([
            'organizational_unit_id' => $unit->getKey(),
            'employee_profile_id' => $employee->getKey(),
        ]);

        if ($membership->exists && $membership->ended_at === null) {
            if ($failIfActive) {
                throw new InvalidArgumentException('This person is already a member of the unit.');
            }

            return $membership;
        }

        $membership->fill([
            'started_at' => now(),
            'ended_at' => null,
            'is_primary' => false,
        ])->save();

        return $membership;
    }

    private function makePrimary(OrganizationalMembership $membership, EmployeeProfile $employee): void
    {
        OrganizationalMembership::query()
            ->where('employee_profile_id', $membership->employee_profile_id)
            ->whereKeyNot($membership->getKey())
            ->update(['is_primary' => false]);

        $membership->forceFill(['is_primary' => true])->save();

        $employee->forceFill([
            'organizational_unit_id' => $membership->organizational_unit_id,
        ])->save();
    }

    private function assertParentIsValid(?OrganizationalUnit $unit, int|string|null $parentId): void
    {
        if ($parentId === null || $parentId === '') {
            return;
        }

        $parent = OrganizationalUnit::query()->find($parentId);

        if ($parent === null) {
            throw new InvalidArgumentException('The parent unit does not exist.');
        }

        if (! $parent->is_active) {
            throw new InvalidArgumentException('A unit cannot be placed inside an inactive unit.');
        }

        if ($unit !== null && in_array(
            (int) $parentId,
            OrganizationalUnit::expandWithDescendants([(int) $unit->getKey()]),
            true
        )) {
            throw new InvalidArgumentException('A unit cannot be placed inside itself or inside one of its own sub-units.');
        }
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function assertRolesAssignedToUnit(
        OrganizationalUnit $unit,
        array $roleIds,
        ?User $actor,
    ): void {
        if ($roleIds === []) {
            return;
        }

        if ($actor !== null && ! $this->leadScope->canAssignRoles($actor, $unit)) {
            throw new InvalidArgumentException('You do not have permission to assign roles.');
        }

        $assignedUnitRoleIds = $unit->unitRoles()
            ->active()
            ->pluck('role_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($roleIds as $roleId) {
            if (! in_array($roleId, $assignedUnitRoleIds, true)) {
                throw new InvalidArgumentException('Selected roles must be assigned to this unit.');
            }

            $role = Role::query()->find($roleId);

            if ($role === null) {
                throw new InvalidArgumentException('A selected role no longer exists.');
            }

            $this->roles->assertAssignableToUnit($actor, $role, $unit);
        }
    }

    private function assertWindowIsValid(?string $startsOn, ?string $endsOn): void
    {
        $startsOn = $this->blankToNull($startsOn);
        $endsOn = $this->blankToNull($endsOn);

        if ($startsOn !== null && $endsOn !== null && substr($endsOn, 0, 10) < substr($startsOn, 0, 10)) {
            throw new InvalidArgumentException('The end date cannot be before the start date.');
        }
    }

    private function blankToNull(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }
}
