<?php

namespace App\Services\Crm;

use App\Models\LeadAssignmentHistory;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class LeadAssignmentHistoryExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Lead Number',
        'Lead Name',
        'Assigned Agent',
        'Strategy',
        'Assigned By',
        'Reason',
        'Assigned At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'AssignmentHistory';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  LeadAssignmentHistory  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var LeadAssignmentHistory $h */
        $h = $model;

        return [
            $h->lead?->number ?: '#'.$h->lead_id,
            $h->lead?->fullName() ?: 'Lead #'.$h->lead_id,
            $h->newAssignedTo?->name ?: 'Unassigned',
            ucwords(str_replace('_', ' ', $h->assignment_strategy)),
            $h->assignedByUser?->name ?: 'Automated',
            $h->reason ?: 'Automated routing',
            $h->assigned_at?->toDateTimeString(),
        ];
    }
}
