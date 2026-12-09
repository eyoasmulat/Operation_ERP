<?php

namespace App\Services\Projects;

use App\Models\ProjectTaskEscalation;
use App\Services\StatusTransitions;
use App\Support\BaseDataTableExportService;
use Illuminate\Database\Eloquent\Model;

final class ProjectTaskEscalationExportService extends BaseDataTableExportService
{
    /** @var array<string, string> */
    private array $projectLabels;

    /** @var array<string, string> */
    private array $taskLabels;

    public function __construct(
        private readonly StatusTransitions $statuses,
        private readonly ProjectProgress $projectProgress,
    ) {
        $this->projectLabels = $this->statuses->labels('project');
        $this->taskLabels = $this->statuses->labels('task');
    }

    public function sheetTitle(): string
    {
        return 'Operations Monitoring';
    }

    public function headers(): array
    {
        return [
            'Ref #',
            'Pinned',
            'Type',
            'Team / Dept',
            'Title',
            'Project',
            'Working On It',
            'Live Status',
            'Due / Target Date',
            'Monitoring Status',
            'Open Questions',
            'Stale Days',
            'Shared By',
            'Shared At',
        ];
    }

    public function row(Model $model): array
    {
        /** @var ProjectTaskEscalation $e */
        $e = $model;
        $isProject = $e->isProjectLevel();

        $worker = $isProject
            ? ($e->project?->lead?->name ?? $e->project?->owner?->name ?? 'Unassigned')
            : ($e->task?->assignee?->name ?? 'Unassigned');

        $liveStatus = $isProject
            ? ($this->projectLabels[(string) ($e->project?->status ?? '')] ?? ($e->project?->status ?? '—'))
            : ($this->taskLabels[(string) ($e->task?->status ?? '')] ?? ($e->task?->status ?? '—'));

        if ($isProject && $e->project) {
            $pct = $this->projectProgress->for($e->project)['percent'];
            if ($pct !== null) {
                $liveStatus .= " ({$pct}%)";
            }
        }

        $dueDate = $isProject
            ? ($e->project?->planned_end_date?->toDateString() ?? '')
            : ($e->task?->due_date?->toDateString() ?? '');

        return [
            $e->escalation_number,
            $e->is_pinned ? 'Yes' : 'No',
            $isProject ? 'Project' : 'Task',
            $e->project?->organizationalUnit?->name ?? 'General',
            $e->curated_title,
            $e->project ? "{$e->project->project_number} — {$e->project->name}" : '—',
            $worker,
            $liveStatus,
            $dueDate,
            ProjectTaskEscalation::STATUSES[$e->status] ?? $e->status,
            (int) ($e->unanswered_questions_count ?? 0),
            $e->staleDays(),
            $e->submitter?->name ?? '—',
            $e->created_at?->toDateTimeString() ?? '',
        ];
    }
}
