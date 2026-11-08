<?php

namespace App\Services\Crm;

use App\Models\Activity;
use App\Support\BaseDataTableExportService;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Model;

class ActivityExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Activity Number',
        'Subject',
        'Type',
        'Status',
        'Due Date',
        'Completed Date',
        'Assigned To',
        'Owner',
        'Created At',
    ];

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Activities';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Activity  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Activity $activity */
        $activity = $model;

        return [
            $activity->number,
            $activity->subject,
            StatusTones::humanize($activity->type?->value ?? (string) $activity->type),
            StatusTones::humanize($activity->status?->value ?? (string) $activity->status),
            $activity->due_at ? $activity->due_at->format('Y-m-d H:i') : '',
            $activity->completed_at ? $activity->completed_at->format('Y-m-d H:i') : '',
            $activity->assignedTo?->name ?: '',
            $activity->owner?->name ?: '',
            $activity->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}

