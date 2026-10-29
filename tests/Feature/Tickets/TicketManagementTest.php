<?php

namespace Tests\Feature\Tickets;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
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
}
