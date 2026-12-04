<?php

namespace Tests\Feature\Organization;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Organization\OrganizationalUnitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class OrganizationalUnitAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = ['organizational_units.view', 'organizational_units.create', 'organizational_units.update', 'organizational_units.deactivate', 'employees.view'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function unit(string $name, ?OrganizationalUnit $parent = null): OrganizationalUnit
    {
        return OrganizationalUnit::factory()->create(['name' => $name, 'parent_id' => $parent?->id]);
    }

    public function test_the_structure_page_requires_permission_and_shows_the_hierarchy(): void
    {
        $this->get('/organization/units')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/organization/units')->assertForbidden();

        $root = $this->unit('A Root');
        $child = $this->unit('B Child', $root);
        $this->unit('C Grandchild', $child);
        $this->unit('D Other');

        $viewer = $this->userWithPermissions(['organizational_units.view']);

        $this->actingAs($viewer)
            ->get('/organization/units')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('organization/units/index')
                ->where('can.create', false)
            );

        // The rows now come from the Yajra endpoint, still in hierarchy order (no sort requested).
        $columns = array_map(fn (string $c) => ['data' => $c, 'name' => $c, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']], ['name', 'code']);
        $rows = $this->actingAs($viewer)
            ->getJson('/organization/units/data?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 25, 'columns' => $columns, 'search' => ['value' => '', 'regex' => 'false']]))
            ->assertOk()
            ->json('data');

        $this->assertCount(4, $rows);
        foreach (['A Root', 'B Child', 'C Grandchild', 'D Other'] as $i => $name) {
            $this->assertStringContainsString($name, $rows[$i]['name']);
        }
    }

    public function test_units_are_created_with_permission_and_validated(): void
    {
        $payload = ['name' => 'Sales', 'code' => 'SAL', 'type' => 'department'];

        $this->actingAs($this->userWithPermissions(['organizational_units.view']))->post('/organization/units', $payload)->assertForbidden();

        $creator = $this->userWithPermissions(['organizational_units.view', 'organizational_units.create']);

        $response = $this->actingAs($creator)->post('/organization/units', $payload);
        $unit = OrganizationalUnit::query()->where('code', 'SAL')->firstOrFail();
        $response->assertRedirect(route('organization.units.edit', $unit));
        $this->assertTrue($unit->is_active);

        $this->actingAs($creator)->post('/organization/units', $payload)->assertSessionHasErrors('code');
        $this->actingAs($creator)->post('/organization/units', ['type' => 'team'])->assertSessionHasErrors('name');
        $this->actingAs($creator)->post('/organization/units', [...$payload, 'code' => 'X', 'parent_id' => 99999])->assertSessionHasErrors('parent_id');

        $this->actingAs($creator)->post('/organization/units', ['name' => 'Inbound', 'type' => 'team', 'parent_id' => $unit->id])->assertSessionHas('status');
        $this->assertSame($unit->id, OrganizationalUnit::query()->where('name', 'Inbound')->value('parent_id'));
    }

    public function test_a_lead_can_create_only_under_their_led_hierarchy(): void
    {
        $root = $this->unit('Led root');
        $outside = $this->unit('Outside root');
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'organizational_units.create',
            'organizational_units.update',
            'employees.view',
        ]);
        $profile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $root->update(['lead_employee_profile_id' => $profile->id]);

        $this->actingAs($lead)->post('/organization/units', [
            'name' => 'Allowed child',
            'type' => 'team',
            'parent_id' => $root->id,
        ])->assertSessionHas('status');

        $child = OrganizationalUnit::query()->where('name', 'Allowed child')->firstOrFail();
        $this->assertSame($root->id, $child->parent_id);

        $this->actingAs($lead)->post('/organization/units', [
            'name' => 'Outside child',
            'type' => 'team',
            'parent_id' => $outside->id,
        ])->assertSessionHasErrors('parent_id');

        $this->actingAs($lead)->post('/organization/units', [
            'name' => 'Unexpected root',
            'type' => 'team',
        ])->assertSessionHasErrors('parent_id');

        $this->assertDatabaseMissing('organizational_units', ['name' => 'Outside child']);
        $this->assertDatabaseMissing('organizational_units', ['name' => 'Unexpected root']);
    }

    public function test_a_lead_cannot_edit_or_move_units_outside_their_hierarchy(): void
    {
        $root = $this->unit('Led root');
        $child = $this->unit('Child', $root);
        $outside = $this->unit('Outside root');
        $lead = $this->userWithPermissions([
            'own_organizational_units.view',
            'organizational_units.update',
            'employees.view',
        ]);
        $profile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $root->update(['lead_employee_profile_id' => $profile->id]);

        $this->actingAs($lead)->put("/organization/units/{$child->id}", [
            'name' => 'Child',
            'type' => 'team',
            'parent_id' => $outside->id,
        ])->assertSessionHasErrors('parent_id');

        $this->actingAs($lead)->put("/organization/units/{$outside->id}", [
            'name' => 'Changed outside',
            'type' => 'team',
        ])->assertForbidden();

        $this->assertSame($root->id, $child->fresh()->parent_id);
        $this->assertSame('Outside root', $outside->fresh()->name);
    }

    public function test_unit_table_only_returns_a_leads_subtree(): void
    {
        $root = $this->unit('Led root');
        $child = $this->unit('Child', $root);
        $outside = $this->unit('Outside root');
        $lead = $this->userWithPermissions(['own_organizational_units.view']);
        $profile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $root->update(['lead_employee_profile_id' => $profile->id]);

        $rows = $this->actingAs($lead)->getJson('/organization/units/data?draw=1&start=0&length=25')
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $rows);
        $this->assertStringContainsString('Led root', json_encode($rows));
        $this->assertStringContainsString('Child', json_encode($rows));
        $this->assertStringNotContainsString('Outside root', json_encode($rows));

        $this->actingAs($lead)->get("/organization/units/{$child->id}/edit")->assertOk();
        $this->actingAs($lead)->get("/organization/units/{$outside->id}/edit")->assertForbidden();

        $export = $this->actingAs($lead)
            ->get(route('organization.units.export'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Led root', $export);
        $this->assertStringNotContainsString('Outside root', $export);
    }

    public function test_global_unit_view_permission_is_not_restricted_by_lead_assignment(): void
    {
        $led = $this->unit('Led root');
        $outside = $this->unit('Outside root');
        $viewer = $this->userWithPermissions(['organizational_units.view']);
        $profile = EmployeeProfile::factory()->create(['user_id' => $viewer->id]);
        $led->update(['lead_employee_profile_id' => $profile->id]);

        $rows = $this->actingAs($viewer)
            ->getJson('/organization/units/data?draw=1&start=0&length=25')
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $rows);
        $this->actingAs($viewer)->get("/organization/units/{$outside->id}/edit")->assertOk();
    }

    public function test_own_unit_view_permission_without_a_lead_assignment_shows_no_units(): void
    {
        $unit = $this->unit('Not assigned');
        $viewer = $this->userWithPermissions(['own_organizational_units.view']);

        $this->actingAs($viewer)
            ->getJson('/organization/units/data?draw=1&start=0&length=25')
            ->assertOk()
            ->assertJsonPath('data', []);

        $this->actingAs($viewer)->get("/organization/units/{$unit->id}/edit")->assertForbidden();
    }

    public function test_the_editor_never_offers_a_unit_its_own_sub_units_as_parent(): void
    {
        $a = $this->unit('A');
        $b = $this->unit('B', $a);
        $c = $this->unit('C', $b);
        $d = $this->unit('D');

        $this->actingAs($this->userWithPermissions(['organizational_units.view']))
            ->get("/organization/units/{$a->id}/edit")
            ->assertInertia(fn (Assert $page) => $page
                ->component('organization/units/form')
                ->where('parents', fn ($parents) => collect($parents)->pluck('id')->all() === [$d->id])
            );

        $this->assertNotNull($c);
    }

    public function test_a_unit_cannot_be_moved_under_itself_or_its_own_descendants(): void
    {
        $a = $this->unit('A');
        $b = $this->unit('B', $a);
        $editor = $this->userWithPermissions(['organizational_units.view', 'organizational_units.update']);
        $payload = fn (?int $parent) => ['name' => 'A', 'type' => 'department', 'parent_id' => $parent];

        $this->actingAs($editor)->put("/organization/units/{$a->id}", $payload($b->id))->assertSessionHasErrors('access');
        $this->actingAs($editor)->put("/organization/units/{$a->id}", $payload($a->id))->assertSessionHasErrors('access');
        $this->assertNull($a->fresh()->parent_id);

        // A legitimate move works.
        $other = $this->unit('Other');
        $this->actingAs($editor)->put("/organization/units/{$b->id}", ['name' => 'B', 'type' => 'team', 'parent_id' => $other->id])->assertSessionHas('status');
        $this->assertSame($other->id, $b->fresh()->parent_id);
    }

    public function test_editing_deactivating_and_adding_people_each_need_their_own_permission(): void
    {
        $unit = $this->unit('Locked');
        $viewer = $this->userWithPermissions(['organizational_units.view', 'employees.view']);
        $employee = EmployeeProfile::factory()->create();

        $this->actingAs($viewer)->put("/organization/units/{$unit->id}", ['name' => 'X', 'type' => 'team'])->assertForbidden();
        $this->actingAs($viewer)->post("/organization/units/{$unit->id}/deactivate")->assertForbidden();
        $this->actingAs($viewer)->post("/organization/units/{$unit->id}/activate")->assertForbidden();
        $this->actingAs($viewer)->post("/organization/units/{$unit->id}/members", ['employee_profile_id' => $employee->id])->assertForbidden();

        $this->assertSame('Locked', $unit->fresh()->name);
        $this->assertTrue($unit->fresh()->is_active);
    }

    public function test_a_unit_with_active_sub_units_cannot_be_deactivated_and_a_child_cannot_outlive_an_inactive_parent(): void
    {
        $parent = $this->unit('Parent');
        $child = $this->unit('Child', $parent);
        $manager = $this->userWithPermissions(self::ALL);

        $this->actingAs($manager)->post("/organization/units/{$parent->id}/deactivate")->assertSessionHasErrors('access');
        $this->assertTrue($parent->fresh()->is_active);

        $this->actingAs($manager)->post("/organization/units/{$child->id}/deactivate")->assertSessionHas('status');
        $this->actingAs($manager)->post("/organization/units/{$parent->id}/deactivate")->assertSessionHas('status');
        $this->assertFalse($parent->fresh()->is_active);

        $this->actingAs($manager)->post("/organization/units/{$child->id}/activate")->assertSessionHasErrors('access');
        $this->actingAs($manager)->post("/organization/units/{$parent->id}/activate")->assertSessionHas('status');
        $this->actingAs($manager)->post("/organization/units/{$child->id}/activate")->assertSessionHas('status');
        $this->assertTrue($child->fresh()->is_active);
    }

    public function test_a_deactivated_unit_stops_giving_its_members_access(): void
    {
        $unit = $this->unit('Sales');
        $colleague = EmployeeProfile::factory()->create(['organizational_unit_id' => $unit->id]);
        $viewer = $this->userWithPermissions(['employees.view'], DataScope::Unit);
        EmployeeProfile::factory()->create(['user_id' => $viewer->id, 'organizational_unit_id' => $unit->id]);
        $this->flushAccess();

        $this->assertTrue($viewer->can('employees.view', $colleague));

        app(OrganizationalUnitService::class)->deactivate($unit);
        $this->assertFalse($viewer->can('employees.view', $colleague));
        $this->assertFalse(EmployeeProfile::query()->accessibleBy($viewer, 'employees.view')->whereKey($colleague->id)->exists());

        app(OrganizationalUnitService::class)->activate($unit);
        $this->assertTrue($viewer->can('employees.view', $colleague));
    }

    public function test_people_are_added_to_and_removed_from_a_unit_with_history_kept(): void
    {
        $unit = $this->unit('Sales');
        $person = EmployeeProfile::factory()->create();
        $manager = $this->userWithPermissions(self::ALL);

        $this->actingAs($manager)->post("/organization/units/{$unit->id}/members", ['employee_profile_id' => $person->id])->assertSessionHas('status');
        $membership = OrganizationalMembership::query()->firstOrFail();
        $this->assertNull($membership->ended_at);

        $this->actingAs($manager)->post("/organization/units/{$unit->id}/members", ['employee_profile_id' => $person->id])->assertSessionHasErrors('access');

        $this->actingAs($manager)->post("/organization/units/{$unit->id}/members/{$membership->id}/end")->assertSessionHas('status');
        $this->assertNotNull($membership->fresh()->ended_at, 'the row is kept as history');

        // Re-joining reuses the row.
        $this->actingAs($manager)->post("/organization/units/{$unit->id}/members", ['employee_profile_id' => $person->id])->assertSessionHas('status');
        $this->assertSame(1, OrganizationalMembership::query()->count());
        $this->assertNull($membership->fresh()->ended_at);
    }

    public function test_the_primary_unit_drives_access_and_ending_it_removes_that_access(): void
    {
        $unit = $this->unit('Sales');
        $worker = User::factory()->create();
        $person = EmployeeProfile::factory()->create(['user_id' => $worker->id]);
        $record = EmployeeProfile::factory()->create(['organizational_unit_id' => $unit->id]);
        $worker->assignRole($this->makeRole('Unit viewer', ['employees.view'], DataScope::Unit));
        $manager = $this->userWithPermissions(self::ALL);

        $this->actingAs($manager)->post("/organization/units/{$unit->id}/members", ['employee_profile_id' => $person->id, 'primary' => true]);
        $membership = OrganizationalMembership::query()->firstOrFail();

        $this->assertSame($unit->id, $person->fresh()->organizational_unit_id);
        $this->assertTrue($membership->is_primary);
        $this->flushAccess();
        $this->assertTrue($worker->can('employees.view', $record));

        $this->actingAs($manager)->post("/organization/units/{$unit->id}/members/{$membership->id}/end");

        $this->assertNull($person->fresh()->organizational_unit_id);
        $this->flushAccess();
        $this->assertFalse($worker->can('employees.view', $record));
    }

    public function test_adding_people_needs_the_right_to_see_them_and_an_active_unit(): void
    {
        $unit = $this->unit('Sales');
        $other = $this->unit('Elsewhere');
        $outside = EmployeeProfile::factory()->create(['organizational_unit_id' => $other->id]);
        $limited = $this->userWithPermissions(['organizational_units.update', 'employees.view'], DataScope::Unit);
        EmployeeProfile::factory()->create(['user_id' => $limited->id, 'organizational_unit_id' => $unit->id]);
        $this->flushAccess();

        $this->actingAs($limited)->post("/organization/units/{$unit->id}/members", ['employee_profile_id' => $outside->id])->assertForbidden();
        $this->assertSame(0, OrganizationalMembership::query()->count());

        $inactive = OrganizationalUnit::factory()->create(['is_active' => false]);
        $visible = EmployeeProfile::factory()->create(['organizational_unit_id' => $unit->id]);
        $this->actingAs($limited)->post("/organization/units/{$inactive->id}/members", ['employee_profile_id' => $visible->id])->assertSessionHasErrors('access');
    }

    public function test_the_editor_lists_only_members_the_viewer_may_see_and_counts_the_rest(): void
    {
        $unit = $this->unit('Sales');
        $visible = EmployeeProfile::factory()->create(['organizational_unit_id' => $unit->id, 'full_name' => 'Visible Vera']);
        $hidden = EmployeeProfile::factory()->create(['organizational_unit_id' => $unit->id, 'full_name' => 'Hidden Hank']);
        $service = app(OrganizationalUnitService::class);
        $service->addMember($unit, $visible);
        $service->addMember($unit, $hidden);

        $viewer = $this->userWithPermissions(['organizational_units.view', 'employees.view'], DataScope::Own);
        EmployeeProfile::query()->whereKey($visible->id)->update(['user_id' => $viewer->id]);
        $this->flushAccess();

        $page = $this->actingAs($viewer)->get("/organization/units/{$unit->id}/edit")->assertOk()->inertiaPage();

        $this->assertSame(['Visible Vera'], collect($page['props']['members'])->pluck('full_name')->all());
        $this->assertSame(1, $page['props']['hidden_members_count']);
        $this->assertStringNotContainsString('Hidden Hank', json_encode($page));
    }

    public function test_a_membership_cannot_be_ended_through_the_wrong_unit(): void
    {
        $one = $this->unit('One');
        $two = $this->unit('Two');
        $person = EmployeeProfile::factory()->create();
        $membership = app(OrganizationalUnitService::class)->addMember($one, $person);

        $this->actingAs($this->userWithPermissions(self::ALL))
            ->post("/organization/units/{$two->id}/members/{$membership->id}/end")
            ->assertNotFound();

        $this->assertNull($membership->fresh()->ended_at);
    }
}
