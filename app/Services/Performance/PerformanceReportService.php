<?php

namespace App\Services\Performance;

use App\Models\OrganizationalUnit;
use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\PerformanceTrainingRecommendation;
use App\Models\User;
use App\Services\Hr\WorkCalendar;
use App\Support\PerformanceSettings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Performance review report (SRS 11). Aggregates only: completion, overdue stages, goal outcomes, development activity
 * and rating distributions for groups large enough not to point at one person. There is no per-person ranking and no
 * count-based score. The viewer only ever sees employees inside their performance.view reach.
 */
final class PerformanceReportService
{
    public function __construct(private readonly WorkCalendar $calendar) {}

    /** @return Builder<PerformanceReview> reviews of people in the viewer's reach (never the viewer's own) */
    public function reviews(User $viewer, array $filters): Builder
    {
        $ownId = $viewer->employeeProfile()->value('id');

        return PerformanceReview::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($viewer, 'performance.view')
                ->when($ownId !== null, fn (Builder $x) => $x->where('employee_profiles.id', '!=', $ownId))
                ->when(! empty($filters['unit_id']), fn (Builder $x) => $x->where('organizational_unit_id', (int) $filters['unit_id'])))
            ->when(! empty($filters['cycle_id']), fn (Builder $q) => $q->where('performance_cycle_id', (int) $filters['cycle_id']))
            ->when(! empty($filters['status']) && in_array($filters['status'], PerformanceReview::STATUSES, true), fn (Builder $q) => $q->where('status', $filters['status']));
    }

    /** @return array<string, mixed> */
    public function summary(User $viewer, array $filters): array
    {
        $today = $this->calendar->today();
        $reviews = fn (): Builder => $this->reviews($viewer, $filters);

        $byStatus = $reviews()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
        $total = array_sum($byStatus);
        $released = (int) ($byStatus[PerformanceReview::RELEASED] ?? 0);
        $cancelled = (int) ($byStatus[PerformanceReview::CANCELLED] ?? 0);

        $overdue = [
            'self_assessment' => (clone $reviews())->where('status', PerformanceReview::SELF_ASSESSMENT)->whereDate('self_assessment_due', '<', $today)->count(),
            'manager_assessment' => (clone $reviews())->whereIn('status', [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED])->whereDate('manager_due', '<', $today)->count(),
            'approval' => (clone $reviews())->where('status', PerformanceReview::PENDING_APPROVAL)->whereDate('approval_due', '<', $today)->count(),
        ];

        $ratings = $reviews()->where('status', PerformanceReview::RELEASED)->whereNotNull('overall_rating')->selectRaw('overall_rating, count(*) as total')->groupBy('overall_rating')->pluck('total', 'overall_rating')->all();
        $showDistribution = array_sum($ratings) >= PerformanceSettings::minDistributionGroup();

        $employeeIds = $reviews()->pluck('employee_profile_id');
        $goals = PerformanceGoal::query()->whereIn('employee_profile_id', $employeeIds)->whereNotNull('agreed_at')
            ->when(! empty($filters['cycle_id']), fn (Builder $q) => $q->where('performance_cycle_id', (int) $filters['cycle_id']));

        return [
            'total' => $total,
            'by_status' => $byStatus,
            'completion_rate' => $total - $cancelled > 0 ? round($released / ($total - $cancelled) * 100) : null,
            'overdue' => $overdue,
            'rating_distribution' => $showDistribution ? array_replace(array_fill_keys([1, 2, 3, 4, 5], 0), array_map('intval', $ratings)) : null,
            'rating_distribution_hidden' => ! $showDistribution && $ratings !== [],
            'goals' => [
                'agreed' => (clone $goals)->count(),
                'achieved' => (clone $goals)->where('status', PerformanceGoal::ACHIEVED)->count(),
                'partially_achieved' => (clone $goals)->where('status', PerformanceGoal::PARTIALLY_ACHIEVED)->count(),
                'missed' => (clone $goals)->where('status', PerformanceGoal::MISSED)->count(),
                'overdue' => (clone $goals)->whereIn('status', PerformanceGoal::ACTIVE)->whereDate('deadline', '<', $today)->count(),
            ],
            'development' => [
                'plans' => PerformanceDevelopmentPlan::query()->whereIn('employee_profile_id', $employeeIds)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
                'recommendations' => PerformanceTrainingRecommendation::query()->whereIn('employee_profile_id', $employeeIds)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            ],
            'feedback_given' => PerformanceFeedback::query()->whereIn('employee_profile_id', $employeeIds)->count(),
            'units' => $this->byUnit($viewer, $filters, $today),
        ];
    }

    /** @return list<array{unit: string, total: int, released: int, overdue: int}> */
    private function byUnit(User $viewer, array $filters, string $today): array
    {
        return OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ->map(function (OrganizationalUnit $unit) use ($viewer, $filters, $today): array {
                $query = fn (): Builder => $this->reviews($viewer, [...$filters, 'unit_id' => $unit->id]);

                return [
                    'unit' => $unit->name,
                    'total' => $query()->count(),
                    'released' => $query()->where('status', PerformanceReview::RELEASED)->count(),
                    'overdue' => $query()->whereIn('status', PerformanceReview::OPEN_STATUSES)->where(fn (Builder $q) => $q
                        ->where(fn (Builder $a) => $a->where('status', PerformanceReview::SELF_ASSESSMENT)->whereDate('self_assessment_due', '<', $today))
                        ->orWhere(fn (Builder $b) => $b->whereIn('status', [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED])->whereDate('manager_due', '<', $today))
                        ->orWhere(fn (Builder $c) => $c->where('status', PerformanceReview::PENDING_APPROVAL)->whereDate('approval_due', '<', $today)))->count(),
                ];
            })->filter(fn (array $row) => $row['total'] > 0)->values()->all();
    }
}
