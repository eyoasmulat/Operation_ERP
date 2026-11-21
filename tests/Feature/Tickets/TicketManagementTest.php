<?php

namespace Tests\Feature\Tickets;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Status;
use App\Models\StatusTransition;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TicketManagementTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = [
        'tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign',
        'tickets.change_status', 'tickets.manage_types',
        'projects.view', 'tasks.view',
    ];

    private OrganizationalUnit $unit;

    private TicketType $issueType;

    private TicketType $riskType;

    private TicketType $blockerType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
        $this->issueType = TicketType::query()->where('code', 'OPS_ISSUE')->firstOrFail();
        $this->riskType = TicketType::query()->where('code', 'RISK')->firstOrFail();
        $this->blockerType = TicketType::query()->where('code', 'BLOCKER')->firstOrFail();
    }

    private function admin(): User
    {
        return $this->userWithPermissions(self::ALL, DataScope::All);
    }

    private function project(array $overrides = []): Project
    {
        return Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
            ...$overrides,
        ]);
    }

    private function task(array $overrides = []): Task
    {
        $project = $overrides['project_id'] ?? null;

        if ($project === null && ! array_key_exists('project_id', $overrides)) {
            $project = $this->project()->id;
            $overrides['project_id'] = $project;
        }

        return Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'in_progress',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'ticket_type_id' => $this->issueType->id,
            'title' => 'Printer jammed in warehouse',
            'description' => 'Line 3 cannot print labels',
            'severity' => 'medium',
            'priority' => 'high',
            'organizational_unit_id' => $this->unit->id,
            ...$overrides,
        ];
    }

    // ---- creation ---------------------------------------------------------------------------------------

    public function test_a_ticket_is_created_with_number_initial_status_and_history(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/tickets', $this->payload())->assertRedirect();

        $ticket = Ticket::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^TKT-\d{4}-0001$/', $ticket->ticket_number);
        $this->assertSame('new', $ticket->status);
        $this->assertSame($admin->id, $ticket->reporter_user_id);
        $this->assertSame($admin->id, $ticket->owner_user_id);
        $this->assertSame($admin->id, $ticket->created_by);
        $this->assertSame(1, $ticket->statusHistory()->count());
    }

    public function test_a_ticket_linked_to_a_task_inherits_the_project_and_unit(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $task = $this->task(['project_id' => $project->id]);

        $this->actingAs($admin)
            ->post('/tickets', $this->payload([
                'task_id' => $task->id,
                'organizational_unit_id' => null,
            ]))
            ->assertRedirect();

        $ticket = Ticket::query()->firstOrFail();
        $this->assertSame($project->id, $ticket->project_id);
        $this->assertSame($task->id, $ticket->task_id);
        $this->assertSame($this->unit->id, $ticket->organizational_unit_id);
    }

    public function test_creating_needs_the_create_permission(): void
    {
        $viewer = $this->userWithPermissions(['tickets.view'], DataScope::All);

        $this->actingAs($viewer)->post('/tickets', $this->payload())->assertForbidden();
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_validation_rejects_an_empty_title_and_unknown_type(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/tickets', $this->payload([
            'title' => '',
            'ticket_type_id' => 99999,
            'priority' => 'urgent!!',
        ]))->assertSessionHasErrors(['title', 'ticket_type_id', 'priority']);

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_risk_ticket_requires_likelihood_and_impact(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/tickets', $this->payload([
            'ticket_type_id' => $this->riskType->id,
            'title' => 'Supplier solvency risk',
        ]))->assertSessionHasErrors(['likelihood', 'impact']);

        $this->actingAs($admin)->post('/tickets', $this->payload([
            'ticket_type_id' => $this->riskType->id,
            'title' => 'Supplier solvency risk',
            'likelihood' => 'high',
            'impact' => 'critical',
        ]))->assertRedirect();

        $this->assertSame(1, Ticket::query()->count());
    }

    // ---- update -----------------------------------------------------------------------------------------

    public function test_a_ticket_can_be_updated_without_sending_reported_on(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/tickets', $this->payload(['title' => 'Original title']));
        $ticket = Ticket::query()->firstOrFail();
        $reportedOn = $ticket->reported_on?->toDateString();

        $this->actingAs($admin)->put("/tickets/{$ticket->id}", $this->payload([
            'title' => 'Updated title',
            'description' => 'Updated description',
        ]))->assertRedirect();

        $ticket->refresh();
        $this->assertSame('Updated title', $ticket->title);
        $this->assertSame($reportedOn, $ticket->reported_on?->toDateString());
    }

    public function test_updating_rejects_reported_on_changes(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/tickets', $this->payload());
        $ticket = Ticket::query()->firstOrFail();

        $this->actingAs($admin)->put("/tickets/{$ticket->id}", $this->payload([
            'title' => 'Still fine title',
            'reported_on' => now()->subDays(3)->toDateString(),
        ]))->assertSessionHasErrors('reported_on');
    }

    // ---- status and blocker sync ------------------------------------------------------------------------

    public function test_status_can_change_along_configured_transitions(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/tickets', $this->payload());
        $ticket = Ticket::query()->firstOrFail();

        $this->actingAs($admin)
            ->post("/tickets/{$ticket->id}/status", ['status' => 'triaged'])
            ->assertRedirect();

        $this->assertSame('triaged', $ticket->fresh()->status);
        $this->assertSame(2, $ticket->statusHistory()->count());
    }

    public function test_a_reason_is_required_when_moving_to_cancelled(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/tickets', $this->payload());
        $ticket = Ticket::query()->firstOrFail();

        $this->actingAs($admin)
            ->post("/tickets/{$ticket->id}/status", ['status' => 'cancelled'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->post("/tickets/{$ticket->id}/status", ['status' => 'cancelled', 'reason' => 'Duplicate of another ticket'])
            ->assertRedirect();

        $this->assertSame('cancelled', $ticket->fresh()->status);
    }

    public function test_opening_a_blocker_marks_the_linked_task_blocked(): void
    {
        $admin = $this->admin();
        $task = $this->task(['status' => 'in_progress']);

        $this->actingAs($admin)->post('/tickets', $this->payload([
            'ticket_type_id' => $this->blockerType->id,
            'title' => 'Waiting on vendor firmware',
            'task_id' => $task->id,
        ]))->assertRedirect();

        $this->assertSame('blocked', $task->fresh()->status);
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_resolving_the_last_blocker_clears_the_task_back_to_in_progress(): void
    {
        $admin = $this->admin();
        $task = $this->task(['status' => 'in_progress']);

        $this->actingAs($admin)->post('/tickets', $this->payload([
            'ticket_type_id' => $this->blockerType->id,
            'title' => 'Waiting on vendor firmware',
            'task_id' => $task->id,
        ]))->assertRedirect();

        $ticket = Ticket::query()->firstOrFail();
        $this->assertSame('blocked', $task->fresh()->status);

        $this->actingAs($admin)->post("/tickets/{$ticket->id}/status", ['status' => 'triaged'])->assertRedirect();
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/status", ['status' => 'in_progress'])->assertRedirect();
        $this->actingAs($admin)->post("/tickets/{$ticket->id}/status", ['status' => 'resolved'])->assertRedirect();

        $this->assertSame('resolved', $ticket->fresh()->status);
        $this->assertSame('in_progress', $task->fresh()->status);
    }

    // ---- listing, show, comments ------------------------------------------------------------------------

    public function test_the_index_lists_visible_tickets_and_filters_by_project(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $other = $this->project();

        $this->actingAs($admin)->post('/tickets', $this->payload(['title' => 'On project', 'project_id' => $project->id]));
        $this->actingAs($admin)->post('/tickets', $this->payload(['title' => 'Other project', 'project_id' => $other->id]));

        $this->actingAs($admin)
            ->get("/tickets?project={$project->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tickets/index')
                ->has('tickets.data', 1)
                ->where('tickets.data.0.title', 'On project'));
    }

    public function test_project_and_task_show_pages_include_related_tickets(): void
    {
        $admin = $this->admin();
        $project = $this->project();
        $task = $this->task(['project_id' => $project->id]);

        $this->actingAs($admin)->post('/tickets', $this->payload([
            'title' => 'Linked issue',
            'project_id' => $project->id,
            'task_id' => $task->id,
        ]));

        $this->actingAs($admin)
            ->get("/projects/{$project->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/show')
                ->has('related_tickets', 1)
                ->where('related_tickets.0.title', 'Linked issue'));

        $this->actingAs($admin)
            ->get("/tasks/{$task->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tasks/show')
                ->has('related_tickets', 1)
                ->where('related_tickets.0.title', 'Linked issue'));
    }

    public function test_a_comment_can_be_posted_on_a_ticket(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/tickets', $this->payload());
        $ticket = Ticket::query()->firstOrFail();

        $this->actingAs($admin)
            ->post("/tickets/{$ticket->id}/comments", ['body' => 'Checked the queue — still jammed.'])
            ->assertRedirect();

        $this->assertSame(1, $ticket->comments()->count());
        $this->assertSame('Checked the queue — still jammed.', $ticket->comments()->first()->body);
    }

    // ---- ticket types -----------------------------------------------------------------------------------

    public function test_ticket_types_can_be_created_and_deactivated(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/tickets/types', [
            'name' => 'Security incident',
            'code' => 'SEC_INC',
            'kind' => 'issue',
            'description' => 'Security-related issue',
        ])->assertRedirect(route('tickets.types.index'));

        $type = TicketType::query()->where('code', 'SEC_INC')->firstOrFail();
        $this->assertTrue($type->is_active);

        $this->actingAs($admin)->post("/tickets/types/{$type->id}/deactivate")->assertRedirect();
        $this->assertFalse($type->fresh()->is_active);
    }

    public function test_managing_types_needs_manage_types_permission(): void
    {
        $creator = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);

        $this->actingAs($creator)->get('/tickets/types')->assertForbidden();
        $this->actingAs($creator)->post('/tickets/types', [
            'name' => 'Nope',
            'code' => 'NOPE',
            'kind' => 'other',
        ])->assertForbidden();
    }

    public function test_custom_dynamic_ticket_statuses_drive_sla_pause_resolution_blocker_sync_and_auto_reopen(): void
    {
        $admin = $this->admin();
        $task = $this->task(['status' => 'in_progress']);

        // Add custom dynamic statuses driven purely by behavioral flags
        Status::create([
            'type' => 'ticket',
            'key' => 'qa_hold',
            'label' => 'QA Hold',
            'color' => 'purple',
            'sort_order' => 20,
            'is_active' => true,
            'pauses_sla' => true,
        ]);

        Status::create([
            'type' => 'ticket',
            'key' => 'done_verified',
            'label' => 'Done Verified',
            'color' => 'emerald',
            'sort_order' => 21,
            'is_active' => true,
            'is_resolved' => true,
        ]);

        // Replace reopen target with a custom status
        Status::where('type', 'ticket')->where('is_reopen_target', true)->update(['is_reopen_target' => false]);
        Status::create([
            'type' => 'ticket',
            'key' => 're_investigating',
            'label' => 'Re-investigating',
            'color' => 'amber',
            'sort_order' => 22,
            'is_active' => true,
            'is_reopen_target' => true,
        ]);
        Status::flushCache('ticket');

        StatusTransition::create(['type' => 'ticket', 'from_key' => 'new', 'to_key' => 'qa_hold']);
        StatusTransition::create(['type' => 'ticket', 'from_key' => 'qa_hold', 'to_key' => 'done_verified']);

        // Create a blocker ticket linked to the task -> task is blocked
        $this->actingAs($admin)->post('/tickets', $this->payload([
            'ticket_type_id' => $this->blockerType->id,
            'title' => 'Dynamic status blocker',
            'task_id' => $task->id,
        ]))->assertRedirect();

        $ticket = Ticket::query()->firstOrFail();
        $this->assertSame('blocked', $task->fresh()->status);

        // Move to custom pauses_sla status -> SLA pauses & first_responded_at is set
        $this->actingAs($admin)
            ->post("/tickets/{$ticket->id}/status", ['status' => 'qa_hold'])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertSame('qa_hold', $ticket->status);
        $this->assertNotNull($ticket->first_responded_at);
        $this->assertNotNull($ticket->sla_paused_at);
        $this->assertTrue($ticket->isSlaPaused());

        // Move to custom is_resolved status -> SLA resumes, resolved_at set, linked task unblocks
        $this->actingAs($admin)
            ->post("/tickets/{$ticket->id}/status", ['status' => 'done_verified'])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertSame('done_verified', $ticket->status);
        $this->assertNull($ticket->sla_paused_at);
        $this->assertNotNull($ticket->resolved_at);
        $this->assertSame('in_progress', $task->fresh()->status);

        // Reporter public reply auto-reopens into the custom is_reopen_target status
        $this->actingAs($admin)
            ->post("/tickets/{$ticket->id}/comments", [
                'body' => 'Still seeing the issue after QA verification.',
                'visibility' => 'public',
            ])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertSame('re_investigating', $ticket->status);
        $this->assertNull($ticket->resolved_at);

        // Auto-close transitions custom is_resolved tickets past threshold into closed status
        $ticket->forceFill([
            'status' => 'done_verified',
            'resolved_at' => now()->subDays(10),
            'closed_at' => null,
        ])->save();

        $closedCount = app(TicketService::class)->autoCloseResolvedTickets(5);
        $this->assertSame(1, $closedCount);
        $ticket->refresh();
        $this->assertSame('closed', $ticket->status);
        $this->assertNotNull($ticket->closed_at);

        // Index page exposes dynamic flag lists to the frontend
        $this->actingAs($admin)
            ->get('/tickets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('resolvedStatuses', fn ($list): bool => collect($list)->contains('done_verified'))
                ->where('reasonRequiredStatuses', fn ($list): bool => collect($list)->contains('blocked'))
            );
    }

    public function test_bpo_tickets_use_new_open_closed_workflow_and_bpo_users_only_see_bpo_tickets(): void
    {
        $bpoAgent1 = $this->userWithPermissions(
            ['bpo_tickets.view', 'bpo_tickets.create', 'bpo_tickets.update', 'bpo_tickets.change_status'],
            DataScope::All,
        );
        $bpoAgent2 = $this->userWithPermissions(
            ['bpo_tickets.view', 'bpo_tickets.create', 'bpo_tickets.update', 'bpo_tickets.change_status'],
            DataScope::All,
        );
        $bpoSupervisor = $this->userWithPermissions(
            ['bpo_tickets.view_all', 'bpo_tickets.manage'],
            DataScope::All,
        );
        $hybridUser = $this->userWithPermissions(
            ['tickets.view', 'tickets.create', 'bpo_tickets.view_all', 'bpo_tickets.create'],
            DataScope::All,
        );
        $admin = $this->admin();

        // Agent 1 creates a BPO ticket
        $this->actingAs($bpoAgent1)->post('/tickets', [
            'workflow_area' => 'bpo',
            'title' => 'Customer billing inquiry',
            'description' => 'Caller asked about invoice copy.',
            'priority' => 'medium',
            'severity' => 'low',
        ])->assertRedirect();

        // Agent 2 creates another BPO ticket
        $this->actingAs($bpoAgent2)->post('/tickets', [
            'workflow_area' => 'bpo',
            'title' => 'Agent 2 service request',
            'description' => 'Another BPO caller ticket.',
            'priority' => 'low',
            'severity' => 'low',
        ])->assertRedirect();

        // Agent 1 cannot create a non-BPO project/department ticket
        $this->actingAs($bpoAgent1)->post('/tickets', $this->payload([
            'workflow_area' => 'department',
            'title' => 'Unauthorized internal ticket',
        ]))->assertForbidden();

        // Admin creates a non-BPO department ticket
        $this->actingAs($admin)->post('/tickets', $this->payload([
            'workflow_area' => 'department',
            'title' => 'Internal infrastructure issue',
        ]))->assertRedirect();

        $bpoTicket1 = Ticket::query()->where('title', 'Customer billing inquiry')->firstOrFail();
        $bpoTicket2 = Ticket::query()->where('title', 'Agent 2 service request')->firstOrFail();
        $deptTicket = Ticket::query()->where('title', 'Internal infrastructure issue')->firstOrFail();

        $this->assertSame(Ticket::WORKFLOW_BPO, $bpoTicket1->workflow_area);
        $this->assertSame('bpo_ticket', $bpoTicket1->statusEntityType());
        $this->assertSame('new', $bpoTicket1->status);

        // Non-BPO status like 'triaged' is rejected for BPO tickets
        $this->actingAs($bpoAgent1)
            ->post("/tickets/{$bpoTicket1->id}/status", ['status' => 'triaged'])
            ->assertSessionHasErrors();
        $this->assertSame('new', $bpoTicket1->fresh()->status);

        // Valid BPO transitions: new -> open -> closed
        $this->actingAs($bpoAgent1)
            ->post("/tickets/{$bpoTicket1->id}/status", ['status' => 'open'])
            ->assertRedirect();
        $this->assertSame('open', $bpoTicket1->fresh()->status);
        $this->assertNotNull($bpoTicket1->fresh()->first_responded_at);

        $this->actingAs($bpoAgent1)
            ->post("/tickets/{$bpoTicket1->id}/status", ['status' => 'closed'])
            ->assertRedirect();
        $this->assertSame('closed', $bpoTicket1->fresh()->status);
        $this->assertTrue($bpoTicket1->fresh()->isClosed());
        $this->assertNotNull($bpoTicket1->fresh()->closed_at);

        // Agent 1 only sees their OWN BPO ticket and only New / Open / Closed statuses
        $this->actingAs($bpoAgent1)
            ->get('/tickets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isBpoOnly', true)
                ->where('statuses', [
                    'new' => 'New',
                    'open' => 'Open',
                    'closed' => 'Closed',
                ])
                ->has('tickets.data', 1)
                ->where('tickets.data.0.title', 'Customer billing inquiry')
            );

        // Agent 1 cannot view Agent 2's BPO ticket or the department ticket directly
        $this->actingAs($bpoAgent1)->get("/tickets/{$bpoTicket2->id}")->assertForbidden();
        $this->actingAs($bpoAgent1)->get("/tickets/{$deptTicket->id}")->assertForbidden();

        // DataTables endpoint for Agent 1 also returns only their own BPO ticket
        $tableResponse = $this->actingAs($bpoAgent1)
            ->getJson('/tickets/data?draw=1&start=0&length=10&workflow_area=department')
            ->assertOk();
        $this->assertSame(1, $tableResponse->json('recordsFiltered'));
        $this->assertStringContainsString('Customer billing inquiry', $tableResponse->getContent());
        $this->assertStringNotContainsString('Agent 2 service request', $tableResponse->getContent());
        $this->assertStringNotContainsString('Internal infrastructure issue', $tableResponse->getContent());

        // BPO Supervisor with view_all + manage sees BOTH BPO tickets, still BPO-only, and can manage Agent 2's ticket
        $this->actingAs($bpoSupervisor)
            ->get('/tickets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isBpoOnly', true)
                ->has('tickets.data', 2)
            );
        $this->actingAs($bpoSupervisor)
            ->post("/tickets/{$bpoTicket2->id}/status", ['status' => 'open'])
            ->assertRedirect();
        $this->assertSame('open', $bpoTicket2->fresh()->status);
        $this->actingAs($bpoSupervisor)->get("/tickets/{$deptTicket->id}")->assertForbidden();

        // Hybrid user with both normal and BPO permissions sees all 3 tickets
        $this->actingAs($hybridUser)
            ->get('/tickets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isBpoOnly', false)
                ->has('tickets.data', 3)
            );
    }

    public function test_ticket_assignee_dropdown_options_depend_on_logged_in_user_permissions(): void
    {
        $bpoCreatorOnly = $this->userWithPermissions(['bpo_tickets.view', 'bpo_tickets.create'], DataScope::All);
        $bpoManager = $this->userWithPermissions(['bpo_tickets.view_all', 'bpo_tickets.manage'], DataScope::All);
        $regularCreatorOnly = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $regularAssigner = $this->userWithPermissions(['tickets.view', 'tickets.create', 'tickets.assign'], DataScope::All);
        $unprivilegedUser = User::factory()->create();

        // 1. BPO create-only user sees only themselves in bpoAssignees
        $this->actingAs($bpoCreatorOnly)
            ->get('/tickets/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('bpoAssignees', fn ($list): bool => collect($list)->pluck('id')->all() === [$bpoCreatorOnly->id])
            );

        // 2. BPO manager sees all bpo_tickets.create / bpo_tickets.manage holders, excluding non-BPO users
        $this->actingAs($bpoManager)
            ->get('/tickets/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('bpoAssignees', function ($list) use ($bpoCreatorOnly, $bpoManager, $regularCreatorOnly, $unprivilegedUser): bool {
                    $ids = collect($list)->pluck('id');

                    return $ids->contains($bpoCreatorOnly->id)
                        && $ids->contains($bpoManager->id)
                        && ! $ids->contains($regularCreatorOnly->id)
                        && ! $ids->contains($unprivilegedUser->id);
                })
            );

        // 3. Regular create-only user sees only themselves in regularAssignees
        $this->actingAs($regularCreatorOnly)
            ->get('/tickets/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('regularAssignees', fn ($list): bool => collect($list)->pluck('id')->all() === [$regularCreatorOnly->id])
            );

        // 4. Regular assigner sees tickets.create holders, excluding BPO-only and unprivileged users
        $this->actingAs($regularAssigner)
            ->get('/tickets/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('regularAssignees', function ($list) use ($regularCreatorOnly, $regularAssigner, $bpoCreatorOnly, $unprivilegedUser): bool {
                    $ids = collect($list)->pluck('id');

                    return $ids->contains($regularCreatorOnly->id)
                        && $ids->contains($regularAssigner->id)
                        && ! $ids->contains($bpoCreatorOnly->id)
                        && ! $ids->contains($unprivilegedUser->id);
                })
            );
    }
}
