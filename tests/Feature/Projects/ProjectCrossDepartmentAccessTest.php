<?php

namespace Tests\Feature\Projects;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Organization scopes per permission, the visibility ceiling and cross-department (participating organization) access. */
class ProjectCrossDepartmentAccessTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $it;

    private OrganizationalUnit $finance;

    private OrganizationalUnit $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->it = OrganizationalUnit::factory()->create(['name' => 'IT']);
        $this->finance = OrganizationalUnit::factory()->create(['name' => 'Finance']);
        $this->hr = OrganizationalUnit::factory()->create(['name' => 'HR']);
    }

    /** A person of the unit holding one role whose permissions may each have their own scope. */
    private function person(OrganizationalUnit $unit, array $permissions, DataScope $default, array $overrides = []): User
    {
        $user = User::factory()->create();
        EmployeeProfile::factory()->create(['user_id' => $user->id, 'organizational_unit_id' => $unit->id]);

        $role = $this->makeRole('Role '.uniqid(), $permissions, $default);

        foreach ($overrides as $permission => $scope) {
            DB::table('role_permission_scopes')->insert([
                'role_id' => $role->id,
                'permission_id' => Permission::query()->where('name', $permission)->value('id'),
                'data_scope' => $scope->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $user->assignRole($role);
        $this->flushAccess();

        return $user;
    }

    private function project(OrganizationalUnit $unit, array $overrides = []): Project
    {
        return Project::factory()->create(['organizational_unit_id' => $unit->id, ...$overrides]);
    }

    private function payload(Project $project, array $overrides = []): array
    {
        return [
            'name' => $project->name,
            'description' => 'd',
            'business_objective' => 'o',
            'organizational_unit_id' => $project->organizational_unit_id,
            'owner_user_id' => $project->owner_user_id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2027-02-01',
            'priority' => 'high',
            'visibility' => 'unit',
            'reporting_frequency' => 'none',
            ...$overrides,
        ];
    }

    public function test_a_unit_scoped_viewer_does_not_see_projects_of_other_units_in_the_list(): void
    {
        $mine = $this->project($this->it);
        $other = $this->project($this->finance);
        $user = $this->person($this->it, ['projects.view'], DataScope::Unit);
        $mine->members()->create(['user_id' => $user->id]);
        $this->flushAccess();

        $visible = Project::query()->visibleTo($user)->pluck('id')->all();

        $this->assertSame([$mine->id], $visible);
        $this->actingAs($user)->get("/projects/{$other->id}")->assertForbidden();
    }

    public function test_a_wide_action_scope_cannot_go_beyond_the_view_scope(): void
    {
        $other = $this->project($this->finance);
        $editor = $this->person($this->it, ['projects.view', 'projects.update'], DataScope::Unit, ['projects.update' => DataScope::All]);

        $this->actingAs($editor)->put("/projects/{$other->id}", $this->payload($other, ['name' => 'Hijacked']))->assertForbidden();
        $this->assertNotSame('Hijacked', $other->fresh()->name);
    }

    public function test_the_action_scope_can_be_narrower_than_the_view_scope(): void
    {
        $viewer = $this->person($this->it, ['projects.view', 'projects.update'], DataScope::All, ['projects.update' => DataScope::Unit]);
        $inTree = $this->project($this->it, ['owner_user_id' => $viewer->id]);
        $elsewhere = $this->project($this->finance);

        $this->actingAs($viewer)->get("/projects/{$elsewhere->id}")->assertOk();
        $this->actingAs($viewer)->put("/projects/{$elsewhere->id}", $this->payload($elsewhere, ['name' => 'Nope']))->assertForbidden();
        $this->actingAs($viewer)->put("/projects/{$inTree->id}", $this->payload($inTree, ['name' => 'Fine']))->assertRedirect();
    }

    public function test_a_participating_organization_can_view_the_project_but_not_administer_it(): void
    {
        $project = $this->project($this->it);
        $project->participatingOrganizations()->create(['organizational_unit_id' => $this->finance->id, 'role' => ProjectOrganization::PARTICIPANT]);
        $financeUser = $this->person($this->finance, ['projects.view', 'projects.update', 'projects.archive', 'projects.change_status', 'projects.manage_members'], DataScope::Unit);
        $hrUser = $this->person($this->hr, ['projects.view'], DataScope::Unit);
        $project->members()->create(['user_id' => $financeUser->id]);
        $this->flushAccess();

        $this->assertContains($project->id, Project::query()->visibleTo($financeUser)->pluck('id')->all());
        $this->assertNotContains($project->id, Project::query()->visibleTo($hrUser)->pluck('id')->all());

        $this->actingAs($financeUser)->get("/projects/{$project->id}")->assertOk();
        $this->actingAs($hrUser)->get("/projects/{$project->id}")->assertForbidden();

        // Participation grants viewing only, whatever the role's own scope would have said about its unit.
        $this->actingAs($financeUser)->put("/projects/{$project->id}", $this->payload($project, ['name' => 'Taken over']))->assertForbidden();
        $this->actingAs($financeUser)->post("/projects/{$project->id}/status", ['status' => 'planned'])->assertForbidden();
        $this->actingAs($financeUser)->post("/projects/{$project->id}/archive")->assertForbidden();
        $this->actingAs($financeUser)->post("/projects/{$project->id}/members", ['user_id' => $financeUser->id])->assertForbidden();
    }

    public function test_a_participant_only_sees_a_restricted_project_through_participation(): void
    {
        $project = $this->project($this->it, ['visibility' => Project::VISIBILITY_RESTRICTED]);
        $outsider = $this->person($this->finance, ['projects.view'], DataScope::All);

        $this->assertNotContains($project->id, Project::query()->visibleTo($outsider)->pluck('id')->all());

        $project->members()->create(['user_id' => $outsider->id]);
        $this->flushAccess();

        $this->assertContains($project->id, Project::query()->visibleTo($outsider)->pluck('id')->all());
    }

    public function test_participation_without_any_project_permission_gives_nothing(): void
    {
        $project = $this->project($this->it);
        $project->participatingOrganizations()->create(['organizational_unit_id' => $this->finance->id, 'role' => ProjectOrganization::PARTICIPANT]);
        $nobody = $this->person($this->finance, ['employees.view'], DataScope::Unit);

        $this->assertNotContains($project->id, Project::query()->visibleTo($nobody)->pluck('id')->all());
    }

    public function test_participating_organizations_can_be_changed_on_their_own(): void
    {
        $admin = $this->person($this->it, ['projects.view', 'projects.update', 'projects.manage_access'], DataScope::All);
        $project = $this->project($this->it, ['owner_user_id' => $admin->id]);

        $this->actingAs($admin)->put("/projects/{$project->id}", $this->payload($project, ['participating_unit_ids' => [$this->finance->id, $this->hr->id]]))->assertRedirect();

        $this->assertEqualsCanonicalizing([$this->finance->id, $this->hr->id], $project->participatingOrganizations()->pluck('organizational_unit_id')->all());

        $this->actingAs($admin)->put("/projects/{$project->id}", $this->payload($project, ['participating_unit_ids' => [$this->hr->id]]))->assertRedirect();
        $this->assertSame([$this->hr->id], $project->participatingOrganizations()->pluck('organizational_unit_id')->all());
    }

    public function test_changing_participation_needs_the_access_permission(): void
    {
        $editor = $this->person($this->it, ['projects.view', 'projects.update'], DataScope::All);
        $project = $this->project($this->it, ['owner_user_id' => $editor->id]);

        $this->actingAs($editor)->put("/projects/{$project->id}", $this->payload($project, ['participating_unit_ids' => [$this->finance->id]]))->assertForbidden();
        $this->assertSame(0, $project->participatingOrganizations()->count());
    }

    public function test_members_can_only_be_added_from_the_owning_or_participating_organizations(): void
    {
        $manager = $this->person($this->it, ['projects.view', 'projects.manage_members'], DataScope::Unit);
        $project = $this->project($this->it, ['owner_user_id' => $manager->id]);
        $project->participatingOrganizations()->create(['organizational_unit_id' => $this->finance->id, 'role' => ProjectOrganization::PARTICIPANT]);

        $inIt = User::factory()->create();
        $inFinance = User::factory()->create();
        $inHr = User::factory()->create();
        EmployeeProfile::factory()->create(['user_id' => $inIt->id, 'organizational_unit_id' => $this->it->id]);
        EmployeeProfile::factory()->create(['user_id' => $inFinance->id, 'organizational_unit_id' => $this->finance->id]);
        EmployeeProfile::factory()->create(['user_id' => $inHr->id, 'organizational_unit_id' => $this->hr->id]);
        $this->flushAccess();

        $this->actingAs($manager)->post("/projects/{$project->id}/members", ['user_id' => $inHr->id])->assertSessionHasErrors('user_id');
        $this->actingAs($manager)->post("/projects/{$project->id}/members", ['user_id' => $inFinance->id])->assertRedirect();
        $this->actingAs($manager)->post("/projects/{$project->id}/members", ['user_id' => $inIt->id])->assertRedirect();

        // Someone with the widest reach may add anybody.
        $global = $this->person($this->it, ['projects.view', 'projects.manage_members'], DataScope::All);
        $this->actingAs($global)->post("/projects/{$project->id}/members", ['user_id' => $inHr->id])->assertRedirect();
    }

    public function test_a_project_task_can_be_assigned_to_a_participating_organization_member_but_not_an_observer(): void
    {
        $admin = $this->person($this->it, ['projects.view', 'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign'], DataScope::All);
        $project = $this->project($this->it, ['status' => 'active']);
        $project->participatingOrganizations()->create(['organizational_unit_id' => $this->finance->id, 'role' => ProjectOrganization::PARTICIPANT]);
        $project->participatingOrganizations()->create(['organizational_unit_id' => $this->hr->id, 'role' => ProjectOrganization::OBSERVER]);

        $contributor = User::factory()->create();
        $observer = User::factory()->create();
        EmployeeProfile::factory()->create(['user_id' => $contributor->id, 'organizational_unit_id' => $this->finance->id]);
        EmployeeProfile::factory()->create(['user_id' => $observer->id, 'organizational_unit_id' => $this->hr->id]);
        $this->flushAccess();

        $payload = ['title' => 'Reconcile', 'priority' => 'high', 'project_id' => $project->id, 'due_date' => now()->addDays(10)->toDateString(), 'expected_output' => 'A sheet'];

        $this->actingAs($admin)->post('/tasks', [...$payload, 'assignee_user_id' => $observer->id])->assertSessionHasErrors('assignee_user_id');
        $this->actingAs($admin)->post('/tasks', [...$payload, 'assignee_user_id' => $contributor->id])->assertRedirect();
    }
}
