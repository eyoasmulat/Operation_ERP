<?php

namespace Tests\Feature\Projects;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectMonitoringQuestion;
use App\Models\ProjectTaskEscalation;
use App\Models\Task;
use App\Notifications\OperationalAlert;
use App\Services\Projects\ProjectService;
use App\Services\Tasks\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ProjectTaskEscalationTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $opsUnit;

    private OrganizationalUnit $otherUnit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->opsUnit = OrganizationalUnit::factory()->create(['name' => 'Operations Delivery']);
        $this->otherUnit = OrganizationalUnit::factory()->create(['name' => 'External Division']);
    }

    public function test_project_lead_can_escalate_curated_task_without_mutating_original_task(): void
    {
        $lead = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $assignee = $this->userWithPermissions(['tasks.view'], DataScope::Own);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'lead_user_id' => $lead->id,
            'status' => 'active',
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->opsUnit->id,
            'assignee_user_id' => $assignee->id,
            'title' => 'Fix legacy SOAP auth timeout in bank gateway',
            'description' => 'Raw technical debugging notes from developer.',
            'status' => 'in_progress',
            'priority' => 'high',
        ]);

        $originalTitle = $task->title;
        $originalDescription = $task->description;
        $originalStatus = $task->status;

        $this->actingAs($lead)
            ->post("/projects/{$project->id}/escalations", [
                'task_id' => $task->id,
                'curated_title' => 'Bank Gateway Go-Live Blocked Pending Partner Auth Fix',
                'summary' => 'External bank gateway credentials expire after 30s; Operations intervention requested to escalate with partner IT.',
                'urgency' => 'critical',
            ])
            ->assertRedirect();

        $escalation = ProjectTaskEscalation::query()->latest('id')->firstOrFail();
        $this->assertSame($project->id, $escalation->project_id);
        $this->assertSame($task->id, $escalation->task_id);
        $this->assertSame($lead->id, $escalation->submitted_by);
        $this->assertSame('Bank Gateway Go-Live Blocked Pending Partner Auth Fix', $escalation->curated_title);
        $this->assertSame('critical', $escalation->urgency);
        $this->assertSame(ProjectTaskEscalation::STATUS_SUBMITTED, $escalation->status);

        // Original Task must remain completely untouched
        $task->refresh();
        $this->assertSame($originalTitle, $task->title);
        $this->assertSame($originalDescription, $task->description);
        $this->assertSame($originalStatus, $task->status);

        // Duplicate open escalation for the same task is blocked
        $this->actingAs($lead)
            ->post("/projects/{$project->id}/escalations", [
                'task_id' => $task->id,
                'curated_title' => 'Duplicate submission',
                'summary' => 'Should be rejected while active.',
                'urgency' => 'normal',
            ])
            ->assertSessionHasErrors('task_id');
    }

    public function test_plain_project_member_cannot_escalate_tasks_and_cross_project_task_is_rejected(): void
    {
        $owner = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $member = $this->userWithPermissions(['projects.view'], DataScope::Own);

        $projectA = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'owner_user_id' => $owner->id,
            'status' => 'active',
        ]);
        $projectB = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'active',
        ]);

        ProjectMember::query()->create([
            'project_id' => $projectA->id,
            'user_id' => $member->id,
            'role_label' => 'Contributor',
        ]);

        $taskA = Task::factory()->create([
            'project_id' => $projectA->id,
            'organizational_unit_id' => $this->opsUnit->id,
        ]);
        $taskB = Task::factory()->create([
            'project_id' => $projectB->id,
            'organizational_unit_id' => $this->opsUnit->id,
        ]);

        // Plain member gets 403
        $this->actingAs($member)
            ->post("/projects/{$projectA->id}/escalations", [
                'task_id' => $taskA->id,
                'curated_title' => 'Member attempt',
                'summary' => 'Members should not escalate directly.',
            ])
            ->assertForbidden();

        // Owner trying to escalate a task belonging to a different project gets validation error
        $this->actingAs($owner)
            ->post("/projects/{$projectA->id}/escalations", [
                'task_id' => $taskB->id,
                'curated_title' => 'Cross-project spoof',
                'summary' => 'Task belongs to project B.',
            ])
            ->assertSessionHasErrors('task_id');
    }

    public function test_operations_manager_targeted_review_queue_scoping_and_lifecycle(): void
    {
        $ownerOps = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $ownerOther = $this->userWithPermissions(['projects.view'], DataScope::Own);

        // Operations Manager with ONLY projects.review_escalations scoped to opsUnit
        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::Unit);
        EmployeeProfile::factory()->create([
            'user_id' => $opsManager->id,
            'organizational_unit_id' => $this->opsUnit->id,
        ]);

        $opsProject = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'owner_user_id' => $ownerOps->id,
            'status' => 'active',
        ]);
        $otherProject = Project::factory()->create([
            'organizational_unit_id' => $this->otherUnit->id,
            'owner_user_id' => $ownerOther->id,
            'status' => 'active',
        ]);

        $opsTask = Task::factory()->create([
            'project_id' => $opsProject->id,
            'organizational_unit_id' => $this->opsUnit->id,
            'title' => 'Original ops task title',
        ]);
        $otherTask = Task::factory()->create([
            'project_id' => $otherProject->id,
            'organizational_unit_id' => $this->otherUnit->id,
            'title' => 'Other unit task title',
        ]);

        $this->actingAs($ownerOps)->post("/projects/{$opsProject->id}/escalations", [
            'task_id' => $opsTask->id,
            'curated_title' => 'Ops Delivery Blocker',
            'summary' => 'Needs Ops Manager sign-off.',
            'urgency' => 'high',
        ])->assertRedirect();

        $this->actingAs($ownerOther)->post("/projects/{$otherProject->id}/escalations", [
            'task_id' => $otherTask->id,
            'curated_title' => 'Other Division Blocker',
            'summary' => 'Outside ops unit scope.',
            'urgency' => 'normal',
        ])->assertRedirect();

        $opsEscalation = ProjectTaskEscalation::query()->where('project_id', $opsProject->id)->firstOrFail();
        $otherEscalation = ProjectTaskEscalation::query()->where('project_id', $otherProject->id)->firstOrFail();

        // Ops Manager can open the review queue without HR/Finance/CRM permissions
        $this->actingAs($opsManager)->get('/projects/escalations')->assertOk();

        // Unrelated HR / CRM modules stay strictly forbidden (no over-widening)
        $this->actingAs($opsManager)->get('/employees')->assertForbidden();
        $this->actingAs($opsManager)->get('/crm/leads')->assertForbidden();

        // Cannot review escalation outside their unit scope
        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$otherEscalation->id}/review", [
                'decision' => ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
            ])
            ->assertForbidden();

        // Returning without a review_note fails validation
        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$opsEscalation->id}/review", [
                'decision' => ProjectTaskEscalation::STATUS_RETURNED,
                'review_note' => '',
            ])
            ->assertSessionHasErrors('review_note');

        // Return with note -> transitions to returned
        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$opsEscalation->id}/review", [
                'decision' => ProjectTaskEscalation::STATUS_RETURNED,
                'review_note' => 'Please attach vendor ETA.',
            ])
            ->assertRedirect();

        $opsEscalation->refresh();
        $this->assertSame(ProjectTaskEscalation::STATUS_RETURNED, $opsEscalation->status);
        $this->assertSame($opsManager->id, $opsEscalation->reviewed_by);
        $this->assertNotNull($opsEscalation->reviewed_at);

        // Project Owner revises & resubmits -> transitions back to submitted
        $this->actingAs($ownerOps)
            ->put("/projects/{$opsProject->id}/escalations/{$opsEscalation->id}", [
                'curated_title' => 'Ops Delivery Blocker (Updated ETA)',
                'summary' => 'Vendor confirmed ETA is Friday 14:00.',
                'urgency' => 'critical',
            ])
            ->assertRedirect();

        $opsEscalation->refresh();
        $this->assertSame(ProjectTaskEscalation::STATUS_SUBMITTED, $opsEscalation->status);

        // Ops Manager acknowledges -> then resolves
        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$opsEscalation->id}/review", [
                'decision' => ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                'review_note' => 'Coordinating with vendor.',
            ])
            ->assertRedirect();
        $this->assertSame(ProjectTaskEscalation::STATUS_ACKNOWLEDGED, $opsEscalation->fresh()->status);

        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$opsEscalation->id}/review", [
                'decision' => ProjectTaskEscalation::STATUS_RESOLVED,
                'review_note' => 'Vendor delivered access.',
            ])
            ->assertRedirect();
        $this->assertSame(ProjectTaskEscalation::STATUS_RESOLVED, $opsEscalation->fresh()->status);

        // Original task still completely untouched throughout entire lifecycle
        $this->assertSame('Original ops task title', $opsTask->fresh()->title);
    }

    public function test_submitter_can_withdraw_pending_escalation(): void
    {
        $owner = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'owner_user_id' => $owner->id,
            'status' => 'active',
        ]);
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->opsUnit->id,
        ]);

        $this->actingAs($owner)->post("/projects/{$project->id}/escalations", [
            'task_id' => $task->id,
            'curated_title' => 'Temporary blocker',
            'summary' => 'Resolved internally before review.',
        ])->assertRedirect();

        $escalation = ProjectTaskEscalation::query()->latest('id')->firstOrFail();

        $this->actingAs($owner)
            ->post("/projects/{$project->id}/escalations/{$escalation->id}/withdraw")
            ->assertRedirect();

        $this->assertSame(ProjectTaskEscalation::STATUS_WITHDRAWN, $escalation->fresh()->status);
    }

    public function test_project_itself_can_be_shared_as_is_asked_for_info_and_filtered_by_team(): void
    {
        $owner = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::All);

        $project = Project::factory()->create([
            'name' => 'Core ERP Rollout Phase 2',
            'organizational_unit_id' => $this->opsUnit->id,
            'owner_user_id' => $owner->id,
            'status' => 'active',
        ]);

        // 1-click "Send as-is" for the whole Project (no task_id, no curated_title, no summary)
        $this->actingAs($owner)
            ->post("/projects/{$project->id}/escalations", [])
            ->assertRedirect();

        $sharedProject = ProjectTaskEscalation::query()->latest('id')->firstOrFail();
        $this->assertNull($sharedProject->task_id);
        $this->assertTrue($sharedProject->isProjectLevel());
        $this->assertSame('Core ERP Rollout Phase 2', $sharedProject->curated_title);
        $this->assertNull($sharedProject->summary);

        // Duplicate project-level share while active is blocked
        $this->actingAs($owner)
            ->post("/projects/{$project->id}/escalations", [])
            ->assertSessionHasErrors('task_id');

        // Ops Manager asks for info on the shared Project
        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$sharedProject->id}/review", [
                'decision' => ProjectTaskEscalation::STATUS_RETURNED,
                'review_note' => 'Please share updated UAT readiness date.',
            ])
            ->assertRedirect();

        $this->assertSame(ProjectTaskEscalation::STATUS_RETURNED, $sharedProject->fresh()->status);

        // Filtering by Team / Department and item_type=project works cleanly
        $this->actingAs($opsManager)
            ->get("/projects/escalations?unit_id={$this->opsUnit->id}&item_type=project")
            ->assertOk();
    }

    public function test_datatable_show_page_immutable_qa_and_notifications(): void
    {
        Notification::fake();

        $lead = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::All);
        $outsider = $this->userWithPermissions(['projects.view'], DataScope::Own);

        $project = Project::factory()->create([
            'name' => 'Mobile App Launch',
            'organizational_unit_id' => $this->opsUnit->id,
            'lead_user_id' => $lead->id,
            'status' => 'active',
        ]);

        $this->actingAs($lead)->post("/projects/{$project->id}/escalations", [])->assertRedirect();
        $item = ProjectTaskEscalation::query()->latest('id')->firstOrFail();

        // DataTable endpoint returns valid Yajra JSON with team & item_type filtering
        $this->actingAs($opsManager)
            ->getJson("/projects/escalations/data?unit_id={$this->opsUnit->id}&item_type=project")
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        // Operations Monitoring board, data, export, and show page are strictly Operations Manager only
        $this->actingAs($opsManager)->get('/projects/escalations')->assertOk();
        $this->actingAs($opsManager)->get("/projects/escalations/{$item->id}")->assertOk();
        $this->actingAs($lead)->get('/projects/escalations')->assertForbidden();
        $this->actingAs($lead)->getJson('/projects/escalations/data')->assertForbidden();
        $this->actingAs($lead)->get('/projects/escalations/export?format=csv')->assertForbidden();
        $this->actingAs($lead)->get("/projects/escalations/{$item->id}")->assertForbidden();
        $this->actingAs($outsider)->get("/projects/escalations/{$item->id}")->assertForbidden();

        // Ops Manager asks a question -> notifies Project Lead
        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$item->id}/questions", [
                'question' => 'Is the iOS App Store review completed?',
            ])
            ->assertRedirect();

        $question = ProjectMonitoringQuestion::query()->latest('id')->firstOrFail();
        $this->assertSame('Is the iOS App Store review completed?', $question->question);
        $this->assertFalse($question->isAnswered());
        $this->assertSame(ProjectTaskEscalation::STATUS_RETURNED, $item->fresh()->status);

        Notification::assertSentTo($lead, OperationalAlert::class);

        // Project Lead answers -> locked & notifies Operations Manager
        $this->actingAs($lead)
            ->post("/projects/escalations/{$item->id}/questions/{$question->id}/answer", [
                'answer' => 'Yes, approved this morning and ready for release.',
            ])
            ->assertRedirect();

        $question->refresh();
        $this->assertTrue($question->isAnswered());
        $this->assertSame('Yes, approved this morning and ready for release.', $question->answer);
        $this->assertSame($lead->id, $question->answered_by);
        $this->assertSame(ProjectTaskEscalation::STATUS_ACKNOWLEDGED, $item->fresh()->status);

        Notification::assertSentTo($opsManager, OperationalAlert::class);

        // Once answered, attempting to edit/re-answer is strictly blocked (immutable)
        $this->actingAs($lead)
            ->post("/projects/escalations/{$item->id}/questions/{$question->id}/answer", [
                'answer' => 'Attempting to rewrite locked answer',
            ])
            ->assertSessionHasErrors('answer');

        $this->assertSame('Yes, approved this morning and ready for release.', $question->fresh()->answer);
    }

    public function test_monitored_task_and_project_status_changes_notify_ops_reviewers_only_when_monitored(): void
    {
        Notification::fake();

        $lead = $this->userWithPermissions(['projects.view', 'projects.change_status', 'tasks.view', 'tasks.change_status'], DataScope::All);
        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::All);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'lead_user_id' => $lead->id,
            'status' => 'active',
        ]);
        $monitoredTask = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'in_progress',
        ]);
        $unmonitoredTask = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'in_progress',
        ]);

        // Share only $monitoredTask and $project
        $this->actingAs($lead)->post("/projects/{$project->id}/escalations", ['task_id' => $monitoredTask->id])->assertRedirect();
        $this->actingAs($lead)->post("/projects/{$project->id}/escalations", [])->assertRedirect();

        // Clear any submission notifications
        Notification::fake();

        // Unmonitored task status change must NOT notify Ops Manager
        app(TaskService::class)->changeStatus($unmonitoredTask, 'completed', null, $lead);
        Notification::assertNotSentTo($opsManager, OperationalAlert::class);

        // Monitored task status change notifies Ops Manager
        app(TaskService::class)->changeStatus($monitoredTask, 'completed', null, $lead);
        Notification::assertSentTo($opsManager, OperationalAlert::class);

        // Monitored project status change notifies Ops Manager
        Notification::fake();
        app(ProjectService::class)->changeStatus($project, 'on_hold', 'Waiting client sign-off', $lead);
        Notification::assertSentTo($opsManager, OperationalAlert::class);
    }

    public function test_sla_command_notifies_stale_items_and_overdue_questions_idempotently(): void
    {
        Notification::fake();

        $lead = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::All);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'lead_user_id' => $lead->id,
            'status' => 'active',
        ]);
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'in_progress',
        ]);

        // Backdate task updated_at to 5 days ago -> stale
        Task::query()->whereKey($task->id)->update(['updated_at' => now()->subDays(5)]);

        $this->actingAs($lead)->post("/projects/{$project->id}/escalations", ['task_id' => $task->id])->assertRedirect();
        $escalation = ProjectTaskEscalation::query()->latest('id')->firstOrFail();

        // Ask a question and backdate it by 30 hours -> overdue
        $this->actingAs($opsManager)->post("/projects/escalations/{$escalation->id}/questions", [
            'question' => 'Any update on the vendor API?',
        ])->assertRedirect();
        $question = ProjectMonitoringQuestion::query()->latest('id')->firstOrFail();
        ProjectMonitoringQuestion::query()->whereKey($question->id)->update(['created_at' => now()->subHours(30)]);

        Notification::fake();

        // First run sends stale alert to Ops Manager + overdue question alert to Project Lead
        $exitCode = Artisan::call('operations:check-monitoring-slas');
        $this->assertSame(0, $exitCode);

        Notification::assertSentTo($opsManager, OperationalAlert::class);
        Notification::assertSentTo($lead, OperationalAlert::class);

        // Second run same day is idempotent (no duplicate alerts)
        Notification::fake();
        Artisan::call('operations:check-monitoring-slas');
        Notification::assertNothingSent();
    }

    public function test_pin_and_support_suggestion_enforce_visibility_and_persistence(): void
    {
        Notification::fake();

        $lead = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::All);
        $helper = $this->userWithPermissions(['tasks.view'], DataScope::Own);
        EmployeeProfile::factory()->create([
            'user_id' => $helper->id,
            'organizational_unit_id' => $this->opsUnit->id,
        ]);
        $outsiderHelper = $this->userWithPermissions(['tasks.view'], DataScope::Own);
        EmployeeProfile::factory()->create([
            'user_id' => $outsiderHelper->id,
            'organizational_unit_id' => $this->otherUnit->id,
        ]);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'lead_user_id' => $lead->id,
            'status' => 'active',
        ]);

        $this->actingAs($lead)->post("/projects/{$project->id}/escalations", [])->assertRedirect();
        $escalation = ProjectTaskEscalation::query()->latest('id')->firstOrFail();

        // Project Lead cannot pin
        $this->actingAs($lead)->post("/projects/escalations/{$escalation->id}/pin")->assertForbidden();

        // Ops Manager pins the item
        $this->actingAs($opsManager)->post("/projects/escalations/{$escalation->id}/pin")->assertRedirect();
        $this->assertTrue((bool) $escalation->fresh()->is_pinned);

        // Ops Manager sees pinned state on Show page; Project Lead is forbidden from the Ops Monitoring Show page
        $this->actingAs($opsManager)
            ->get("/projects/escalations/{$escalation->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('item.is_pinned', true)
                ->where('can.opsManage', true));

        $this->actingAs($lead)
            ->get("/projects/escalations/{$escalation->id}")
            ->assertForbidden();

        // Suggesting someone outside the project / owning unit / participating orgs is rejected
        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$escalation->id}/questions", [
                'question_type' => ProjectMonitoringQuestion::TYPE_SUPPORT_SUGGESTION,
                'suggested_user_id' => $outsiderHelper->id,
                'question' => 'Can someone from another division help?',
            ])
            ->assertSessionHasErrors('suggested_user_id');

        // Ops Manager sends a Support Suggestion with an eligible same-unit teammate
        $this->actingAs($opsManager)
            ->post("/projects/escalations/{$escalation->id}/questions", [
                'question_type' => ProjectMonitoringQuestion::TYPE_SUPPORT_SUGGESTION,
                'suggested_user_id' => $helper->id,
                'question' => 'Can we pair this teammate to help clear the backlog?',
            ])
            ->assertRedirect();

        $suggestion = ProjectMonitoringQuestion::query()->latest('id')->firstOrFail();
        $this->assertSame(ProjectMonitoringQuestion::TYPE_SUPPORT_SUGGESTION, $suggestion->question_type);
        $this->assertSame($helper->id, $suggestion->suggested_user_id);
        Notification::assertSentTo($lead, OperationalAlert::class);
    }

    public function test_monitoring_board_exports_csv_and_xlsx(): void
    {
        $lead = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::All);

        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'lead_user_id' => $lead->id,
            'status' => 'active',
        ]);
        $this->actingAs($lead)->post("/projects/{$project->id}/escalations", [])->assertRedirect();

        $this->actingAs($opsManager)
            ->get('/projects/escalations/export?format=csv')
            ->assertOk();

        $this->actingAs($opsManager)
            ->get('/projects/escalations/export?format=xlsx')
            ->assertOk();
    }

    public function test_bulk_share_tasks_and_weekly_snapshot_endpoint(): void
    {
        $lead = $this->userWithPermissions(['projects.view'], DataScope::Own);
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'lead_user_id' => $lead->id,
            'status' => 'active',
        ]);

        $task1 = Task::factory()->create(['project_id' => $project->id, 'organizational_unit_id' => $this->opsUnit->id, 'status' => 'in_progress']);
        $task2 = Task::factory()->create(['project_id' => $project->id, 'organizational_unit_id' => $this->opsUnit->id, 'status' => 'blocked']);
        $task3 = Task::factory()->create(['project_id' => $project->id, 'organizational_unit_id' => $this->opsUnit->id, 'status' => 'completed', 'completed_at' => now()]);

        // Pre-share task1
        $this->actingAs($lead)->post("/projects/{$project->id}/escalations", ['task_id' => $task1->id])->assertRedirect();

        // Bulk share task1 (skipped) + task2 + task3 (created)
        $this->actingAs($lead)
            ->post("/projects/{$project->id}/escalations/bulk", [
                'task_ids' => [$task1->id, $task2->id, $task3->id],
            ])
            ->assertRedirect();

        $this->assertSame(3, ProjectTaskEscalation::query()->where('project_id', $project->id)->count());

        // Weekly Snapshot returns structured JSON
        $this->actingAs($lead)
            ->getJson("/projects/{$project->id}/weekly-snapshot")
            ->assertOk()
            ->assertJsonStructure([
                'generated_at',
                'window' => ['from', 'to'],
                'project' => ['id', 'project_number', 'name', 'status_label', 'progress_percent', 'tasks_done', 'tasks_total'],
                'completed_this_week',
                'blocked_or_overdue',
                'high_risks',
                'monitored_items',
            ]);
    }

    public function test_operations_command_radar_respects_unit_scope_and_permission_boundaries(): void
    {
        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::Unit);
        EmployeeProfile::factory()->create([
            'user_id' => $opsManager->id,
            'organizational_unit_id' => $this->opsUnit->id,
        ]);
        $plainUser = $this->userWithPermissions(['projects.view'], DataScope::Own);

        $opsProject = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'active',
            'planned_end_date' => now()->subDays(2),
        ]);
        $otherProject = Project::factory()->create([
            'organizational_unit_id' => $this->otherUnit->id,
            'status' => 'active',
            'planned_end_date' => now()->subDays(2),
        ]);

        Task::factory()->create([
            'project_id' => $opsProject->id,
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'blocked',
        ]);
        Task::factory()->create([
            'project_id' => $otherProject->id,
            'organizational_unit_id' => $this->otherUnit->id,
            'status' => 'blocked',
        ]);

        // Plain user without projects.review_escalations is forbidden
        $this->actingAs($plainUser)->get('/operations/command')->assertForbidden();

        // Ops Manager sees ONLY opsUnit exceptions (1 blocked task, 1 at-risk project)
        $this->actingAs($opsManager)
            ->get('/operations/command')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operations/command')
                ->where('radar.summary.overdue_or_blocked_tasks', 1)
                ->where('radar.summary.projects_at_risk', 1));

        // HR & CRM remain strictly forbidden
        $this->actingAs($opsManager)->get('/employees')->assertForbidden();
        $this->actingAs($opsManager)->get('/crm/leads')->assertForbidden();
    }

    public function test_operations_command_radar_defaults_to_present_week_and_supports_date_filtering(): void
    {
        $this->travelTo('2026-12-08 10:00:00');

        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::All);
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'active',
        ]);

        // Task due this week (2026-12-07..2026-12-13)
        Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'blocked',
            'due_date' => '2026-12-09',
        ]);

        // Task due last week (2026-12-02)
        $lastWeekTask = Task::factory()->create([
            'project_id' => $project->id,
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'blocked',
            'due_date' => '2026-12-02',
        ]);
        $lastWeekTask->forceFill(['created_at' => '2026-12-02 10:00:00'])->save();

        $this->actingAs($opsManager)
            ->get('/operations/command')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operations/command')
                ->where('filters.date_from', '2026-12-07')
                ->where('filters.date_to', '2026-12-13')
                ->where('radar.summary.overdue_or_blocked_tasks', 1));

        // Explicit custom range picks up last week's task
        $this->actingAs($opsManager)
            ->get('/operations/command?date_from=2026-12-01&date_to=2026-12-05')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_from', '2026-12-01')
                ->where('filters.date_to', '2026-12-05')
                ->where('radar.summary.overdue_or_blocked_tasks', 1));

        // Clearing dates shows all tasks
        $this->actingAs($opsManager)
            ->get('/operations/command?date_from=&date_to=')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_from', '')
                ->where('filters.date_to', '')
                ->where('radar.summary.overdue_or_blocked_tasks', 2));
    }

    public function test_operations_monitoring_board_defaults_to_present_week_and_supports_date_filtering(): void
    {
        $this->travelTo('2026-12-08 10:00:00');

        $opsManager = $this->userWithPermissions(['projects.review_escalations'], DataScope::All);
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->opsUnit->id,
            'status' => 'active',
        ]);

        ProjectTaskEscalation::query()->create([
            'escalation_number' => 'MON-THIS-WEEK',
            'project_id' => $project->id,
            'submitted_by' => $opsManager->id,
            'curated_title' => 'This week monitoring item',
            'urgency' => 'normal',
            'status' => ProjectTaskEscalation::STATUS_SUBMITTED,
        ]);

        $lastWeek = ProjectTaskEscalation::query()->create([
            'escalation_number' => 'MON-LAST-WEEK',
            'project_id' => $project->id,
            'submitted_by' => $opsManager->id,
            'curated_title' => 'Last week monitoring item',
            'urgency' => 'normal',
            'status' => ProjectTaskEscalation::STATUS_SUBMITTED,
        ]);
        $lastWeek->forceFill(['created_at' => '2026-12-02 10:00:00'])->save();

        // Default page & DataTable show only present week (2026-12-07..2026-12-13)
        $this->actingAs($opsManager)
            ->get('/projects/escalations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/escalations/index')
                ->where('filters.date_from', '2026-12-07')
                ->where('filters.date_to', '2026-12-13')
                ->where('counts.submitted', 1));

        $this->actingAs($opsManager)
            ->getJson('/projects/escalations/data?draw=1&start=0&length=25')
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1);

        // Custom range for last week
        $this->actingAs($opsManager)
            ->getJson('/projects/escalations/data?draw=1&start=0&length=25&date_from=2026-12-01&date_to=2026-12-05')
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1);

        // Clearing dates shows all items
        $this->actingAs($opsManager)
            ->get('/projects/escalations?date_from=&date_to=')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date_from', '')
                ->where('filters.date_to', '')
                ->where('counts.submitted', 2));

        $this->actingAs($opsManager)
            ->getJson('/projects/escalations/data?draw=1&start=0&length=25&date_from=&date_to=')
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2);
    }
}
