<?php

namespace App\Reports\Definitions;

use App\Models\PerformanceReview;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use App\Services\Performance\PerformanceReportService;
use App\Support\PerformanceSettings;

/**
 * Wraps the Performance module's own report service so the numbers and the privacy rules (aggregates only,
 * viewer's reach, never their own review, rating distributions hidden for small groups) stay identical.
 */
final class PerformanceReviewReport extends Report
{
    public function key(): string
    {
        return 'performance-reviews';
    }

    public function title(): string
    {
        return 'Performance review report';
    }

    public function description(): string
    {
        return 'Review completion and overdue stages, goal outcomes, development activity and rating distribution. Aggregates only.';
    }

    public function group(): string
    {
        return 'HR';
    }

    public function requires(): array
    {
        return ['performance.view'];
    }

    public function filters(): array
    {
        return ['unit'];
    }

    public function defaultPreset(): string
    {
        return 'all';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $s = app(PerformanceReportService::class)->summary($ctx->user, ['unit_id' => $ctx->unitId]);
        $overdueTotal = (int) array_sum($s['overdue']);

        $r = ReportResult::make()
            ->skipSectionCharts()
            ->card('Reviews', $s['total'])
            ->card('Completion rate', $s['completion_rate'] === null ? '—' : $s['completion_rate'].'%', 'Released ÷ not cancelled', 'good')
            ->card('Overdue stages', $overdueTotal, null, $overdueTotal > 0 ? 'bad' : 'good')
            ->card('Goals agreed', $s['goals']['agreed'], $s['goals']['achieved'].' achieved')
            ->card('Goals overdue', $s['goals']['overdue'], null, $s['goals']['overdue'] > 0 ? 'warn' : 'good')
            ->card('Feedback given', $s['feedback_given']);

        $statusOrder = [
            PerformanceReview::DRAFT,
            PerformanceReview::SELF_ASSESSMENT,
            PerformanceReview::MANAGER_ASSESSMENT,
            PerformanceReview::RETURNED,
            PerformanceReview::PENDING_APPROVAL,
            PerformanceReview::APPROVED,
            PerformanceReview::RELEASED,
            PerformanceReview::CANCELLED,
        ];
        $statusPoints = [];

        foreach ($statusOrder as $status) {
            if (! array_key_exists($status, $s['by_status'])) {
                continue;
            }

            $statusPoints[] = ['key' => $status, 'label' => Support::humanize($status), 'value' => (int) $s['by_status'][$status]];
        }

        foreach ($s['by_status'] as $status => $total) {
            if (! in_array((string) $status, $statusOrder, true)) {
                $statusPoints[] = ['key' => (string) $status, 'label' => Support::humanize((string) $status), 'value' => (int) $total];
            }
        }

        if ($statusPoints !== []) {
            $r->chart('Reviews by stage', $statusPoints, 'bar');
        }

        $r->chart('Overdue stages', [
            ['key' => 'self_assessment', 'label' => 'Self-assessment', 'value' => $s['overdue']['self_assessment']],
            ['key' => 'manager_assessment', 'label' => 'Manager assessment', 'value' => $s['overdue']['manager_assessment']],
            ['key' => 'approval', 'label' => 'Approval', 'value' => $s['overdue']['approval']],
        ], 'bar');

        $r->section('Reviews by stage', ['status' => 'Stage', 'total' => 'Reviews'], array_map(
            fn ($status, $total) => ['status' => Support::humanize((string) $status), 'total' => (int) $total],
            array_keys($s['by_status']),
            array_values($s['by_status']),
        ));

        $r->section('Overdue stages', ['stage' => 'Stage', 'total' => 'Reviews overdue'], [
            ['stage' => 'Self-assessment', 'total' => $s['overdue']['self_assessment']],
            ['stage' => 'Manager assessment', 'total' => $s['overdue']['manager_assessment']],
            ['stage' => 'Approval', 'total' => $s['overdue']['approval']],
        ]);

        if ($s['rating_distribution'] !== null) {
            $rows = [];
            $ratingPoints = [];

            foreach ($s['rating_distribution'] as $rating => $count) {
                $label = $rating.' · '.(PerformanceReview::RATING_LABELS[(int) $rating] ?? '');
                $rows[] = ['rating' => $label, 'total' => $count];
                $ratingPoints[] = ['key' => (string) $rating, 'label' => $label, 'value' => (int) $count];
            }

            $r->chart('Rating distribution (released reviews)', $ratingPoints, 'column');
            $r->section('Rating distribution (released reviews)', ['rating' => 'Overall rating', 'total' => 'Reviews'], $rows);
        } elseif ($s['rating_distribution_hidden']) {
            $r->note('The rating distribution is hidden because fewer than '.PerformanceSettings::minDistributionGroup().' reviews are released in this selection.');
        }

        $r->chart('Goals', [
            ['key' => 'achieved', 'label' => 'Achieved', 'value' => $s['goals']['achieved']],
            ['key' => 'partially_achieved', 'label' => 'Partially achieved', 'value' => $s['goals']['partially_achieved']],
            ['key' => 'missed', 'label' => 'Missed', 'value' => $s['goals']['missed']],
            ['key' => 'overdue', 'label' => 'Active and past deadline', 'value' => $s['goals']['overdue']],
        ], 'bar');

        $r->section('Goals', ['label' => 'Outcome', 'total' => 'Goals'], [
            ['label' => 'Agreed', 'total' => $s['goals']['agreed']],
            ['label' => 'Achieved', 'total' => $s['goals']['achieved']],
            ['label' => 'Partially achieved', 'total' => $s['goals']['partially_achieved']],
            ['label' => 'Missed', 'total' => $s['goals']['missed']],
            ['label' => 'Active and past deadline', 'total' => $s['goals']['overdue']],
        ]);

        foreach (['plans' => 'Development plans by status', 'recommendations' => 'Training recommendations by status'] as $key => $title) {
            if ($s['development'][$key] !== []) {
                $r->chart($title, array_map(
                    fn ($status, $total) => ['key' => (string) $status, 'label' => Support::humanize((string) $status), 'value' => (int) $total],
                    array_keys($s['development'][$key]),
                    array_values($s['development'][$key]),
                ), 'bar');
            }

            $r->section($title, ['status' => 'Status', 'total' => 'Count'], array_map(
                fn ($status, $total) => ['status' => Support::humanize((string) $status), 'total' => (int) $total],
                array_keys($s['development'][$key]),
                array_values($s['development'][$key]),
            ));
        }

        if ($s['units'] !== []) {
            $r->groupedChart('Reviews by department', array_map(fn (array $row): array => [
                'key' => $row['unit'],
                'label' => $row['unit'],
                'planned' => $row['released'],
                'delivered' => $row['overdue'],
            ], $s['units']), ['Released', 'Overdue']);
        }

        $r->section('By department', ['unit' => 'Department', 'total' => 'Reviews', 'released' => 'Released', 'overdue' => 'Overdue'], $s['units']);

        $r->note('Confidential. Aggregates only, produced by the Performance module: reviews of your own are excluded, there is no per-person ranking, and nothing here is a score calculated from task counts.');

        return $r;
    }
}
