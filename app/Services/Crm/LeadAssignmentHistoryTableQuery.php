<?php

namespace App\Services\Crm;

use App\Models\LeadAssignmentHistory;
use Illuminate\Database\Eloquent\Builder;

class LeadAssignmentHistoryTableQuery
{
    /**
     * @return Builder<LeadAssignmentHistory>
     */
    public function baseQuery(): Builder
    {
        return LeadAssignmentHistory::query()
            ->with(['lead:id,first_name,last_name,number', 'newAssignedTo:id,name', 'assignedByUser:id,name'])
            ->latest('assigned_at')->latest('id');
    }

    /**
     * @param  Builder<LeadAssignmentHistory>  $query
     * @param  array{
     *     strategy?: ?string
     * }  $filters
     * @return Builder<LeadAssignmentHistory>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['strategy'])) {
            $query->where('assignment_strategy', $filters['strategy']);
        }

        return $query;
    }

    /**
     * @param  Builder<LeadAssignmentHistory>  $query
     * @return Builder<LeadAssignmentHistory>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('reason', 'like', "%{$search}%")
                ->orWhere('assignment_strategy', 'like', "%{$search}%")
                ->orWhereHas('lead', fn ($lQ) => $lQ->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('number', 'like', "%{$search}%"))
                ->orWhereHas('newAssignedTo', fn ($uQ) => $uQ->where('name', 'like', "%{$search}%"))
                ->orWhereHas('assignedByUser', fn ($uQ) => $uQ->where('name', 'like', "%{$search}%"));
        });
    }

    /**
     * @param  Builder<LeadAssignmentHistory>  $query
     * @return Builder<LeadAssignmentHistory>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'strategy' => $query->orderBy('assignment_strategy', $direction),
            'when' => $query->orderBy('assigned_at', $direction),
            default => $query->latest('assigned_at')->latest('id'),
        };
    }
}
