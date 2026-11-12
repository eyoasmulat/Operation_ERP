<?php

namespace Tests\Feature\Crm;

use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Services\Crm\SalesMetricCohortService;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LeadResponseAndSalesCycleCohortsTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_response_time_cohorts_categorizes_into_sla_windows(): void
    {
        $from = Carbon::parse('2026-11-01 00:00:00');
        $to = Carbon::parse('2026-11-10 23:59:59');

        // Lead 1: < 1h (30 mins)
        Lead::factory()->create([
            'created_at' => '2026-11-02 10:00:00',
            'first_response_at' => '2026-11-02 10:30:00',
            'first_response_time_minutes' => 30,
        ]);

        // Lead 2: 1 - 4h (120 mins)
        Lead::factory()->create([
            'created_at' => '2026-11-03 09:00:00',
            'first_response_at' => '2026-11-03 11:00:00',
            'first_response_time_minutes' => 120,
        ]);

        // Lead 3: 4 - 24h (300 mins = 5h)
        Lead::factory()->create([
            'created_at' => '2026-11-04 08:00:00',
            'first_response_at' => '2026-11-04 13:00:00',
            'first_response_time_minutes' => 300,
        ]);

        // Lead 4: > 24h (1800 mins = 30h)
        Lead::factory()->create([
            'created_at' => '2026-11-05 08:00:00',
            'first_response_at' => '2026-11-06 14:00:00',
            'first_response_time_minutes' => 1800,
        ]);

        // Lead 5: Unresponded
        Lead::factory()->create([
            'created_at' => '2026-11-06 10:00:00',
            'first_response_at' => null,
            'first_response_time_minutes' => null,
        ]);

        /** @var SalesMetricCohortService $service */
        $service = app(SalesMetricCohortService::class);
        $result = $service->getResponseTimeCohorts($from, $to);

        $this->assertSame(5, $result['total_leads']);
        $this->assertSame(4, $result['responded_leads']);
        $this->assertSame(1, $result['unresponded_leads']);
        $this->assertEquals(80.0, $result['response_rate']);
        $this->assertEquals(562.5, $result['avg_response_minutes']); // (30 + 120 + 300 + 1800) / 4 = 562.5

        $windows = collect($result['windows'])->keyBy('key');

        $this->assertSame(1, $windows['under_1h']['count']);
        $this->assertEquals(25.0, $windows['under_1h']['percent_of_responded']);

        $this->assertSame(1, $windows['1h_to_4h']['count']);
        $this->assertEquals(25.0, $windows['1h_to_4h']['percent_of_responded']);

        $this->assertSame(1, $windows['4h_to_24h']['count']);
        $this->assertEquals(25.0, $windows['4h_to_24h']['percent_of_responded']);

        $this->assertSame(1, $windows['over_24h']['count']);
        $this->assertEquals(25.0, $windows['over_24h']['percent_of_responded']);

        $this->assertEquals(25.0, $result['sla_under_1h_rate']);
        $this->assertEquals(75.0, $result['sla_under_24h_rate']); // (1 + 1 + 1) / 4 = 75%
    }

    public function test_sales_cycle_duration_cohorts_measures_from_lead_creation_and_opportunity_creation(): void
    {
        $from = Carbon::parse('2026-11-01 00:00:00');
        $to = Carbon::parse('2026-11-30 23:59:59');

        $wonStage = PipelineStage::query()->where('is_won', true)->firstOrFail();
        $lostStage = PipelineStage::query()->where('is_lost', true)->firstOrFail();

        // 1. Converted lead: Lead created Nov 01, opp won Nov 05 -> 4 days (< 7 days cohort)
        $lead1 = Lead::factory()->create(['created_at' => '2026-11-01 10:00:00']);
        Opportunity::factory()->create([
            'lead_id' => $lead1->id,
            'pipeline_stage_id' => $wonStage->id,
            'estimated_amount' => 50000,
            'created_at' => '2026-11-03 10:00:00',
            'won_at' => '2026-11-05 10:00:00',
            'lost_at' => null,
        ]);

        // 2. Direct opportunity: created Nov 01, won Nov 15 -> 14 days (7 - 30 days cohort)
        Opportunity::factory()->create([
            'lead_id' => null,
            'pipeline_stage_id' => $wonStage->id,
            'estimated_amount' => 120000,
            'created_at' => '2026-11-01 09:00:00',
            'won_at' => '2026-11-15 09:00:00',
            'lost_at' => null,
        ]);

        // 3. Converted lead: Lead created Sept 15, opp lost Nov 10 -> ~56 days (31 - 90 days cohort)
        $lead3 = Lead::factory()->create(['created_at' => '2026-09-15 10:00:00']);
        Opportunity::factory()->create([
            'lead_id' => $lead3->id,
            'pipeline_stage_id' => $lostStage->id,
            'estimated_amount' => 80000,
            'created_at' => '2026-10-01 10:00:00',
            'won_at' => null,
            'lost_at' => '2026-11-10 10:00:00',
        ]);

        // 4. Direct opportunity: created June 01, won Nov 20 -> ~172 days (> 90 days cohort)
        Opportunity::factory()->create([
            'lead_id' => null,
            'pipeline_stage_id' => $wonStage->id,
            'estimated_amount' => 250000,
            'created_at' => '2026-06-01 09:00:00',
            'won_at' => '2026-11-20 09:00:00',
            'lost_at' => null,
        ]);

        /** @var SalesMetricCohortService $service */
        $service = app(SalesMetricCohortService::class);
        $result = $service->getSalesCycleCohorts($from, $to);

        $this->assertSame(4, $result['total_closed']);
        $this->assertSame(3, $result['won_count']);
        $this->assertSame(1, $result['lost_count']);
        $this->assertEquals(75.0, $result['overall_win_rate']);

        $windows = collect($result['windows'])->keyBy('key');

        $this->assertSame(1, $windows['under_7d']['total_deals']);
        $this->assertSame(1, $windows['under_7d']['won_deals']);
        $this->assertEquals(100.0, $windows['under_7d']['win_rate']);
        $this->assertEquals(50000.0, $windows['under_7d']['won_amount']);

        $this->assertSame(1, $windows['7d_to_30d']['total_deals']);
        $this->assertSame(1, $windows['7d_to_30d']['won_deals']);
        $this->assertEquals(100.0, $windows['7d_to_30d']['win_rate']);

        $this->assertSame(1, $windows['31d_to_90d']['total_deals']);
        $this->assertSame(0, $windows['31d_to_90d']['won_deals']);
        $this->assertSame(1, $windows['31d_to_90d']['lost_deals']);
        $this->assertEquals(0.0, $windows['31d_to_90d']['win_rate']);

        $this->assertSame(1, $windows['over_90d']['total_deals']);
        $this->assertSame(1, $windows['over_90d']['won_deals']);
        $this->assertEquals(100.0, $windows['over_90d']['win_rate']);
    }

    public function test_crm_reports_controller_passes_cohort_props_to_inertia(): void
    {
        $actor = $this->crmUser();

        Lead::factory()->create([
            'created_at' => now()->subDays(2),
            'first_response_at' => now()->subDays(2)->addMinutes(45),
            'first_response_time_minutes' => 45,
        ]);

        $wonStage = PipelineStage::query()->where('is_won', true)->firstOrFail();
        Opportunity::factory()->create([
            'pipeline_stage_id' => $wonStage->id,
            'won_at' => now()->subDay(),
            'created_at' => now()->subDays(5),
            'estimated_amount' => 75000,
        ]);

        $response = $this->actingAs($actor)->get(route('crm.reports.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/reports/index')
                ->has('response_time_cohorts')
                ->has('sales_cycle_cohorts')
                ->where('response_time_cohorts.total_leads', fn ($val) => $val >= 1)
                ->where('response_time_cohorts.windows.0.key', 'under_1h')
                ->where('sales_cycle_cohorts.windows.0.key', 'under_7d')
            );
    }
}
