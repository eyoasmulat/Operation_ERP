<?php

namespace App\Services\Organization;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Access\RecordsAccessChanges;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The organizational structure: units (departments, teams, branches...), their
 * hierarchy and who belongs to them.
 *
 * Memberships end, they are never deleted, so history is kept. The employee's
 * "home unit" (used for record-level access) always follows their primary
 * membership, so ending a membership also removes the access it gave.
 *
 * Callers are responsible for authorizing the acting user.
 */
final class OrganizationalUnitService
{
    use RecordsAccessChanges;

    /**
     * @param  array{name: string, code?: ?string, type?: ?string, parent_id?: int|string|null}  $data
     */
    public function create(array $data, ?User $actor = null): OrganizationalUnit
    {
        $this->assertParentIsValid(null, $data['parent_id'] ?? null);

        return DB::transaction(function () use ($data, $actor): OrganizationalUnit {
            $unit = OrganizationalUnit::create([
                'name' => $data['name'],
                'code' => $data['code'] ?? null,
                'type' => $data['type'] ?? 'department',
                'parent_id' => $data['parent_id'] ?? null,
                'is_active' => true,
            ]);

            $this->record('unit.created', $actor, $unit, ['parent_id' => $unit->parent_id]);

            return $unit;
        });
    }

    /**
     * @param  array{name?: string, code?: ?string, type?: ?string, parent_id?: int|string|null}  $data
     */
    public function update(OrganizationalUnit $unit, array $data, ?User $actor = null): OrganizationalUnit
    {
        if (array_key_exists('parent_id', $data)) {
            $this->assertParentIsValid($unit, $data['parent_id']);
        }

        return DB::transaction(function () use ($unit, $data, $actor): OrganizationalUnit {
            $unit->fill(Arr::only($data, ['name', 'code', 'type', 'parent_id']));
            $parentChanged = $unit->isDirty('parent_id');
            $unit->save();

            $this->record($parentChanged ? 'unit.moved' : 'unit.updated', $actor, $unit, ['parent_id' => $unit->parent_id]);

            return $unit;
        });
    }

    public function deactivate(OrganizationalUnit $unit, ?User $actor = null): OrganizationalUnit
    {
        if ($unit->children()->where('is_active', true)->exists()) {
            throw new InvalidArgumentException('Deactivate or move this unit\'s active sub-units first.');
        }

        return DB::transaction(function () use ($unit, $actor): OrganizationalUnit {
            $unit->forceFill(['is_active' => false])->save();

            $this->record('unit.deactivated', $actor, $unit);

            return $unit;
        });
    }

    public function activate(OrganizationalUnit $unit, ?User $actor = null): OrganizationalUnit
    {
        if ($unit->parent_id !== null && ! OrganizationalUnit::query()->whereKey($unit->parent_id)->where('is_active', true)->exists()) {
            throw new InvalidArgumentException('Reactivate the parent unit first.');
        }

        return DB::transaction(function () use ($unit, $actor): OrganizationalUnit {
            $unit->forceFill(['is_active' => true])->save();

            $this->record('unit.activated', $actor, $unit);

            return $unit;
        });
    }

    public function addMember(OrganizationalUnit $unit, EmployeeProfile $employee, bool $primary = false, ?User $actor = null): OrganizationalMembership
    {
        if (! $unit->is_active) {
            throw new InvalidArgumentException('People cannot be added to an inactive unit.');
        }

        return DB::transaction(function () use ($unit, $employee, $primary, $actor): OrganizationalMembership {
            $membership = $this->openMembership($unit, $employee, failIfActive: true);

            if ($primary) {
                $this->makePrimary($membership, $employee);
            }

            $this->record('unit.member_added', $actor, $unit, ['employee_profile_id' => $employee->getKey(), 'primary' => $primary]);

            return $membership;
        });
    }

    public function endMembership(OrganizationalMembership $membership, ?User $actor = null): void
    {
        DB::transaction(function () use ($membership, $actor): void {
            $employee = $membership->employeeProfile;

            $membership->forceFill(['ended_at' => now(), 'is_primary' => false])->save();

            // The home unit follows the primary membership: no membership, no access through it.
            if ($employee !== null && (int) $employee->organizational_unit_id === (int) $membership->organizational_unit_id) {
                $employee->forceFill(['organizational_unit_id' => null])->save();
            }

            $this->record('unit.member_removed', $actor, $membership->organizationalUnit, ['employee_profile_id' => $membership->employee_profile_id]);
        });
    }

    /**
     * Put an employee in exactly one primary unit (or none), keeping the old membership as history.
     */
    public function assignPrimaryUnit(EmployeeProfile $employee, ?OrganizationalUnit $unit, ?User $actor = null): void
    {
        DB::transaction(function () use ($employee, $unit, $actor): void {
            OrganizationalMembership::query()
                ->where('employee_profile_id', $employee->getKey())
                ->where('is_primary', true)
                ->whereNull('ended_at')
                ->get()
                ->each(function (OrganizationalMembership $current) use ($unit, $actor): void {
                    if ($unit === null || (int) $current->organizational_unit_id !== (int) $unit->getKey()) {
                        $this->endMembership($current, $actor);
                    }
                });

            if ($unit === null) {
                $employee->forceFill(['organizational_unit_id' => null])->save();

                return;
            }

            if (! $unit->is_active) {
                throw new InvalidArgumentException('People cannot be placed in an inactive unit.');
            }

            $this->makePrimary($this->openMembership($unit, $employee), $employee);

            $this->record('unit.primary_unit_assigned', $actor, $unit, ['employee_profile_id' => $employee->getKey()]);
        });
    }

    private function openMembership(OrganizationalUnit $unit, EmployeeProfile $employee, bool $failIfActive = false): OrganizationalMembership
    {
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

        // New, or re-joining after a previous membership ended: the row is reused.
        $membership->fill(['started_at' => now(), 'ended_at' => null, 'is_primary' => false])->save();

        return $membership;
    }

    private function makePrimary(OrganizationalMembership $membership, EmployeeProfile $employee): void
    {
        OrganizationalMembership::query()
            ->where('employee_profile_id', $membership->employee_profile_id)
            ->whereKeyNot($membership->getKey())
            ->update(['is_primary' => false]);

        $membership->forceFill(['is_primary' => true])->save();
        $employee->forceFill(['organizational_unit_id' => $membership->organizational_unit_id])->save();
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

        if ($unit !== null && in_array((int) $parentId, OrganizationalUnit::expandWithDescendants([(int) $unit->getKey()]), true)) {
            throw new InvalidArgumentException('A unit cannot be placed inside itself or inside one of its own sub-units.');
        }
    }
}
