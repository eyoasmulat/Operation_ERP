<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class LeadExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Lead Number',
        'Name',
        'Company',
        'Email',
        'Phone',
        'Source',
        'Owner',
        'Assignee',
        'Status',
        'Score',
        'Score Badge',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Leads';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Lead  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Lead $lead */
        $lead = $model;

        return [
            $lead->number,
            $lead->fullName(),
            $lead->company_name ?: '',
            $lead->email ?: '',
            $lead->phone ?: '',
            $lead->source?->name ?: '',
            $lead->owner?->name ?: '',
            $lead->assignedTo?->name ?: 'Unassigned',
            ucfirst($lead->status->value),
            $lead->numerical_score ?? 15,
            ucfirst($lead->score_badge ?? 'cold'),
            $lead->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}
