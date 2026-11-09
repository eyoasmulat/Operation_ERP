<?php

namespace App\Services\Crm;

use App\Models\Opportunity;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class OpportunityExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Opportunity Number',
        'Name',
        'Customer',
        'Pipeline Stage',
        'Amount',
        'Currency',
        'Expected Close Date',
        'Owner',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Opportunities';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Opportunity  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Opportunity $opp */
        $opp = $model;

        return [
            $opp->number,
            $opp->name,
            $opp->customer?->displayName() ?: '',
            $opp->stage?->name ?: '',
            (float) ($opp->estimated_amount ?? 0),
            $opp->currency ?? 'USD',
            $opp->expected_close_date ? $opp->expected_close_date->format('Y-m-d') : '',
            $opp->owner?->name ?: '',
            $opp->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}

