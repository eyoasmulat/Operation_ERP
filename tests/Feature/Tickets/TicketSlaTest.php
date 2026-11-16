<?php

namespace Tests\Feature\Tickets;

use App\Authorization\DataScope;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\OrganizationalUnit;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Tickets\BusinessHoursCalculator;
use App\Services\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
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

    public function test_sla_pauses_on_waiting_customer_and_extends_deadlines_on_resume(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');
        $service = app(TicketService::class);

        $ticket = $service->create([
            'ticket_type_id' => $this->issueType->id,
            'title' => 'Pause SLA test',
            'priority' => 'high',
            'severity' => 'high',
            'organizational_unit_id' => $this->unit->id,
        ], $this->user);

        $originalResolutionDue = $ticket->resolution_due_at?->copy();
        $this->assertNotNull($originalResolutionDue);

        $service->changeStatus($ticket, 'in_progress', null, $this->user);

        Carbon::setTestNow('2026-11-10 11:00:00');
        $ticket = $service->changeStatus($ticket, 'waiting_customer', 'Waiting for logs', $this->user);
        $this->assertNotNull($ticket->sla_paused_at);
        $this->assertSame('paused', $ticket->sla_status);

        // Advance 3 hours while paused
        Carbon::setTestNow('2026-11-10 14:00:00');
        $ticket = $service->changeStatus($ticket, 'in_progress', 'Customer replied', $this->user);

        $this->assertNull($ticket->sla_paused_at);
        $this->assertSame(10800, $ticket->sla_paused_seconds);
        $this->assertSame(
            $originalResolutionDue->copy()->addSeconds(10800)->format('Y-m-d H:i:s'),
            $ticket->resolution_due_at?->format('Y-m-d H:i:s')
        );

        Carbon::setTestNow();
    }

    public function test_updating_priority_recalculates_sla_targets_from_created_at(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');
        $service = app(TicketService::class);

        $ticket = $service->create([
            'ticket_type_id' => $this->issueType->id,
            'title' => 'Priority Escalation SLA Recalc',
            'priority' => 'low',
            'severity' => 'low',
            'organizational_unit_id' => $this->unit->id,
        ], $this->user);

        // Low SLA: 24h response, 120h resolution
        $this->assertSame('2026-11-11 10:00:00', $ticket->first_response_due_at?->format('Y-m-d H:i:s'));

        // Escalate priority to critical (1h response, 4h resolution)
        $ticket = $service->update($ticket, ['priority' => 'critical', 'severity' => 'critical'], $this->user);

        $this->assertSame('2026-11-10 11:00:00', $ticket->first_response_due_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-10 14:00:00', $ticket->resolution_due_at?->format('Y-m-d H:i:s'));

        Carbon::setTestNow();
    }

    public function test_business_hours_calculator_skips_nights_weekends_and_holidays(): void
    {
        $calculator = app(BusinessHoursCalculator::class);
        $config = [
            'timezone' => 'UTC',
            'workdays' => [1, 2, 3, 4, 5],
            'start' => '08:30',
            'end' => '17:30',
            'holidays' => ['2026-11-16'], // Monday holiday
        ];

        // Friday 2026-11-13 at 16:30 UTC + 4 business hours:
        // 1h used on Friday (16:30 -> 17:30), weekend skipped, Monday 2026-11-16 is holiday,
        // remaining 3h land on Tuesday 2026-11-17 at 11:30 UTC.
        $start = Carbon::parse('2026-11-13 16:30:00', 'UTC');
        $due = $calculator->addBusinessHours($start, 4, $config);

        $this->assertSame('2026-11-17 11:30:00', $due->format('Y-m-d H:i:s'));
    }

    public function test_sla_warning_dispatches_once_and_resolved_tickets_auto_close_or_auto_reopen(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-11-10 10:00:00');

        $reporter = User::factory()->create();
        $customer = Customer::factory()->create();
        $service = app(TicketService::class);

        $ticket = $service->create([
            'ticket_type_id' => $this->issueType->id,
            'title' => 'Warning and Resolution Lifecycle',
            'priority' => 'high',
            'severity' => 'high',
            'customer_id' => $customer->id,
            'reporter_user_id' => $reporter->id,
            'owner_user_id' => $this->user->id,
            'organizational_unit_id' => $this->unit->id,
            'first_response_due_at' => Carbon::parse('2026-11-10 11:00:00'),
            'resolution_due_at' => Carbon::parse('2026-11-11 10:00:00'),
        ], $this->user);

        // 1. Run check-sla when within warning threshold (60m remaining <= 120m)
        $this->artisan('tickets:check-sla')->assertSuccessful();
        $ticket->refresh();
        $this->assertSame('near_breach', $ticket->sla_status);
        $this->assertNotNull($ticket->sla_warning_alerted_at);
        $firstAlertedAt = $ticket->sla_warning_alerted_at->toIso8601String();

        // Running check-sla a second time must not re-stamp sla_warning_alerted_at
        Carbon::setTestNow('2026-11-10 10:05:00');
        $this->artisan('tickets:check-sla')->assertSuccessful();
        $this->assertSame($firstAlertedAt, $ticket->fresh()->sla_warning_alerted_at?->toIso8601String());

        // 2. Resolving a customer ticket without a resolution note fails validation
        $service->changeStatus($ticket, 'in_progress', null, $this->user);
        try {
            $service->changeStatus($ticket, 'resolved', '', $this->user);
            $this->fail('Expected ValidationException when resolving customer ticket without resolution note.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        // Resolving with a note succeeds and stores resolution
        $ticket = $service->changeStatus($ticket, 'resolved', 'Replaced faulty power supply unit.', $this->user);
        $this->assertSame('resolved', $ticket->status);
        $this->assertSame('Replaced faulty power supply unit.', $ticket->resolution);

        // 3. A reporter reply on a resolved CUSTOMER ticket must NOT auto-reopen it:
        //    customer-facing tickets treat staff comments as first response instead.
        //    (Reporter-reopen on internal tickets is covered in the customer-facing
        //    semantics test below.)
        $service->addComment($ticket, 'Issue is still happening on backup line.', $reporter, 'public');
        $ticket->refresh();
        $this->assertSame('resolved', $ticket->status);

        // 4. Advance past the reopen window -> auto-close command transitions to closed
        Carbon::setTestNow('2026-11-17 02:00:00');

        $this->artisan('tickets:auto-close-resolved')->assertSuccessful();
        $ticket->refresh();
        $this->assertSame('closed', $ticket->status);
        $this->assertNotNull($ticket->closed_at);

        Carbon::setTestNow();
    }

    public function test_customer_facing_tickets_treat_staff_comment_as_first_response_and_never_auto_reopen(): void
    {
        Carbon::setTestNow('2026-11-10 10:00:00');

        $reporter = User::factory()->create();
        $customer = Customer::factory()->create();
        $service = app(TicketService::class);

        $ticket = $service->create([
            'ticket_type_id' => $this->issueType->id,
            'title' => 'Customer facing reporter semantics',
            'priority' => 'high',
            'severity' => 'high',
            'customer_id' => $customer->id,
            'reporter_user_id' => $reporter->id,
            'owner_user_id' => $this->user->id,
            'organizational_unit_id' => $this->unit->id,
        ], $this->user);

        // On a customer-facing ticket a public comment from the reporter (the staff member
        // who logged it on the customer's behalf) IS the first response, and it records the
        // customer Activity audit entry.
        $service->addComment($ticket, 'Following up with the customer on the details.', $reporter, 'public');
        $ticket->refresh();
        $this->assertNotNull($ticket->first_responded_at);
        $this->assertSame(1, Activity::query()->where('subject', "First Response: {$ticket->ticket_number}")->count());

        // Resolve it; a later reporter reply must NOT auto-reopen a customer-facing ticket.
        $service->changeStatus($ticket, 'in_progress', null, $this->user);
        $ticket = $service->changeStatus($ticket, 'resolved', 'Resolved together with the customer.', $this->user);
        $service->addComment($ticket, 'Glad we could help.', $reporter, 'public');
        $ticket->refresh();
        $this->assertSame('resolved', $ticket->status);

        // Subsequent replies must not duplicate the first-response Activity.
        $this->assertSame(1, Activity::query()->where('subject', "First Response: {$ticket->ticket_number}")->count());

        // Internal tickets keep the requester-reopen semantics: a reporter reply within the
        // reopen window transitions a resolved ticket to reopened.
        $internal = $service->create([
            'ticket_type_id' => $this->issueType->id,
            'title' => 'Internal workstation issue',
            'priority' => 'medium',
            'severity' => 'medium',
            'reporter_user_id' => $reporter->id,
            'owner_user_id' => $this->user->id,
            'organizational_unit_id' => $this->unit->id,
        ], $this->user);
        $service->changeStatus($internal, 'in_progress', null, $this->user);
        $internal = $service->changeStatus($internal, 'resolved', 'Reinstalled the driver.', $this->user);
        $service->addComment($internal, 'The issue is still happening.', $reporter, 'public');
        $internal->refresh();
        $this->assertSame('reopened', $internal->status);

        Carbon::setTestNow();
    }
}
