<?php

namespace App\Services\Crm;

use App\Models\CrmSegment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SegmentTableQuery
{
    /**
     * @return Builder<CrmSegment>
     */
    public function baseQuery(User $user): Builder
    {
        return CrmSegment::query()
            ->accessibleBy($user, 'crm_segments.view')
            ->with(['owner:id,name'])
            ->withCount('members')
            ->latest('crm_segments.id');
    }

    /**
     * @param  Builder<CrmSegment>  $query
     * @param  array{
     *     entity_type?: ?string,
     *     segment_type?: ?string,
     *     is_active?: ?string,
     * }  $filters
     * @return Builder<CrmSegment>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['entity_type']) && $filters['entity_type'] !== 'all') {
            $query->where('crm_segments.entity_type', $filters['entity_type']);
        }

        if (! empty($filters['segment_type']) && $filters['segment_type'] !== 'all') {
            $query->where('crm_segments.segment_type', $filters['segment_type']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== 'all') {
            $query->where('crm_segments.is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query;
    }

    /**
     * @param  Builder<CrmSegment>  $query
     * @return Builder<CrmSegment>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if (! filled($search)) {
            return $query;
        }

        $like = '%'.Str::lower(trim($search)).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(crm_segments.name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(crm_segments.description) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<CrmSegment>  $query
     * @return Builder<CrmSegment>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'name' => $query->orderBy('crm_segments.name', $direction),
            'entity_type' => $query->orderBy('crm_segments.entity_type', $direction),
            'segment_type' => $query->orderBy('crm_segments.segment_type', $direction),
            'is_active' => $query->orderBy('crm_segments.is_active', $direction),
            default => $query->latest('crm_segments.id'),
        };
    }
}
