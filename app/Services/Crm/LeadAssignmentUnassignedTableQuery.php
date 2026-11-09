<?php

namespace App\Services\Crm;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;

class LeadAssignmentUnassignedTableQuery
{
    /**
     * @return Builder<Lead>
     */
    public function baseQuery(): Builder
    {
        return Lead::query()
            ->whereNull('assigned_to_id')
            ->whereIn('status', ['new', 'contacted', 'qualified'])
            ->with('source:id,name')
            ->latest('created_at')->latest('id');
    }

    /**
     * @param  Builder<Lead>  $query
     * @param  array{
     *     source_id?: ?int
     * }  $filters
     * @return Builder<Lead>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['source_id'])) {
            $query->where('source_id', $filters['source_id']);
        }

        return $query;
    }

    /**
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('number', 'like', "%{$search}%")
                ->orWhere('company_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhereHas('source', fn ($sQ) => $sQ->where('name', 'like', "%{$search}%"));
        });
    }

    /**
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'lead' => $query->orderBy('first_name', $direction)->orderBy('last_name', $direction),
            'company' => $query->orderBy('company_name', $direction),
            'created' => $query->orderBy('created_at', $direction),
            default => $query->latest('created_at')->latest('id'),
        };
    }
}
