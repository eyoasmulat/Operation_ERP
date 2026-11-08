<?php

namespace App\Services\Crm;

use App\Models\Activity;
use App\Models\User;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ActivityTableQuery
{
    /**
     * @return Builder<Activity>
     */
    public function baseQuery(User $user): Builder
    {
        return Activity::query()
            ->accessibleBy($user, 'crm_activities.view')
            ->with(['assignedTo:id,name', 'owner:id,name'])
            ->orderBy('due_at', 'asc')->orderBy('id', 'asc');
    }

    /**
     * @param  Builder<Activity>  $query
     * @param  array{
     *     status?: ?string,
     *     type?: ?string,
     *     assigned_to_id?: ?int,
     *     due_from?: ?string,
     *     due_to?: ?string
     * }  $filters
     * @return Builder<Activity>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['assigned_to_id'])) {
            $query->where('assigned_to_id', $filters['assigned_to_id']);
        }

        if (! empty($filters['due_from'])) {
            $from = Carbon::parse($filters['due_from'])->startOfDay();
            $query->where('due_at', '>=', $from);
        }

        if (! empty($filters['due_to'])) {
            $to = Carbon::parse($filters['due_to'])->endOfDay();
            $query->where('due_at', '<=', $to);
        }

        return $query;
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(subject) LIKE ?', [$like])
                ->orWhereRaw('LOWER(number) LIKE ?', [$like])
                ->orWhereRaw('LOWER(body) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $model = new Activity;

        return match ($column) {
            'subject' => $query->orderBy('subject', $direction),
            'type' => $query->orderBy('type', $direction),
            'status' => $query->orderBy('status', $direction),
            'assigned' => $query->orderBy(DataTableOrder::byRelation($model->assignedTo(), 'name'), $direction),
            'created_at' => $query->orderBy('created_at', $direction),
            default => $query->orderBy('due_at', $direction)->orderBy('id', $direction),
        };
    }
}
