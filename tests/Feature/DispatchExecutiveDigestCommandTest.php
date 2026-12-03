<?php

namespace Tests\Feature;

use App\Jobs\ExecutiveDigest\BuildExecutiveDigestJob;
use App\Jobs\ExecutiveDigest\SendExecutiveDigestDeliveryJob;
use App\Models\ExecutiveDigestDelivery;
use App\Models\ExecutiveDigestRun;
use App\Models\ExecutiveDigestSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DispatchExecutiveDigestCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_dispatch_creates_only_one_run_for_the_local_report_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 08:00:00', config('hr.timezone')));
        Queue::fake([BuildExecutiveDigestJob::class]);
        ExecutiveDigestSetting::query()->create([
            'id' => 1,
            'enabled' => true,
            'send_at' => '08:00:00',
            'sections' => ['finance'],
            'thresholds' => ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
            'recipient_role_ids' => [],
            'recipient_user_ids' => [],
        ]);

        $this->artisan('executive-digest:dispatch')->assertSuccessful();
        $this->artisan('executive-digest:dispatch')->assertSuccessful();

        $this->assertDatabaseCount('executive_digest_runs', 1);
        $this->assertDatabaseHas('executive_digest_runs', [
            'timezone' => config('hr.timezone'),
        ]);
        Queue::assertPushed(BuildExecutiveDigestJob::class);
    }

    public function test_dispatch_recovers_failed_and_abandoned_delivery_claims(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 09:00:00', config('hr.timezone')));
        Queue::fake([SendExecutiveDigestDeliveryJob::class]);
        $run = ExecutiveDigestRun::query()->create([
            'report_date' => '2026-12-02',
            'status' => ExecutiveDigestRun::STATUS_PARTIAL,
            'snapshot' => ['report_date' => '2026-12-02', 'sections' => []],
            'snapshot_generated_at' => now(),
        ]);
        $failed = ExecutiveDigestDelivery::query()->create([
            'executive_digest_run_id' => $run->id,
            'email' => 'failed@example.test',
            'status' => ExecutiveDigestDelivery::STATUS_FAILED,
            'attempts' => 1,
        ]);
        $abandoned = ExecutiveDigestDelivery::query()->create([
            'executive_digest_run_id' => $run->id,
            'email' => 'abandoned@example.test',
            'status' => ExecutiveDigestDelivery::STATUS_SENDING,
            'attempts' => 1,
            'claimed_at' => now()->subSeconds(100),
        ]);

        $this->artisan('executive-digest:dispatch')->assertSuccessful();

        Queue::assertPushedTimes(SendExecutiveDigestDeliveryJob::class, 2);
        $this->assertDatabaseHas('executive_digest_deliveries', ['id' => $failed->id, 'status' => ExecutiveDigestDelivery::STATUS_FAILED]);
        $this->assertDatabaseHas('executive_digest_deliveries', ['id' => $abandoned->id, 'status' => ExecutiveDigestDelivery::STATUS_SENDING]);
    }

    public function test_dispatch_still_triggers_if_exact_send_minute_was_missed_and_does_not_fire_before_send_time(): void
    {
        Queue::fake([BuildExecutiveDigestJob::class]);
        ExecutiveDigestSetting::query()->create([
            'id' => 1,
            'enabled' => true,
            'send_at' => '08:00:00',
            'sections' => ['finance'],
            'thresholds' => ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
            'recipient_role_ids' => [],
            'recipient_user_ids' => [],
        ]);

        // Before send_at: does not create a run
        $this->travelTo(Carbon::parse('2026-12-02 07:59:00', config('hr.timezone')));
        $this->artisan('executive-digest:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('executive_digest_runs', 0);

        // After exact send_at (e.g. 08:02 after a brief outage): still creates today's run
        $this->travelTo(Carbon::parse('2026-12-02 08:02:00', config('hr.timezone')));
        $this->artisan('executive-digest:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('executive_digest_runs', 1);
        Queue::assertPushedTimes(BuildExecutiveDigestJob::class, 1);
    }
}
