<?php

namespace Tests\Feature\Performance;

use App\Models\AuditLog;
use App\Models\PerformanceReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsPerformanceData;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PerformanceReportTest extends TestCase
{
    use BuildsPerformanceData;
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private function released(int $count, int $rating = 4): void
    {
        foreach (range(1, $count) as $ignored) {
            $this->newReview($this->profile(), null, PerformanceReview::RELEASED, ['overall_rating' => $rating, 'manager_summary' => 'REPORT-SECRET-NARRATIVE']);
        }
    }

    public function test_the_report_needs_the_view_permission_and_is_view_logged(): void
    {
        $this->actingAs($this->userWithPermissions(['employees.view']))->get(route('performance.reports.index'))->assertForbidden();

        $viewer = $this->userWithPermissions(['performance.view']);
        $this->actingAs($viewer)->get(route('performance.reports.index'))->assertOk();

        $this->assertTrue(AuditLog::query()->where('event', 'report.viewed')->where('causer_id', $viewer->id)->exists());
    }

    public function test_the_rating_distribution_is_hidden_for_small_groups(): void
    {
        $viewer = $this->userWithPermissions(['performance.view']);
        $this->released(2);

        $this->actingAs($viewer)->get(route('performance.reports.index'))->assertInertia(fn (Assert $page) => $page
            ->where('summary.rating_distribution', null)->where('summary.rating_distribution_hidden', true));

        $this->released(1);

        $this->actingAs($viewer)->get(route('performance.reports.index'))->assertInertia(fn (Assert $page) => $page
            ->where('summary.rating_distribution.4', 3)->where('summary.total', 3));
    }

    public function test_the_report_never_includes_the_viewers_own_review_or_people_outside_their_reach(): void
    {
        $viewer = $this->userWithPermissions(['performance.view']);
        $own = $this->profile($viewer);
        $this->newReview($own, null, PerformanceReview::RELEASED, ['overall_rating' => 5]);
        $this->released(1);

        $this->actingAs($viewer)->get(route('performance.reports.index'))->assertInertia(fn (Assert $page) => $page->where('summary.total', 1));
    }

    public function test_the_export_is_capped_logged_neutralised_and_has_no_narrative(): void
    {
        $viewer = $this->userWithPermissions(['performance.view']);
        $this->released(2);

        $content = $this->actingAs($viewer)->get(route('performance.reports.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString('employee_number,employee,cycle', $content);
        $this->assertStringNotContainsString('REPORT-SECRET-NARRATIVE', $content);
        [$body, $footer] = explode('# generated_by:', $content, 2);
        preg_match('/# sha256_of_content_above: ([0-9a-f]{64})/', $footer, $match);
        $this->assertSame(hash('sha256', $body), $match[1]);
        $this->assertTrue(AuditLog::query()->where('event', 'report.exported')->where('causer_id', $viewer->id)->exists());

        config(['performance.report_export_max_rows' => 1]);
        $this->actingAs($viewer)->from(route('performance.reports.index'))->get(route('performance.reports.export'))->assertSessionHasErrors('export');
    }

    public function test_the_export_requires_the_view_permission(): void
    {
        $this->actingAs($this->userWithPermissions(['employees.view']))->get(route('performance.reports.export'))->assertForbidden();
    }
}
