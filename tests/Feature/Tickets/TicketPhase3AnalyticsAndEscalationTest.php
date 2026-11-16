<?php

namespace Tests\Feature\Tickets;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\TicketCategory;
use App\Models\TicketEscalationLog;
use App\Models\TicketEscalationRule;
use App\Models\TicketType;
use App\Services\Audit\AuditTrail;
use App\Services\Notifications\OperationalNotifier;
use App\Services\Tickets\TicketEscalationService;
use App\Services\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TicketPhase3AnalyticsAndEscalationTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $unit;

    private TicketType $opsIssueType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
        $this->opsIssueType = TicketType::query()->where('code', 'OPS_ISSUE')->firstOrFail();
    }

    public function test_analytics_dashboard_returns_kpis_charts_and_respects_period_filters_and_scope(): void
    {
        $admin = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $ownUser = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::Own);
        $category = TicketCategory::query()->create([
            'code' => 'REFRIG_MAINT',
            'name' => 'Refrigerator Maintenance',
            'scope' => 'all',
            'color' => 'blue',
        ]);

        $todayTicket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Today ticket',
            'priority' => 'high',
            'severity' => 'major',
            'organizational_unit_id' => $this->unit->id,
            'ticket_category_id' => $category->id,
        ], $admin);

        $todayTicket->forceFill([
            'first_responded_at' => $todayTicket->created_at->copy()->addHours(2),
            'resolved_at' => $todayTicket->created_at->copy()->addHours(6),
            'status' => 'closed',
        ])->saveQuietly();

        $oldTicket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Old ticket from 45 days ago',
            'priority' => 'medium',
            'severity' => 'medium',
            'organizational_unit_id' => $this->unit->id,
        ], $ownUser);

        $oldTicket->forceFill([
            'created_at' => now()->subDays(45),
            'sla_breached' => true,
        ])->saveQuietly();

        // Monthly (last 30 days) for admin sees only todayTicket
        $this->actingAs($admin)
            ->get('/tickets/analytics?period=monthly')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tickets/analytics/index')
                ->where('period', 'monthly')
                ->where('kpis.total', 1)
                ->where('kpis.closed', 1)
                ->where('kpis.open', 0)
                ->where('kpis.avg_response_hours', 2)
                ->where('kpis.avg_resolution_hours', 6)
                ->has('by_contact', 1)
                ->has('by_category', 1));

        // All time for admin sees both tickets
        $this->actingAs($admin)
            ->get('/tickets/analytics?period=all')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('kpis.total', 2)
                ->where('kpis.sla_breached', 1));

        // Own-scoped user only sees their own ticket
        $this->actingAs($ownUser)
            ->get('/tickets/analytics?period=all')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('kpis.total', 1)
                ->where('kpis.open', 1));
    }

    public function test_scheduled_sla_command_executes_multi_tier_escalations_respecting_delay(): void
    {
        $owner = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $manager = $this->userWithPermissions(['tickets.view'], DataScope::All);

        $tier1 = TicketEscalationRule::query()->create([
            'name' => 'Tier 1 Immediate Response Overdue',
            'trigger_type' => TicketEscalationRule::TRIGGER_RESPONSE_OVERDUE,
            'delay_minutes' => 0,
            'notify_target' => TicketEscalationRule::TARGET_OWNER,
            'is_active' => true,
        ]);

        $tier2 = TicketEscalationRule::query()->create([
            'name' => 'Tier 2 Manager Escalation After 120m',
            'trigger_type' => TicketEscalationRule::TRIGGER_RESPONSE_OVERDUE,
            'delay_minutes' => 120,
            'notify_target' => TicketEscalationRule::TARGET_SPECIFIC_USER,
            'notify_user_id' => $manager->id,
            'is_active' => true,
        ]);

        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Multi-tier escalation test',
            'priority' => 'high',
            'severity' => 'major',
            'organizational_unit_id' => $this->unit->id,
            'owner_user_id' => $owner->id,
        ], $owner);

        // Overdue by 30 minutes: Tier 1 fires, Tier 2 does NOT fire yet.
        $ticket->forceFill([
            'first_response_due_at' => now()->subMinutes(30),
            'resolution_due_at' => now()->addHours(10),
        ])->saveQuietly();

        $this->artisan('tickets:check-sla')->assertSuccessful();

        $this->assertDatabaseHas('ticket_escalation_logs', [
            'ticket_id' => $ticket->id,
            'ticket_escalation_rule_id' => $tier1->id,
        ]);
        $this->assertDatabaseMissing('ticket_escalation_logs', [
            'ticket_id' => $ticket->id,
            'ticket_escalation_rule_id' => $tier2->id,
        ]);

        // Overdue by 150 minutes: Tier 2 now fires, Tier 1 does not duplicate.
        $ticket->forceFill([
            'first_response_due_at' => now()->subMinutes(150),
        ])->saveQuietly();

        $this->artisan('tickets:check-sla')->assertSuccessful();

        $this->assertSame(
            1,
            TicketEscalationLog::query()
                ->where('ticket_id', $ticket->id)
                ->where('ticket_escalation_rule_id', $tier1->id)
                ->count()
        );
        $this->assertSame(
            1,
            TicketEscalationLog::query()
                ->where('ticket_id', $ticket->id)
                ->where('ticket_escalation_rule_id', $tier2->id)
                ->count()
        );
    }

    public function test_escalation_rule_with_specific_user_target_requires_notify_user_id(): void
    {
        $manager = $this->userWithPermissions(['tickets.view', 'tickets.manage_types'], DataScope::All);

        $this->actingAs($manager)
            ->postJson('/tickets/settings/escalation-rules', [
                'name' => 'Missing Specific User Rule',
                'trigger_type' => TicketEscalationRule::TRIGGER_CRITICAL_CREATED,
                'delay_minutes' => 0,
                'notify_target' => TicketEscalationRule::TARGET_SPECIFIC_USER,
                'notify_user_id' => null,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['notify_user_id']);
    }

    public function test_escalation_rule_with_empty_resolved_recipients_does_not_burn_claim_or_notify(): void
    {
        $actor = $this->userWithPermissions(['tickets.view', 'tickets.create'], DataScope::All);
        $ticket = app(TicketService::class)->create([
            'ticket_type_id' => $this->opsIssueType->id,
            'title' => 'Ticket without reviewer',
            'priority' => 'critical',
            'severity' => 'critical',
            'organizational_unit_id' => $this->unit->id,
            'reviewer_user_id' => null,
        ], $actor);

        TicketEscalationLog::query()->delete();
        TicketEscalationRule::query()->delete();

        $rule = TicketEscalationRule::query()->create([
            'name' => 'Notify Reviewer When Critical',
            'trigger_type' => TicketEscalationRule::TRIGGER_CRITICAL_CREATED,
            'delay_minutes' => 0,
            'notify_target' => TicketEscalationRule::TARGET_REVIEWER,
            'is_active' => true,
        ]);

        $notifier = Mockery::mock(OperationalNotifier::class);
        $notifier->shouldNotReceive('ticketEscalated');
        $service = new TicketEscalationService($notifier, app(AuditTrail::class));

        $this->assertSame(0, $service->evaluateCritical($ticket->fresh()));
        $this->assertSame(0, $service->evaluateCritical($ticket->fresh()));
        $this->assertSame(0, TicketEscalationLog::query()->where('ticket_escalation_rule_id', $rule->id)->count());
    }
}
