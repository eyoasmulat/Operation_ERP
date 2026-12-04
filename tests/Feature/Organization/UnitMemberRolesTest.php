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

    public function test_a_unit_lead_can_assign_only_a_scoped_role_within_their_hierarchy(): void
    {
        $owner = OrganizationalUnit::factory()->create();
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.update',
            'own_roles.create',
            'own_roles.assign',
            'own_employees.view',
            'projects.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create([
            'user_id' => $lead->id,
            'organizational_unit_id' => $owner->id,
        ]);
        $owner->forceFill(['lead_employee_profile_id' => $leadProfile->id])->save();
        $child = OrganizationalUnit::factory()->create(['parent_id' => $owner->id]);
        $role = $this->roles->create([
            'name' => 'Delegated Project Viewer',
            'data_scope' => DataScope::All,
            'organizational_unit_id' => $owner->id,
            'permissions' => ['projects.view'],
        ], $lead);
        $this->roles->assignRoleToUnit($child, $role, 'team project access', actor: $lead);
        $member = User::factory()->create();
        $employee = EmployeeProfile::factory()->create([
            'user_id' => $member->id,
        ]);
        $parentMembership = $this->units->addMember($owner, $employee, primary: true);

        $this->actingAs($lead)
            ->post("/organization/units/{$child->id}/members/{$parentMembership->id}/transfer", [
                'role_ids' => [$role->id],
            ])
            ->assertSessionHas('status');

        $this->flushAccess();
        $this->assertNotNull($parentMembership->fresh()->ended_at);
        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $child->id,
            'employee_profile_id' => $employee->id,
            'ended_at' => null,
            'is_primary' => true,
        ]);
        $this->assertSame($child->id, $employee->fresh()->organizational_unit_id);
        $this->assertTrue($member->fresh()->can('projects.view'));
    }

    public function test_parent_people_table_includes_descendant_members_and_routes_role_updates_to_their_unit(): void
    {
        $owner = OrganizationalUnit::factory()->create();
        $child = OrganizationalUnit::factory()->create(['parent_id' => $owner->id]);
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.update',
            'own_roles.create',
            'own_roles.assign',
            'own_employees.view',
            'projects.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create([
            'user_id' => $lead->id,
            'organizational_unit_id' => $owner->id,
        ]);
        $owner->forceFill(['lead_employee_profile_id' => $leadProfile->id])->save();
        $role = $this->roles->create([
            'name' => 'Child Unit Project Viewer',
            'data_scope' => DataScope::All,
            'organizational_unit_id' => $child->id,
            'permissions' => ['projects.view'],
        ], $lead);
        $this->roles->assignRoleToUnit($child, $role, 'Child unit access', actor: $lead);
        $employee = EmployeeProfile::factory()->create([
            'full_name' => 'Child Unit Member',
            'organizational_unit_id' => $owner->id,
        ]);
        $membership = $this->units->addMember($child, $employee);

        $page = $this->actingAs($lead)
            ->get("/organization/units/{$owner->id}/edit")
            ->assertOk()
            ->inertiaPage()['props'];

        $this->assertSame(
            $role->id,
            $page['unit_assigned_roles_by_unit'][$child->id][0]['id'],
        );

        $columns = array_map(
            fn (string $column) => ['data' => $column, 'name' => $column, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['full_name', 'employee_number', 'unit', 'roles', 'primary', 'actions']
        );
        $query = http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'columns' => $columns,
            'search' => ['value' => '', 'regex' => 'false'],
        ]);
        $row = $this->actingAs($lead)
            ->getJson("/organization/units/{$owner->id}/members/data?{$query}")
            ->assertOk()
            ->json('data.0');

        $this->assertStringContainsString('data-unit-id="'.$child->id.'"', $row['actions']);

        $this->actingAs($lead)
            ->put("/organization/units/{$child->id}/members/{$membership->id}/roles", [
                'role_ids' => [$role->id],
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('organizational_membership_roles', [
            'organizational_membership_id' => $membership->id,
            'role_id' => $role->id,
        ]);
    }

    public function test_a_unit_lead_can_assign_roles_to_their_home_unit_without_editing_it(): void
    {
        $home = OrganizationalUnit::factory()->create();
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.update',
            'own_roles.create',
            'own_roles.assign',
            'projects.view',
        ]);
        $profile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $home->forceFill(['lead_employee_profile_id' => $profile->id])->save();
        $role = $this->roles->create([
            'name' => 'Home Unit Project Viewer',
            'data_scope' => DataScope::All,
            'organizational_unit_id' => $home->id,
            'permissions' => ['projects.view'],
        ], $lead);

        $this->actingAs($lead)
            ->post("/organization/units/{$home->id}/roles", [
                'role_id' => $role->id,
                'reason' => 'Home unit access',
            ])
            ->assertSessionHas('status');

        $this->actingAs($lead)->put("/organization/units/{$home->id}", [
            'name' => 'Changed home',
            'type' => $home->type,
        ])->assertForbidden();

        $this->assertSame($home->name, $home->fresh()->name);
        $this->assertDatabaseHas('organizational_unit_roles', [
            'organizational_unit_id' => $home->id,
            'role_id' => $role->id,
            'revoked_at' => null,
        ]);
    }

    public function test_a_unit_lead_cannot_add_people_from_the_app_directory_to_a_unit(): void
    {
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.update',
            'own_employees.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $parent = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $parent->id]);
        $unassigned = EmployeeProfile::factory()->create();

        $this->actingAs($lead)
            ->post("/organization/units/{$child->id}/members", [
                'employee_profile_id' => $unassigned->id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('organizational_memberships', [
            'organizational_unit_id' => $child->id,
            'employee_profile_id' => $unassigned->id,
            'ended_at' => null,
        ]);
    }

    public function test_a_unit_lead_without_role_assignment_permission_cannot_assign_roles_during_a_move(): void
    {
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.update',
            'own_employees.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $parent = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $parent->id]);
        $member = EmployeeProfile::factory()->create();
        $membership = $this->units->addMember($parent, $member);
        $role = $this->makeRole('Child-only role', ['projects.view']);
        $this->roles->assignRoleToUnit($child, $role, 'available to unit members');

        $this->actingAs($lead)
            ->post("/organization/units/{$child->id}/members/{$membership->id}/transfer", [
                'role_ids' => [$role->id],
            ])
            ->assertForbidden();

        $this->assertNull($membership->fresh()->ended_at);
        $this->assertDatabaseMissing('organizational_memberships', [
            'organizational_unit_id' => $child->id,
            'employee_profile_id' => $member->id,
            'ended_at' => null,
        ]);
    }

    public function test_a_unit_lead_only_receives_parent_members_as_transfer_options(): void
    {
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.update',
            'own_employees.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $parent = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $parent->id]);
        $parentMember = EmployeeProfile::factory()->create([
            'full_name' => 'Parent Member',
            'organizational_unit_id' => $parent->id,
        ]);
        EmployeeProfile::factory()->create(['full_name' => 'Unassigned Employee']);
        $this->units->addMember($parent, $parentMember, primary: true);

        $props = $this->actingAs($lead)
            ->get("/organization/units/{$child->id}/edit")
            ->assertOk()
            ->inertiaPage()['props'];

        $this->assertSame([$parentMember->id], collect($props['parent_members'])->pluck('employee_profile_id')->all());
        $this->assertSame([], $props['candidates']);
        $this->assertStringNotContainsString('Unassigned Employee', json_encode($props, JSON_THROW_ON_ERROR));
    }

    public function test_a_unit_lead_cannot_transfer_a_member_from_outside_the_childs_parent(): void
    {
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.update',
            'own_employees.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $parent = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $parent->id]);
        $outsideUnit = OrganizationalUnit::factory()->create();
        $member = EmployeeProfile::factory()->create();
        $outsideMembership = $this->units->addMember($outsideUnit, $member);

        $this->actingAs($lead)
            ->post("/organization/units/{$child->id}/members/{$outsideMembership->id}/transfer", [
                'role_ids' => [],
            ])
            ->assertForbidden();

        $this->assertNull($outsideMembership->fresh()->ended_at);
        $this->assertDatabaseMissing('organizational_memberships', [
            'organizational_unit_id' => $child->id,
            'employee_profile_id' => $member->id,
            'ended_at' => null,
        ]);
    }

    public function test_a_unit_lead_must_move_a_parent_member_when_assigning_them_as_child_lead(): void
    {
        $lead = $this->userWithPermissions([
            'own_organizational_units.create',
            'own_organizational_units.update',
            'own_employees.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $parent = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $newLead = EmployeeProfile::factory()->create(['organizational_unit_id' => $parent->id]);
        $parentMembership = $this->units->addMember($parent, $newLead, primary: true);

        $this->actingAs($lead)->post('/organization/units', [
            'name' => 'Managed child',
            'type' => 'team',
            'parent_id' => $parent->id,
            'lead_employee_profile_id' => $newLead->id,
        ])->assertSessionHas('status');

        $child = OrganizationalUnit::query()->where('name', 'Managed child')->firstOrFail();
        $this->assertSame($newLead->id, $child->lead_employee_profile_id);
        $this->assertNotNull($parentMembership->fresh()->ended_at);
        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $child->id,
            'employee_profile_id' => $newLead->id,
            'ended_at' => null,
        ]);
    }

    public function test_a_creator_assigning_a_lead_on_unit_creation_also_adds_unit_membership(): void
    {
        $creator = $this->userWithPermissions([
            'organizational_units.create',
            'employees.view',
        ]);
        $newLead = EmployeeProfile::factory()->create();

        $this->actingAs($creator)->post('/organization/units', [
            'name' => 'Led department',
            'type' => 'department',
            'lead_employee_profile_id' => $newLead->id,
        ])->assertSessionHas('status');

        $unit = OrganizationalUnit::query()->where('name', 'Led department')->firstOrFail();
        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $unit->id,
            'employee_profile_id' => $newLead->id,
            'ended_at' => null,
            'is_primary' => false,
        ]);
    }

    public function test_an_administrator_assigning_a_lead_also_adds_a_non_primary_membership(): void
    {
        $administrator = $this->userWithPermissions([
            'organizational_units.update',
            'employees.view',
        ]);
        $unit = OrganizationalUnit::factory()->create();
        $primaryUnit = OrganizationalUnit::factory()->create();
        $newLead = EmployeeProfile::factory()->create();
        $this->units->addMember($primaryUnit, $newLead, primary: true);

        $this->actingAs($administrator)->put("/organization/units/{$unit->id}", [
            'name' => $unit->name,
            'type' => $unit->type,
            'lead_employee_profile_id' => $newLead->id,
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $unit->id,
            'employee_profile_id' => $newLead->id,
            'ended_at' => null,
            'is_primary' => false,
        ]);
        $this->assertSame($primaryUnit->id, $newLead->fresh()->organizational_unit_id);
    }

    public function test_saving_a_unit_repairs_membership_for_its_existing_lead(): void
    {
        $administrator = $this->userWithPermissions([
            'organizational_units.update',
            'employees.view',
        ]);
        $unit = OrganizationalUnit::factory()->create();
        $existingLead = EmployeeProfile::factory()->create();
        $unit->forceFill(['lead_employee_profile_id' => $existingLead->id])->save();

        $this->actingAs($administrator)->put("/organization/units/{$unit->id}", [
            'name' => $unit->name,
            'type' => $unit->type,
            'lead_employee_profile_id' => $existingLead->id,
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $unit->id,
            'employee_profile_id' => $existingLead->id,
            'ended_at' => null,
            'is_primary' => false,
        ]);
    }

    public function test_an_administrator_assigning_a_parent_member_as_child_lead_moves_them_into_the_child(): void
    {
        $administrator = $this->userWithPermissions([
            'organizational_units.update',
            'employees.view',
        ]);
        $parent = OrganizationalUnit::factory()->create();
        $child = OrganizationalUnit::factory()->create(['parent_id' => $parent->id]);
        $newLead = EmployeeProfile::factory()->create(['organizational_unit_id' => $parent->id]);
        $parentMembership = $this->units->addMember($parent, $newLead, primary: true);

        $this->actingAs($administrator)->put("/organization/units/{$child->id}", [
            'name' => $child->name,
            'type' => $child->type,
            'parent_id' => $parent->id,
            'lead_employee_profile_id' => $newLead->id,
        ])->assertSessionHas('status');

        $this->assertNotNull($parentMembership->fresh()->ended_at);
        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $child->id,
            'employee_profile_id' => $newLead->id,
            'ended_at' => null,
            'is_primary' => true,
        ]);
    }

    public function test_assigning_an_existing_child_member_as_lead_ends_their_parent_membership(): void
    {
        $lead = $this->userWithPermissions([
            'own_organizational_units.update',
            'own_employees.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $parent = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $parent->id]);
        $newLead = EmployeeProfile::factory()->create();
        $parentMembership = $this->units->addMember($parent, $newLead, primary: true);
        $this->units->addMember($child, $newLead);

        $this->actingAs($lead)->put("/organization/units/{$child->id}", [
            'name' => $child->name,
            'type' => $child->type,
            'parent_id' => $parent->id,
            'lead_employee_profile_id' => $newLead->id,
        ])->assertSessionHas('status');

        $this->assertNotNull($parentMembership->fresh()->ended_at);
        $this->assertDatabaseHas('organizational_memberships', [
            'organizational_unit_id' => $child->id,
            'employee_profile_id' => $newLead->id,
            'ended_at' => null,
            'is_primary' => true,
        ]);
        $this->assertSame($child->id, $newLead->fresh()->organizational_unit_id);
    }

    public function test_unit_lead_role_pickers_only_offer_roles_within_their_current_permission_pool(): void
    {
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'own_organizational_units.update',
            'own_employees.view',
            'own_roles.assign',
            'projects.view',
        ]);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $owner = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $unit = OrganizationalUnit::factory()->create(['parent_id' => $owner->id]);

        $visibleRole = $this->makeRole('Delegated Projects', ['projects.view']);
        $visibleRole->forceFill(['organizational_unit_id' => $owner->id])->save();
        $hiddenRole = $this->makeRole('Delegated Employees', ['employees.view']);
        $hiddenRole->forceFill(['organizational_unit_id' => $owner->id])->save();

        $this->roles->assignRoleToUnit($unit, $visibleRole, 'visible role');
        $this->roles->assignRoleToUnit($unit, $hiddenRole, 'outside current pool');

        $props = $this->actingAs($lead)
            ->get("/organization/units/{$unit->id}/edit")
            ->assertOk()
            ->inertiaPage()['props'];

        $this->assertContains($visibleRole->id, collect($props['role_options'])->pluck('id')->all());
        $this->assertNotContains($hiddenRole->id, collect($props['role_options'])->pluck('id')->all());
        $this->assertContains($visibleRole->id, collect($props['individual_role_options'])->pluck('id')->all());
        $this->assertNotContains($hiddenRole->id, collect($props['individual_role_options'])->pluck('id')->all());
        $this->assertContains($visibleRole->id, collect($props['unit_assigned_roles'])->pluck('id')->all());
        $this->assertNotContains($hiddenRole->id, collect($props['unit_assigned_roles'])->pluck('id')->all());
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
