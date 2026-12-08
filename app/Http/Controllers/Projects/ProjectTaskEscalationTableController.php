<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\ProjectMonitoringQuestion;
use App\Models\ProjectTaskEscalation;
use App\Services\Projects\ProjectProgress;
use App\Services\Projects\ProjectTaskEscalationService;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class ProjectTaskEscalationTableController extends Controller
{
    public function __construct(
        private readonly ProjectTaskEscalationService $escalations,
        private readonly StatusTransitions $statuses,
        private readonly ProjectProgress $projectProgress,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('projects.review_escalations'), 403);

        $status = trim((string) $request->input('status', ''));
        $itemType = trim((string) $request->input('item_type', ''));
        $unitId = $request->integer('unit_id') ?: null;
        $projectId = $request->integer('project_id') ?: null;

        $hasExplicitDates = $request->exists('date_from') || $request->exists('date_to');
        $today = CarbonImmutable::today();
        $rawFrom = $hasExplicitDates ? $request->input('date_from') : $today->startOfWeek()->toDateString();
        $rawTo = $hasExplicitDates ? $request->input('date_to') : $today->endOfWeek()->toDateString();
        $dateFrom = is_string($rawFrom) && trim($rawFrom) !== '' ? trim($rawFrom) : null;
        $dateTo = is_string($rawTo) && trim($rawTo) !== '' ? trim($rawTo) : null;

        $projectLabels = $this->statuses->labels('project');
        $taskLabels = $this->statuses->labels('task');

        $query = $this->escalations->constrainForActor(ProjectTaskEscalation::query(), $actor)
            ->with([
                'project' => fn ($q) => $q
                    ->withProgressCounts()
                    ->with(['organizationalUnit:id,name', 'owner:id,name', 'lead:id,name']),
                'task:id,project_id,task_number,title,status,priority,due_date,assignee_user_id,updated_at',
                'task.assignee:id,name',
                'submitter:id,name',
                'reviewer:id,name',
            ])
            ->withCount([
                'questions',
                'questions as unanswered_questions_count' => fn (Builder $q) => $q->whereNull('answered_at'),
                'questions as overdue_questions_count' => fn (Builder $q) => $q
                    ->whereNull('answered_at')
                    ->where('created_at', '<=', now()->subHours(ProjectMonitoringQuestion::RESPONSE_OVERDUE_HOURS)),
            ])
            ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('project_task_escalations.status', $status))
            ->when($itemType === 'project', fn (Builder $q) => $q->whereNull('project_task_escalations.task_id'))
            ->when($itemType === 'task', fn (Builder $q) => $q->whereNotNull('project_task_escalations.task_id'))
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('project', fn (Builder $p) => $p->where('organizational_unit_id', $unitId)))
            ->when($projectId !== null, fn (Builder $q) => $q->where('project_task_escalations.project_id', $projectId))
            ->when($dateFrom !== null, fn (Builder $q) => $q->whereDate('project_task_escalations.created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn (Builder $q) => $q->whereDate('project_task_escalations.created_at', '<=', $dateTo))
            ->orderByDesc('project_task_escalations.is_pinned')
            ->orderByDesc('project_task_escalations.id');

        return DataTables::eloquent($query)
            ->filter(function (Builder $q) use ($request): void {
                $search = strtolower(trim((string) $request->input('search.value', '')));
                if ($search === '') {
                    return;
                }

                $q->where(function (Builder $w) use ($search): void {
                    $w->whereRaw('LOWER(project_task_escalations.curated_title) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw("LOWER(COALESCE(project_task_escalations.summary, '')) LIKE ?", ["%{$search}%"])
                        ->orWhereRaw('LOWER(project_task_escalations.escalation_number) LIKE ?', ["%{$search}%"])
                        ->orWhereHas('task', fn (Builder $t) => $t
                            ->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"])
                            ->orWhereRaw('LOWER(task_number) LIKE ?', ["%{$search}%"])
                            ->orWhereHas('assignee', fn (Builder $u) => $u->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])))
                        ->orWhereHas('project', fn (Builder $p) => $p
                            ->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                            ->orWhereRaw('LOWER(project_number) LIKE ?', ["%{$search}%"])
                            ->orWhereHas('organizationalUnit', fn (Builder $u) => $u->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])));
                });
            }, true)
            ->addColumn('team', function (ProjectTaskEscalation $e): string {
                $unitName = $e->project?->organizationalUnit?->name ?? 'General';
                $by = $e->submitter?->name ?? '—';

                return '<div class="min-w-[120px]">'
                    .'<span class="inline-flex items-center rounded-md border border-border bg-muted/50 px-2 py-0.5 text-xs font-medium text-foreground">'.e($unitName).'</span>'
                    .'<div class="mt-1 text-[11px] text-muted-foreground">by '.e($by).'</div>'
                    .'</div>';
            })
            ->addColumn('item', function (ProjectTaskEscalation $e): string {
                $isProject = $e->isProjectLevel();
                $typeBadge = $isProject
                    ? '<span class="inline-flex items-center rounded px-2 py-0.5 text-[11px] font-semibold bg-indigo-100 text-indigo-900 border border-indigo-300">Project</span>'
                    : '<span class="inline-flex items-center rounded px-2 py-0.5 text-[11px] font-semibold bg-sky-100 text-sky-900 border border-sky-300">Task</span>';

                $ref = $isProject ? ($e->project?->project_number ?? '') : ($e->task?->task_number ?? '');
                $qTotal = (int) ($e->questions_count ?? 0);
                $qOpen = (int) ($e->unanswered_questions_count ?? 0);
                $qOverdue = (int) ($e->overdue_questions_count ?? 0);
                $staleDays = $e->staleDays();

                $pinBadge = $e->is_pinned
                    ? '<span class="inline-flex items-center rounded px-2 py-0.5 text-[11px] font-semibold bg-amber-100 text-amber-900 border border-amber-300">Pinned</span>'
                    : '';

                $qBadge = '';
                if ($qOverdue > 0) {
                    $qBadge = '<span class="inline-flex items-center rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-semibold text-rose-900 border border-rose-300">'.e("{$qOverdue} Q overdue").'</span>';
                } elseif ($qOpen > 0) {
                    $qBadge = '<span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-0.5 text-[11px] font-semibold text-blue-900 border border-blue-300">'.e("{$qOpen} open Q").'</span>';
                } elseif ($qTotal > 0) {
                    $qBadge = '<span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-900 border border-emerald-300">'.e("{$qTotal} answered").'</span>';
                }

                $staleBadge = $staleDays >= ProjectTaskEscalation::STALE_THRESHOLD_DAYS
                    ? '<span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-900 border border-amber-300">'.e("Stale · {$staleDays}d").'</span>'
                    : '';

                $sub = ! $isProject && $e->project
                    ? '<div class="mt-0.5 text-[11px] text-muted-foreground">Project: '.e($e->project->name).'</div>'
                    : '';

                $note = $e->summary
                    ? '<div class="mt-1 line-clamp-1 text-xs text-muted-foreground">'.e($e->summary).'</div>'
                    : '';

                return '<div class="min-w-[220px] max-w-md">'
                    .'<div class="flex flex-wrap items-center gap-1.5">'
                    .$pinBadge
                    .$typeBadge
                    .'<span class="font-mono text-[11px] text-muted-foreground">'.e($ref).'</span>'
                    .$qBadge
                    .$staleBadge
                    .'</div>'
                    .'<a data-inertia-link href="/projects/escalations/'.e((string) $e->id).'" class="mt-1 block font-semibold text-foreground hover:text-primary hover:underline">'.e($e->curated_title).'</a>'
                    .$sub
                    .$note
                    .'</div>';
            })
            ->addColumn('worker', function (ProjectTaskEscalation $e): string {
                $isProject = $e->isProjectLevel();
                $name = $isProject
                    ? ($e->project?->lead?->name ?? $e->project?->owner?->name)
                    : $e->task?->assignee?->name;

                if (! $name) {
                    return '<span class="text-xs text-muted-foreground">Unassigned</span>';
                }

                return '<div>'.DataTableHtml::person($name)
                    .'<div class="mt-0.5 text-[11px] text-muted-foreground">'.($isProject ? 'Project Lead' : 'Assignee').'</div>'
                    .'</div>';
            })
            ->addColumn('live_status', function (ProjectTaskEscalation $e) use ($projectLabels, $taskLabels): string {
                $isProject = $e->isProjectLevel();
                if ($isProject && $e->project) {
                    $label = $projectLabels[$e->project->status] ?? $e->project->status;
                    $pct = $this->projectProgress->for($e->project)['percent'];
                    $pctHtml = $pct !== null ? '<div class="mt-1 text-[11px] text-muted-foreground">'.e((string) $pct).'% complete</div>' : '';

                    return '<div>'.DataTableHtml::badge($label, 'blue').$pctHtml.'</div>';
                }

                if ($e->task) {
                    $label = $taskLabels[$e->task->status] ?? $e->task->status;
                    $due = $e->task->due_date?->toDateString();
                    $overdue = $e->task->due_date !== null && $e->task->due_date->isPast()
                        && ! in_array($e->task->status, (array) config('tasks.statuses.closed', ['completed', 'cancelled']), true);
                    $dueHtml = $due
                        ? '<div class="mt-1 text-[11px] '.($overdue ? 'font-semibold text-rose-600' : 'text-muted-foreground').'">Due '.e($due).($overdue ? ' · Overdue' : '').'</div>'
                        : '';

                    return '<div>'.DataTableHtml::badge($label, $overdue ? 'red' : 'slate').$dueHtml.'</div>';
                }

                return '<span class="text-xs text-muted-foreground">—</span>';
            })
            ->addColumn('status', function (ProjectTaskEscalation $e): string {
                $label = ProjectTaskEscalation::STATUSES[$e->status] ?? $e->status;
                $tone = match ($e->status) {
                    ProjectTaskEscalation::STATUS_SUBMITTED => 'amber',
                    ProjectTaskEscalation::STATUS_ACKNOWLEDGED => 'blue',
                    ProjectTaskEscalation::STATUS_RETURNED => 'red',
                    ProjectTaskEscalation::STATUS_RESOLVED => 'emerald',
                    default => 'slate',
                };

                return DataTableHtml::badge($label, $tone);
            })
            ->addColumn('actions', function (ProjectTaskEscalation $e) use ($actor): string {
                $canOpsReview = $this->escalations->canReview($actor, $e);
                $canReview = $e->isReviewable() && $canOpsReview;
                $canAsk = ! in_array($e->status, [ProjectTaskEscalation::STATUS_RESOLVED, ProjectTaskEscalation::STATUS_WITHDRAWN], true)
                    && $canOpsReview;

                $pinBtn = $canOpsReview
                    ? '<button type="button" data-action="toggle-pin" data-id="'.e((string) $e->id).'" aria-label="'.($e->is_pinned ? 'Unpin' : 'Pin to top').'" title="'.($e->is_pinned ? 'Unpin from watchlist' : 'Pin to top of watchlist').'" class="inline-grid size-8 place-items-center rounded-lg border '.($e->is_pinned ? 'border-amber-400 bg-amber-100 text-amber-900' : 'border-input bg-card text-muted-foreground hover:text-amber-700').' shadow-xs transition-colors">'
                        .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 17v5"/><path d="M9 10.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24V16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V7a1 1 0 0 1 1-1 2 2 0 0 0 0-4H8a2 2 0 0 0 0 4 1 1 0 0 1 1 1z"/></svg>'
                        .'</button>'
                    : '';

                $askBtn = $canAsk
                    ? '<button type="button" data-action="ask-question" data-id="'.e((string) $e->id).'" data-title="'.e($e->curated_title).'" data-type="'.($e->isProjectLevel() ? 'project' : 'task').'" aria-label="Ask a question" title="Ask Project Lead a question" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:border-primary/40 hover:bg-primary/5 hover:text-primary">'
                        .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>'
                        .'</button>'
                    : '';

                $notedBtn = $canReview && $e->status === ProjectTaskEscalation::STATUS_SUBMITTED
                    ? '<button type="button" data-action="mark-noted" data-id="'.e((string) $e->id).'" aria-label="Mark as noted" title="Noted — actively monitoring" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-blue-600 shadow-xs transition-colors hover:bg-blue-50">'
                        .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>'
                        .'</button>'
                    : '';

                $closeBtn = $canReview
                    ? '<button type="button" data-action="mark-closed" data-id="'.e((string) $e->id).'" aria-label="Close monitoring" title="Close monitoring" class="inline-grid size-8 place-items-center rounded-lg border border-input bg-card text-emerald-600 shadow-xs transition-colors hover:bg-emerald-50">'
                        .'<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>'
                        .'</button>'
                    : '';

                return DataTableHtml::actions([
                    DataTableHtml::eyeLink('/projects/escalations/'.$e->id, 'View details & Q&A'),
                    $pinBtn,
                    $askBtn,
                    $notedBtn,
                    $closeBtn,
                ]);
            })
            ->orderColumn('item', 'project_task_escalations.curated_title $1')
            ->orderColumn('status', 'project_task_escalations.status $1')
            ->rawColumns(['team', 'item', 'worker', 'live_status', 'status', 'actions'])
            ->only(['id', 'team', 'item', 'worker', 'live_status', 'status', 'actions'])
            ->toJson();
    }
}
