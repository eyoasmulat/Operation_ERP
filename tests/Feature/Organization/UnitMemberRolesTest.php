<?php

namespace Tests\Feature\Organization;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Access\RoleService;
use App\Services\Organization\OrganizationalUnitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class UnitMemberRolesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private RoleService $roles;

    private OrganizationalUnitService $units;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->roles = app(RoleService::class);
        $this->units = app(OrganizationalUnitService::class);
    }

    public function test_member_can_be_added_with_roles_assigned_to_the_unit(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $role = $this->makeRole('Unit Sales Rep', ['employees.view'], DataScope::Unit);
        $this->roles->assignRoleToUnit($unit, $role, 'unit sales role');

        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create(['user_id' => $user->id]);

        $admin = $this->userWithPermissions([
            'organizational_units.update',
            'employees.view',
            'roles.assign',
        ]);

        $response = $this->actingAs($admin)->post("/organization/units/{$unit->id}/members", [
            'employee_profile_id' => $employee->id,
            'primary' => true,
            'role_ids' => [$role->id],
        ]);

        $response->assertSessionHas('status');

        $membership = OrganizationalMembership::query()
            ->where('organizational_unit_id', $unit->id)
            ->where('employee_profile_id', $employee->id)
            ->whereNull('ended_at')
            ->firstOrFail();

        $this->assertTrue($membership->roles()->where('roles.id', $role->id)->exists());
        $this->assertTrue($user->fresh()->hasRole($role->name));
    }

    public function test_cannot_assign_roles_that_are_not_assigned_to_the_unit(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $roleA = $this->makeRole('Unit Role', ['employees.view'], DataScope::Unit);
        $roleExternal = $this->makeRole('External Role', ['employees.export'], DataScope::All);

        $this->roles->assignRoleToUnit($unit, $roleA, 'unit role');

        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create(['user_id' => $user->id]);

        $admin = $this->userWithPermissions([
            'organizational_units.update',
            'employees.view',
            'roles.assign',
        ]);

        $response = $this->actingAs($admin)->post("/organization/units/{$unit->id}/members", [
            'employee_profile_id' => $employee->id,
            'primary' => false,
            'role_ids' => [$roleExternal->id],
        ]);

        $response->assertSessionHasErrors('access');
        $this->assertFalse($user->fresh()->hasRole($roleExternal->name));
        $this->assertSame(0, OrganizationalMembership::query()->count());
    }

    public function test_ending_membership_automatically_revokes_roles_assigned_through_the_unit(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $role = $this->makeRole('Unit Lead Role', ['employees.view'], DataScope::Unit);
        $this->roles->assignRoleToUnit($unit, $role, 'unit lead');

        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create(['user_id' => $user->id]);

        $admin = $this->userWithPermissions([
            'organizational_units.update',
            'employees.view',
            'roles.assign',
        ]);

        $this->actingAs($admin)->post("/organization/units/{$unit->id}/members", [
            'employee_profile_id' => $employee->id,
            'role_ids' => [$role->id],
        ])->assertSessionHas('status');

        $membership = OrganizationalMembership::query()
            ->where('organizational_unit_id', $unit->id)
            ->where('employee_profile_id', $employee->id)
            ->firstOrFail();

        $this->assertTrue($user->fresh()->hasRole($role->name));

        // Now end membership
        $this->actingAs($admin)
            ->post("/organization/units/{$unit->id}/members/{$membership->id}/end")
            ->assertSessionHas('status');

        $this->assertFalse($user->fresh()->hasRole($role->name));
        $this->assertNotNull($membership->fresh()->ended_at);
    }

    public function test_ending_membership_preserves_role_if_granted_by_another_active_membership(): void
    {
        $unit1 = OrganizationalUnit::factory()->create();
        $unit2 = OrganizationalUnit::factory()->create();

        $sharedRole = $this->makeRole('Shared Unit Role', ['employees.view'], DataScope::Unit);
        $this->roles->assignRoleToUnit($unit1, $sharedRole, 'unit1');
        $this->roles->assignRoleToUnit($unit2, $sharedRole, 'unit2');

        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create(['user_id' => $user->id]);

        $admin = $this->userWithPermissions([
            'organizational_units.update',
            'employees.view',
            'roles.assign',
        ]);

        // Add to unit 1 with sharedRole
        $this->actingAs($admin)->post("/organization/units/{$unit1->id}/members", [
            'employee_profile_id' => $employee->id,
            'role_ids' => [$sharedRole->id],
        ])->assertSessionHas('status');

        // Add to unit 2 with sharedRole
        $this->actingAs($admin)->post("/organization/units/{$unit2->id}/members", [
            'employee_profile_id' => $employee->id,
            'role_ids' => [$sharedRole->id],
        ])->assertSessionHas('status');

        $m1 = OrganizationalMembership::query()
            ->where('organizational_unit_id', $unit1->id)
            ->where('employee_profile_id', $employee->id)
            ->firstOrFail();

        $m2 = OrganizationalMembership::query()
            ->where('organizational_unit_id', $unit2->id)
            ->where('employee_profile_id', $employee->id)
            ->firstOrFail();

        $this->assertTrue($user->fresh()->hasRole($sharedRole->name));

        // End unit 1 membership -> role should remain because unit 2 membership is active
        $this->actingAs($admin)
            ->post("/organization/units/{$unit1->id}/members/{$m1->id}/end")
            ->assertSessionHas('status');

        $this->assertTrue($user->fresh()->hasRole($sharedRole->name));

        // End unit 2 membership -> now role should be revoked
        $this->actingAs($admin)
            ->post("/organization/units/{$unit2->id}/members/{$m2->id}/end")
            ->assertSessionHas('status');

        $this->assertFalse($user->fresh()->hasRole($sharedRole->name));
    }

    public function test_user_without_roles_assign_permission_cannot_assign_roles(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $role = $this->makeRole('Unit Role', ['employees.view'], DataScope::Unit);
        $this->roles->assignRoleToUnit($unit, $role, 'unit role');

        $employee = EmployeeProfile::factory()->create();

        $limited = $this->userWithPermissions([
            'organizational_units.update',
            'employees.view',
        ]);

        $this->actingAs($limited)->post("/organization/units/{$unit->id}/members", [
            'employee_profile_id' => $employee->id,
            'role_ids' => [$role->id],
        ])->assertForbidden();

        $this->assertSame(0, OrganizationalMembership::query()->count());
    }

    public function test_assigning_primary_unit_does_not_inherit_unit_roles_without_explicit_membership_assignment(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $unitRole = $this->makeRole('Unit Manager', ['employees.view', 'employees.update'], DataScope::Unit);
        $this->roles->assignRoleToUnit($unit, $unitRole, 'available role for unit');

        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create([
            'user_id' => $user->id,
            'organizational_unit_id' => null,
        ]);

        // Assigning the employee's primary unit must NOT grant any of the unit's roles.
        app(OrganizationalUnitService::class)->assignPrimaryUnit($employee, $unit);

        $this->flushAccess();
        $this->assertFalse($user->fresh()->can('employees.view'));
        $this->assertFalse($user->fresh()->can('employees.update'));
    }

    public function test_member_roles_can_be_added_and_removed_via_edit_action(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $roleA = $this->makeRole('Unit Viewer', ['employees.view'], DataScope::Unit);
        $roleB = $this->makeRole('Unit Editor', ['employees.update'], DataScope::Unit);
        $unrelatedRole = $this->makeRole('Unrelated Role', ['employees.delete'], DataScope::Unit);

        $this->roles->assignRoleToUnit($unit, $roleA, 'role A');
        $this->roles->assignRoleToUnit($unit, $roleB, 'role B');

        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create([
            'user_id' => $user->id,
            'organizational_unit_id' => null,
        ]);

        app(OrganizationalUnitService::class)->assignPrimaryUnit($employee, $unit);

        $membership = OrganizationalMembership::query()
            ->where('organizational_unit_id', $unit->id)
            ->where('employee_profile_id', $employee->id)
            ->whereNull('ended_at')
            ->firstOrFail();

        $admin = $this->userWithPermissions([
            'organizational_units.view',
            'organizational_units.update',
            'employees.view',
            'roles.assign',
        ]);

        // People table payload includes the edit-member-roles action for authorized admins.
        $columns = array_map(
            fn (string $c) => ['data' => $c, 'name' => $c, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['full_name', 'employee_number', 'roles', 'primary', 'actions']
        );
        $query = http_build_query(['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $columns, 'search' => ['value' => '', 'regex' => 'false']]);

        $row = $this->actingAs($admin)
            ->getJson("/organization/units/{$unit->id}/members/data?{$query}")
            ->assertOk()
            ->json('data.0');
        $this->assertStringContainsString('edit-member-roles', $row['actions']);

        // Add roleA and roleB to the member.
        $this->actingAs($admin)
            ->put("/organization/units/{$unit->id}/members/{$membership->id}/roles", [
                'role_ids' => [$roleA->id, $roleB->id],
            ])
            ->assertSessionHas('status');

        $this->flushAccess();
        $this->assertTrue($user->fresh()->hasRole($roleA->name));
        $this->assertTrue($user->fresh()->hasRole($roleB->name));
        $this->assertTrue($user->fresh()->can('employees.view'));
        $this->assertTrue($user->fresh()->can('employees.update'));

        // Remove roleA, keep roleB.
        $this->actingAs($admin)
            ->put("/organization/units/{$unit->id}/members/{$membership->id}/roles", [
                'role_ids' => [$roleB->id],
            ])
            ->assertSessionHas('status');

        $this->flushAccess();
        $this->assertFalse($user->fresh()->hasRole($roleA->name));
        $this->assertTrue($user->fresh()->hasRole($roleB->name));
        $this->assertFalse($user->fresh()->can('employees.view'));
        $this->assertTrue($user->fresh()->can('employees.update'));

        // Reject roles not granted to the unit.
        $this->actingAs($admin)
            ->put("/organization/units/{$unit->id}/members/{$membership->id}/roles", [
                'role_ids' => [$unrelatedRole->id],
            ])
            ->assertSessionHasErrors('access');

        // Users without roles.assign are forbidden.
        $limited = $this->userWithPermissions(['organizational_units.update', 'employees.view']);
        $this->actingAs($limited)
            ->put("/organization/units/{$unit->id}/members/{$membership->id}/roles", [
                'role_ids' => [],
            ])
            ->assertForbidden();
    }
}
