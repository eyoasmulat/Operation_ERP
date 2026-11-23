<?php

namespace App\Services\Organization;

use App\Authorization\LastAdministratorGuard;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Access\RecordsAccessChanges;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;

final class OrganizationalUnitService
{
    use RecordsAccessChanges;

    public function __construct(
        private readonly LastAdministratorGuard $guard,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @param  array{name: string, code?: ?string, type?: ?string, parent_id?: int|string|null, starts_on?: ?string, ends_on?: ?string, lead_employee_profile_id?: int|string|null}  $data
     */
    public function create(array $data, ?User $actor = null): OrganizationalUnit
    {
        $this->assertParentIsValid(null, $data['parent_id'] ?? null);
        $this->assertWindowIsValid($data['starts_on'] ?? null, $data['ends_on'] ?? null);

        return DB::transaction(function () use ($data, $actor): OrganizationalUnit {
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
        if (! $unit->isOperating()) {
            throw new InvalidArgumentException('People cannot be added to an inactive unit or one whose dates are outside today.');
        }

        $cleanRoleIds = array_values(array_unique(array_map('intval', $roleIds)));

        if (! empty($cleanRoleIds)) {
            $assignedUnitRoleIds = $unit->unitRoles()
                ->active()
                ->pluck('role_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach ($cleanRoleIds as $roleId) {
                if (! in_array($roleId, $assignedUnitRoleIds, true)) {
                    throw new InvalidArgumentException('Selected roles must be assigned to this unit.');
                }
            }
        }

        return DB::transaction(function () use ($unit, $employee, $primary, $cleanRoleIds, $actor): OrganizationalMembership {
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
            $this->closeMembership($membership, $actor);
        });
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
        if ($membership->ended_at !== null) {
            throw new InvalidArgumentException('Roles can only be updated on an active membership.');
        }

        $unit = $membership->organizationalUnit;

        if ($unit === null || ! $unit->isOperating()) {
            throw new InvalidArgumentException('Roles can only be updated for an active organizational unit.');
        }

        $cleanRoleIds = array_values(array_unique(array_map('intval', $roleIds)));

        if ($cleanRoleIds !== []) {
            $assignedUnitRoleIds = $unit->unitRoles()
                ->active()
                ->pluck('role_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach ($cleanRoleIds as $roleId) {
                if (! in_array($roleId, $assignedUnitRoleIds, true)) {
                    throw new InvalidArgumentException('Selected roles must be assigned to this unit.');
                }
            }
        }

        return $this->guard->protect(fn (): OrganizationalMembership => DB::transaction(function () use ($membership, $unit, $cleanRoleIds, $actor): OrganizationalMembership {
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
