<?php

namespace App\Services\Settings;

use App\Models\LeadSource;
use App\Models\Lookup;
use Illuminate\Database\Eloquent\Builder;

class LookupTableQuery
{
    /**
     * @return Builder<LeadSource|Lookup>
     */
    public function baseQuery(string $type): Builder
    {
        if ($type === 'lead_sources') {
            return LeadSource::query()->orderBy('position', 'asc')->orderBy('name', 'asc');
        }

        return Lookup::query()->where('type', $type);
    }

    /**
     * @param  Builder<LeadSource|Lookup>  $query
     * @param  array{
     *     status?: ?string
     * }  $filters
     * @return Builder<LeadSource|Lookup>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['status'])) {
            if ($filters['status'] === 'active') {
                $query->where('is_active', true);
            } elseif ($filters['status'] === 'inactive') {
                $query->where('is_active', false);
            }
        }

        return $query;
    }

    /**
     * @param  Builder<LeadSource|Lookup>  $query
     * @return Builder<LeadSource|Lookup>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search): void {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * @param  Builder<LeadSource|Lookup>  $query
     * @return Builder<LeadSource|Lookup>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return match ($column) {
            'name' => $query->orderBy('name', $direction),
            'code' => $query->orderBy('code', $direction),
            'status' => $query->orderBy('is_active', $direction),
            'position' => $query->orderBy('position', $direction),
            default => $query->orderBy('position', 'asc')->orderBy('name', 'asc'),
        };
    }
}
