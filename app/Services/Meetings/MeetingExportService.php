<?php

namespace App\Services\Meetings;

use App\Models\Meeting;
use App\Services\StatusTransitions;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

class MeetingExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Meeting Number',
        'Title',
        'Status',
        'Starts At',
        'Ends At',
        'Organizational Unit',
        'Project',
        'Organizer',
        'Participants Count',
        'Action Items Count',
        'Created At',
    ];

    public function __construct(
        private readonly StatusTransitions $statuses
    ) {}

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Meetings';
    }

    /**
     * @param  Meeting  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Meeting $record */
        $record = $model;
        $statusLabels = $this->statuses->labels('meeting');

        return [
            $record->meeting_number,
            $record->title,
            $statusLabels[$record->status] ?? $record->status,
            $record->starts_at?->format('Y-m-d H:i') ?? '',
            $record->ends_at?->format('Y-m-d H:i') ?? '',
            $record->organizationalUnit?->name ?? '',
            $record->project !== null ? "{$record->project->project_number} · {$record->project->name}" : '',
            $record->organizer?->name ?? '',
            (int) ($record->participants_count ?? 0),
            (int) ($record->action_items_count ?? 0),
            $record->created_at?->toDateTimeString() ?? '',
        ];
    }
}
