<?php

namespace App\Services\Crm;

use App\Models\Campaign;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class CampaignExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Number',
        'Name',
        'Code',
        'Type',
        'Channel',
        'Status',
        'Currency',
        'Planned Budget',
        'Actual Spend',
        'Start Date',
        'End Date',
        'Leads Count',
        'Opportunities Count',
        'Owner',
        'Assigned To',
        'Target Segment',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Campaigns';
    }

    /**
     * @param  Campaign  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Campaign $c */
        $c = $model;

        return [
            $c->number,
            $c->name,
            $c->code,
            $c->type,
            $c->channel,
            $c->status,
            $c->currency,
            $c->planned_budget,
            $c->actual_spend,
            $c->start_date?->toDateString() ?? (string) $c->start_date,
            $c->end_date?->toDateString() ?? (string) $c->end_date,
            $c->leads_count ?? 0,
            $c->opportunities_count ?? 0,
            $c->owner?->name,
            $c->assignedTo?->name,
            $c->targetSegment?->name,
        ];
    }
}
