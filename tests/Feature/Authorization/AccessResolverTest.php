<?php

namespace Tests\Feature\Authorization;

use App\Authorization\AccessResolver;
use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserPermissionGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AccessResolverTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_effective_scope_uses_current_role_scope_and_returns_null_for_denials(): void
    {
        $role = $this->makeRole('Unit Reader', ['employees.view'], DataScope::Unit);
        $user = User::factory()->create();
        $user->assignRole($role);
        $resolver = app(AccessResolver::class);

        $this->assertSame(DataScope::Unit, $resolver->effectiveScope($user, 'employees.view'));

        UserPermissionGrant::create([
            'user_id' => $user->id,
            'permission_id' => Permission::query()->where('name', 'employees.view')->value('id'),
            'effect' => UserPermissionGrant::DENY,
            'scope_type' => null,
            'scope_id' => null,
            'reason' => 'Suspended pending review',
        ]);
        $resolver->flush();

        $this->assertNull($resolver->effectiveScope($user, 'employees.view'));
    }

    public function test_effective_scope_includes_implied_permissions_but_not_unmapped_scoped_grants(): void
    {
        $role = $this->makeRole('Ticket Settings Manager', ['tickets.manage_settings'], DataScope::UnitTree);
        $user = User::factory()->create();
        $user->assignRole($role);
        $resolver = app(AccessResolver::class);

        $this->assertSame(DataScope::UnitTree, $resolver->effectiveScope($user, 'tickets.manage_types'));

        UserPermissionGrant::create([
            'user_id' => $user->id,
            'permission_id' => Permission::query()->where('name', 'employees.view')->value('id'),
            'effect' => UserPermissionGrant::ALLOW,
            'scope_type' => 'organizational_unit',
            'scope_id' => OrganizationalUnit::factory()->create()->id,
            'reason' => 'Temporary access',
        ]);
        $resolver->flush();

        $this->assertNull($resolver->effectiveScope($user, 'employees.view'));
    }

    public function test_own_employee_view_is_implied_for_employee_queries_but_clamped_to_the_led_hierarchy(): void
    {
        $home = OrganizationalUnit::factory()->create();
        $child = OrganizationalUnit::factory()->create(['parent_id' => $home->id]);
        $outside = OrganizationalUnit::factory()->create();
        $lead = User::factory()->create();
        $leadProfile = EmployeeProfile::factory()->create([
            'user_id' => $lead->id,
            'organizational_unit_id' => $home->id,
        ]);
        $home->forceFill(['lead_employee_profile_id' => $leadProfile->id])->save();
        $lead->assignRole($this->makeRole(
            'Own Employee Reader',
            ['own_employees.view'],
            DataScope::All,
        ));

        $inside = EmployeeProfile::factory()->create(['organizational_unit_id' => $child->id]);
        $outsideProfile = EmployeeProfile::factory()->create(['organizational_unit_id' => $outside->id]);
        $resolver = app(AccessResolver::class);
        $this->flushAccess();

        $this->assertTrue($lead->can('employees.view'));
        $this->assertTrue($lead->can('own_employees.view'));
        $this->assertTrue($resolver->reach($lead, 'employees.view')->covers($inside));
        $this->assertFalse($resolver->reach($lead, 'employees.view')->covers($outsideProfile));
    }

    public function test_unit_owned_role_access_stays_within_its_membership_hierarchy(): void
    {
        $owner = OrganizationalUnit::factory()->create();
        $memberUnit = OrganizationalUnit::factory()->create(['parent_id' => $owner->id]);
        $descendant = OrganizationalUnit::factory()->create(['parent_id' => $memberUnit->id]);
        $outside = OrganizationalUnit::factory()->create();
        $lead = User::factory()->create();
        $leadProfile = EmployeeProfile::factory()->create([
            'user_id' => $lead->id,
            'organizational_unit_id' => $owner->id,
        ]);
        $owner->forceFill(['lead_employee_profile_id' => $leadProfile->id])->save();
        $lead->assignRole($this->makeRole('Unit Owner Access', ['employees.view'], DataScope::All));
        $role = $this->makeRole('Scoped Unit Reader', ['employees.view'], DataScope::All);
        $role->forceFill(['organizational_unit_id' => $owner->id])->save();
        $user = User::factory()->create();
        $employee = EmployeeProfile::factory()->create([
            'user_id' => $user->id,
            'organizational_unit_id' => $memberUnit->id,
        ]);
        $user->assignRole($role);

        $this->flushAccess();
        $resolver = app(AccessResolver::class);
        $this->assertFalse($resolver->capable($user, 'employees.view'));

        $membership = OrganizationalMembership::query()->create([
            'organizational_unit_id' => $memberUnit->id,
            'employee_profile_id' => $employee->id,
            'is_primary' => true,
            'started_at' => now(),
        ]);
        $membership->roles()->attach($role);

        $this->flushAccess();
        $inside = EmployeeProfile::factory()->create(['organizational_unit_id' => $descendant->id]);
        $outsideRecord = EmployeeProfile::factory()->create(['organizational_unit_id' => $outside->id]);

        $this->assertSame(DataScope::UnitTree, $resolver->effectiveScope($user, 'employees.view'));
        $this->assertTrue($resolver->reach($user, 'employees.view')->covers($inside));
        $this->assertFalse($resolver->reach($user, 'employees.view')->covers($outsideRecord));
    }

    public function test_unit_owned_role_access_narrows_when_the_current_unit_lead_loses_a_permission(): void
    {
        $owner = OrganizationalUnit::factory()->create();
        $memberUnit = OrganizationalUnit::factory()->create(['parent_id' => $owner->id]);
        $lead = User::factory()->create();
        $leadProfile = EmployeeProfile::factory()->create([
            'user_id' => $lead->id,
            'organizational_unit_id' => $owner->id,
        ]);
        $owner->forceFill(['lead_employee_profile_id' => $leadProfile->id])->save();
        $leadRole = $this->makeRole('Lead Project Access', ['projects.view'], DataScope::All);
        $lead->assignRole($leadRole);

        $delegatedRole = $this->makeRole('Unit Project Access', ['projects.view'], DataScope::All);
        $delegatedRole->forceFill(['organizational_unit_id' => $owner->id])->save();
        $member = User::factory()->create();
        $memberProfile = EmployeeProfile::factory()->create([
            'user_id' => $member->id,
            'organizational_unit_id' => $memberUnit->id,
        ]);
        $membership = OrganizationalMembership::query()->create([
            'organizational_unit_id' => $memberUnit->id,
            'employee_profile_id' => $memberProfile->id,
            'is_primary' => true,
            'started_at' => now(),
        ]);
        $membership->roles()->attach($delegatedRole);

        $this->flushAccess();
        $resolver = app(AccessResolver::class);
        $this->assertSame(DataScope::UnitTree, $resolver->effectiveScope($member, 'projects.view'));

        $leadRole->syncPermissions();
        $this->flushAccess();

        $this->assertFalse($resolver->capable($member, 'projects.view'));
    }
}
