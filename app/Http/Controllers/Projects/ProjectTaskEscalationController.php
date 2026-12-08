<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectMonitoringQuestion;
use App\Models\ProjectTaskEscalation;
use App\Models\Task;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use App\Services\Projects\ProjectProgress;
use App\Services\Projects\ProjectTaskEscalationExportService;
use App\Services\Projects\ProjectTaskEscalationService;
use App\Services\Projects\ProjectWeeklySnapshotService;
use App\Services\StatusTransitions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectTaskEscalationController extends Controller
{
    public function __construct(
        private readonly ProjectTaskEscalationService $escalations,
        private readonly StatusTransitions $statuses,
        private readonly ProjectProgress $projectProgress,
        private readonly ProjectAccess $projectAccess,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->can('projects.review_escalations'), 403);

        $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $status = trim((string) $request->query('status', ''));
        $itemType = trim((string) $request->query('item_type', ''));
        $unitId = $request->integer('unit_id') ?: null;
        $projectId = $request->integer('project_id') ?: null;
        [$dateFrom, $dateTo] = $this->resolveDateRange($request);

        $baseQuery = $this->escalations->constrainForActor(ProjectTaskEscalation::query(), $actor);
        $filteredBaseQuery = (clone $baseQuery)
            ->when($dateFrom !== null, fn (Builder $q) => $q->whereDate('project_task_escalations.created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn (Builder $q) => $q->whereDate('project_task_escalations.created_at', '<=', $dateTo));

        $counts = [
            'submitted' => (clone $filteredBaseQuery)->where('status', ProjectTaskEscalation::STATUS_SUBMITTED)->count(),
            'acknowledged' => (clone $filteredBaseQuery)->where('status', ProjectTaskEscalation::STATUS_ACKNOWLEDGED)->count(),
            'returned' => (clone $filteredBaseQuery)->where('status', ProjectTaskEscalation::STATUS_RETURNED)->count(),
            'resolved' => (clone $filteredBaseQuery)->where('status', ProjectTaskEscalation::STATUS_RESOLVED)->count(),
        ];

        $projectIds = (clone $baseQuery)->distinct()->pluck('project_id')->all();
        $visibleProjects = Project::query()
            ->whereIn('id', $projectIds)
            ->orderBy('name')
            ->get(['id', 'project_number', 'name', 'organizational_unit_id']);

        $projects = $visibleProjects
            ->map(fn (Project $p): array => [
                'id' => $p->id,
                'label' => "{$p->project_number} — {$p->name}",
            ])
            ->values();

        $unitIds = $visibleProjects->pluck('organizational_unit_id')->filter()->unique()->values()->all();
        $units = OrganizationalUnit::query()
            ->whereIn('id', $unitIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (OrganizationalUnit $u): array => [
                'id' => $u->id,
                'name' => $u->name,
            ])
            ->values();

        return Inertia::render('projects/escalations/index', [
            'counts' => $counts,
            'projects' => $projects,
            'units' => $units,
            'filters' => [
                'status' => $status,
                'item_type' => $itemType,
                'unit_id' => $unitId ? (string) $unitId : '',
                'project_id' => $projectId ? (string) $projectId : '',
                'date_from' => $dateFrom ?? '',
                'date_to' => $dateTo ?? '',
            ],
            'statuses' => ProjectTaskEscalation::STATUSES,
            'can' => [
                'review' => $actor->can('projects.review_escalations'),
            ],
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $validated = $request->validate([
            'task_id' => ['nullable', 'integer', 'exists:tasks,id'],
            'curated_title' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:4000'],
            'urgency' => ['nullable', 'string', Rule::in(array_keys(ProjectTaskEscalation::URGENCIES))],
        ]);

        $task = ! empty($validated['task_id'])
            ? Task::query()->findOrFail((int) $validated['task_id'])
            : null;

        $escalation = $this->escalations->submit($project, $task, $validated, $request->user());
        $noun = $task !== null ? 'Task' : 'Project';

        return back()->with('success', "{$noun} shared to Operations Monitoring ({$escalation->escalation_number}).");
    }

    public function update(Request $request, Project $project, ProjectTaskEscalation $escalation): RedirectResponse
    {
        abort_unless((int) $escalation->project_id === (int) $project->id, 404);

        $validated = $request->validate([
            'curated_title' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:4000'],
            'urgency' => ['nullable', 'string', Rule::in(array_keys(ProjectTaskEscalation::URGENCIES))],
        ]);

        $updated = $this->escalations->updateCurated($escalation, $validated, $request->user());

        return back()->with('success', "Monitoring item {$updated->escalation_number} updated.");
    }

    public function withdraw(Request $request, Project $project, ProjectTaskEscalation $escalation): RedirectResponse
    {
        abort_unless((int) $escalation->project_id === (int) $project->id, 404);

        $withdrawn = $this->escalations->withdraw($escalation, $request->user());

        return back()->with('success', "Monitoring item {$withdrawn->escalation_number} withdrawn.");
    }

    public function review(Request $request, ProjectTaskEscalation $escalation): RedirectResponse
    {
        abort_unless($this->escalations->canReview($request->user(), $escalation), 403);

        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in([
                ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                ProjectTaskEscalation::STATUS_RETURNED,
                ProjectTaskEscalation::STATUS_RESOLVED,
            ])],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $reviewed = $this->escalations->review(
            escalation: $escalation,
            decision: (string) $validated['decision'],
            note: $validated['review_note'] ?? null,
            actor: $request->user(),
        );

        $label = ProjectTaskEscalation::STATUSES[$reviewed->status] ?? $reviewed->status;

        return back()->with('success', "Item {$reviewed->escalation_number} marked as {$label}.");
    }

    public function show(Request $request, ProjectTaskEscalation $escalation): Response
    {
        $actor = $request->user();
        abort_unless($this->escalations->canReview($actor, $escalation), 403);

        $escalation->load([
            'project' => fn ($q) => $q
                ->withProgressCounts()
                ->with(['organizationalUnit:id,name', 'owner:id,name', 'lead:id,name']),
            'task:id,project_id,task_number,title,description,status,priority,due_date,assignee_user_id,updated_at',
            'task.assignee:id,name',
            'submitter:id,name',
            'reviewer:id,name',
            'questions.asker:id,name',
            'questions.answerer:id,name',
            'questions.suggestedUser:id,name',
        ]);

        $projectLabels = $this->statuses->labels('project');
        $taskLabels = $this->statuses->labels('task');
        $proj = $escalation->project;
        $task = $escalation->task;
        $isProject = $escalation->isProjectLevel();
        $canReview = $this->escalations->canReview($actor, $escalation);
        $isClosedOrWithdrawn = in_array($escalation->status, [
            ProjectTaskEscalation::STATUS_RESOLVED,
            ProjectTaskEscalation::STATUS_WITHDRAWN,
        ], true);

        $suggestedCandidates = [];
        if ($canReview && ! $isClosedOrWithdrawn && $proj !== null) {
            $projectMemberIds = $this->projectMemberIds($proj);
            $eligibleIds = $this->eligibleSupportCandidateIds($proj, $projectMemberIds);

            if ($task?->assignee_user_id !== null) {
                $eligibleIds = array_values(array_diff($eligibleIds, [(int) $task->assignee_user_id]));
            }

            if ($eligibleIds !== []) {
                $closedTaskStatuses = (array) config('tasks.statuses.closed', ['completed', 'cancelled']);
                $openCounts = Task::query()
                    ->select(['assignee_user_id', DB::raw('COUNT(*) as cnt')])
                    ->whereIn('assignee_user_id', $eligibleIds)
                    ->whereNotIn('status', $closedTaskStatuses)
                    ->groupBy('assignee_user_id')
                    ->pluck('cnt', 'assignee_user_id');

                $memberSet = array_flip($projectMemberIds);

                $suggestedCandidates = User::query()
                    ->whereIn('id', $eligibleIds)
                    ->whereNull('deactivated_at')
                    ->get(['id', 'name'])
                    ->sortBy(fn (User $u): array => [(int) ($openCounts[$u->id] ?? 0), strtolower($u->name)])
                    ->map(function (User $u) use ($openCounts, $memberSet): array {
                        $open = (int) ($openCounts[$u->id] ?? 0);
                        $prefix = isset($memberSet[(int) $u->id]) ? 'On project · ' : '';

                        return [
                            'id' => $u->id,
                            'label' => $u->name,
                            'sublabel' => $prefix."{$open} open task(s)",
                        ];
                    })
                    ->values()
                    ->all();
            }
        }

        return Inertia::render('projects/escalations/show', [
            'item' => [
                'id' => $escalation->id,
                'escalation_number' => $escalation->escalation_number,
                'item_type' => $isProject ? 'project' : 'task',
                'curated_title' => $escalation->curated_title,
                'summary' => $escalation->summary,
                'urgency' => $escalation->urgency,
                'status' => $escalation->status,
                'status_label' => ProjectTaskEscalation::STATUSES[$escalation->status] ?? $escalation->status,
                'is_pinned' => (bool) $escalation->is_pinned,
                'stale_days' => $escalation->staleDays(),
                'is_stale' => $escalation->isStale(),
                'unit' => $proj?->organizationalUnit?->name,
                'project' => $proj ? [
                    'id' => $proj->id,
                    'project_number' => $proj->project_number,
                    'name' => $proj->name,
                    'status' => $proj->status,
                    'status_label' => $projectLabels[$proj->status] ?? $proj->status,
                    'planned_end_date' => $proj->planned_end_date?->toDateString(),
                    'overdue' => $proj->isOverdue(),
                    'progress' => $this->projectProgress->for($proj)['percent'],
                    'lead' => $proj->lead?->name,
                    'owner' => $proj->owner?->name,
                ] : null,
                'task' => $task ? [
                    'id' => $task->id,
                    'task_number' => $task->task_number,
                    'title' => $task->title,
                    'description' => $task->description,
                    'status' => $task->status,
                    'status_label' => $taskLabels[$task->status] ?? $task->status,
                    'priority' => $task->priority,
                    'due_date' => $task->due_date?->toDateString(),
                    'overdue' => $task->due_date !== null && $task->due_date->isPast() && ! in_array($task->status, (array) config('tasks.statuses.closed', ['completed', 'cancelled']), true),
                    'assignee' => $task->assignee?->name,
                ] : null,
                'submitted_by' => $escalation->submitter?->name,
                'submitted_at' => $escalation->created_at?->toDateTimeString(),
                'reviewed_by' => $escalation->reviewer?->name,
                'reviewed_at' => $escalation->reviewed_at?->toDateTimeString(),
            ],
            'questions' => $escalation->questions->map(fn (ProjectMonitoringQuestion $q): array => [
                'id' => $q->id,
                'question_type' => $q->question_type ?? ProjectMonitoringQuestion::TYPE_INFO_REQUEST,
                'suggested_user' => $q->suggestedUser?->name,
                'question' => $q->question,
                'asked_by' => $q->asker?->name,
                'asked_at' => $q->created_at?->toDateTimeString(),
                'answer' => $q->answer,
                'answered_by' => $q->answerer?->name,
                'answered_at' => $q->answered_at?->toDateTimeString(),
                'is_answered' => $q->isAnswered(),
                'is_overdue' => $q->isResponseOverdue(),
            ])->values(),
            'suggestedCandidates' => $suggestedCandidates,
            'can' => [
                'review' => $canReview && $escalation->isReviewable(),
                'opsManage' => $canReview,
                'askQuestion' => $canReview && ! $isClosedOrWithdrawn,
                'answerQuestion' => $this->escalations->canAnswer($actor, $escalation),
            ],
        ]);
    }

    public function export(Request $request, ProjectTaskEscalationExportService $exporter): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('projects.review_escalations'), 403);

        $status = trim((string) $request->query('status', ''));
        $itemType = trim((string) $request->query('item_type', ''));
        $unitId = $request->integer('unit_id') ?: null;
        $projectId = $request->integer('project_id') ?: null;
        [$dateFrom, $dateTo] = $this->resolveDateRange($request);
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';

        $query = $this->escalations->constrainForActor(ProjectTaskEscalation::query(), $actor)
            ->with([
                'project' => fn ($q) => $q
                    ->withProgressCounts()
                    ->with(['organizationalUnit:id,name', 'owner:id,name', 'lead:id,name']),
                'task:id,project_id,task_number,title,status,priority,due_date,assignee_user_id,updated_at',
                'task.assignee:id,name',
                'submitter:id,name',
            ])
            ->withCount([
                'questions as unanswered_questions_count' => fn (Builder $q) => $q->whereNull('answered_at'),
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

        $filename = 'operations-monitoring-'.now()->format('Y-m-d-His').".{$format}";

        return $format === 'xlsx'
            ? $exporter->streamXlsx($query, $filename)
            : $exporter->streamCsv($query, $filename);
    }

    public function bulkStore(Request $request, Project $project): RedirectResponse
    {
        $validated = $request->validate([
            'task_ids' => ['required', 'array', 'min:1', 'max:50'],
            'task_ids.*' => ['required', 'integer', 'exists:tasks,id'],
        ]);

        $result = $this->escalations->bulkSubmit($project, $validated['task_ids'], $request->user());

        $msg = "{$result['created']} task(s) shared to Operations Monitoring.";
        if ($result['skipped'] > 0) {
            $msg .= " ({$result['skipped']} already monitored.)";
        }

        return back()->with('success', $msg);
    }

    public function togglePin(Request $request, ProjectTaskEscalation $escalation): RedirectResponse
    {
        abort_unless($this->escalations->canReview($request->user(), $escalation), 403);

        $updated = $this->escalations->togglePin($escalation, $request->user());

        return back()->with('success', $updated->is_pinned ? 'Pinned to top of Operations watchlist.' : 'Removed from pinned watchlist.');
    }

    public function weeklySnapshot(Request $request, Project $project, ProjectWeeklySnapshotService $snapshots): JsonResponse
    {
        return response()->json($snapshots->forProject($project));
    }

    public function askQuestion(Request $request, ProjectTaskEscalation $escalation): RedirectResponse
    {
        abort_unless($this->escalations->canReview($request->user(), $escalation), 403);

        $validated = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'question_type' => ['nullable', 'string', Rule::in([
                ProjectMonitoringQuestion::TYPE_INFO_REQUEST,
                ProjectMonitoringQuestion::TYPE_SUPPORT_SUGGESTION,
            ])],
            'suggested_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $suggestedUserId = ! empty($validated['suggested_user_id']) ? (int) $validated['suggested_user_id'] : null;
        if ($suggestedUserId !== null && $escalation->project !== null) {
            $eligibleIds = $this->eligibleSupportCandidateIds($escalation->project);
            if (! in_array($suggestedUserId, $eligibleIds, true)) {
                throw ValidationException::withMessages([
                    'suggested_user_id' => 'Suggested teammate must belong to this project, its owning unit, or a participating organization.',
                ]);
            }
        }

        $this->escalations->askQuestion(
            escalation: $escalation,
            questionText: (string) $validated['question'],
            actor: $request->user(),
            questionType: (string) ($validated['question_type'] ?? ProjectMonitoringQuestion::TYPE_INFO_REQUEST),
            suggestedUserId: $suggestedUserId,
        );

        return back()->with('success', 'Sent to the Project Lead.');
    }

    public function answerQuestion(
        Request $request,
        ProjectTaskEscalation $escalation,
        ProjectMonitoringQuestion $question,
    ): RedirectResponse {
        abort_unless((int) $question->escalation_id === (int) $escalation->id, 404);
        abort_unless($this->escalations->canAnswer($request->user(), $escalation), 403);

        $validated = $request->validate([
            'answer' => ['required', 'string', 'max:4000'],
        ]);

        $this->escalations->answerQuestion($question, (string) $validated['answer'], $request->user());

        return back()->with('success', 'Answer submitted and locked. The Operations Manager has been notified.');
    }

    /**
     * @return list<int>
     */
    private function projectMemberIds(Project $project): array
    {
        return $project->members()->pluck('user_id')
            ->push($project->owner_user_id, $project->lead_user_id)
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Strict support-suggestion candidates matching the ERP's project eligibility rules:
     * project owner/lead/members plus people in the owning unit and participating organizations.
     *
     * @param  list<int>|null  $memberIds
     * @return list<int>
     */
    private function eligibleSupportCandidateIds(Project $project, ?array $memberIds = null): array
    {
        $memberIds ??= $this->projectMemberIds($project);

        return array_values(array_unique(array_merge(
            $memberIds,
            $this->projectAccess->eligibleMemberIds($project),
        )));
    }

    /** @return array{0: ?string, 1: ?string} */
    private function resolveDateRange(Request $request): array
    {
        $hasExplicitDates = $request->exists('date_from') || $request->exists('date_to');
        $today = CarbonImmutable::today();

        $rawFrom = $hasExplicitDates
            ? $request->query('date_from')
            : $today->startOfWeek()->toDateString();
        $rawTo = $hasExplicitDates
            ? $request->query('date_to')
            : $today->endOfWeek()->toDateString();

        return [
            is_string($rawFrom) && trim($rawFrom) !== '' ? trim($rawFrom) : null,
            is_string($rawTo) && trim($rawTo) !== '' ? trim($rawTo) : null,
        ];
    }
}
