<?php

namespace App\Services\MonthlyPlans;

use App\Models\MonthlyPlan;
use App\Models\User;
use App\Services\Dashboard\DashboardQueries;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class MonthlyPlanTableQuery
{
    /**
     * @return Builder<MonthlyPlan>
     */
    public function baseQuery(User $user): Builder
    {
        return MonthlyPlan::query()
            ->visibleTo($user)
            ->with([
                'organizationalUnit:id,name',
                'project:id,project_number,name',
                'owner:id,name',
                'reviewer:id,name',
            ])
            ->withCount('commitments')
            ->orderByDesc('monthly_plans.period_start')->orderByDesc('monthly_plans.id');
    }

    /**
     * @param  Builder<MonthlyPlan>  $query
     * @param  array{
     *     scope?: ?string,
     *     status?: ?string,
     *     project?: ?int,
     *     unit?: ?int,
     *     mine?: bool,
     *     past_due?: bool,
     *     month?: ?string
     * }  $filters
     * @return Builder<MonthlyPlan>
     */
    public function applyFilters(Builder $query, array $filters, User $user): Builder
    {
        if (! empty($filters['scope'])) {
            $query->where('monthly_plans.plan_scope', $filters['scope']);
        }

        if (! empty($filters['status'])) {
            $query->where('monthly_plans.status', $filters['status']);
        }

        if (! empty($filters['project'])) {
            $query->where('monthly_plans.project_id', $filters['project']);
        }

        if (! empty($filters['unit'])) {
            $query->where('monthly_plans.organizational_unit_id', $filters['unit']);
        }

        if (! empty($filters['mine'])) {
            $query->where(fn (Builder $w) => $w
                ->where('monthly_plans.owner_user_id', $user->id)
                ->orWhere('monthly_plans.reviewer_user_id', $user->id));
        }

        if (! empty($filters['past_due'])) {
            $query->where('monthly_plans.status', 'active')
                ->whereDate('monthly_plans.period_end', '<', now()->toDateString());
        }

        if (! empty($filters['month']) && $filters['month'] === 'current') {
            app(DashboardQueries::class)->constrainCurrentMonth($query);
        }

        return $query;
    }

    /**
     * @param  Builder<MonthlyPlan>  $query
     * @return Builder<MonthlyPlan>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(monthly_plans.title) LIKE ?', [$like])
                ->orWhereRaw('LOWER(monthly_plans.plan_number) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<MonthlyPlan>  $query
     * @return Builder<MonthlyPlan>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new MonthlyPlan;

        return match ($column) {
            'plan_number' => $query->orderBy('monthly_plans.plan_number', $direction),
            'period' => $query->orderBy('monthly_plans.period_start', $direction),
            'status' => $query->orderBy('monthly_plans.status', $direction),
            'commitments_count' => $query->orderBy('commitments_count', $direction),
            'owner' => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $direction),
            default => $query->orderByDesc('monthly_plans.period_start')->orderByDesc('monthly_plans.id'),
        };
    }
}
