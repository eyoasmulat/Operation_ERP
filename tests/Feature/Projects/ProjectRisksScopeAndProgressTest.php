<?php

namespace Tests\Feature\Projects;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectRisk;
use App\Models\ProjectScopeChange;
use App\Models\Task;
use App\Models\User;
use App\Services\Projects\ProjectProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Project risks with history, scope changes with four-eyes approval, weighted progress. */
class ProjectRisksScopeAndProgressTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
    }

    private function project(array $overrides = []): Project
    {
        return Project::factory()->create(['organizational_unit_id' => $this->unit->id, 'status' => 'active', ...$overrides]);
    }

    private function manager(array $extra = []): User
    {
        return $this->userWithPermissions(['projects.view', 'projects.update', 'projects.manage_risks', 'projects.manage_scope', ...$extra], DataScope::All);
    }

    private function risk(array $overrides = []): array
    {
        return ['title' => 'Supplier delay', 'probability' => 4, 'impact' => 4, 'category' => 'schedule', ...$overrides];
    }

    // ---- risks -----------------------------------------------------------------------------------------

    public function test_a_risk_is_scored_and_its_history_starts(): void
    {
        $project = $this->project();
        $manager = $this->manager();

        $this->actingAs($manager)->post("/projects/{$project->id}/risks", $this->risk())->assertRedirect();

        $risk = ProjectRisk::query()->firstOrFail();
        $this->assertSame(16, $risk->score());
        $this->assertSame('critical', $risk->severity());
        $this->assertSame(['raised'], $risk->histories()->pluck('event')->all());
    }

    public function test_accepting_or_closing_a_risk_needs_a_note_and_every_change_is_kept(): void
    {
        $project = $this->project();
        $manager = $this->manager();
        $this->actingAs($manager)->post("/projects/{$project->id}/risks", $this->risk());
        $risk = ProjectRisk::query()->firstOrFail();

        $this->actingAs($manager)->put("/projects/{$project->id}/risks/{$risk->id}", $this->risk(['status' => 'closed']))->assertSessionHasErrors('note');
        $this->actingAs($manager)->put("/projects/{$project->id}/risks/{$risk->id}", $this->risk(['status' => 'closed', 'note' => 'Supplier delivered']))->assertRedirect();

        $risk->refresh();
        $this->assertSame('closed', $risk->status);
        $this->assertNotNull($risk->closed_at);
        $this->assertSame('status_changed', $risk->histories()->first()->event);
        $this->assertSame('Supplier delivered', $risk->histories()->first()->note);

        $this->actingAs($manager)->put("/projects/{$project->id}/risks/{$risk->id}", $this->risk(['status' => 'open']))->assertRedirect();
        $this->assertNull($risk->fresh()->closed_at);
    }

    public function test_reassessing_a_risk_is_recorded(): void
    {
        $project = $this->project();
        $manager = $this->manager();
        $this->actingAs($manager)->post("/projects/{$project->id}/risks", $this->risk());
        $risk = ProjectRisk::query()->firstOrFail();

        $this->actingAs($manager)->put("/projects/{$project->id}/risks/{$risk->id}", $this->risk(['probability' => 2, 'impact' => 2]))->assertRedirect();

        $this->assertSame('reassessed', $risk->histories()->first()->event);
        $this->assertSame(4, $risk->histories()->first()->score);
    }

    public function test_the_risk_owner_must_be_part_of_the_project(): void
    {
        $project = $this->project();
        $manager = $this->manager();
        $stranger = User::factory()->create();
        $member = User::factory()->create();
        $project->members()->create(['user_id' => $member->id]);

        $this->actingAs($manager)->post("/projects/{$project->id}/risks", $this->risk(['owner_user_id' => $stranger->id]))->assertSessionHasErrors('owner_user_id');
        $this->actingAs($manager)->post("/projects/{$project->id}/risks", $this->risk(['owner_user_id' => $member->id]))->assertRedirect();
    }

    public function test_risks_need_the_risk_permission_and_are_archived_with_their_history(): void
    {
        $project = $this->project();
        $viewer = $this->userWithPermissions(['projects.view'], DataScope::All);

        $this->actingAs($viewer)->post("/projects/{$project->id}/risks", $this->risk())->assertForbidden();

        $manager = $this->manager();
        $this->actingAs($manager)->post("/projects/{$project->id}/risks", $this->risk());
        $risk = ProjectRisk::query()->firstOrFail();

        $this->actingAs($manager)->delete("/projects/{$project->id}/risks/{$risk->id}")->assertRedirect();

        $this->assertSoftDeleted($risk);
        $this->assertSame('archived', $risk->histories()->first()->event);
    }

    public function test_a_lead_requires_explicit_permissions_to_log_risks(): void
    {
        $lead = User::factory()->create();
        $project = $this->project(['lead_user_id' => $lead->id]);
        $this->flushAccess();

        $this->actingAs($lead)->post("/projects/{$project->id}/risks", $this->risk())->assertForbidden();

        $role = $this->makeRole('Lead Risk Role', ['projects.view', 'projects.manage_risks'], DataScope::Own);
        $lead->assignRole($role);
        $this->flushAccess();

        $this->actingAs($lead)->post("/projects/{$project->id}/risks", $this->risk())->assertRedirect();
    }

    // ---- scope changes ---------------------------------------------------------------------------------

    private function scopeChange(array $overrides = []): array
    {
        return ['title' => 'Add a pilot site', 'description' => 'Roll out to a second site', 'business_justification' => 'Board request', ...$overrides];
    }

    public function test_a_scope_change_is_requested_with_its_impact_and_cannot_be_approved_by_the_requester(): void
    {
        $project = $this->project();
        $requester = $this->manager(['projects.approve_scope']);

        $this->actingAs($requester)->post("/projects/{$project->id}/scope-changes", $this->scopeChange(['schedule_impact' => '+3 weeks', 'budget_impact' => '+10%']))->assertRedirect();
        $change = ProjectScopeChange::query()->firstOrFail();
        $this->assertSame('pending', $change->status);
        $this->assertSame('+3 weeks', $change->schedule_impact);

        $this->actingAs($requester)->post("/projects/{$project->id}/scope-changes/{$change->id}/decision", ['decision' => 'approved'])->assertSessionHasErrors('decision');
        $this->assertSame('pending', $change->fresh()->status);
    }

    public function test_requesting_does_not_allow_approving(): void
    {
        $project = $this->project();
        $requester = $this->manager();
        $this->actingAs($requester)->post("/projects/{$project->id}/scope-changes", $this->scopeChange());
        $change = ProjectScopeChange::query()->firstOrFail();

        $other = $this->manager();
        $this->actingAs($other)->post("/projects/{$project->id}/scope-changes/{$change->id}/decision", ['decision' => 'approved'])->assertForbidden();
    }

    public function test_approval_by_someone_else_moves_the_end_date_and_keeps_the_baseline(): void
    {
        $project = $this->project(['planned_end_date' => '2027-03-01', 'original_planned_end_date' => '2027-03-01']);
        $requester = $this->manager();
        $approver = $this->userWithPermissions(['projects.view', 'projects.approve_scope'], DataScope::All);

        $this->actingAs($requester)->post("/projects/{$project->id}/scope-changes", $this->scopeChange(['requested_planned_end_date' => '2027-04-15']));
        $change = ProjectScopeChange::query()->firstOrFail();

        $this->actingAs($approver)->post("/projects/{$project->id}/scope-changes/{$change->id}/decision", ['decision' => 'approved', 'decision_note' => 'Agreed'])->assertRedirect();

        $project->refresh();
        $this->assertSame('2027-04-15', $project->planned_end_date->toDateString());
        $this->assertSame('2027-03-01', $project->original_planned_end_date->toDateString());
        $change->refresh();
        $this->assertSame('approved', $change->status);
        $this->assertSame($approver->id, $change->decided_by);
        $this->assertNotNull($change->applied_at);

        // A decided change cannot be decided again.
        $this->actingAs($approver)->post("/projects/{$project->id}/scope-changes/{$change->id}/decision", ['decision' => 'rejected', 'decision_note' => 'Oops'])->assertSessionHasErrors('access');
    }

    public function test_rejecting_needs_a_reason_and_leaves_the_plan_alone(): void
    {
        $project = $this->project(['planned_end_date' => '2027-03-01']);
        $requester = $this->manager();
        $approver = $this->userWithPermissions(['projects.view', 'projects.approve_scope'], DataScope::All);
        $this->actingAs($requester)->post("/projects/{$project->id}/scope-changes", $this->scopeChange(['requested_planned_end_date' => '2027-06-01']));
        $change = ProjectScopeChange::query()->firstOrFail();

        $this->actingAs($approver)->post("/projects/{$project->id}/scope-changes/{$change->id}/decision", ['decision' => 'rejected'])->assertSessionHasErrors('decision_note');
        $this->actingAs($approver)->post("/projects/{$project->id}/scope-changes/{$change->id}/decision", ['decision' => 'rejected', 'decision_note' => 'No budget'])->assertRedirect();

        $this->assertSame('2027-03-01', $project->fresh()->planned_end_date->toDateString());
        $this->assertSame('rejected', $change->fresh()->status);
    }

    public function test_only_the_requester_can_withdraw_a_pending_change(): void
    {
        $project = $this->project();
        $requester = $this->manager();
        $other = $this->manager();
        $this->actingAs($requester)->post("/projects/{$project->id}/scope-changes", $this->scopeChange());
        $change = ProjectScopeChange::query()->firstOrFail();

        $this->actingAs($other)->post("/projects/{$project->id}/scope-changes/{$change->id}/withdraw")->assertForbidden();
        $this->actingAs($requester)->post("/projects/{$project->id}/scope-changes/{$change->id}/withdraw")->assertRedirect();
        $this->assertSame('withdrawn', $change->fresh()->status);
    }

    // ---- weighted progress -----------------------------------------------------------------------------

    public function test_progress_follows_the_weights_and_the_list_uses_the_same_numbers(): void
    {
        $project = $this->project();
        $project->milestones()->create(['title' => 'M1', 'status' => 'completed', 'progress_weight' => 5, 'sort_order' => 1]);
        $project->deliverables()->create(['title' => 'D1', 'status' => 'pending', 'progress_weight' => 20]);
        Task::factory()->create(['project_id' => $project->id, 'organizational_unit_id' => $this->unit->id, 'status' => 'completed', 'progress_weight' => 75]);

        $progress = app(ProjectProgress::class)->for($project);
        $this->assertSame(80, $progress['percent']); // (5 + 75) / 100
        $this->assertSame('weighted', $progress['mode']);
        $this->assertSame(75, $progress['tasks']['share']);

        $listed = Project::query()->withProgressCounts()->findOrFail($project->id);
        $this->assertSame(80, app(ProjectProgress::class)->for($listed)['percent']);
    }

    public function test_default_weights_behave_like_a_plain_count(): void
    {
        $project = $this->project();
        $project->milestones()->create(['title' => 'M1', 'status' => 'completed', 'sort_order' => 1]);
        $project->milestones()->create(['title' => 'M2', 'status' => 'pending', 'sort_order' => 2]);

        $progress = app(ProjectProgress::class)->for($project);

        $this->assertSame(50, $progress['percent']);
        $this->assertSame('count', $progress['mode']);
    }

    public function test_a_task_with_subtasks_counts_through_its_subtasks_not_twice(): void
    {
        $project = $this->project();
        $parent = Task::factory()->create(['project_id' => $project->id, 'organizational_unit_id' => $this->unit->id, 'status' => 'in_progress']);
        Task::factory()->create(['project_id' => $project->id, 'organizational_unit_id' => $this->unit->id, 'parent_task_id' => $parent->id, 'status' => 'completed']);
        Task::factory()->create(['project_id' => $project->id, 'organizational_unit_id' => $this->unit->id, 'parent_task_id' => $parent->id, 'status' => 'todo']);

        $progress = app(ProjectProgress::class)->for($project);

        $this->assertSame(2, $progress['tasks']['total']);
        $this->assertSame(50, $progress['percent']);
    }

    public function test_weights_must_be_positive(): void
    {
        $project = $this->project();
        $manager = $this->manager();

        $this->actingAs($manager)->post("/projects/{$project->id}/milestones", ['title' => 'M', 'status' => 'pending', 'progress_weight' => 0])->assertSessionHasErrors('progress_weight');
        $this->actingAs($manager)->post("/projects/{$project->id}/milestones", ['title' => 'M', 'status' => 'pending', 'progress_weight' => -2])->assertSessionHasErrors('progress_weight');
        $this->actingAs($manager)->post("/projects/{$project->id}/milestones", ['title' => 'M', 'status' => 'pending', 'progress_weight' => 101])->assertSessionHasErrors('progress_weight');
        $this->actingAs($manager)->post("/projects/{$project->id}/milestones", ['title' => 'M', 'status' => 'pending', 'progress_weight' => 2.5])->assertSessionHasErrors('progress_weight');
        $this->actingAs($manager)->post("/projects/{$project->id}/milestones", ['title' => 'M', 'status' => 'pending', 'progress_weight' => 25])->assertRedirect();
        $this->assertSame(25, $project->milestones()->first()->progress_weight);
    }
}
