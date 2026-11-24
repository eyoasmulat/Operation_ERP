<?php

namespace Tests\Feature\Crm;

use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\CrmLeadSlaAlert;
use App\Services\Crm\LeadResponseTrackingService;
use App\Services\Crm\LeadSlaMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LeadSlaAndStaleMonitoringTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function crmUser(): User
    {
        return $this->userWithPermissions([
            'crm_leads.view',
            'crm_leads.create',
            'crm_leads.update',
            'crm_leads.manage',
        ]);
    }

    public function test_monitor_dispatches_database_and_mail_alerts_for_breached_and_stale_leads_idempotently(): void
    {
        Notification::fake();

        $owner = $this->crmUser();
        $assignee = $this->crmUser();

        // 1. Breached first-response SLA (created 90 min ago, target 60 min, no response)
        $breachedLead = Lead::factory()->create([
            'status' => LeadStatus::New,
            'owner_id' => $owner->id,
            'assigned_to_id' => $assignee->id,
            'created_at' => now()->subMinutes(90),
            'first_response_at' => null,
        ]);

        // 2. Stale lead (responded quickly 20 days ago, no contact since, threshold 14 days)
        $staleLead = Lead::factory()->create([
            'status' => LeadStatus::Contacted,
            'owner_id' => $owner->id,
            'assigned_to_id' => $assignee->id,
            'created_at' => now()->subDays(20),
            'first_response_at' => now()->subDays(20)->addMinutes(10),
            'first_response_time_minutes' => 10,
            'last_contacted_at' => now()->subDays(20),
        ]);

        // 3. Healthy fresh lead (created 10 min ago) — should NOT alert
        $healthyLead = Lead::factory()->create([
            'status' => LeadStatus::New,
            'owner_id' => $owner->id,
            'assigned_to_id' => $assignee->id,
            'created_at' => now()->subMinutes(10),
            'first_response_at' => null,
        ]);

        // 4. Disqualified old lead — should NOT alert
        Lead::factory()->create([
            'status' => LeadStatus::Unqualified,
            'owner_id' => $owner->id,
            'assigned_to_id' => $assignee->id,
            'created_at' => now()->subDays(30),
            'first_response_at' => null,
        ]);

        /** @var LeadSlaMonitorService $monitor */
        $monitor = app(LeadSlaMonitorService::class);
        $firstRun = $monitor->run();

        $this->assertSame(1, $firstRun['breached_alerted']);
        $this->assertSame(1, $firstRun['stale_alerted']);

        // Both assignee and owner receive database + mail notifications for breached & stale
        foreach ([$owner, $assignee] as $recipient) {
            Notification::assertSentTo(
                $recipient,
                CrmLeadSlaAlert::class,
                function (CrmLeadSlaAlert $notification, array $channels) use ($breachedLead): bool {
                    return $notification->lead->id === $breachedLead->id
                        && $notification->alertType === CrmLeadSlaAlert::TYPE_FIRST_RESPONSE_BREACHED
                        && in_array('database', $channels, true)
                        && in_array('mail', $channels, true);
                }
            );

            Notification::assertSentTo(
                $recipient,
                CrmLeadSlaAlert::class,
                function (CrmLeadSlaAlert $notification, array $channels) use ($staleLead): bool {
                    return $notification->lead->id === $staleLead->id
                        && $notification->alertType === CrmLeadSlaAlert::TYPE_STALE
                        && in_array('database', $channels, true)
                        && in_array('mail', $channels, true);
                }
            );
        }

        // Healthy lead never got alerted
        $this->assertNull($healthyLead->fresh()->first_response_sla_alerted_at);
        $this->assertNull($healthyLead->fresh()->stale_alerted_at);

        // Second run is idempotent — no duplicate alerts
        $secondRun = $monitor->run();
        $this->assertSame(0, $secondRun['breached_alerted']);
        $this->assertSame(0, $secondRun['stale_alerted']);

        // Logging a qualifying human contact clears stale_alerted_at
        $activity = Activity::query()->create([
            'number' => 'ACT-TEST-0001',
            'type' => ActivityType::Call,
            'subject' => 'Follow-up call',
            'related_type' => CrmEntityType::Lead,
            'related_id' => $staleLead->id,
            'owner_id' => $assignee->id,
            'assigned_to_id' => $assignee->id,
        ]);
        app(LeadResponseTrackingService::class)->recordFromActivity($activity, $assignee);

        $this->assertNull($staleLead->fresh()->stale_alerted_at);
    }

    public function test_artisan_command_runs_successfully(): void
    {
        $this->artisan('crm:check-lead-sla')
            ->assertExitCode(0);
    }

    public function test_leads_table_displays_sla_badges_and_filters_by_sla_health(): void
    {
        $user = $this->crmUser();

        $breached = Lead::factory()->create([
            'first_name' => 'Breached',
            'last_name' => 'Prospect',
            'status' => LeadStatus::New,
            'owner_id' => $user->id,
            'created_at' => now()->subMinutes(120),
            'first_response_at' => null,
        ]);

        $stale = Lead::factory()->create([
            'first_name' => 'Stale',
            'last_name' => 'Prospect',
            'status' => LeadStatus::Contacted,
            'owner_id' => $user->id,
            'created_at' => now()->subDays(20),
            'first_response_at' => now()->subDays(20)->addMinutes(5),
            'first_response_time_minutes' => 5,
            'last_contacted_at' => now()->subDays(20),
        ]);

        $breachedResponse = $this->actingAs($user)
            ->getJson(route('crm.leads.data', ['sla_health' => 'breached']));

        $breachedResponse->assertOk();
        $breachedRows = $breachedResponse->json('data');
        $this->assertCount(1, $breachedRows);
        $this->assertSame($breached->id, $breachedRows[0]['id']);
        $this->assertStringContainsString('SLA Breached', $breachedRows[0]['sla']);

        $staleResponse = $this->actingAs($user)
            ->getJson(route('crm.leads.data', ['sla_health' => 'stale']));

        $staleResponse->assertOk();
        $staleRows = $staleResponse->json('data');
        $this->assertCount(1, $staleRows);
        $this->assertSame($stale->id, $staleRows[0]['id']);
        $this->assertStringContainsString('Stale', $staleRows[0]['sla']);
    }

    public function test_lead_show_includes_sla_and_stale_summary_props(): void
    {
        $user = $this->crmUser();

        $lead = Lead::factory()->create([
            'status' => LeadStatus::New,
            'owner_id' => $user->id,
            'created_at' => now()->subDays(16),
            'first_response_at' => null,
        ]);

        $this->actingAs($user)
            ->get(route('crm.leads.show', $lead))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/leads/show')
                ->where('sla.first_response_breached', true)
                ->where('sla.first_response_status', 'breached')
                ->where('sla.is_stale', true)
            );
    }
}
