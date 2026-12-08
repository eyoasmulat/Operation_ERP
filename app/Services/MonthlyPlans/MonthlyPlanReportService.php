<?php

namespace App\Services\MonthlyPlans;

use App\Models\MonthlyPlan;
use App\Models\MonthlyPlanReport;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use App\Services\Notifications\OperationalNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MonthlyPlanReportService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly MonthlyPlanMetrics $metrics,
        private readonly AuditTrail $audit,
        private readonly OperationalNotifier $notifier,
    ) {}

    /**
     * @param  iterable<int, MonthlyPlan>  $plans
     * @param  array<string, mixed>  $data
     */
    public function create(iterable $plans, array $data, User $actor): MonthlyPlanReport
    {
        $plans = collect($plans)->values();

        if ($plans->isEmpty()) {
            throw ValidationException::withMessages(['plans' => 'Select at least one monthly plan for the report.']);
        }

        $metrics = $this->snapshot($plans);

        return DB::transaction(function () use ($plans, $data, $actor, $metrics): MonthlyPlanReport {
            $report = MonthlyPlanReport::query()->create([
                'report_number' => $this->ids->next('monthly_plan_report'),
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'organizational_unit_id' => $data['organizational_unit_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'owner_user_id' => $data['owner_user_id'] ?? $actor->getKey(),
                'reviewer_user_id' => $data['reviewer_user_id'] ?? null,
                'summary' => $data['summary'] ?? null,
                'metrics_snapshot' => $metrics,
            ]);

            $report->plans()->sync($plans->pluck('id')->all());
            $this->audit->record('monthly_plan.report_created', $report, null, [
                'report_number' => $report->report_number,
                'plans' => $plans->pluck('id')->all(),
            ], null, $actor);

            return $report->load(['plans', 'owner', 'reviewer']);
        });
    }

    public function submit(MonthlyPlanReport $report, User $actor): MonthlyPlanReport
    {
        if ($report->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only draft reports can be submitted.']);
        }

        $report->forceFill([
            'status' => 'submitted',
            'submitted_by' => $actor->getKey(),
            'submitted_at' => now(),
        ])->save();

        $this->audit->record('monthly_plan.report_submitted', $report, ['status' => 'draft'], ['status' => 'submitted'], null, $actor);
        $this->notifier->monthlyReportSubmitted($report);

        return $report;
    }

    public function review(MonthlyPlanReport $report, string $status, ?string $notes, User $actor): MonthlyPlanReport
    {
        if ($report->status !== 'submitted' || ! in_array($status, ['approved', 'returned'], true)) {
            throw ValidationException::withMessages(['status' => 'Only submitted reports can be approved or returned.']);
        }

        if ($status === 'returned' && trim((string) $notes) === '') {
            throw ValidationException::withMessages(['notes' => 'Explain what needs to change before returning the report.']);
        }

        $report->forceFill([
            'status' => $status,
            'reviewed_at' => now(),
            'reviewer_user_id' => $actor->getKey(),
            'review_notes' => $notes,
        ])->save();

        $this->audit->record('monthly_plan.report_'.$status, $report, ['status' => 'submitted'], ['status' => $status], $notes, $actor);

        return $report;
    }

    /** @param iterable<int, MonthlyPlan> $plans */
    private function snapshot(iterable $plans): array
    {
        $totals = [
            'plans' => 0, 'planned' => 0, 'submitted' => 0, 'approved' => 0,
            'returned' => 0, 'overdue' => 0, 'missed' => 0, 'carried' => 0,
            'variance_reasons' => [],
        ];

        foreach ($plans as $plan) {
            $metrics = $this->metrics->for($plan);
            $totals['plans']++;

            foreach (['planned', 'submitted', 'approved', 'returned', 'overdue', 'missed', 'carried'] as $key) {
                $totals[$key] += $metrics[$key];
            }

            foreach ($plan->commitments as $commitment) {
                if ($commitment->variance_reason !== null && trim($commitment->variance_reason) !== '') {
                    $totals['variance_reasons'][] = [
                        'commitment_id' => $commitment->id,
                        'title' => $commitment->title,
                        'reason' => $commitment->variance_reason,
                    ];
                }
            }
        }

        return $totals;
    }
}
