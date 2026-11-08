<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class LeadAssignmentUnassignedExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Lead Number',
        'Lead Name',
        'Email',
        'Company',
        'Source',
        'Status',
        'Score',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'UnassignedLeads';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Lead  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Lead $l */
        $l = $model;

        return [
            $l->number,
            $l->fullName(),
            $l->email ?: '—',
            $l->company_name ?: '—',
            $l->source?->name ?: '—',
            $l->status->value,
            $l->score_badge ?? 'cold',
            $l->created_at?->toDateTimeString(),
        ];
    }
}
