<?php

namespace Tests\Feature;

use App\Mail\ExecutiveDigestMail;
use App\Models\ExecutiveDigestSetting;
use App\Models\Project;
use App\Models\Task;
use App\Models\WeeklyPlan;
use App\Services\ExecutiveDigest\ExecutiveDigestSnapshotBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExecutiveDigestSnapshotBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_and_revenue_sections_return_zeroed_pulses_without_source_data(): void
    {
        $setting = new ExecutiveDigestSetting([
            'sections' => ['finance', 'revenue'],
            'thresholds' => ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
        ]);

        $snapshot = app(ExecutiveDigestSnapshotBuilder::class)->build(
            CarbonImmutable::parse('2026-12-02', config('hr.timezone')),
            $setting,
        );

        $this->assertSame(0.0, $snapshot['sections']['finance']['cash_in']);
        $this->assertSame(0.0, $snapshot['sections']['finance']['cash_out']);
        $this->assertSame(0.0, $snapshot['sections']['finance']['overdue_ar']);
        $this->assertSame(0.0, $snapshot['sections']['finance']['overdue_ap']);
        $this->assertNull($snapshot['sections']['revenue']['target_batch']);
        $this->assertArrayNotHasKey('operations', $snapshot['sections']);
    }

    public function test_operations_section_counts_only_open_overdue_high_priority_tasks(): void
    {
        Project::factory()->create([
            'name' => 'Delayed at-risk project',
            'status' => 'at_risk',
            'planned_end_date' => '2026-12-01',
        ]);
        Task::factory()->create([
            'priority' => 'critical',
            'status' => 'in_progress',
            'due_date' => '2026-12-01',
        ]);
        Task::factory()->create([
            'priority' => 'low',
            'status' => 'todo',
            'due_date' => '2026-12-01',
        ]);
        Task::factory()->create([
            'priority' => 'high',
            'status' => 'completed',
            'due_date' => '2026-12-01',
        ]);
        $setting = new ExecutiveDigestSetting([
            'sections' => ['operations'],
            'thresholds' => ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
        ]);

        $snapshot = app(ExecutiveDigestSnapshotBuilder::class)->build(
            CarbonImmutable::parse('2026-12-02', config('hr.timezone')),
            $setting,
        );

        $this->assertSame(1, $snapshot['sections']['operations']['at_risk_projects']);
        $this->assertSame(1, $snapshot['sections']['operations']['overdue_projects']);
        $this->assertSame(1, $snapshot['sections']['operations']['overdue_high_priority_tasks']);
    }

    public function test_approvals_section_counts_submitted_weekly_plans(): void
    {
        WeeklyPlan::factory()->create(['status' => 'submitted']);
        WeeklyPlan::factory()->create(['status' => 'approved']);

        $setting = new ExecutiveDigestSetting([
            'sections' => ['approvals'],
            'thresholds' => ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
        ]);

        $snapshot = app(ExecutiveDigestSnapshotBuilder::class)->build(
            CarbonImmutable::parse('2026-12-02 08:00:00', config('hr.timezone')),
            $setting,
        );

        $this->assertSame(1, $snapshot['sections']['approvals']['weekly_plans']);
        $this->assertSame(1, $snapshot['sections']['approvals']['total']);
    }

    public function test_rich_html_and_text_mail_templates_render_with_all_sections_and_charts(): void
    {
        $risky = Project::factory()->create([
            'name' => 'Critical Cloud Cutover',
            'status' => 'at_risk',
            'planned_end_date' => '2026-11-28',
        ]);
        $healthy = Project::factory()->create([
            'name' => 'ERP Phase 2 Rollout',
            'status' => 'active',
            'planned_end_date' => '2026-12-20',
        ]);
        Task::factory()->create([
            'project_id' => $healthy->id,
            'title' => 'Complete UAT Signoff',
            'priority' => 'medium',
            'status' => 'completed',
            'due_date' => '2026-12-01',
        ]);
        Task::factory()->create([
            'project_id' => $risky->id,
            'title' => 'Verify GL Cutover Balances',
            'priority' => 'critical',
            'status' => 'in_progress',
            'due_date' => '2026-11-30',
        ]);
        WeeklyPlan::factory()->create(['status' => 'submitted']);

        $setting = new ExecutiveDigestSetting([
            'sections' => ['finance', 'revenue', 'operations', 'approvals'],
            'thresholds' => ['cost_center_budget_percent' => 80, 'escalation_pending_hours' => 24],
        ]);

        $snapshot = app(ExecutiveDigestSnapshotBuilder::class)->build(
            CarbonImmutable::parse('2026-12-02 08:00:00', config('hr.timezone')),
            $setting,
        );

        // Operations is built first and includes all open projects with progress & task breakdowns.
        $this->assertSame(['operations', 'finance', 'revenue', 'approvals'], array_keys($snapshot['sections']));
        $this->assertSame(2, $snapshot['sections']['operations']['included_projects_total']);
        $this->assertCount(2, $snapshot['sections']['operations']['included_projects']);
        $this->assertSame('Critical Cloud Cutover', $snapshot['sections']['operations']['included_projects'][0]['name']);
        $this->assertSame('ERP Phase 2 Rollout', $snapshot['sections']['operations']['included_projects'][1]['name']);
        $this->assertSame(100, $snapshot['sections']['operations']['included_projects'][1]['progress_percent']);

        $mail = new ExecutiveDigestMail(snapshot: $snapshot, isTest: true);
        $html = $mail->render();

        $this->assertStringContainsString('ACTION REQUIRED', $html);
        $this->assertStringContainsString('Included Projects Portfolio', $html);
        $this->assertStringContainsString('Critical Cloud Cutover', $html);
        $this->assertStringContainsString('ERP Phase 2 Rollout', $html);
        $this->assertStringContainsString('Verify GL Cutover Balances', $html);
        $this->assertStringContainsString('Cash Flow &amp; Working Capital Summary', $html);
        $this->assertStringContainsString('CRM Pipeline Overview', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);

        // Operations section renders before Finance section in the HTML email.
        $this->assertLessThan(
            strpos($html, 'Cash Flow &amp; Working Capital Summary'),
            strpos($html, 'Included Projects Portfolio'),
        );
    }
}
