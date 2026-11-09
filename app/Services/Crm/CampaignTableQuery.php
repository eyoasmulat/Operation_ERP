<?php

namespace App\Services\Crm;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class CampaignTableQuery
{
    /**
     * @return Builder<Campaign>
     */
    public function baseQuery(User $user): Builder
    {
        return Campaign::query()
            ->accessibleBy($user, 'crm_campaigns.view')
            ->with(['owner:id,name', 'assignedTo:id,name', 'targetSegment:id,name'])
            ->withCount(['leads', 'opportunities'])
            ->latest('campaigns.id');
    }

    /**
     * @param  Builder<Campaign>  $query
     * @param  array{
     *     status?: ?string,
     *     type?: ?string,
     * }  $filters
     * @return Builder<Campaign>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('campaigns.status', $filters['status']);
        }

        if (! empty($filters['type']) && $filters['type'] !== 'all') {
            $query->where('campaigns.type', $filters['type']);
        }

        return $query;
    }

    /**
     * @param  Builder<Campaign>  $query
     * @return Builder<Campaign>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if (! filled($search)) {
            return $query;
        }

        $like = '%'.Str::lower(trim($search)).'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(campaigns.name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(campaigns.number) LIKE ?', [$like])
                ->orWhereRaw('LOWER(campaigns.code) LIKE ?', [$like])
                ->orWhereRaw('LOWER(campaigns.channel) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<Campaign>  $query
     * @return Builder<Campaign>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'name' => $query->orderBy('campaigns.name', $direction),
            'number' => $query->orderBy('campaigns.number', $direction),
            'type' => $query->orderBy('campaigns.type', $direction),
            'status' => $query->orderBy('campaigns.status', $direction),
            'start_date' => $query->orderBy('campaigns.start_date', $direction),
            'planned_budget' => $query->orderBy('campaigns.planned_budget', $direction),
            'actual_spend' => $query->orderBy('campaigns.actual_spend', $direction),
            default => $query->latest('campaigns.id'),
        };
    }
}
