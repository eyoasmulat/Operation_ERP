<?php

namespace Tests\Feature\Projects;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectDependency;
use App\Models\ProjectDocument;
use App\Models\ProjectMember;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Projects\ProjectProgress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = [
        'projects.view', 'projects.create', 'projects.update', 'projects.manage_members', 'projects.manage_access',
        'projects.change_status', 'projects.archive', 'projects.view_documents', 'projects.manage_documents',
    ];

    private OrganizationalUnit $unitA;

    private OrganizationalUnit $unitB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unitA = OrganizationalUnit::factory()->create();
        $this->unitB = OrganizationalUnit::factory()->create();
        Storage::fake('local');
    }

    /** A person with every project permission, over all records. */
    private function admin(): User
    {
        return $this->userWithPermissions(self::ALL, DataScope::All);
    }

    private function project(array $overrides = []): Project
    {
        return Project::factory()->create(['organizational_unit_id' => $this->unitA->id, ...$overrides]);
    }

    /** A person with no role at all. */
    private function nobody(): User
    {
        return User::factory()->create();
    }

    private function payload(User $owner, array $overrides = []): array
    {
        return [
            'name' => 'Warehouse automation',
            'description' => 'Automate picking',
            'business_objective' => 'Cut picking time',
            'organizational_unit_id' => $this->unitA->id,
            'owner_user_id' => $owner->id,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2027-02-01',
            'priority' => 'high',
            'visibility' => 'unit',
            'reporting_frequency' => 'weekly',
            'reporting_requirements' => 'Weekly status note',
            ...$overrides,
        ];
    }

    // ---- creation, validation ------------------------------------------------------------------------

    public function test_a_project_is_created_with_number_initial_status_history_and_members(): void
    {
        $admin = $this->admin();
        $lead = $this->nobody();
        $member = $this->nobody();

        $this->actingAs($admin)
            ->post('/projects', $this->payload($admin, ['lead_user_id' => $lead->id, 'member_ids' => [$member->id, $lead->id]]))
            ->assertRedirect();

        $project = Project::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^PRJ-\d{4}-0001$/', $project->project_number);
        $this->assertSame('draft', $project->status);
        $this->assertSame($admin->id, $project->created_by);
        $this->assertSame([$member->id], $project->members()->pluck('user_id')->all()); // the lead is not repeated
        $this->assertSame(1, $project->statusHistory()->count());
    }

    public function test_validation_rejects_bad_dates_priority_unit_and_deactivated_people(): void
    {
        $admin = $this->admin();
        $gone = User::factory()->create(['deactivated_at' => now()]);
        $inactiveUnit = OrganizationalUnit::factory()->create(['is_active' => false]);

        $this->actingAs($admin)->post('/projects', $this->payload($admin, [
            'name' => '',
            'planned_end_date' => '2026-10-01',
            'priority' => 'urgent!!',
            'organizational_unit_id' => $inactiveUnit->id,
            'owner_user_id' => $gone->id,
        ]))->assertSessionHasErrors(['name', 'planned_end_date', 'priority', 'organizational_unit_id', 'owner_user_id']);

        $this->assertSame(0, Project::query()->count());
    }

    public function test_creating_needs_the_create_permission_and_a_unit_in_reach(): void
    {
        $viewer = $this->userWithPermissions(['projects.view'], DataScope::All);
        $this->actingAs($viewer)->post('/projects', $this->payload($viewer))->assertForbidden();

        $unitCreator = $this->userWithPermissions(['projects.create', 'projects.view'], DataScope::Unit);
        $this->assertSame(0, Project::query()->count());
        $this->actingAs($unitCreator)->post('/projects', $this->payload($unitCreator))->assertForbidden(); // belongs to no unit
    }

    public function test_the_project_number_sequence_increases(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/projects', $this->payload($admin));
        $this->actingAs($admin)->post('/projects', $this->payload($admin, ['name' => 'Second']));

        $this->assertSame(2, Project::query()->distinct()->count('project_number'));
    }

    // ---- editing ----------------------------------------------------------------------------------------

    public function test_editing_updates_details_and_reports_to_the_audit_trail(): void
    {
        $calls = [];
        $this->app->instance(AuditTrail::class, new class($calls) implements AuditTrail
        {
            public function __construct(public array &$calls) {}

            public function record(string $action, Model $subject, ?array $before, ?array $after, ?string $reason, ?User $actor): void
            {
                $this->calls[] = $action;
            }
        });

        $admin = $this->admin();
        $project = $this->project(['owner_user_id' => $admin->id]);

        $this->actingAs($admin)->put("/projects/{$project->id}", $this->payload($admin, ['name' => 'Renamed']))
            ->assertRedirect(route('projects.show', $project));

        $this->assertSame('Renamed', $project->fresh()->name);
        $this->assertContains('project.updated', $calls);
    }

    public function test_the_end_date_cannot_be_before_the_start_date_on_update(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->put("/projects/{$project->id}", $this->payload($admin, ['planned_end_date' => '2026-01-01']))
            ->assertSessionHasErrors('planned_end_date');
    }

    public function test_changing_owner_lead_or_visibility_needs_manage_access(): void
    {
        $editor = $this->userWithPermissions(['projects.view', 'projects.update'], DataScope::All);
        $project = $this->project();
        $other = $this->nobody();

        // Unchanged access fields are fine, a plain edit works.
        $this->actingAs($editor)->put("/projects/{$project->id}", $this->payload($project->owner, ['visibility' => 'unit', 'name' => 'Edited']))
            ->assertRedirect();

        $this->actingAs($editor)->put("/projects/{$project->id}", $this->payload($other))->assertForbidden();
        $this->actingAs($editor)->put("/projects/{$project->id}", $this->payload($project->owner, ['visibility' => 'restricted']))->assertForbidden();
        $this->assertSame($project->owner_user_id, $project->fresh()->owner_user_id);
    }

    public function test_moving_a_project_to_a_unit_outside_reach_is_refused(): void
    {
        $manager = $this->userWithPermissions(['projects.view', 'projects.update'], DataScope::Unit);
        EmployeeProfile::factory()->create(['user_id' => $manager->id, 'organizational_unit_id' => $this->unitA->id]);
        $this->flushAccess();
        $project = $this->project();

        $this->actingAs($manager)->put("/projects/{$project->id}", $this->payload($project->owner, ['organizational_unit_id' => $this->unitB->id]))
            ->assertForbidden();
    }

    // ---- access ---------------------------------------------------------------------------------------

    public function test_lists_and_records_follow_the_data_scope(): void
    {
        $manager = $this->userWithPermissions(['projects.view'], DataScope::Unit);
        EmployeeProfile::factory()->create(['user_id' => $manager->id, 'organizational_unit_id' => $this->unitA->id]);

        $inA = $this->project();
        $inA->members()->create(['user_id' => $manager->id]);
        $this->flushAccess();
        $inB = $this->project(['organizational_unit_id' => $this->unitB->id]);

        $response = $this->actingAs($manager)->get('/projects')->assertOk();
        $ids = collect($response->inertiaProps('projects.data'))->pluck('id')->all();
        $this->assertSame([$inA->id], $ids);

        $this->actingAs($manager)->get("/projects/{$inA->id}")->assertOk();
        $this->actingAs($manager)->get("/projects/{$inB->id}")->assertForbidden();
    }

    public function test_a_person_without_any_project_permission_sees_nothing(): void
    {
        $project = $this->project();
        $user = $this->nobody();

        $this->actingAs($user)->get('/projects')->assertForbidden();
        $this->actingAs($user)->get("/projects/{$project->id}")->assertForbidden();
        $this->actingAs($user)->post("/projects/{$project->id}/milestones", ['title' => 'x'])->assertForbidden();
    }

    public function test_owner_lead_and_members_cannot_reach_their_project_without_a_role_and_can_with_permissions(): void
    {
        $owner = $this->nobody();
        $lead = $this->nobody();
        $member = $this->nobody();
        $project = $this->project(['owner_user_id' => $owner->id, 'lead_user_id' => $lead->id]);
        $project->members()->create(['user_id' => $member->id]);
        $stranger = $this->userWithPermissions(['projects.view'], DataScope::Own);

        foreach ([$owner, $lead, $member] as $person) {
            $this->flushAccess();
            $this->actingAs($person)->get("/projects/{$project->id}")->assertForbidden();
        }

        $ownerRole = $this->makeRole('Owner', ['projects.view', 'projects.update'], DataScope::Own);
        $memberRole = $this->makeRole('Member', ['projects.view'], DataScope::Own);
        $owner->assignRole($ownerRole);
        $lead->assignRole($ownerRole);
        $member->assignRole($memberRole);

        foreach ([$owner, $lead, $member] as $person) {
            $this->flushAccess();
            $this->actingAs($person)->get("/projects/{$project->id}")->assertOk();
            $listed = collect($this->actingAs($person)->get('/projects')->inertiaProps('projects.data'))->pluck('id')->all();
            $this->assertSame([$project->id], $listed);
        }

        // Members only read; the owner and lead run the project.
        $this->actingAs($member)->get("/projects/{$project->id}/edit")->assertForbidden();
        $this->actingAs($lead)->get("/projects/{$project->id}/edit")->assertOk();
        $this->actingAs($owner)->get("/projects/{$project->id}/edit")->assertOk();
        $this->actingAs($stranger)->get("/projects/{$project->id}")->assertForbidden();
    }

    public function test_a_restricted_project_hides_from_unit_scope_but_not_from_involved_people(): void
    {
        $viewer = $this->userWithPermissions(['projects.view'], DataScope::Unit);
        EmployeeProfile::factory()->create(['user_id' => $viewer->id, 'organizational_unit_id' => $this->unitA->id]);
        $secret = $this->project(['visibility' => 'restricted']);
        $this->flushAccess();

        $this->actingAs($viewer)->get("/projects/{$secret->id}")->assertForbidden();
        $this->assertSame([], collect($this->actingAs($viewer)->get('/projects')->inertiaProps('projects.data'))->pluck('id')->all());

        $secret->members()->create(['user_id' => $viewer->id]);
        $this->flushAccess();
        $this->actingAs($viewer)->get("/projects/{$secret->id}")->assertOk();

        // DataScope::All still does not unlock restricted projects without involvement or a share.
        $allRecords = $this->userWithPermissions(['projects.view'], DataScope::All);
        $this->actingAs($allRecords)->get("/projects/{$secret->id}")->assertForbidden();
    }

    public function test_documents_need_their_own_permission_and_are_private(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post("/projects/{$project->id}/documents", [
            'title' => 'Charter',
            'file' => UploadedFile::fake()->create('charter.pdf', 50, 'application/pdf'),
        ])->assertRedirect();

        $document = ProjectDocument::query()->firstOrFail();
        Storage::disk('local')->assertExists($document->path);

        $this->actingAs($admin)->get("/projects/{$project->id}/documents/{$document->id}/download")->assertOk();

        $viewerNoDocs = $this->userWithPermissions(['projects.view'], DataScope::All);
        $this->actingAs($viewerNoDocs)->get("/projects/{$project->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('documents', null));
        $this->actingAs($viewerNoDocs)->get("/projects/{$project->id}/documents/{$document->id}/download")->assertForbidden();
        $this->actingAs($viewerNoDocs)->post("/projects/{$project->id}/documents", [
            'title' => 'x', 'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertForbidden();

        // Members read documents through their membership when they hold document-view permission.
        $member = $this->userWithPermissions(['projects.view', 'projects.view_documents'], DataScope::Own);
        $project->members()->create(['user_id' => $member->id]);
        $this->flushAccess();
        $this->actingAs($member)->get("/projects/{$project->id}/documents/{$document->id}/download")->assertOk();

        // A document of another project cannot be reached through this project's URL.
        $other = $this->project();
        $this->actingAs($admin)->get("/projects/{$other->id}/documents/{$document->id}/download")->assertNotFound();

        $this->actingAs($admin)->delete("/projects/{$project->id}/documents/{$document->id}")->assertRedirect();
        Storage::disk('local')->assertExists($document->path); // retained
        $this->actingAs($admin)->get("/projects/{$project->id}/documents/{$document->id}/download")->assertNotFound();
    }

    public function test_the_document_type_is_validated(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post("/projects/{$project->id}/documents", [
            'title' => 'Bad', 'file' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertSessionHasErrors('file');
    }

    // ---- status ------------------------------------------------------------------------------------------

    public function test_status_follows_the_configured_transitions_and_is_recorded(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'planned'])->assertRedirect();
        $this->assertSame('planned', $project->fresh()->status);

        // draft/planned -> completed is not a configured move
        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'nonsense'])->assertSessionHasErrors('status');
        $this->assertSame('planned', $project->fresh()->status);
        $this->assertSame(1, $project->statusHistory()->where('to_status', 'planned')->count());
    }

    public function test_statuses_are_table_driven(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        DB::table('statuses')->insert(['type' => 'project', 'key' => 'review', 'label' => 'In review', 'sort_order' => 99, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('status_transitions')->insert(['type' => 'project', 'from_key' => 'draft', 'to_key' => 'review', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'review'])->assertRedirect();
        $this->assertSame('review', $project->fresh()->status);
    }

    public function test_some_status_changes_need_a_reason(): void
    {
        $admin = $this->admin();
        $project = $this->project(['status' => 'active']);

        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'on_hold'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'on_hold', 'reason' => 'Waiting for budget'])->assertRedirect();

        $this->assertSame('Waiting for budget', $project->statusHistory()->first()->reason);
    }

    public function test_changing_status_needs_the_permission_and_reach(): void
    {
        $project = $this->project();
        $viewer = $this->userWithPermissions(['projects.view'], DataScope::All);

        $this->actingAs($viewer)->post("/projects/{$project->id}/status", ['status' => 'planned'])->assertForbidden();
    }

    public function test_completing_needs_settled_milestones_and_stamps_the_end_date(): void
    {
        $admin = $this->admin();
        $project = $this->project(['status' => 'active']);
        $milestone = $project->milestones()->create(['title' => 'Go live', 'status' => 'pending']);

        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');

        $milestone->update(['status' => 'completed']);
        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertRedirect();

        $project->refresh();
        $this->assertSame(now()->toDateString(), $project->actual_end_date->toDateString());

        // Reopening clears it again.
        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'active'])->assertRedirect();
        $this->assertNull($project->fresh()->actual_end_date);
    }

    public function test_completing_needs_accepted_deliverables(): void
    {
        $admin = $this->admin();
        $project = $this->project(['status' => 'active']);
        $deliverable = $project->deliverables()->create(['title' => 'Handover pack', 'status' => 'pending']);

        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');

        $deliverable->update(['status' => 'accepted']);
        $this->actingAs($admin)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertRedirect();
        $this->assertSame('completed', $project->fresh()->status);
    }

    public function test_project_cannot_go_active_or_complete_while_an_upstream_dependency_is_open(): void
    {
        $admin = $this->admin();
        $upstream = $this->project(['status' => 'active']);
        $downstream = $this->project(['status' => 'planned']);
        ProjectDependency::query()->create([
            'project_id' => $downstream->id,
            'depends_on_project_id' => $upstream->id,
        ]);

        $this->actingAs($admin)->post("/projects/{$downstream->id}/status", ['status' => 'active'])->assertSessionHasErrors('status');

        $upstream->update(['status' => 'completed']);
        $this->actingAs($admin)->post("/projects/{$downstream->id}/status", ['status' => 'active'])->assertRedirect();
        $this->assertSame('active', $downstream->fresh()->status);

        $this->actingAs($admin)->post("/projects/{$downstream->id}/status", ['status' => 'completed'])->assertRedirect();
    }

    public function test_a_closed_project_is_read_only_until_reopened(): void
    {
        $admin = $this->admin();
        $project = $this->project(['status' => 'completed']);

        $this->actingAs($admin)->post("/projects/{$project->id}/milestones", ['title' => 'Late idea'])->assertSessionHasErrors('access');
        $this->actingAs($admin)->put("/projects/{$project->id}", $this->payload($project->owner))->assertSessionHasErrors('access');
        $this->assertSame(0, $project->milestones()->count());
    }

    public function test_only_finished_projects_can_be_archived_and_archived_ones_are_hidden_and_locked(): void
    {
        $admin = $this->admin();
        $active = $this->project(['status' => 'active']);
        $done = $this->project(['status' => 'completed']);

        $this->actingAs($admin)->post("/projects/{$active->id}/archive")->assertSessionHasErrors('access');
        $this->assertNull($active->fresh()->archived_at);

        $this->actingAs($admin)->post("/projects/{$done->id}/archive")->assertRedirect(route('projects.index'));
        $this->assertNotNull($done->fresh()->archived_at);

        $default = collect($this->actingAs($admin)->get('/projects')->inertiaProps('projects.data'))->pluck('id')->all();
        $this->assertSame([$active->id], $default);
        $archived = collect($this->actingAs($admin)->get('/projects?archived=1')->inertiaProps('projects.data'))->pluck('id')->all();
        $this->assertSame([$done->id], $archived);

        $this->actingAs($admin)->post("/projects/{$done->id}/status", ['status' => 'active'])->assertSessionHasErrors('access');
        $this->actingAs($admin)->post("/projects/{$done->id}/restore")->assertRedirect();
        $this->assertNull($done->fresh()->archived_at);
    }

    // ---- members --------------------------------------------------------------------------------------------

    public function test_members_can_be_added_and_removed(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $person = $this->nobody();

        $this->actingAs($admin)->post("/projects/{$project->id}/members", ['user_id' => $person->id, 'role_label' => 'Analyst'])->assertRedirect();
        $this->assertSame('Analyst', $project->members()->first()->role_label);

        $this->actingAs($admin)->post("/projects/{$project->id}/members", ['user_id' => $person->id])->assertSessionHasErrors('user_id'); // duplicate
        $this->actingAs($admin)->post("/projects/{$project->id}/members", ['user_id' => $project->owner_user_id])->assertSessionHasErrors('user_id');

        $member = $project->members()->first();
        $this->actingAs($admin)->delete("/projects/{$project->id}/members/{$member->id}")->assertRedirect();
        $this->assertSame(0, $project->members()->count());
    }

    public function test_a_deactivated_person_cannot_be_added(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $gone = User::factory()->create(['deactivated_at' => now()]);

        $this->actingAs($admin)->post("/projects/{$project->id}/members", ['user_id' => $gone->id])->assertSessionHasErrors('user_id');
    }

    public function test_the_lead_can_manage_members_but_a_plain_member_cannot(): void
    {
        $lead = $this->userWithPermissions(['projects.view', 'projects.manage_members'], DataScope::Own);
        $member = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $newcomer = $this->nobody();
        $stranger = $this->nobody();
        $project = $this->project(['lead_user_id' => $lead->id]);
        $project->members()->create(['user_id' => $member->id]);
        // A lead (no organization-wide reach) can add people of the owning organization...
        EmployeeProfile::factory()->create(['user_id' => $newcomer->id, 'organizational_unit_id' => $this->unitA->id]);
        // ...but not someone from a department that has no part in the project.
        EmployeeProfile::factory()->create(['user_id' => $stranger->id, 'organizational_unit_id' => $this->unitB->id]);
        $this->flushAccess();

        $this->actingAs($member)->post("/projects/{$project->id}/members", ['user_id' => $newcomer->id])->assertForbidden();
        $this->actingAs($lead)->post("/projects/{$project->id}/members", ['user_id' => $stranger->id])->assertSessionHasErrors('user_id');
        $this->actingAs($lead)->post("/projects/{$project->id}/members", ['user_id' => $newcomer->id])->assertRedirect();
    }

    public function test_a_member_row_of_another_project_cannot_be_removed_through_this_one(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $other = $this->project();
        $row = ProjectMember::query()->create(['project_id' => $other->id, 'user_id' => $this->nobody()->id]);

        $this->actingAs($admin)->delete("/projects/{$project->id}/members/{$row->id}")->assertNotFound();
    }

    public function test_member_remove_is_blocked_while_they_are_on_open_tasks(): void
    {
        $admin = $this->admin();
        $person = $this->nobody();
        $project = $this->project(['status' => 'active']);
        $project->members()->create(['user_id' => $person->id]);
        $member = $project->members()->first();

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $project->organizational_unit_id,
            'assignee_user_id' => $person->id,
            'status' => 'todo',
        ]);

        $this->actingAs($admin)->delete("/projects/{$project->id}/members/{$member->id}")->assertSessionHasErrors('access');
        $this->assertSame(1, $project->members()->count());

        $task->update(['assignee_user_id' => $admin->id]);
        $this->actingAs($admin)->delete("/projects/{$project->id}/members/{$member->id}")->assertRedirect();
        $this->assertSame(0, $project->members()->count());
    }

    // ---- milestones, deliverables, progress -------------------------------------------------------------------

    public function test_milestones_and_deliverables_drive_progress(): void
    {
        $admin = $this->admin();
        $project = $this->project(['status' => 'active']);

        $this->actingAs($admin)->post("/projects/{$project->id}/milestones", ['title' => 'Design', 'due_date' => '2026-12-01'])->assertRedirect();
        $this->actingAs($admin)->post("/projects/{$project->id}/milestones", ['title' => 'Build'])->assertRedirect();
        $design = ProjectMilestone::query()->where('title', 'Design')->firstOrFail();

        $this->actingAs($admin)->put("/projects/{$project->id}/milestones/{$design->id}", ['title' => 'Design', 'status' => 'completed'])->assertRedirect();
        $this->assertNotNull($design->fresh()->completed_at);

        $this->actingAs($admin)->post("/projects/{$project->id}/deliverables", ['title' => 'Spec', 'milestone_id' => $design->id])->assertRedirect();
        $this->actingAs($admin)->post("/projects/{$project->id}/deliverables", ['title' => 'Prototype'])->assertRedirect();
        $spec = ProjectDeliverable::query()->where('title', 'Spec')->firstOrFail();
        $this->actingAs($admin)->put("/projects/{$project->id}/deliverables/{$spec->id}", ['title' => 'Spec', 'status' => 'accepted'])->assertRedirect();

        $this->assertSame($admin->id, $spec->fresh()->accepted_by);

        // 1 of 2 milestones + 1 of 2 deliverables = 50 %
        $this->actingAs($admin)->get("/projects/{$project->id}")->assertInertia(fn ($page) => $page
            ->where('progress.percent', 50)
            ->where('progress.milestones.done', 1)
            ->where('progress.deliverables.total', 2));

        $listed = $this->actingAs($admin)->get('/projects')->inertiaProps('projects.data');
        $this->assertSame(50, $listed[0]['progress']);
    }

    public function test_a_cancelled_milestone_does_not_count_and_an_empty_plan_has_no_progress(): void
    {
        $project = $this->project();
        $progress = app(ProjectProgress::class);

        $this->assertNull($progress->for($project)['percent']);

        $project->milestones()->create(['title' => 'A', 'status' => 'completed']);
        $project->milestones()->create(['title' => 'B', 'status' => 'cancelled']);

        $this->assertSame(100, $progress->for($project->fresh())['percent']);
    }

    public function test_progress_math(): void
    {
        $progress = app(ProjectProgress::class);

        $this->assertSame(33, $progress->fromCounts(1, 2, 0, 1)['percent']);
        $this->assertNull($progress->fromCounts(0, 0, 0, 0)['percent']);
    }

    public function test_a_deliverable_must_use_a_milestone_of_the_same_project(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $foreign = $this->project()->milestones()->create(['title' => 'Elsewhere']);

        $this->actingAs($admin)->post("/projects/{$project->id}/deliverables", ['title' => 'X', 'milestone_id' => $foreign->id])
            ->assertSessionHasErrors('milestone_id');
    }

    public function test_deleting_a_milestone_keeps_its_deliverables(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $milestone = $project->milestones()->create(['title' => 'M']);
        $deliverable = $project->deliverables()->create(['title' => 'D', 'milestone_id' => $milestone->id]);

        $this->actingAs($admin)->delete("/projects/{$project->id}/milestones/{$milestone->id}")->assertRedirect();

        $this->assertNull($deliverable->fresh()->milestone_id);
    }

    public function test_milestone_cannot_complete_while_linked_tasks_are_open(): void
    {
        $admin = $this->admin();
        $project = $this->project(['status' => 'active']);
        $milestone = $project->milestones()->create(['title' => 'Design', 'status' => 'in_progress']);
        Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $project->organizational_unit_id,
            'milestone_id' => $milestone->id,
            'status' => 'todo',
        ]);

        $this->actingAs($admin)->put("/projects/{$project->id}/milestones/{$milestone->id}", [
            'title' => 'Design',
            'status' => 'completed',
        ])->assertSessionHasErrors('status');

        $this->assertSame('in_progress', $milestone->fresh()->status);
    }

    public function test_milestone_auto_completes_when_linked_tasks_close(): void
    {
        $admin = $this->userWithPermissions([
            ...self::ALL,
            'tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.change_status',
        ], DataScope::All);
        $project = $this->project(['status' => 'active']);
        $milestone = $project->milestones()->create(['title' => 'Build', 'status' => 'in_progress']);
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $project->organizational_unit_id,
            'milestone_id' => $milestone->id,
            'status' => 'in_progress',
        ]);

        $this->actingAs($admin)->post("/tasks/{$task->id}/status", ['status' => 'completed'])->assertRedirect();

        $this->assertSame('completed', $milestone->fresh()->status);
        $this->assertNotNull($milestone->fresh()->completed_at);
    }

    // ---- dependencies ------------------------------------------------------------------------------------------

    public function test_dependencies_reject_self_duplicates_and_loops(): void
    {
        $admin = $this->admin();
        $a = $this->project();
        $b = $this->project();
        $c = $this->project();

        $this->actingAs($admin)->post("/projects/{$a->id}/dependencies", ['depends_on_project_id' => $a->id])->assertSessionHasErrors('depends_on_project_id');
        $this->actingAs($admin)->post("/projects/{$a->id}/dependencies", ['depends_on_project_id' => $b->id])->assertRedirect();
        $this->actingAs($admin)->post("/projects/{$a->id}/dependencies", ['depends_on_project_id' => $b->id])->assertSessionHasErrors('depends_on_project_id');
        $this->actingAs($admin)->post("/projects/{$b->id}/dependencies", ['depends_on_project_id' => $c->id])->assertRedirect();
        $this->actingAs($admin)->post("/projects/{$c->id}/dependencies", ['depends_on_project_id' => $a->id])->assertSessionHasErrors('depends_on_project_id');

        $this->assertSame(2, ProjectDependency::query()->count());
    }

    public function test_a_dependency_on_a_project_the_person_cannot_see_is_refused_and_hidden_in_lists(): void
    {
        $manager = $this->userWithPermissions(['projects.view', 'projects.update'], DataScope::Unit);
        EmployeeProfile::factory()->create(['user_id' => $manager->id, 'organizational_unit_id' => $this->unitA->id]);
        $mine = $this->project(['owner_user_id' => $manager->id]);
        $hidden = $this->project(['organizational_unit_id' => $this->unitB->id]);
        $this->flushAccess();

        $this->actingAs($manager)->post("/projects/{$mine->id}/dependencies", ['depends_on_project_id' => $hidden->id])->assertSessionHasErrors('depends_on_project_id');

        ProjectDependency::query()->create(['project_id' => $mine->id, 'depends_on_project_id' => $hidden->id]);
        $this->actingAs($manager)->get("/projects/{$mine->id}")->assertInertia(fn ($page) => $page
            ->where('dependencies.depends_on.0.restricted', true)
            ->where('dependencies.depends_on.0.name', null));
    }

    // ---- navigation / existing data -------------------------------------------------------------------------------

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/projects')->assertRedirect('/login');
    }

    public function test_the_project_permissions_are_not_implied_without_a_role_and_show_up_when_granted(): void
    {
        $member = $this->nobody();
        $project = $this->project();
        $project->members()->create(['user_id' => $member->id]);
        $this->flushAccess();

        $this->actingAs($member)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('auth.permissions', fn ($permissions) => ! collect($permissions)->contains('projects.view')));

        $member->assignRole($this->makeRole('Viewer', ['projects.view'], DataScope::Own));
        $this->flushAccess();

        $this->actingAs($member)->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('projects.view')));
    }
}
