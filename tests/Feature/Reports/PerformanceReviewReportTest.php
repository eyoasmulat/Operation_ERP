<?php

namespace Tests\Feature\Reports;

use App\Models\OrganizationalUnit;
use App\Models\PerformanceReview;
use App\Reports\Definitions\PerformanceReviewReport;
use App\Reports\ReportContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceReviewReportTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_performance_review_report_charts_stages_ratings_and_departments_in_name_order(): void
    {
        $viewer = $this->userWithPermissions(['performance.view']);
        $apex = OrganizationalUnit::factory()->create(['name' => 'Apex']);
        $beacon = OrganizationalUnit::factory()->create(['name' => 'Beacon']);

        $this->newReview($this->profile(attributes: ['organizational_unit_id' => $apex->id]), null, PerformanceReview::RELEASED, ['overall_rating' => 5]);
        $this->newReview($this->profile(attributes: ['organizational_unit_id' => $beacon->id]), null, PerformanceReview::RELEASED, ['overall_rating' => 4]);
        $this->newReview($this->profile(attributes: ['organizational_unit_id' => $beacon->id]), null, PerformanceReview::RELEASED, ['overall_rating' => 4]);

        $report = new PerformanceReviewReport;
        $charts = collect($report->run(ReportContext::make($viewer, $report, [], 50))->toArray()['charts'])->keyBy('title');

        $this->assertSame('bar', $charts['Reviews by stage']['kind']);
        $this->assertSame(['Released'], array_column($charts['Reviews by stage']['points'], 'label'));
        $this->assertSame('bar', $charts['Overdue stages']['kind']);
        $this->assertSame(['Self-assessment', 'Manager assessment', 'Approval'], array_column($charts['Overdue stages']['points'], 'label'));
        $this->assertSame('column', $charts['Rating distribution (released reviews)']['kind']);
        $this->assertSame([
            '1 · Needs improvement',
            '2 · Below expectations',
            '3 · Meets expectations',
            '4 · Exceeds expectations',
            '5 · Outstanding',
        ], array_column($charts['Rating distribution (released reviews)']['points'], 'label'));
        $this->assertSame([0.0, 0.0, 0.0, 2.0, 1.0], array_column($charts['Rating distribution (released reviews)']['points'], 'value'));
        $this->assertSame('grouped', $charts['Reviews by department']['kind']);
        $this->assertSame(['Released', 'Overdue'], $charts['Reviews by department']['series']);
        $this->assertSame(['Apex', 'Beacon'], array_column($charts['Reviews by department']['groups'], 'label'));
        $this->assertSame([1.0, 2.0], array_column($charts['Reviews by department']['groups'], 'planned'));
        $this->assertFalse($charts->contains(fn (array $chart): bool => $chart['kind'] === 'donut'));
    }
}
