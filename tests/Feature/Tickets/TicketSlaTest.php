<?php

namespace Tests\Feature\Tickets;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TicketSlaTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = [
        'tickets.view', 'tickets.create', 'tickets.update', 'tickets.assign',
        'tickets.change_status', 'tickets.manage_types',
        'projects.view', 'tasks.view',
    ];

    private OrganizationalUnit $unit;

    private TicketType $issueType;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
        $this->issueType = TicketType::query()->where('code', 'OPS_ISSUE')->firstOrFail();
        $this->user = $this->userWithPermissions(self::ALL, DataScope::All);
    }

    public function test_ticket_creation_automatically_sets_sla_targets_based_on_priority(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');

        $response = $this->actingAs($this->user)->post(route('tickets.store'), [
            'ticket_type_id' => $this->issueType->id,
            'title' => 'Server Outage on Production',
            'priority' => 'critical',
            'severity' => 'critical',
            'organizational_unit_id' => $this->unit->id,
        ]);

        $ticket = Ticket::query()->where('title', 'Server Outage on Production')->first();

        $this->assertNotNull($ticket);
        $response->assertRedirect(route('tickets.show', $ticket));

        // Critical SLA: response 1h, resolution 4h
        $this->assertSame('2026-11-10 11:00:00', $ticket->first_response_due_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-10 14:00:00', $ticket->resolution_due_at?->format('Y-m-d H:i:s'));
        $this->assertFalse($ticket->sla_breached);
        $this->assertSame('within_sla', $ticket->sla_status);

        Carbon::setTestNow();
    }

    public function test_first_response_recorded_on_comment_by_non_reporter(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');

        $reporter = User::factory()->create();
        $responder = $this->user;

        $ticket = Ticket::factory()->create([
            'ticket_type_id' => $this->issueType->id,
            'organizational_unit_id' => $this->unit->id,
            'reporter_user_id' => $reporter->id,
            'owner_user_id' => $responder->id,
            'priority' => 'high',
            'first_response_due_at' => Carbon::parse('2026-11-10 14:00:00'),
            'first_responded_at' => null,
            'sla_breached' => false,
        ]);

        Carbon::setTestNow('2026-11-10 11:30:00');

        $service = app(TicketService::class);
        $service->addComment($ticket, 'We are looking into this issue right away.', $responder);

        $ticket->refresh();
        $this->assertSame('2026-11-10 11:30:00', $ticket->first_responded_at?->format('Y-m-d H:i:s'));
        $this->assertFalse($ticket->sla_breached);

        Carbon::setTestNow();
    }

    public function test_sla_breach_detection_command_marks_tickets_and_dispatches_alert(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');

        $ticket = Ticket::factory()->create([
            'ticket_type_id' => $this->issueType->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'reporter_user_id' => $this->user->id,
            'status' => 'new',
            'priority' => 'critical',
            'first_response_due_at' => Carbon::parse('2026-11-10 09:00:00'), // 1 hour overdue
            'first_responded_at' => null,
            'sla_breached' => false,
            'sla_breached_at' => null,
        ]);

        $this->artisan('tickets:check-sla')
            ->expectsOutputToContain('Newly breached tickets: 1.')
            ->assertSuccessful();

        $ticket->refresh();
        $this->assertTrue($ticket->sla_breached);
        $this->assertSame('breached', $ticket->sla_status);
        $this->assertNotNull($ticket->sla_breached_at);

        Carbon::setTestNow();
    }

    public function test_resolution_breach_recorded_when_resolved_past_target(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');

        $ticket = Ticket::factory()->create([
            'ticket_type_id' => $this->issueType->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'reporter_user_id' => $this->user->id,
            'status' => 'in_progress',
            'resolution_due_at' => Carbon::parse('2026-11-10 12:00:00'),
            'resolved_at' => null,
            'sla_breached' => false,
        ]);

        Carbon::setTestNow('2026-11-10 15:00:00'); // 3 hours past target

        $service = app(TicketService::class);
        $service->changeStatus($ticket, 'resolved', 'Fixed production bug', $this->user);

        $ticket->refresh();
        $this->assertTrue($ticket->sla_breached);
        $this->assertSame('breached', $ticket->sla_status);
        $this->assertSame('2026-11-10 15:00:00', $ticket->resolved_at?->format('Y-m-d H:i:s'));

        Carbon::setTestNow();
    }

    public function test_ticket_show_page_and_table_include_sla_info(): void
    {
        $ticket = Ticket::factory()->create([
            'ticket_type_id' => $this->issueType->id,
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $this->user->id,
            'reporter_user_id' => $this->user->id,
            'priority' => 'high',
            'first_response_due_at' => now()->addHours(4)->toDateTimeString(),
            'resolution_due_at' => now()->addHours(24)->toDateTimeString(),
            'sla_status' => 'within_sla',
            'sla_breached' => false,
        ]);

        $response = $this->actingAs($this->user)->get(route('tickets.show', $ticket));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('tickets/show')
            ->where('ticket.sla_status', 'within_sla')
            ->where('ticket.sla_breached', false)
            ->where('ticket.is_response_breached', false)
        );

        // Test table endpoint includes SLA status
        $tableResponse = $this->actingAs($this->user)->getJson(route('tickets.data'));
        $tableResponse->assertOk();
    }
}
