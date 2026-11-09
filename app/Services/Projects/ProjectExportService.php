<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Services\StatusTransitions;
use App\Support\BaseDataTableExportService;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Model;

class ProjectExportService extends BaseDataTableExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Project Number',
        'Name',
        'Organizational Unit',
        'Owner',
        'Lead',
        'Status',
        'Priority',
        'Planned Start Date',
        'Planned End Date',
        'Actual End Date',
        'Created At',
    ];

    public function __construct(
        private readonly StatusTransitions $statuses,
        private readonly ProjectProgress $progress,
    ) {}

    public function headers(): array
    {
        return self::HEADERS;
    }

    public function sheetTitle(): string
    {
        return 'Projects';
    }

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @param  Project  $model
     * @return list<string|int|float|null>
     */
    public function row(Model $model): array
    {
        /** @var Project $p */
        $p = $model;
        $labels = $this->statuses->labels('project');

        return [
            $p->project_number,
            $p->name,
            $p->organizationalUnit?->name ?: '',
            $p->owner?->name ?: '',
            $p->lead?->name ?: '',
            $labels[$p->status] ?? ucfirst((string) $p->status),
            StatusTones::humanize((string) $p->priority),
            $p->planned_start_date ? $p->planned_start_date->format('Y-m-d') : '',
            $p->planned_end_date ? $p->planned_end_date->format('Y-m-d') : '',
            $p->actual_end_date ? $p->actual_end_date->format('Y-m-d') : '',
            $p->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }
}
