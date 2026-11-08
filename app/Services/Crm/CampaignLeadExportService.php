<?php

namespace App\Services\Crm;

use App\Models\CampaignLead;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class CampaignLeadExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Lead Number',
        'Lead Name',
        'Company',
        'Email',
        'Phone',
        'Touch Type',
        'Score',
        'Score Badge',
        'Member Status',
        'Handoff Status',
        'Handoff Reason',
        'Handoff Reviewed By',
        'Responded At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Campaign Leads';
    }

    /**
     * @param  CampaignLead  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var CampaignLead $item */
        $item = $model;
        $lead = $item->lead;

        return [
            $lead?->number,
            $lead ? trim($lead->first_name.' '.$lead->last_name) : null,
            $lead?->company_name,
            $lead?->email,
            $lead?->phone,
            $item->touch_type,
            $lead?->numerical_score,
            $lead?->score_badge,
            $item->member_status,
            $lead?->handoff_status,
            $item->sales_handoff_reason ?? $lead?->handoff_reason,
            $item->handoffReviewedBy?->name,
            $item->responded_at?->toDateTimeString() ?? (string) $item->responded_at,
        ];
    }
}
