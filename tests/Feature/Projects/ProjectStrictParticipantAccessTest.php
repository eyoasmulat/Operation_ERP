<?php

namespace Tests\Feature\Projects;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ProjectStrictParticipantAccessTest extends TestCase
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

    private function person(OrganizationalUnit $unit, array $permissions, DataScope $scope = DataScope::Unit): User
    {
        $user = User::factory()->create();
        EmployeeProfile::factory()->create([
            'user_id' => $user->id,
            'organizational_unit_id' => $unit->id,
            'job_title' => 'Specialist',
        ]);

        $role = $this->makeRole('Role '.uniqid(), $permissions, $scope);
        $user->assignRole($role);
        $this->flushAccess();

        return $user;
    }

    public function test_user_in_owning_unit_cannot_view_project_without_being_assigned_or_having_view_all(): void
    {
        $creator = User::factory()->create();
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->it->id,
            'owner_user_id' => $creator->id,
            'visibility' => 'unit',
        ]);

        // A colleague in the same IT unit with projects.view
        $colleague = $this->person($this->it, ['projects.view']);

        // Colleague cannot see it in the query list
        $visibleIds = Project::query()->visibleTo($colleague)->pluck('id')->all();
        $this->assertNotContains($project->id, $visibleIds);

        // Colleague is forbidden from opening the project
        $this->actingAs($colleague)->get("/projects/{$project->id}")->assertForbidden();
    }

    public function test_user_in_participating_unit_cannot_view_project_unless_individually_assigned(): void
    {
        $creator = User::factory()->create();
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->it->id,
            'owner_user_id' => $creator->id,
            'visibility' => 'unit',
        ]);

        // Add Finance as a participating organization
        $project->participatingOrganizations()->create([
            'organizational_unit_id' => $this->finance->id,
            'role' => ProjectOrganization::PARTICIPANT,
        ]);

        // An employee in Finance with projects.view
        $financeUser = $this->person($this->finance, ['projects.view']);

        // Since financeUser is not individually assigned, they CANNOT view
        $visibleIds = Project::query()->visibleTo($financeUser)->pluck('id')->all();
        $this->assertNotContains($project->id, $visibleIds);
        $this->actingAs($financeUser)->get("/projects/{$project->id}")->assertForbidden();

        // Now individually assign financeUser as a member
        $project->members()->create(['user_id' => $financeUser->id]);
        $this->flushAccess();

        // Now they can view!
        $visibleAfter = Project::query()->visibleTo($financeUser)->pluck('id')->all();
        $this->assertContains($project->id, $visibleAfter);
        $this->actingAs($financeUser)->get("/projects/{$project->id}")->assertOk();
    }

    public function test_user_with_projects_view_all_can_view_any_project(): void
    {
        $creator = User::factory()->create();
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->it->id,
            'owner_user_id' => $creator->id,
            'visibility' => 'unit',
        ]);

        // An outsider in HR with projects.view_all across all units
        $auditor = $this->person($this->hr, ['projects.view_all'], DataScope::All);

        $visibleIds = Project::query()->visibleTo($auditor)->pluck('id')->all();
        $this->assertContains($project->id, $visibleIds);
        $this->actingAs($auditor)->get("/projects/{$project->id}")->assertOk();
    }

    public function test_owner_and_lead_can_view_their_project(): void
    {
        $owner = $this->person($this->it, ['projects.view']);
        $lead = $this->person($this->finance, ['projects.view']);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->it->id,
            'owner_user_id' => $owner->id,
            'lead_user_id' => $lead->id,
            'visibility' => 'unit',
        ]);
        $this->flushAccess();

        // Owner can view
        $this->assertContains($project->id, Project::query()->visibleTo($owner)->pluck('id')->all());
        $this->actingAs($owner)->get("/projects/{$project->id}")->assertOk();

        // Lead can view
        $this->assertContains($project->id, Project::query()->visibleTo($lead)->pluck('id')->all());
        $this->actingAs($lead)->get("/projects/{$project->id}")->assertOk();
    }

    public function test_project_create_form_provides_unit_ids_for_dynamic_dropdown_filtering(): void
    {
        $admin = $this->person($this->it, ['projects.view_all', 'projects.create']);

        $response = $this->actingAs($admin)->get('/projects/create')->assertOk();

        $users = $response->inertiaProps('users');
        $this->assertNotEmpty($users);

        // Every user has unit_ids array and optional sublabel
        $firstUser = $users[0];
        $this->assertArrayHasKey('id', $firstUser);
        $this->assertArrayHasKey('label', $firstUser);
        $this->assertArrayHasKey('sublabel', $firstUser);
        $this->assertArrayHasKey('unit_ids', $firstUser);
        $this->assertIsArray($firstUser['unit_ids']);
    }
}
