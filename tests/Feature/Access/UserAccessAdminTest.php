<?php

namespace Tests\Feature\Access;

use App\Authorization\PermissionRegistry;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\UserPermissionGrant;
use App\Services\Access\AccessGrantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class UserAccessAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_the_people_list_requires_permission_and_can_be_searched(): void
    {
        $this->get('/access/users')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/access/users')->assertForbidden();

        User::factory()->create(['name' => 'Alice Smith', 'email' => 'alice@example.test']);
        User::factory()->create(['name' => 'Bob Jones', 'email' => 'bob@example.test']);
        $viewer = $this->userWithPermissions(['roles.assign']);
        $viewer->forceFill(['name' => 'Zed Operator', 'email' => 'zed.operator@example.test'])->save();

        $this->actingAs($viewer)->get('/access/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('access/users/index'));

        // The rows (and the search) now come from the Yajra endpoint.
        $query = http_build_query([
            'draw' => 1, 'start' => 0, 'length' => 20,
            'columns' => [
                ['data' => 'name', 'name' => 'name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'email', 'name' => 'email', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ],
            'order' => [['column' => 0, 'dir' => 'asc']],
            'search' => ['value' => 'alice', 'regex' => 'false'],
        ]);

        $this->actingAs($viewer)->getJson('/access/users/data?'.$query)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'alice@example.test');
    }

    public function test_the_person_page_hides_grants_from_people_who_may_not_see_them(): void
    {
        $target = User::factory()->create();
        $this->syncPermissions();
        app(AccessGrantService::class)->grant($target, 'employees.export', 'cover');

        $this->actingAs($this->userWithPermissions(['roles.assign']))
            ->get("/access/users/{$target->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('access/users/show')->where('grants', [])->where('can.viewGrants', false)->where('can.assignRoles', true));

        $this->actingAs($this->userWithPermissions(['access_grants.view']))
            ->get("/access/users/{$target->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.viewGrants', true)
                ->where('can.manageGrants', false)
                ->where('grants.0.permission', 'employees.export')
                ->where('grants.0.status', 'active')
            );
    }

    public function test_the_person_page_never_exposes_secrets(): void
    {
        $target = User::factory()->create();
        $target->forceFill(['remember_token' => 'target-secret-token'])->save();

        $page = $this->actingAs($this->userWithPermissions(['roles.assign']))->get("/access/users/{$target->id}")->assertOk()->inertiaPage();
        $json = json_encode($page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString($target->password, $json);
        $this->assertStringNotContainsString('target-secret-token', $json);
    }

    public function test_roles_are_assigned_and_removed_with_roles_assign(): void
    {
        $a = $this->makeRole('A', ['employees.view']);
        $b = $this->makeRole('B', ['employees.export']);
        $target = User::factory()->create();

        $this->actingAs($this->userWithPermissions(['access_grants.manage', 'roles.view']))
            ->put("/access/users/{$target->id}/roles", ['role_ids' => [$a->id]])
            ->assertForbidden();

        $assigner = $this->userWithPermissions(['roles.assign']);

        $this->actingAs($assigner)->put("/access/users/{$target->id}/roles", ['role_ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertTrue($target->can('employees.view') && $target->can('employees.export'));

        $this->actingAs($assigner)->put("/access/users/{$target->id}/roles", ['role_ids' => [$b->id]]);
        $this->assertFalse($target->can('employees.view'));

        $this->actingAs($assigner)->put("/access/users/{$target->id}/roles", ['role_ids' => []]);
        $this->assertSame(0, $target->roles()->count());

        $this->actingAs($assigner)->put("/access/users/{$target->id}/roles", ['role_ids' => [999999]])->assertSessionHasErrors('role_ids.0');
    }

    public function test_a_deactivated_role_cannot_be_newly_assigned_but_can_be_removed(): void
    {
        $retired = $this->makeRole('Retired', ['employees.view'], active: false);
        $target = User::factory()->create();
        $assigner = $this->userWithPermissions(['roles.assign']);

        $this->actingAs($assigner)->put("/access/users/{$target->id}/roles", ['role_ids' => [$retired->id]])->assertSessionHasErrors('access');
        $this->assertSame(0, $target->roles()->count());

        $target->assignRole($retired);
        $this->flushAccess();

        $this->actingAs($assigner)->get("/access/users/{$target->id}")
            ->assertInertia(fn (Assert $page) => $page->where('roles', fn ($roles) => collect($roles)->pluck('name')->contains('Retired')));

        $this->actingAs($assigner)->put("/access/users/{$target->id}/roles", ['role_ids' => []])->assertSessionHas('status');
        $this->assertSame(0, $target->roles()->count());
    }

    public function test_the_last_administrator_cannot_remove_their_own_admin_role(): void
    {
        $admin = $this->userWithPermissions(app(PermissionRegistry::class)->criticalNames());

        $this->actingAs($admin)->put("/access/users/{$admin->id}/roles", ['role_ids' => []])->assertSessionHasErrors('access');

        $this->assertSame(1, $admin->roles()->count());
    }

    public function test_grants_and_denials_need_access_grants_manage(): void
    {
        $this->syncPermissions();
        $target = User::factory()->create();
        $payload = ['permission' => 'employees.export', 'effect' => 'allow', 'reason' => 'cover'];

        $this->actingAs($this->userWithPermissions(['access_grants.view']))->post("/access/users/{$target->id}/grants", $payload)->assertForbidden();
        $this->assertSame(0, UserPermissionGrant::query()->count());

        $manager = $this->userWithPermissions(['access_grants.manage']);

        $this->actingAs($manager)->post("/access/users/{$target->id}/grants", $payload)->assertSessionHas('status');
        $this->assertTrue($target->can('employees.export'));

        $this->actingAs($manager)->post("/access/users/{$target->id}/grants", [...$payload, 'effect' => 'deny', 'reason' => 'investigation']);
        $this->assertFalse($target->can('employees.export'), 'a denial beats the grant');
    }

    public function test_unit_leads_cannot_use_global_user_access_assignment_or_grant_endpoints(): void
    {
        $lead = $this->userWithPermissions(['roles.assign', 'access_grants.manage']);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $target = User::factory()->create();

        $this->actingAs($lead)->get("/access/users/{$target->id}")->assertForbidden();
        $this->actingAs($lead)->put("/access/users/{$target->id}/roles", ['role_ids' => []])->assertForbidden();
        $this->actingAs($lead)->post("/access/users/{$target->id}/grants", [
            'permission' => 'employees.view',
            'effect' => 'allow',
            'reason' => 'must use a unit-owned role',
        ])->assertForbidden();

        $this->assertSame(0, UserPermissionGrant::query()->count());
    }

    public function test_temporary_grants_store_their_expiry_and_lapse(): void
    {
        $this->syncPermissions();
        $target = User::factory()->create();
        $manager = $this->userWithPermissions(['access_grants.manage']);
        $expires = now()->addDay()->toIso8601String();

        $this->actingAs($manager)->post("/access/users/{$target->id}/grants", [
            'permission' => 'employees.export', 'effect' => 'allow', 'reason' => 'short cover', 'expires_at' => $expires,
        ])->assertSessionHas('status');

        $grant = UserPermissionGrant::query()->firstOrFail();
        $this->assertSame(Carbon::parse($expires)->getTimestamp(), $grant->expires_at->getTimestamp());
        $this->assertTrue($target->can('employees.export'));

        $this->travel(2)->days();
        $this->flushAccess();

        $this->assertFalse($target->can('employees.export'));
    }

    public function test_grant_validation_rejects_bad_input(): void
    {
        $this->syncPermissions();
        $target = User::factory()->create();
        $manager = $this->userWithPermissions(['access_grants.manage']);
        $url = "/access/users/{$target->id}/grants";
        $valid = ['permission' => 'employees.export', 'effect' => 'allow', 'reason' => 'x'];

        $this->actingAs($manager)->post($url, [...$valid, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post($url, [...$valid, 'permission' => 'made.up'])->assertSessionHasErrors('permission');
        $this->actingAs($manager)->post($url, [...$valid, 'effect' => 'maybe'])->assertSessionHasErrors('effect');
        $this->actingAs($manager)->post($url, [...$valid, 'expires_at' => now()->subDay()->toIso8601String()])->assertSessionHasErrors('expires_at');
        $this->actingAs($manager)->post($url, [...$valid, 'starts_at' => now()->addDays(3)->toIso8601String(), 'expires_at' => now()->addDay()->toIso8601String()])->assertSessionHasErrors('expires_at');
        $this->actingAs($manager)->post($url, [...$valid, 'scope_type' => 'organizational_unit', 'scope_id' => 999999])->assertSessionHasErrors('scope_id');

        $this->assertSame(0, UserPermissionGrant::query()->count());
    }

    public function test_a_grant_can_be_limited_to_one_organizational_unit(): void
    {
        $this->syncPermissions();
        $sales = OrganizationalUnit::factory()->create();
        $finance = OrganizationalUnit::factory()->create();
        $inSales = EmployeeProfile::factory()->create(['organizational_unit_id' => $sales->id]);
        $inFinance = EmployeeProfile::factory()->create(['organizational_unit_id' => $finance->id]);
        $target = User::factory()->create();

        $this->actingAs($this->userWithPermissions(['access_grants.manage']))->post("/access/users/{$target->id}/grants", [
            'permission' => 'employees.view', 'effect' => 'allow', 'reason' => 'covering Sales',
            'scope_type' => 'organizational_unit', 'scope_id' => $sales->id,
        ])->assertSessionHas('status');

        $this->assertTrue($target->can('employees.view', $inSales));
        $this->assertFalse($target->can('employees.view', $inFinance));
    }

    public function test_grants_are_revoked_not_deleted_and_revoking_needs_permission(): void
    {
        $this->syncPermissions();
        $target = User::factory()->create();
        $grant = app(AccessGrantService::class)->grant($target, 'employees.export', 'cover');

        $this->actingAs($this->userWithPermissions(['access_grants.view']))->post("/access/grants/{$grant->id}/revoke")->assertForbidden();
        $this->assertTrue($target->can('employees.export'));

        $this->actingAs($this->userWithPermissions(['access_grants.manage']))->post("/access/grants/{$grant->id}/revoke")->assertSessionHas('status');

        $this->assertFalse($target->can('employees.export'));
        $this->assertNotNull($grant->fresh()->revoked_at);
    }

    public function test_revoking_the_grants_of_the_last_administrator_is_blocked(): void
    {
        $this->syncPermissions();
        $admin = User::factory()->create();
        $grants = collect(app(PermissionRegistry::class)->criticalNames())
            ->map(fn (string $permission) => app(AccessGrantService::class)->grant($admin, $permission, 'bootstrap'));
        $actor = $this->userWithPermissions(['access_grants.manage']);

        $this->actingAs($actor)->post("/access/grants/{$grants->first()->id}/revoke")->assertSessionHasErrors('access');

        $this->assertNull($grants->first()->fresh()->revoked_at);
    }
}
