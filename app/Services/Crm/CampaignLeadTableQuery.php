<?php

namespace App\Services\Crm;

use App\Models\Campaign;
use App\Models\CampaignLead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class CampaignLeadTableQuery
{
    /**
     * @return Builder<CampaignLead>
     */
    public function baseQuery(Campaign $campaign): Builder
    {
        return CampaignLead::query()
            ->where('campaign_id', $campaign->id)
            ->with([
                'lead:id,number,first_name,last_name,company_name,email,phone,status,score_badge,numerical_score,handoff_status,handoff_reason',
                'contact:id,first_name,last_name,email',
                'customer:id,number,party_type',
                'customer.organization:id,name',
                'customer.contact:id,first_name,last_name',
                'handoffReviewedBy:id,name',
            ])
            ->latest('campaign_leads.id');
    }

    /**
     * @param  Builder<CampaignLead>  $query
     * @param  array{
     *     member_status?: ?string,
     *     touch_type?: ?string,
     * }  $filters
     * @return Builder<CampaignLead>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['member_status']) && $filters['member_status'] !== 'all') {
            $query->where('campaign_leads.member_status', $filters['member_status']);
        }

        if (! empty($filters['touch_type']) && $filters['touch_type'] !== 'all') {
            $query->where('campaign_leads.touch_type', $filters['touch_type']);
        }

        return $query;
    }

    /**
     * @param  Builder<CampaignLead>  $query
     * @return Builder<CampaignLead>
     */
    public function applySearch(Builder $query, ?string $search): Builder
    {
        if (! filled($search)) {
            return $query;
        }

        $like = '%'.Str::lower(trim($search)).'%';

        return $query->whereHas('lead', function (Builder $q) use ($like): void {
            $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(company_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                ->orWhereRaw('LOWER(number) LIKE ?', [$like]);
        });
    }

    /**
     * @param  Builder<CampaignLead>  $query
     * @return Builder<CampaignLead>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return match ($column) {
            'touch_type' => $query->orderBy('campaign_leads.touch_type', $direction),
            'status' => $query->orderBy('campaign_leads.member_status', $direction),
            default => $query->latest('campaign_leads.id'),
        };
    }
}
