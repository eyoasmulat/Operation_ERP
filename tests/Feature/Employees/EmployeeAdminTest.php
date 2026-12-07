<?php

namespace Tests\Feature\Employees;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\ResourceShare;
use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Services\Organization\OrganizationalUnitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmployeeAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $sales;

    private OrganizationalUnit $east;

    private OrganizationalUnit $finance;

    private EmployeeProfile $inSales;

    private EmployeeProfile $inEast;

    private EmployeeProfile $inFinance;

    private EmployeeProfile $noUnit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();

        $this->sales = OrganizationalUnit::factory()->create(['name' => 'Sales']);
        $this->east = OrganizationalUnit::factory()->create(['name' => 'Sales East', 'parent_id' => $this->sales->id]);
        $this->finance = OrganizationalUnit::factory()->create(['name' => 'Finance']);

        $this->inSales = EmployeeProfile::factory()->create(['organizational_unit_id' => $this->sales->id, 'full_name' => 'Sam Sales']);
        $this->inEast = EmployeeProfile::factory()->create(['organizational_unit_id' => $this->east->id, 'full_name' => 'Eve East']);
        $this->inFinance = EmployeeProfile::factory()->create(['organizational_unit_id' => $this->finance->id, 'full_name' => 'Fay Finance']);
        $this->noUnit = EmployeeProfile::factory()->create(['full_name' => 'Nora Nowhere']);
    }

    /** A person with a role and their own employee record in $unit. */
    private function staff(array $permissions, DataScope $scope, ?OrganizationalUnit $unit = null): User
    {
        $user = $this->userWithPermissions($permissions, $scope);
        EmployeeProfile::factory()->create(['user_id' => $user->id, 'organizational_unit_id' => $unit?->id]);
        $this->flushAccess();

        return $user;
    }

    /** @return list<int> */
    private function listedIds($response): array
    {
        return collect($response->inertiaProps('employees.data'))->pluck('id')->sort()->values()->all();
    }

    private function payload(EmployeeProfile $p, array $overrides = []): array
    {
        return [
            'employee_number' => $p->employee_number,
            'full_name' => $p->full_name,
            'work_email' => $p->work_email ?? fake()->unique()->safeEmail(),
            'job_title' => $p->job_title ?? 'Staff',
            'employment_status' => $p->employment_status,
            'organizational_unit_id' => $p->organizational_unit_id,
            ...$overrides,
        ];
    }

    public function test_the_list_only_contains_records_within_the_users_reach(): void
    {
        $this->actingAs(User::factory()->create())->get('/employees')->assertForbidden();

        $unitManager = $this->staff(['employees.view'], DataScope::Unit, $this->sales);
        $treeManager = $this->staff(['employees.view'], DataScope::UnitTree, $this->sales);
        $ownOnly = $this->staff(['employees.view'], DataScope::Own, $this->finance);
        $everyone = $this->staff(['employees.view'], DataScope::All);

        $mine = fn (User $u) => $u->employeeProfile->id;

        $this->assertEqualsCanonicalizing(
            [$this->inSales->id, $mine($unitManager), $mine($treeManager)],
            $this->listedIds($this->actingAs($unitManager)->get('/employees')->assertOk()),
        );
        $this->assertEqualsCanonicalizing(
            [$this->inSales->id, $this->inEast->id, $mine($unitManager), $mine($treeManager)],
            $this->listedIds($this->actingAs($treeManager)->get('/employees')),
        );
        $this->assertSame([$mine($ownOnly)], $this->listedIds($this->actingAs($ownOnly)->get('/employees')));
        $this->assertSame(EmployeeProfile::query()->count(), count($this->listedIds($this->actingAs($everyone)->get('/employees'))));
    }

    public function test_search_and_filters_work_inside_the_users_reach(): void
    {
        $everyone = $this->staff(['employees.view'], DataScope::All);
        $this->inFinance->update(['employment_status' => 'on_leave']);

        $this->assertSame([$this->inEast->id], $this->listedIds($this->actingAs($everyone)->get('/employees?search=eve+east')));
        $this->assertSame([$this->inFinance->id], $this->listedIds($this->actingAs($everyone)->get('/employees?status=on_leave')));
        $this->assertSame([$this->inFinance->id], $this->listedIds($this->actingAs($everyone)->get("/employees?unit={$this->finance->id}")));

        $limited = $this->staff(['employees.view'], DataScope::Unit, $this->sales);
        $this->assertSame([], $this->listedIds($this->actingAs($limited)->get('/employees?search=fay+finance')), 'search never reaches outside the scope');
    }

    public function test_a_user_cannot_view_or_edit_records_outside_their_permissions(): void
    {
        $manager = $this->staff(['employees.view', 'employees.update', 'employees.delete'], DataScope::Unit, $this->sales);

        $this->actingAs($manager)->get("/employees/{$this->inSales->id}")->assertOk();
        $this->actingAs($manager)->get("/employees/{$this->inFinance->id}")->assertForbidden();
        $this->actingAs($manager)->get("/employees/{$this->inEast->id}")->assertForbidden();
        $this->actingAs($manager)->get("/employees/{$this->inFinance->id}/edit")->assertForbidden();
        $this->actingAs($manager)->put("/employees/{$this->inFinance->id}", $this->payload($this->inFinance, ['full_name' => 'Hacked']))->assertForbidden();
        $this->actingAs($manager)->delete("/employees/{$this->inFinance->id}")->assertForbidden();

        $this->assertSame('Fay Finance', $this->inFinance->fresh()->full_name);
        $this->assertNull($this->inFinance->fresh()->deleted_at);
    }

    public function test_view_only_users_cannot_edit_even_inside_their_scope(): void
    {
        $viewer = $this->staff(['employees.view'], DataScope::Unit, $this->sales);

        $this->actingAs($viewer)->get("/employees/{$this->inSales->id}/edit")->assertForbidden();
        $this->actingAs($viewer)->put("/employees/{$this->inSales->id}", $this->payload($this->inSales, ['full_name' => 'Nope']))->assertForbidden();
        $this->actingAs($viewer)->delete("/employees/{$this->inSales->id}")->assertForbidden();
        $this->actingAs($viewer)->post('/employees', $this->payload($this->inSales, ['employee_number' => 'NEW-1']))->assertForbidden();
    }

    public function test_records_inside_the_scope_can_be_edited(): void
    {
        $manager = $this->staff(['employees.view', 'employees.update'], DataScope::Unit, $this->sales);

        $this->actingAs($manager)->get("/employees/{$this->inSales->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('employees/form')->where('employee.full_name', 'Sam Sales'));

        $this->actingAs($manager)
            ->put("/employees/{$this->inSales->id}", $this->payload($this->inSales, ['full_name' => 'Samuel Sales', 'job_title' => 'Lead', 'phone' => '555-0100', 'skills' => 'Negotiation']))
            ->assertRedirect(route('employees.show', $this->inSales));

        $this->assertDatabaseHas('employee_profiles', ['id' => $this->inSales->id, 'full_name' => 'Samuel Sales', 'job_title' => 'Lead', 'phone' => '555-0100']);
    }

    public function test_saving_an_existing_primary_unit_repairs_its_missing_membership(): void
    {
        $manager = $this->staff(['employees.view', 'employees.update'], DataScope::All);

        $this->assertDatabaseMissing('organizational_memberships', [
            'employee_profile_id' => $this->inSales->id,
            'organizational_unit_id' => $this->sales->id,
            'ended_at' => null,
        ]);

        $this->actingAs($manager)
            ->put("/employees/{$this->inSales->id}", $this->payload($this->inSales))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('organizational_memberships', [
            'employee_profile_id' => $this->inSales->id,
            'organizational_unit_id' => $this->sales->id,
            'is_primary' => true,
            'ended_at' => null,
        ]);
    }

    public function test_moving_someone_needs_rights_over_the_destination_unit_too(): void
    {
        app(OrganizationalUnitService::class)->assignPrimaryUnit($this->inSales, $this->sales);
        $manager = $this->staff(['employees.view', 'employees.update'], DataScope::UnitTree, $this->sales);

        $this->actingAs($manager)
            ->put("/employees/{$this->inSales->id}", $this->payload($this->inSales, ['organizational_unit_id' => $this->finance->id]))
            ->assertForbidden();
        $this->assertSame($this->sales->id, $this->inSales->fresh()->organizational_unit_id);

        $this->actingAs($manager)
            ->put("/employees/{$this->inSales->id}", $this->payload($this->inSales, ['organizational_unit_id' => $this->east->id]))
            ->assertSessionHas('status');

        $this->assertSame($this->east->id, $this->inSales->fresh()->organizational_unit_id);

        $old = OrganizationalMembership::query()->where('employee_profile_id', $this->inSales->id)->where('organizational_unit_id', $this->sales->id)->firstOrFail();
        $new = OrganizationalMembership::query()->where('employee_profile_id', $this->inSales->id)->where('organizational_unit_id', $this->east->id)->firstOrFail();
        $this->assertNotNull($old->ended_at, 'the old membership is kept as history');
        $this->assertNull($new->ended_at);
        $this->assertTrue($new->is_primary);
    }

    public function test_new_records_must_land_inside_the_creators_reach(): void
    {
        $manager = $this->staff(['employees.view', 'employees.create'], DataScope::Unit, $this->sales);
        $new = fn (array $extra = []) => ['employee_number' => 'EMP-NEW', 'full_name' => 'New Hire', 'work_email' => 'newhire@example.com', 'job_title' => 'Analyst', 'employment_path' => 'active', ...$extra];

        $this->actingAs($manager)->post('/employees', $new(['organizational_unit_id' => $this->finance->id]))->assertForbidden();
        $this->actingAs($manager)->post('/employees', $new())->assertSessionHasErrors('organizational_unit_id');
        $this->assertDatabaseMissing('employee_profiles', ['employee_number' => 'EMP-NEW']);

        $response = $this->actingAs($manager)->post('/employees', $new(['organizational_unit_id' => $this->sales->id]));
        $created = EmployeeProfile::query()->where('employee_number', 'EMP-NEW')->firstOrFail();
        $response->assertRedirect(route('employees.show', $created));

        $this->assertSame($this->sales->id, $created->organizational_unit_id);
        $this->assertTrue(OrganizationalMembership::query()->where('employee_profile_id', $created->id)->where('is_primary', true)->exists());
        $this->assertNull($created->user_id, 'a record exists without a login');
    }

    public function test_creation_is_validated(): void
    {
        $creator = $this->staff(['employees.view', 'employees.create'], DataScope::All);

        $this->actingAs($creator)->post('/employees', [])->assertSessionHasErrors(['full_name', 'work_email', 'employment_path', 'job_title', 'organizational_unit_id']);
        $this->actingAs($creator)->post('/employees', [
            'employee_number' => $this->inSales->employee_number,
            'full_name' => 'Dup',
            'work_email' => 'dup@example.com',
            'job_title' => 'Analyst',
            'employment_path' => 'active',
            'organizational_unit_id' => $this->sales->id,
        ])->assertSessionHasErrors('employee_number');
        $this->actingAs($creator)->post('/employees', [
            'employee_number' => 'E1',
            'full_name' => 'X',
            'work_email' => 'x1@example.com',
            'job_title' => 'Analyst',
            'employment_path' => 'active',
            'organizational_unit_id' => $this->sales->id,
            'start_date' => '2026-05-01',
            'end_date' => '2026-04-01',
        ])->assertSessionHasErrors('end_date');
        $this->actingAs($creator)->post('/employees', [
            'employee_number' => 'E2',
            'full_name' => 'X',
            'work_email' => 'x2@example.com',
            'job_title' => 'Analyst',
            'employment_path' => 'active',
            'organizational_unit_id' => 99999,
        ])->assertSessionHasErrors('organizational_unit_id');
    }

    public function test_reporting_lines_cannot_loop_or_point_at_archived_people(): void
    {
        $editor = $this->staff(['employees.view', 'employees.update'], DataScope::All);
        $url = fn (EmployeeProfile $p) => "/employees/{$p->id}";

        $this->actingAs($editor)->put($url($this->inEast), $this->payload($this->inEast, ['reporting_manager_id' => $this->inSales->id]))->assertSessionHas('status');
        $this->assertSame($this->inSales->id, $this->inEast->fresh()->reporting_manager_id);

        // Sam reporting to Eve (who reports to Sam) would be a loop; so would reporting to oneself.
        $this->actingAs($editor)->put($url($this->inSales), $this->payload($this->inSales, ['reporting_manager_id' => $this->inEast->id]))->assertSessionHasErrors('access');
        $this->actingAs($editor)->put($url($this->inSales), $this->payload($this->inSales, ['reporting_manager_id' => $this->inSales->id]))->assertSessionHasErrors('access');
        $this->assertNull($this->inSales->fresh()->reporting_manager_id);

        $this->inFinance->delete();
        $this->actingAs($editor)->put($url($this->noUnit), $this->payload($this->noUnit, ['reporting_manager_id' => $this->inFinance->id]))->assertSessionHasErrors('reporting_manager_id');
    }

    public function test_direct_reports_only_list_people_the_viewer_may_see(): void
    {
        $this->inEast->update(['reporting_manager_id' => $this->inSales->id]);
        $this->inFinance->update(['reporting_manager_id' => $this->inSales->id]);

        $limited = $this->staff(['employees.view'], DataScope::Unit, $this->sales);
        $everyone = $this->staff(['employees.view'], DataScope::All);
        $reports = fn (User $u) => collect($this->actingAs($u)->get("/employees/{$this->inSales->id}")->inertiaProps('direct_reports'))->pluck('full_name')->sort()->values()->all();

        $this->assertSame([], $reports($limited), 'East is a sub-unit (not in Unit scope) and Finance is elsewhere');
        $this->assertSame(['Eve East', 'Fay Finance'], $reports($everyone));
    }

    public function test_sensitive_fields_are_hidden_without_their_permission(): void
    {
        $this->inSales->update(['date_of_birth' => '1990-05-17', 'home_address' => '12 Secret Street']);
        $plain = $this->staff(['employees.view', 'employees.update'], DataScope::All);
        $hr = $this->staff(['employees.view', 'employees.view_sensitive', 'employees.update', 'employees.update_sensitive'], DataScope::All);

        $plainPage = $this->actingAs($plain)->get("/employees/{$this->inSales->id}")->assertOk()->inertiaPage();
        $this->assertNull($plainPage['props']['sensitive']);
        $this->assertStringNotContainsString('Secret Street', json_encode($plainPage));
        $this->assertStringNotContainsString('1990-05-17', json_encode($plainPage));

        $this->actingAs($plain)->get("/employees/{$this->inSales->id}/edit")
            ->assertInertia(fn (Assert $page) => $page->where('can.editSensitive', false)->where('sensitive', null));

        $this->actingAs($hr)->get("/employees/{$this->inSales->id}")
            ->assertInertia(fn (Assert $page) => $page->where('sensitive.home_address', '12 Secret Street')->where('sensitive.date_of_birth', '1990-05-17'));
        $this->actingAs($hr)->get("/employees/{$this->inSales->id}/edit")
            ->assertInertia(fn (Assert $page) => $page->where('can.editSensitive', true)->where('sensitive.home_address', '12 Secret Street'));
    }

    public function test_sensitive_fields_need_their_own_permission_to_change_or_set(): void
    {
        $plain = $this->staff(['employees.view', 'employees.update', 'employees.create'], DataScope::All);
        $hr = $this->staff(['employees.view', 'employees.view_sensitive', 'employees.update', 'employees.update_sensitive', 'employees.create'], DataScope::All);

        $this->actingAs($plain)->put("/employees/{$this->inSales->id}", $this->payload($this->inSales, ['home_address' => 'Sneaky Street']))->assertForbidden();
        $this->actingAs($plain)->post('/employees', [
            'employee_number' => 'S-1',
            'full_name' => 'Sneak',
            'work_email' => 'sneak@example.com',
            'job_title' => 'Analyst',
            'employment_path' => 'active',
            'organizational_unit_id' => $this->sales->id,
            'date_of_birth' => '1991-01-01',
        ])->assertForbidden();
        $this->assertNull($this->inSales->fresh()->home_address);
        $this->assertDatabaseMissing('employee_profiles', ['employee_number' => 'S-1']);

        // An ordinary edit that sends no sensitive keys keeps them untouched.
        $this->inSales->update(['home_address' => 'Kept Street']);
        $this->actingAs($plain)->put("/employees/{$this->inSales->id}", $this->payload($this->inSales, ['job_title' => 'Changed']))->assertSessionHas('status');
        $this->assertSame('Kept Street', $this->inSales->fresh()->home_address);

        $this->actingAs($hr)->put("/employees/{$this->inSales->id}", $this->payload($this->inSales, ['home_address' => '99 New Road', 'date_of_birth' => '1985-03-02']))->assertSessionHas('status');
        $this->assertSame('99 New Road', $this->inSales->fresh()->home_address);

        $this->actingAs($hr)->put("/employees/{$this->inSales->id}", $this->payload($this->inSales, ['date_of_birth' => '2999-01-01']))->assertSessionHasErrors('date_of_birth');
    }

    public function test_sensitive_fields_are_encrypted_at_rest_and_never_serialized(): void
    {
        $this->inSales->update(['home_address' => '12 Secret Street', 'date_of_birth' => '1990-05-17']);

        $raw = DB::table('employee_profiles')->where('id', $this->inSales->id)->first();

        $this->assertStringNotContainsString('Secret', (string) $raw->home_address);
        $this->assertStringNotContainsString('1990', (string) $raw->date_of_birth);
        $this->assertSame('12 Secret Street', $this->inSales->fresh()->home_address);
        $this->assertArrayNotHasKey('home_address', $this->inSales->fresh()->toArray());
        $this->assertArrayNotHasKey('date_of_birth', $this->inSales->fresh()->toArray());
    }

    public function test_records_are_archived_and_restored_not_deleted(): void
    {
        $login = User::factory()->create();
        $this->inSales->update(['user_id' => $login->id]);
        $hr = $this->staff(['employees.view', 'employees.delete'], DataScope::All);

        $this->actingAs($hr)->delete("/employees/{$this->inSales->id}")->assertRedirect(route('employees.index'));

        $this->assertSoftDeleted('employee_profiles', ['id' => $this->inSales->id]);
        $this->assertSame($login->id, EmployeeProfile::withTrashed()->find($this->inSales->id)->user_id, 'the login link is kept');
        $this->assertNull($login->fresh()->deactivated_at, 'archiving does not deactivate the account');

        $this->assertNotContains($this->inSales->id, $this->listedIds($this->actingAs($hr)->get('/employees')));
        $this->assertSame([$this->inSales->id], $this->listedIds($this->actingAs($hr)->get('/employees?archived=1')));

        $this->actingAs($hr)->get("/employees/{$this->inSales->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('employee.archived', true)->where('can.restore', true)->where('can.update', false));
        $this->actingAs($hr)->get("/employees/{$this->inSales->id}/edit")->assertNotFound();

        $this->actingAs($hr)->post("/employees/{$this->inSales->id}/restore")->assertRedirect(route('employees.show', $this->inSales));
        $this->assertNull($this->inSales->fresh()->deleted_at);
    }

    public function test_archiving_restoring_and_the_archive_list_need_the_delete_permission(): void
    {
        $viewer = $this->staff(['employees.view'], DataScope::All);
        $this->inSales->delete();

        $this->actingAs($viewer)->post("/employees/{$this->inSales->id}/restore")->assertForbidden();
        $this->assertNotNull(EmployeeProfile::withTrashed()->find($this->inSales->id)->deleted_at);

        $this->actingAs($viewer)->get('/employees?archived=1')
            ->assertInertia(fn (Assert $page) => $page->where('filters.archived', false))
            ->assertOk();
        $this->assertNotContains($this->inSales->id, $this->listedIds($this->actingAs($viewer)->get('/employees?archived=1')));
    }

    public function test_a_share_gives_access_to_one_record_and_revoking_takes_it_back(): void
    {
        $sharer = $this->staff(['employees.view', 'employees.update', 'access_sharing.manage'], DataScope::All);
        $outsider = $this->staff(['employees.view'], DataScope::Own, $this->finance);
        $update = ['grantee_type' => 'user', 'grantee_id' => $outsider->id];

        $this->actingAs($outsider)->get("/employees/{$this->inSales->id}")->assertForbidden();

        $this->actingAs($sharer)->post("/employees/{$this->inSales->id}/shares", [...$update, 'permission' => 'employees.view', 'expires_at' => now()->addDay()->toIso8601String()])->assertSessionHas('status');
        $share = ResourceShare::query()->firstOrFail();

        $this->actingAs($outsider)->get("/employees/{$this->inSales->id}")->assertOk();
        $this->actingAs($outsider)->get("/employees/{$this->inSales->id}/edit")->assertForbidden();
        $this->actingAs($outsider)->get("/employees/{$this->inFinance->id}")->assertForbidden();
        $this->assertContains($this->inSales->id, $this->listedIds($this->actingAs($outsider)->get('/employees')));

        $this->actingAs($sharer)->get("/employees/{$this->inSales->id}")
            ->assertInertia(fn (Assert $page) => $page->where('shares.0.status', 'active')->where('can.manageSharing', true));

        $this->actingAs($sharer)->post("/employees/{$this->inSales->id}/shares/{$share->id}/revoke")->assertSessionHas('status');
        $this->actingAs($outsider)->get("/employees/{$this->inSales->id}")->assertForbidden();
    }

    public function test_sharing_is_limited_to_what_the_sharer_may_do_and_to_people_with_the_sharing_permission(): void
    {
        $outsider = $this->staff(['employees.view'], DataScope::Own, $this->finance);
        $viewOnlySharer = $this->staff(['employees.view', 'access_sharing.manage'], DataScope::All);
        $noSharing = $this->staff(['employees.view', 'employees.update'], DataScope::All);
        $payload = fn (string $permission) => ['grantee_type' => 'user', 'grantee_id' => $outsider->id, 'permission' => $permission];

        $this->actingAs($viewOnlySharer)->post("/employees/{$this->inSales->id}/shares", $payload('employees.update'))->assertForbidden();
        $this->actingAs($noSharing)->post("/employees/{$this->inSales->id}/shares", $payload('employees.view'))->assertForbidden();
        $this->actingAs($viewOnlySharer)->post("/employees/{$this->inSales->id}/shares", $payload('employees.delete'))->assertSessionHasErrors('permission');
        $this->actingAs($viewOnlySharer)->post("/employees/{$this->inSales->id}/shares", $payload('employees.view_sensitive'))->assertSessionHasErrors('permission');

        $this->assertSame(0, ResourceShare::query()->count());
    }

    public function test_a_record_can_be_shared_with_a_whole_unit_and_shares_cannot_be_revoked_through_another_record(): void
    {
        $sharer = $this->staff(['employees.view', 'access_sharing.manage'], DataScope::All);
        $financeMember = $this->staff(['employees.view'], DataScope::Own, $this->finance);

        $this->actingAs($sharer)->post("/employees/{$this->inSales->id}/shares", ['grantee_type' => 'organizational_unit', 'grantee_id' => $this->finance->id, 'permission' => 'employees.view'])->assertSessionHas('status');
        $share = ResourceShare::query()->firstOrFail();

        $this->actingAs($financeMember)->get("/employees/{$this->inSales->id}")->assertOk();

        $this->actingAs($sharer)->post("/employees/{$this->inFinance->id}/shares/{$share->id}/revoke")->assertNotFound();
        $this->assertNull($share->fresh()->revoked_at);
    }

    public function test_the_page_offers_a_login_invitation_only_where_it_makes_sense(): void
    {
        $admin = $this->staff(['employees.view', 'accounts.create'], DataScope::All);
        $withLogin = EmployeeProfile::factory()->create(['user_id' => User::factory()->create()->id]);
        $noAccountsPermission = $this->staff(['employees.view'], DataScope::All);

        $this->actingAs($admin)->get("/employees/{$this->inSales->id}")->assertInertia(fn (Assert $page) => $page->where('can.inviteLogin', true));
        $this->actingAs($admin)->get("/employees/{$withLogin->id}")->assertInertia(fn (Assert $page) => $page->where('can.inviteLogin', false)->where('login.exists', true));
        $this->actingAs($noAccountsPermission)->get("/employees/{$this->inSales->id}")->assertInertia(fn (Assert $page) => $page->where('can.inviteLogin', false));
    }

    public function test_creating_an_employee_invites_their_login_when_actor_can_create_accounts(): void
    {
        Notification::fake();
        $admin = $this->staff(['employees.view', 'employees.create', 'accounts.create'], DataScope::All);

        $response = $this->actingAs($admin)->post('/employees', [
            'employee_number' => 'EMP-INV-1',
            'full_name' => 'Invited Hire',
            'work_email' => 'invited.hire@example.com',
            'job_title' => 'Analyst',
            'employment_path' => 'active',
            'organizational_unit_id' => $this->sales->id,
        ]);

        $created = EmployeeProfile::query()->where('employee_number', 'EMP-INV-1')->firstOrFail();
        $response->assertRedirect(route('employees.show', $created));
        $response->assertSessionHas('status', 'Employee record created. Invitation sent to invited.hire@example.com.');

        $invitedUser = User::query()->where('email', 'invited.hire@example.com')->firstOrFail();
        $this->assertSame($invitedUser->id, $created->user_id);
        $this->assertNotNull($invitedUser->invited_at);

        Notification::assertSentTo($invitedUser, AccountInvitation::class);
    }
}
