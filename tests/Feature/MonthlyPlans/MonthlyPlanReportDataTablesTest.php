<?php

namespace Tests\Feature\MonthlyPlans;

use App\Authorization\DataScope;
use App\Models\MonthlyPlan;
use App\Models\MonthlyPlanReport;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MonthlyPlanReportDataTablesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncPermissions();

        $unit = OrganizationalUnit::factory()->create();
        $this->user = $this->userWithPermissions([
            'monthly_plans.view',
            'monthly_plans.submit_report',
            'monthly_plans.review_report',
            'projects.view',
        ], DataScope::All);
    }

    public function test_monthly_plan_reports_index_returns_ok(): void
    {
        $response = $this->actingAs($this->user)->get(route('monthly-plans.reports.index'));

        $response->assertOk();
    }

    public function test_monthly_plan_reports_datatable_endpoint_returns_json(): void
    {
        $plan = MonthlyPlan::factory()->create([
            'owner_user_id' => $this->user->id,
        ]);

        $report = MonthlyPlanReport::query()->create([
            'report_number' => 'MPR-2026-001',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'status' => 'draft',
            'owner_user_id' => $this->user->id,
            'summary' => 'Weekly performance summary',
            'metrics_snapshot' => [
                'plans' => 1,
                'planned' => 5,
                'approved' => 4,
                'missed' => 1,
                'carried' => 0,
            ],
        ]);
        $report->plans()->attach($plan);

        $response = $this->actingAs($this->user)->getJson(route('monthly-plans.reports.data'));

        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'draw']);

        $this->assertCount(1, $response->json('data'));
    }

    public function test_monthly_plan_reports_export_returns_streamed_csv(): void
    {
        $plan = MonthlyPlan::factory()->create([
            'owner_user_id' => $this->user->id,
        ]);

        $report = MonthlyPlanReport::query()->create([
            'report_number' => 'MPR-2026-002',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'status' => 'submitted',
            'owner_user_id' => $this->user->id,
            'summary' => 'Weekly performance summary',
            'metrics_snapshot' => [
                'plans' => 1,
                'planned' => 5,
                'approved' => 4,
                'missed' => 1,
                'carried' => 0,
            ],
        ]);
        $report->plans()->attach($plan);

        $response = $this->actingAs($this->user)->get(route('monthly-plans.reports.export', ['format' => 'csv']));

        $response->assertOk();
        $this->assertTrue(
            str_contains((string) $response->headers->get('content-type'), 'text/csv') ||
            str_contains((string) $response->headers->get('content-disposition'), '.csv')
        );
    }
}
