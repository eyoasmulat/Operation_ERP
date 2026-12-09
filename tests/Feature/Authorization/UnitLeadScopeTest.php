<?php

namespace Tests\Feature\Authorization;

use App\Authorization\UnitLeadScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class UnitLeadScopeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_a_lead_scope_contains_the_led_unit_and_its_descendants_only(): void
    {
        $user = User::factory()->create();
        $lead = EmployeeProfile::factory()->create(['user_id' => $user->id]);
        $outsideParent = OrganizationalUnit::factory()->create();
        $ledUnit = OrganizationalUnit::factory()->create([
            'parent_id' => $outsideParent->id,
            'lead_employee_profile_id' => $lead->id,
        ]);
        $child = OrganizationalUnit::factory()->create(['parent_id' => $ledUnit->id]);
        $grandchild = OrganizationalUnit::factory()->create(['parent_id' => $child->id]);
        $sibling = OrganizationalUnit::factory()->create(['parent_id' => $outsideParent->id]);
        $scope = app(UnitLeadScope::class);

        $this->assertSame([$ledUnit->id], $scope->ledUnitIds($user));
        $this->assertTrue($scope->isInLedSubtree($user, $ledUnit));
        $this->assertTrue($scope->isInLedSubtree($user, $child));
        $this->assertTrue($scope->isInLedSubtree($user, $grandchild));
        $this->assertFalse($scope->isInLedSubtree($user, $outsideParent));
        $this->assertFalse($scope->isInLedSubtree($user, $sibling));
    }

    public function test_a_user_without_a_lead_position_has_no_unit_lead_scope(): void
    {
        $user = User::factory()->create();
        $unit = OrganizationalUnit::factory()->create();
        $scope = app(UnitLeadScope::class);

        $this->assertSame([], $scope->ledUnitIds($user));
        $this->assertFalse($scope->isInLedSubtree($user, $unit));
    }

    public function test_a_lead_position_does_not_grant_module_permissions(): void
    {
        $user = User::factory()->create();
        $lead = EmployeeProfile::factory()->create(['user_id' => $user->id]);
        OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $lead->id]);

        $this->assertFalse($user->can('organizational_units.create'));
        $this->assertFalse($user->can('roles.assign'));
    }

    public function test_existing_module_permissions_remain_available_independently_of_lead_scope(): void
    {
        $user = $this->userWithPermissions(['organizational_units.create', 'roles.assign']);
        $this->assertTrue($user->can('organizational_units.create'));
        $this->assertTrue($user->can('roles.assign'));
    }
}
