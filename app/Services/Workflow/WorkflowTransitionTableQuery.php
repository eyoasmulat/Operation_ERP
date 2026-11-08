<?php

namespace App\Services\Workflow;

use App\Models\StatusTransition;
use Illuminate\Database\Eloquent\Builder;

class WorkflowTransitionTableQuery
{
    /**
     * @return Builder<StatusTransition>
     */
    public function baseQuery(string $type): Builder
    {
        return StatusTransition::query()->where('type', $type)->orderBy('from_key', 'asc')->orderBy('to_key', 'asc');
    }

    /**
     * @param  Builder<StatusTransition>  $query
     * @param  array{
     *     from?: ?string,
     *     to?: ?string
     * }  $filters
     * @return Builder<StatusTransition>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['from'])) {
            $query->where('from_key', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->where('to_key', $filters['to']);
        }

        return $query;
    }

    /**
     * @param  Builder<StatusTransition>  $query
     * @return Builder<StatusTransition>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('from_key', 'like', "%{$search}%")
                ->orWhere('to_key', 'like', "%{$search}%")
                ->orWhere('required_permission', 'like', "%{$search}%");
        });
    }

    /**
     * @param  Builder<StatusTransition>  $query
     * @return Builder<StatusTransition>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return match ($column) {
            'move' => $query->orderBy('from_key', $direction)->orderBy('to_key', $direction),
            'permission' => $query->orderBy('required_permission', $direction),
            default => $query->orderBy('from_key', 'asc')->orderBy('to_key', 'asc'),
        };
    }
}
