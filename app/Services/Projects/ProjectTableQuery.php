<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\User;
use App\Services\Dashboard\DashboardQueries;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ProjectTableQuery
{
    /**
     * @return Builder<Project>
     */
    public function baseQuery(User $user): Builder
    {
        return Project::query()
            ->visibleTo($user)
            ->orderByDesc('projects.id')
            ->withProgressCounts()
            ->with(['organizationalUnit:id,name', 'owner:id,name', 'lead:id,name']);
    }

    /**
     * @param  Builder<Project>  $query
     * @param  array{
     *     status?: ?string,
     *     priority?: ?string,
     *     unit?: ?int,
     *     mine?: bool,
     *     open?: bool,
     *     risk?: bool,
     *     archived?: bool
     * }  $filters
     * @return Builder<Project>
     */
    public function applyFilters(Builder $query, array $filters, User $user): Builder
    {
        $archived = ! empty($filters['archived']) && $user->can('projects.archive');

        $query->when($archived, fn (Builder $q) => $q->whereNotNull('projects.archived_at'), fn (Builder $q) => $q->whereNull('projects.archived_at'));

        if (! empty($filters['status'])) {
            $query->where('projects.status', $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('projects.priority', $filters['priority']);
        }

        if (! empty($filters['unit'])) {
            $query->where('projects.organizational_unit_id', $filters['unit']);
        }

        if (! empty($filters['mine'])) {
            $query->where(fn (Builder $w) => $w
                ->where('projects.owner_user_id', $user->id)
                ->orWhere('projects.lead_user_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('user_id', $user->id)));
        }

        if (! empty($filters['open'])) {
            $query->whereNotIn('projects.status', (array) config('projects.statuses.closed', ['completed', 'cancelled']));
        }

        if (! empty($filters['risk'])) {
            app(DashboardQueries::class)->constrainProjectsAtRisk($query);
        }

        return $query;
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(projects.name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(projects.project_number) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new Project;

        return match ($column) {
            'name' => $query->orderBy('projects.name', $direction),
            'unit' => $query->orderBy(DataTableOrder::byRelation($model->organizationalUnit(), 'name'), $direction),
            'owner' => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $direction),
            'status' => $query->orderBy('projects.status', $direction),
            'priority' => $query->orderBy('projects.priority', $direction),
            'planned_end_date' => $query->orderBy('projects.planned_end_date', $direction),
            default => $query->orderByDesc('projects.id'),
        };
    }
}
