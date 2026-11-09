<?php

namespace App\Services\Tasks;

use App\Models\Task;
use App\Services\StatusTransitions;
use App\Support\BaseDataTableExportService;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Model;

class TaskExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Task Number',
        'Title',
        'Project Number',
        'Project Name',
        'Assignee',
        'Owner',
        'Status',
        'Priority',
        'Due Date',
        'Estimated Hours',
        'Created At',
    ];

    public function __construct(
        private readonly StatusTransitions $statuses,
    ) {}

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Tasks';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Task  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Task $t */
        $t = $model;
        $labels = $this->statuses->labels('task');

        return [
            $t->task_number,
            $t->title,
            $t->project?->project_number ?: '',
            $t->project?->name ?: '',
            $t->assignee?->name ?: 'Unassigned',
            $t->owner?->name ?: '',
            $labels[$t->status] ?? ucfirst((string) $t->status),
            StatusTones::humanize((string) $t->priority),
            $t->due_date ? $t->due_date->format('Y-m-d') : '',
            $t->estimated_hours ?? '',
            $t->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}
