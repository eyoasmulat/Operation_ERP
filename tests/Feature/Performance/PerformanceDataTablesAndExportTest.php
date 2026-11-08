<?php

namespace Tests\Feature\Performance;

use App\Models\PerformanceCriterion;
use App\Models\PerformanceDevelopmentItem;
use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\PerformanceTrainingRecommendation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceDataTablesAndExportTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncPermissions();
    }

    private function actorWithAllPerformancePermissions(): User
    {
        $user = $this->userWithPermissions([
            'performance.view',
            'performance.create',
            'performance.update',
            'performance.approve',
            'performance.configure',
            'performance.feedback',
            'performance.team',
        ]);
        $this->profile($user);
        $this->flushAccess();

        return $user;
    }

    public function test_performance_reviews_data_endpoint_returns_yajra_json_with_actions(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        $targetUser = User::factory()->create();
        $employee = $this->profile($targetUser, ['full_name' => 'Alice Performance']);
        $cycle = $this->cycle(['name' => 'Q4 2026 Cycle']);
        $this->newReview($employee, $actor, PerformanceReview::MANAGER_ASSESSMENT, [
            'performance_cycle_id' => $cycle->id,
            'title' => 'Annual Evaluation',
        ]);

        $response = $this->actingAs($actor)->getJson('/performance/data');
        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertArrayHasKey('actions', $data[0]);
        $this->assertStringContainsString('Open review', $data[0]['actions']);

        // Search filter fallback
        $searchResponse = $this->actingAs($actor)->getJson('/performance/data?search[value]=Alice');
        $searchResponse->assertOk();
        $this->assertSame(1, $searchResponse->json('recordsFiltered'));
    }

    public function test_performance_reviews_export_streams_csv_and_xlsx(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        $employee = $this->profile(null, ['full_name' => 'Bob Export']);
        $this->newReview($employee, $actor);

        $csv = $this->actingAs($actor)->get('/performance/export?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));

        $xlsx = $this->actingAs($actor)->get('/performance/export?format=xlsx');
        $xlsx->assertOk();
        $this->assertStringContainsString('openxmlformats', (string) $xlsx->headers->get('content-type'));
    }

    public function test_team_performance_data_returns_yajra_json_with_actions(): void
    {
        $managerUser = $this->actorWithAllPerformancePermissions();
        $managerProfile = $managerUser->employeeProfile()->first();
        $employee = $this->profile(null, [
            'full_name' => 'Charlie DirectReport',
            'job_title' => 'Engineer',
            'employment_status' => 'active',
            'reporting_manager_id' => $managerProfile->id,
        ]);

        $response = $this->actingAs($managerUser)->getJson('/performance/team/data');
        $response->assertOk()
            ->assertJsonStructure(['data']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertArrayHasKey('actions', $data[0]);

        $search = $this->actingAs($managerUser)->getJson('/performance/team/data?search[value]=Charlie');
        $search->assertOk();
        $this->assertCount(1, $search->json('data'));
    }

    public function test_employee_performance_history_data_returns_yajra_json(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        $employee = $this->profile(null, ['full_name' => 'David Reviewee']);
        $this->newReview($employee, $actor, PerformanceReview::RELEASED);

        $response = $this->actingAs($actor)->getJson("/performance/employees/{$employee->id}/data");
        $response->assertOk()
            ->assertJsonStructure(['data']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertArrayHasKey('actions', $data[0]);
    }

    public function test_cycles_data_and_export(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        $this->cycle(['name' => 'Special Review Cycle 2026']);

        $dataResponse = $this->actingAs($actor)->getJson('/performance/cycles/data');
        $dataResponse->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $data = $dataResponse->json('data');
        $this->assertNotEmpty($data);
        $this->assertArrayHasKey('actions', $data[0]);

        $search = $this->actingAs($actor)->getJson('/performance/cycles/data?search[value]=Special');
        $search->assertOk();
        $this->assertSame(1, $search->json('recordsFiltered'));

        $csv = $this->actingAs($actor)->get('/performance/cycles/export?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
    }

    public function test_criteria_data_returns_yajra_json(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        PerformanceCriterion::query()->create([
            'name' => 'Technical Craft',
            'description' => 'Quality and rigor of work',
            'sort_order' => 1,
            'is_active' => true,
            'applies_to_self' => true,
        ]);

        $response = $this->actingAs($actor)->getJson('/performance/criteria/data');
        $response->assertOk()
            ->assertJsonStructure(['data']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertArrayHasKey('actions', $data[0]);
    }

    public function test_goals_data_and_export(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        $employee = $actor->employeeProfile()->first();
        PerformanceGoal::query()->create([
            'employee_profile_id' => $employee->id,
            'title' => 'Ship Module on Schedule',
            'goal_type' => PerformanceGoal::EMPLOYEE,
            'status' => PerformanceGoal::AGREED,
            'agreed_at' => now(),
            'target_type' => 'numeric',
            'target_value' => 100.00,
            'deadline' => now()->addDays(30)->toDateString(),
        ]);

        $response = $this->actingAs($actor)->getJson('/performance/goals/data');
        $response->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertArrayHasKey('actions', $data[0]);

        $search = $this->actingAs($actor)->getJson('/performance/goals/data?search[value]=Module');
        $search->assertOk();
        $this->assertSame(1, $search->json('recordsFiltered'));

        $csv = $this->actingAs($actor)->get('/performance/goals/export?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
    }

    public function test_feedback_data_returns_yajra_json(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        $employee = $this->profile(null, ['full_name' => 'Edward Feedback']);
        PerformanceFeedback::query()->create([
            'employee_profile_id' => $employee->id,
            'giver_user_id' => $actor->id,
            'kind' => 'praise',
            'visibility' => PerformanceFeedback::SHARED,
            'body' => 'Outstanding teamwork during the quarter',
        ]);

        $response = $this->actingAs($actor)->getJson('/performance/feedback/data');
        $response->assertOk()
            ->assertJsonStructure(['data']);

        $search = $this->actingAs($actor)->getJson('/performance/feedback/data?search[value]=Edward');
        $search->assertOk();
        $this->assertNotEmpty($search->json('data'));
    }

    public function test_development_plans_items_and_recommendations_data(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        $employee = $actor->employeeProfile()->first();
        $plan = PerformanceDevelopmentPlan::query()->create([
            'employee_profile_id' => $employee->id,
            'created_by' => $actor->id,
            'title' => 'Leadership Development',
            'status' => 'draft',
            'summary' => 'Focus on mentoring and system design',
        ]);

        PerformanceDevelopmentItem::query()->create([
            'performance_development_plan_id' => $plan->id,
            'area' => 'Architecture',
            'action' => 'Complete high level design review',
            'item_type' => 'project',
            'status' => 'planned',
        ]);

        PerformanceTrainingRecommendation::query()->create([
            'employee_profile_id' => $employee->id,
            'recommended_by' => $actor->id,
            'title' => 'Cloud Architecture Masterclass',
            'priority' => 'high',
            'status' => 'suggested',
        ]);

        // Plans data
        $plansResponse = $this->actingAs($actor)->getJson('/performance/development/plans/data');
        $plansResponse->assertOk()
            ->assertJsonStructure(['data']);

        // Items data
        $itemsResponse = $this->actingAs($actor)->getJson("/performance/development/plans/{$plan->id}/items/data");
        $itemsResponse->assertOk()
            ->assertJsonStructure(['data']);
        $itemsData = $itemsResponse->json('data');
        $this->assertNotEmpty($itemsData);
        $this->assertArrayHasKey('actions', $itemsData[0]);

        // Recommendations data
        $recResponse = $this->actingAs($actor)->getJson('/performance/development/recommendations/data');
        $recResponse->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_reports_units_data_returns_yajra_json(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();

        $response = $this->actingAs($actor)->getJson('/performance/reports/units');
        $response->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_all_endpoints_handle_empty_datatables_search_payload_without_error(): void
    {
        $actor = $this->actorWithAllPerformancePermissions();
        $payload = ['search' => ['value' => '', 'regex' => 'false'], 'draw' => 1];

        $endpoints = [
            '/performance/data',
            '/performance/team/data',
            '/performance/cycles/data',
            '/performance/criteria/data',
            '/performance/goals/data',
            '/performance/feedback/data',
            '/performance/development/plans/data',
            '/performance/development/recommendations/data',
            '/performance/reports/units',
        ];

        foreach ($endpoints as $url) {
            $response = $this->actingAs($actor)->getJson($url.'?'.http_build_query($payload));
            $response->assertOk();
        }
    }
}
