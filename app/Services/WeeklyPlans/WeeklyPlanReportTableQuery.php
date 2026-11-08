<?php

namespace App\Services\WeeklyPlans;

use App\Models\User;
use App\Models\WeeklyPlanReport;
use Illuminate\Database\Eloquent\Builder;

class WeeklyPlanReportTableQuery
{
    /**
     * @return Builder<WeeklyPlanReport>
     */
    public function baseQuery(User $user): Builder
    {
        return WeeklyPlanReport::query()
            ->whereHas('plans', fn ($query) => $query->visibleTo($user))
            ->with(['owner:id,name', 'reviewer:id,name'])
            ->latest('period_start')->latest('id');
    }

    /**
     * @param  Builder<WeeklyPlanReport>  $query
     * @param  array{
     *     status?: ?string
     * }  $filters
     * @return Builder<WeeklyPlanReport>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query;
    }

    /**
     * @param  Builder<WeeklyPlanReport>  $query
     * @return Builder<WeeklyPlanReport>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('report_number', 'like', "%{$search}%")
                ->orWhere('summary', 'like', "%{$search}%")
                ->orWhereHas('owner', fn ($ownerQ) => $ownerQ->where('name', 'like', "%{$search}%"))
                ->orWhereHas('reviewer', fn ($revQ) => $revQ->where('name', 'like', "%{$search}%"));
        });
    }

    /**
     * @param  Builder<WeeklyPlanReport>  $query
     * @return Builder<WeeklyPlanReport>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'report_number' => $query->orderBy('report_number', $direction),
            'period_start' => $query->orderBy('period_start', $direction),
            'period_end' => $query->orderBy('period_end', $direction),
            'status' => $query->orderBy('status', $direction),
            'submitted_at' => $query->orderBy('submitted_at', $direction),
            default => $query->latest('period_start')->latest('id'),
        };
    }
}
