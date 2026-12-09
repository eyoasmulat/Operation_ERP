<?php

namespace Tests\Feature\Organization;

use App\Authorization\DataScope;
use App\Authorization\PermissionRegistry;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\OrganizationalUnitType;
use App\Models\User;
use App\Services\Access\AccessGrantService;
use App\Services\Access\RoleService;
use App\Services\Organization\OrganizationalUnitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class UnitRolesAndLifecycleTest extends TestCase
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

    /** A person with a login whose primary unit is $unit. */
    private function memberOf(OrganizationalUnit $unit): User
    {
        $user = User::factory()->create();
        $profile = EmployeeProfile::factory()->create(['user_id' => $user->id]);
        $this->units->assignPrimaryUnit($profile, $unit);
        $this->flushAccess();

        return $user;
    }

    public function test_everyone_can_open_their_own_profile_without_any_role(): void
    {
        $user = User::factory()->create();
        $mine = EmployeeProfile::factory()->create(['user_id' => $user->id]);
        $theirs = EmployeeProfile::factory()->create();

        $this->assertTrue($user->can('employees.view', $mine));
        $this->assertFalse($user->can('employees.view', $theirs));
        $this->assertFalse($user->can('employees.update', $mine), 'the baseline is view only');
        $this->assertFalse($user->can('employees.view_sensitive', $mine), 'sensitive fields stay separate');
        $this->assertFalse($user->can('employees.view'), 'the list and menu still need the real permission');

        $this->actingAs($user)->get('/employees')->assertForbidden();
        $this->actingAs($user)->get('/me/employee')->assertRedirect(route('employees.show', $mine));
        $this->actingAs($user)->get("/employees/{$mine->id}")->assertOk();
        $this->actingAs($user)->get("/employees/{$theirs->id}")->assertForbidden();
    }

    public function test_an_explicit_denial_removes_the_baseline_right(): void
    {
        $user = User::factory()->create();
        $mine = EmployeeProfile::factory()->create(['user_id' => $user->id]);

        app(AccessGrantService::class)->deny($user, 'employees.view', 'under review');

        $this->assertFalse($user->can('employees.view', $mine));
    }

    public function test_a_role_given_to_a_unit_reaches_its_members_and_only_them(): void
    {
        $sales = OrganizationalUnit::factory()->create();
        $finance = OrganizationalUnit::factory()->create();
        $member = $this->memberOf($sales);
        $outsider = $this->memberOf($finance);

        $role = $this->makeRole('Exporters', ['employees.export'], DataScope::Own);
        $this->assertFalse($member->can('employees.export'));

        $grant = $this->roles->assignRoleToUnit($sales, $role, 'sales may export');
        $this->flushAccess();

        $this->assertTrue($member->can('employees.export'));
        $this->assertFalse($outsider->can('employees.export'));

        $this->units->assignPrimaryUnit($member->employeeProfile, null);
        $this->flushAccess();
        $this->assertFalse($member->can('employees.export'));

        $this->assertNotNull($grant->fresh());
    }

    public function test_a_unit_role_can_reach_units_below_only_when_asked_to(): void
    {
        $parent = OrganizationalUnit::factory()->create();
        $child = OrganizationalUnit::factory()->create(['parent_id' => $parent->id]);
        $inChild = $this->memberOf($child);
        $role = $this->makeRole('Exporters', ['employees.export'], DataScope::Own);

        $exact = $this->roles->assignRoleToUnit($parent, $role, 'parent only');
        $this->flushAccess();
        $this->assertFalse($inChild->can('employees.export'));

        $this->roles->revokeUnitRole($exact);
        $this->roles->assignRoleToUnit($parent, $role, 'parent and below', includeDescendants: true);
        $this->flushAccess();
        $this->assertTrue($inChild->can('employees.export'));
    }

    public function test_a_unit_role_stops_when_revoked_expired_or_the_unit_is_switched_off(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $member = $this->memberOf($unit);
        $role = $this->makeRole('Exporters', ['employees.export'], DataScope::Own);

        $grant = $this->roles->assignRoleToUnit($unit, $role, 'temporary', expiresAt: now()->addHour());
        $this->flushAccess();
        $this->assertTrue($member->can('employees.export'));

        $this->travel(2)->hours();
        $this->flushAccess();
        $this->assertFalse($member->can('employees.export'), 'expired');

        $this->roles->assignRoleToUnit($unit, $role, 'again');
        $this->flushAccess();
        $this->assertTrue($member->can('employees.export'));

        $this->units->deactivate($unit);
        $this->flushAccess();
        $this->assertFalse($member->can('employees.export'), 'switched off');

        $this->assertNotNull($grant);
    }

    public function test_an_inactive_role_gives_nothing_through_a_unit(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $member = $this->memberOf($unit);
        $role = $this->makeRole('Exporters', ['employees.export'], DataScope::Own);

        $this->roles->assignRoleToUnit($unit, $role, 'x');
        $this->roles->deactivate($role);
        $this->flushAccess();

        $this->assertFalse($member->can('employees.export'));
    }

    public function test_roles_can_only_be_given_to_units_by_someone_who_may_assign_roles(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $role = $this->makeRole('Exporters', ['employees.export'], DataScope::Own);
        $payload = ['role_id' => $role->id, 'reason' => 'needs it'];

        $this->actingAs($this->userWithPermissions(['organizational_units.update']))
            ->post("/organization/units/{$unit->id}/roles", $payload)->assertForbidden();

        $this->actingAs($this->userWithPermissions(['roles.assign']))
            ->post("/organization/units/{$unit->id}/roles", $payload)->assertSessionHas('status');

        $this->assertSame(1, OrganizationalUnitRole::query()->where('organizational_unit_id', $unit->id)->count());
    }

    public function test_the_last_administrator_cannot_be_removed_through_a_unit(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $admin = $this->memberOf($unit);
        $role = $this->makeRole('Unit administrators', app(PermissionRegistry::class)->criticalNames());

        $grant = $this->roles->assignRoleToUnit($unit, $role, 'admins live here');
        $this->flushAccess();
        $this->assertTrue($admin->can('roles.assign'));

        $this->assertBlockedAsLastAdministrator(fn () => $this->roles->revokeUnitRole($grant));
        $this->assertBlockedAsLastAdministrator(fn () => $this->units->deactivate($unit));
        $this->assertBlockedAsLastAdministrator(fn () => $this->units->assignPrimaryUnit($admin->employeeProfile, null));
    }

    public function test_a_unit_outside_its_dates_gives_its_members_no_access(): void
    {
        $group = OrganizationalUnit::factory()->create(['type' => 'working_group', 'ends_on' => now()->addDay()->toDateString()]);
        $member = $this->memberOf($group);
        $colleague = EmployeeProfile::factory()->create(['organizational_unit_id' => $group->id]);

        $role = $this->makeRole('Group viewers', ['employees.view'], DataScope::Unit);
        $this->roles->assignRole($member, $role);
        $this->flushAccess();

        $this->assertTrue($member->can('employees.view', $colleague));
        $this->assertSame('active', $group->fresh()->lifecycleStatus());

        $this->travel(2)->days();
        $this->flushAccess();

        $this->assertFalse($member->can('employees.view', $colleague), 'the working group has ended');
        $this->assertSame('ended', $group->fresh()->lifecycleStatus());
    }

    public function test_dates_are_validated_and_ended_units_take_no_new_people(): void
    {
        $editor = $this->userWithPermissions(['organizational_units.view', 'organizational_units.create', 'organizational_units.update', 'employees.view']);
        $base = ['name' => 'Launch team', 'code' => 'LCH', 'type' => 'working_group'];

        $this->actingAs($editor)->post('/organization/units', [...$base, 'starts_on' => now()->addDays(10)->toDateString(), 'ends_on' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('ends_on');

        $this->actingAs($editor)->post('/organization/units', [...$base, 'starts_on' => now()->subDays(30)->toDateString(), 'ends_on' => now()->subDay()->toDateString()])
            ->assertSessionHasNoErrors();

        $ended = OrganizationalUnit::query()->where('code', 'LCH')->firstOrFail();
        $this->assertSame('ended', $ended->lifecycleStatus());

        $person = EmployeeProfile::factory()->create();
        $this->actingAs($editor)->post("/organization/units/{$ended->id}/members", ['employee_profile_id' => $person->id])
            ->assertSessionHasErrors('access');
    }

    public function test_a_unit_has_a_lead_chosen_from_people_the_editor_may_see(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $lead = EmployeeProfile::factory()->create();
        $payload = ['name' => 'Team', 'type' => 'team', 'lead_employee_profile_id' => $lead->id];

        $this->actingAs($this->userWithPermissions(['organizational_units.update']))
            ->put("/organization/units/{$unit->id}", $payload)->assertSessionHasErrors('lead_employee_profile_id');

        $this->actingAs($this->userWithPermissions(['organizational_units.update', 'employees.view']))
            ->put("/organization/units/{$unit->id}", $payload)->assertSessionHasNoErrors();

        $this->assertSame($lead->id, $unit->fresh()->lead_employee_profile_id);
    }

    public function test_unit_types_are_managed_and_enforced(): void
    {
        $viewer = $this->userWithPermissions(['organizational_units.view', 'organizational_units.create']);
        $admin = $this->userWithPermissions(['organizational_units.view', 'organizational_units.create', 'organizational_units.update']);

        $this->actingAs($this->userWithPermissions([]))->get('/organization/types')->assertForbidden();
        $this->actingAs($viewer)->get('/organization/types')->assertOk();
        $this->actingAs($viewer)->post('/organization/types', ['label' => 'Task force'])->assertForbidden();

        $this->actingAs($admin)->post('/organization/types', ['label' => 'Task force'])->assertSessionHasNoErrors();
        $this->assertTrue(OrganizationalUnitType::query()->where('key', 'task_force')->where('is_active', true)->exists());
        $this->actingAs($admin)->post('/organization/types', ['label' => 'Task force'])->assertSessionHasErrors('key');

        $this->actingAs($admin)->post('/organization/units', ['name' => 'Alpha', 'type' => 'task_force'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/organization/units', ['name' => 'Beta', 'type' => 'galaxy'])->assertSessionHasErrors('type');

        // Switched off: existing units keep it, new ones cannot use it.
        $type = OrganizationalUnitType::query()->where('key', 'task_force')->firstOrFail();
        $this->actingAs($admin)->post("/organization/types/{$type->id}/deactivate")->assertSessionHas('status');

        $alpha = OrganizationalUnit::query()->where('name', 'Alpha')->firstOrFail();
        $this->actingAs($admin)->put("/organization/units/{$alpha->id}", ['name' => 'Alpha 2', 'type' => 'task_force'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/organization/units', ['name' => 'Gamma', 'type' => 'task_force'])->assertSessionHasErrors('type');

        $this->actingAs($admin)->put("/organization/types/{$type->id}", ['label' => 'Task forces'])->assertSessionHas('status');
        $this->assertSame('Task forces', $type->fresh()->label);
    }

    public function test_revoking_a_unit_role_removes_it_from_affected_unit_members(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $otherUnit = OrganizationalUnit::factory()->create();
        $member = $this->memberOf($unit);
        $dualMember = $this->memberOf($unit);
        $this->units->addMember($otherUnit, $dualMember->employeeProfile);

        $role = $this->makeRole('Exporters', ['employees.export'], DataScope::Own);
        $grant = $this->roles->assignRoleToUnit($unit, $role, 'grant to unit');
        $this->roles->assignRoleToUnit($otherUnit, $role, 'grant to other unit');

        $memberMembership = $member->employeeProfile->memberships()->where('organizational_unit_id', $unit->id)->firstOrFail();
        $dualUnitMembership = $dualMember->employeeProfile->memberships()->where('organizational_unit_id', $unit->id)->firstOrFail();
        $dualOtherMembership = $dualMember->employeeProfile->memberships()->where('organizational_unit_id', $otherUnit->id)->firstOrFail();

        $this->units->updateMemberRoles($memberMembership, [$role->id]);
        $this->units->updateMemberRoles($dualUnitMembership, [$role->id]);
        $this->units->updateMemberRoles($dualOtherMembership, [$role->id]);
        $this->flushAccess();

        $this->assertTrue($member->fresh()->can('employees.export'));
        $this->assertTrue($dualMember->fresh()->can('employees.export'));

        $this->roles->revokeUnitRole($grant);
        $this->flushAccess();

        $this->assertDatabaseMissing('organizational_membership_roles', [
            'organizational_membership_id' => $memberMembership->id,
            'role_id' => $role->id,
        ]);
        $this->assertDatabaseMissing('organizational_membership_roles', [
            'organizational_membership_id' => $dualUnitMembership->id,
            'role_id' => $role->id,
        ]);
        $this->assertDatabaseHas('organizational_membership_roles', [
            'organizational_membership_id' => $dualOtherMembership->id,
            'role_id' => $role->id,
        ]);

        $this->assertFalse($member->fresh()->hasRole($role));
        $this->assertFalse($member->fresh()->can('employees.export'));
        $this->assertTrue($dualMember->fresh()->hasRole($role));
        $this->assertTrue($dualMember->fresh()->can('employees.export'));
    }

    public function test_revoked_unit_roles_stay_out_of_unit_roles_table_until_readded(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $role = $this->makeRole('Unit Reviewer', ['employees.view'], DataScope::Unit);
        $admin = $this->userWithPermissions(['organizational_units.view', 'roles.view', 'roles.assign']);

        $grant = $this->roles->assignRoleToUnit($unit, $role, 'initial grant');

        $this->actingAs($admin)
            ->getJson("/organization/units/{$unit->id}/roles/data")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->roles->revokeUnitRole($grant);

        $this->actingAs($admin)
            ->getJson("/organization/units/{$unit->id}/roles/data")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->roles->assignRoleToUnit($unit, $role, 're-added');

        $this->actingAs($admin)
            ->getJson("/organization/units/{$unit->id}/roles/data")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
