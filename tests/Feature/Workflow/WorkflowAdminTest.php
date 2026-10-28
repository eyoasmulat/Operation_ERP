<?php

namespace Tests\Feature\Workflow;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\StatusTransition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Administrators configure which status moves exist and what each requires. */
class WorkflowAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function admin(): User
    {
        return $this->userWithPermissions(['workflow.view', 'workflow.manage'], DataScope::All);
    }

    public function test_only_people_with_the_workflow_permissions_see_the_rules(): void
    {
        $nobody = User::factory()->create();
        $viewer = $this->userWithPermissions(['workflow.view'], DataScope::All);

        $this->actingAs($nobody)->get('/workflow/task')->assertForbidden();
        $this->actingAs($viewer)->get('/workflow/task')->assertOk();
        $this->actingAs($viewer)->post('/workflow/task/transitions', ['from_key' => 'todo', 'to_key' => 'blocked'])->assertForbidden();
    }

    public function test_a_move_can_be_added_changed_and_removed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/workflow/task/transitions', [
            'from_key' => 'todo',
            'to_key' => 'completed',
            'required_fields' => ['reason'],
            'required_permission' => 'tasks.approve',
            'notify_targets' => ['assignee'],
            'actions' => ['set_completed_at'],
        ])->assertRedirect();

        $rule = StatusTransition::query()->where(['type' => 'task', 'from_key' => 'todo', 'to_key' => 'completed'])->firstOrFail();
        $this->assertSame(['reason'], $rule->required_fields);
        $this->assertSame('tasks.approve', $rule->required_permission);
        $this->assertSame(['assignee'], $rule->notify_targets);
        $this->assertSame(['set_completed_at'], $rule->actions);

        $this->actingAs($admin)->post('/workflow/task/transitions', ['from_key' => 'todo', 'to_key' => 'completed'])->assertRedirect();
        $this->assertNull($rule->fresh()->required_permission);

        $this->actingAs($admin)->delete("/workflow/task/transitions/{$rule->id}")->assertRedirect();
        $this->assertDatabaseMissing('status_transitions', ['id' => $rule->id]);
    }

    public function test_unknown_statuses_fields_and_permissions_are_refused(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/workflow/task/transitions', ['from_key' => 'nope', 'to_key' => 'completed'])->assertSessionHasErrors('from_key');
        $this->actingAs($admin)->post('/workflow/task/transitions', ['from_key' => 'todo', 'to_key' => 'todo'])->assertSessionHasErrors('to_key');
        $this->actingAs($admin)->post('/workflow/task/transitions', ['from_key' => 'todo', 'to_key' => 'blocked', 'required_fields' => ['salary']])->assertSessionHasErrors('required_fields');
        $this->actingAs($admin)->post('/workflow/task/transitions', ['from_key' => 'todo', 'to_key' => 'blocked', 'required_permission' => 'made.up'])->assertSessionHasErrors('required_permission');
    }

    public function test_the_only_way_to_completed_cannot_be_removed(): void
    {
        $admin = $this->admin();
        StatusTransition::query()->where('type', 'task')->where('to_key', 'completed')->where('from_key', '!=', 'reviewed')->delete();
        $last = StatusTransition::query()->where(['type' => 'task', 'to_key' => 'completed'])->firstOrFail();

        $this->actingAs($admin)->delete("/workflow/task/transitions/{$last->id}")->assertSessionHasErrors('transition');
        $this->assertDatabaseHas('status_transitions', ['id' => $last->id]);
    }

    public function test_removing_the_last_way_out_of_a_status_with_records_needs_confirmation(): void
    {
        $admin = $this->admin();
        $unit = OrganizationalUnit::factory()->create();
        Project::factory()->create(['organizational_unit_id' => $unit->id, 'status' => 'on_hold']);

        $exits = StatusTransition::query()->where(['type' => 'project', 'from_key' => 'on_hold'])->get();
        $this->assertGreaterThan(0, $exits->count());

        foreach ($exits->slice(0, -1) as $exit) {
            $this->actingAs($admin)->delete("/workflow/project/transitions/{$exit->id}")->assertRedirect();
        }

        $last = $exits->last();
        $this->actingAs($admin)->delete("/workflow/project/transitions/{$last->id}")->assertSessionHasErrors('confirm');
        $this->actingAs($admin)->delete("/workflow/project/transitions/{$last->id}", ['confirm' => true])->assertRedirect();
    }

    public function test_a_configured_approval_permission_is_enforced_on_project_status_changes(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $project = Project::factory()->create(['organizational_unit_id' => $unit->id, 'status' => 'active']);
        StatusTransition::query()->where(['type' => 'project', 'from_key' => 'active', 'to_key' => 'completed'])->update(['required_permission' => 'projects.approve_status']);

        $manager = $this->userWithPermissions(['projects.view', 'projects.change_status'], DataScope::All);
        $approver = $this->userWithPermissions(['projects.view', 'projects.change_status', 'projects.approve_status'], DataScope::All);

        $this->actingAs($manager)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->assertSame('active', $project->fresh()->status);

        $this->actingAs($approver)->post("/projects/{$project->id}/status", ['status' => 'completed'])->assertRedirect();
        $this->assertSame('completed', $project->fresh()->status);
    }

    public function test_a_status_can_be_renamed_but_keeps_its_key(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/workflow/task/statuses/in_review', ['label' => 'Submitted'])->assertRedirect();

        $this->assertDatabaseHas('statuses', ['type' => 'task', 'key' => 'in_review', 'label' => 'Submitted']);
    }
}
