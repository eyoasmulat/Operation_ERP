<?php

namespace App\Services\WeeklyPlans;

use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Dashboard\DashboardQueries;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class WeeklyPlanTableQuery
{
    /**
     * @return Builder<WeeklyPlan>
     */
    public function baseQuery(User $user): Builder
    {
        return WeeklyPlan::query()
            ->visibleTo($user)
            ->with([
                'organizationalUnit:id,name',
                'project:id,project_number,name',
                'owner:id,name',
                'reviewer:id,name',
            ])
            ->withCount('commitments')
            ->orderByDesc('weekly_plans.period_start')->orderByDesc('weekly_plans.id');
    }

    /**
     * @param  Builder<WeeklyPlan>  $query
     * @param  array{
     *     scope?: ?string,
     *     status?: ?string,
     *     project?: ?int,
     *     unit?: ?int,
     *     mine?: bool,
     *     past_due?: bool,
     *     week?: ?string
     * }  $filters
     * @return Builder<WeeklyPlan>
     */
    public function applyFilters(Builder $query, array $filters, User $user): Builder
    {
        if (! empty($filters['scope'])) {
            $query->where('weekly_plans.plan_scope', $filters['scope']);
        }

        if (! empty($filters['status'])) {
            $query->where('weekly_plans.status', $filters['status']);
        }

        if (! empty($filters['project'])) {
            $query->where('weekly_plans.project_id', $filters['project']);
        }

        if (! empty($filters['unit'])) {
            $query->where('weekly_plans.organizational_unit_id', $filters['unit']);
        }

        if (! empty($filters['mine'])) {
            $query->where(fn (Builder $w) => $w
                ->where('weekly_plans.owner_user_id', $user->id)
                ->orWhere('weekly_plans.reviewer_user_id', $user->id));
        }

        if (! empty($filters['past_due'])) {
            $query->where('weekly_plans.status', 'active')
                ->whereDate('weekly_plans.period_end', '<', now()->toDateString());
        }

        if (! empty($filters['week']) && $filters['week'] === 'current') {
            app(DashboardQueries::class)->constrainCurrentWeek($query);
        }

        return $query;
    }

    /**
     * @param  Builder<WeeklyPlan>  $query
     * @return Builder<WeeklyPlan>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(weekly_plans.title) LIKE ?', [$like])
                ->orWhereRaw('LOWER(weekly_plans.plan_number) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<WeeklyPlan>  $query
     * @return Builder<WeeklyPlan>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new WeeklyPlan;

        return match ($column) {
            'plan_number' => $query->orderBy('weekly_plans.plan_number', $direction),
            'period' => $query->orderBy('weekly_plans.period_start', $direction),
            'status' => $query->orderBy('weekly_plans.status', $direction),
            'commitments_count' => $query->orderBy('commitments_count', $direction),
            'owner' => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $direction),
            default => $query->orderByDesc('weekly_plans.period_start')->orderByDesc('weekly_plans.id'),
        };
    }
}
