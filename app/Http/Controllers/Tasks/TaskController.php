<?php

namespace App\Http\Controllers\Tasks;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Tasks\TaskRequest;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectOrganization;
use App\Models\Task;
use App\Models\TaskDeadlineChange;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use App\Services\StatusTransitions;
use App\Services\Tasks\TaskProgress;
use App\Services\Tasks\TaskService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TaskController extends AccessController
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly TaskProgress $progress,
        private readonly StatusTransitions $statuses,
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $projectAccess,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $search = Str::lower(trim((string) $request->query('search', '')));
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $projectId = $request->integer('project') ?: null;
        $mine = $request->boolean('mine');
        $deadline = trim((string) $request->query('deadline', '')); // overdue | soon
        $unitId = $request->integer('unit') ?: null;
        $awaiting = $request->boolean('awaiting'); // submitted tasks waiting for my review
        $open = $request->boolean('open'); // every task that is not closed (dashboard drill-down)
        $reviewStatus = (string) config('tasks.review.status', 'in_review');
        $labels = $this->statuses->labels('task');
        $closed = (array) config('tasks.statuses.closed');
        $today = now()->toDateString();

        $tasks = Task::query()
            ->visibleTo($actor)
            ->with([
                'project:id,project_number,name',
                'parentTask:id,task_number,title,parent_task_id',
                'parentTask.parentTask:id,task_number,title',
                'assignee:id,name',
                'owner:id,name',
            ])
            ->withCount([
                'checklistItems as checklist_total',
                'checklistItems as checklist_done' => fn (Builder $q) => $q->where('is_done', true),
                'subtasks as subtasks_total' => fn (Builder $q) => $q->where('status', '!=', config('tasks.statuses.cancelled')),
                'subtasks as subtasks_done' => fn (Builder $q) => $q->where('status', config('tasks.statuses.completed')),
            ])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(tasks.title) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(tasks.task_number) LIKE ?', ["%{$search}%"])))
            ->when($status !== '', fn (Builder $q) => $q->where('tasks.status', $status))
            ->when($priority !== '', fn (Builder $q) => $q->where('tasks.priority', $priority))
            ->when($projectId !== null, fn (Builder $q) => $q->where('tasks.project_id', $projectId))
            ->when($mine, fn (Builder $q) => $q->where('tasks.assignee_user_id', $actor->id))
            ->when($unitId !== null, fn (Builder $q) => $q->where('tasks.organizational_unit_id', $unitId))
            ->when($awaiting, fn (Builder $q) => $q->whereIn('tasks.status', [$reviewStatus, (string) config('tasks.review.reviewed', 'reviewed')])->where('tasks.reviewer_user_id', $actor->id))
            ->when($deadline === 'overdue', fn (Builder $q) => $q->whereNotIn('tasks.status', $closed)->where('tasks.due_date', '<', $today))
            ->when($deadline === 'soon', fn (Builder $q) => $q->whereNotIn('tasks.status', $closed)
                ->whereBetween('tasks.due_date', [$today, now()->addDays((int) config('tasks.due_soon_days', 3))->toDateString()]))
            ->when($open, fn (Builder $q) => $q->whereNotIn('tasks.status', $closed))
            ->orderByRaw('COALESCE((SELECT p.parent_task_id FROM tasks p WHERE p.id = tasks.parent_task_id), tasks.parent_task_id, tasks.id) DESC')
            ->orderByRaw('CASE WHEN tasks.parent_task_id IS NULL THEN 0 ELSE 1 END ASC')
            ->orderByRaw('CASE WHEN (SELECT p.parent_task_id FROM tasks p WHERE p.id = tasks.parent_task_id) IS NOT NULL THEN tasks.parent_task_id ELSE tasks.id END ASC')
            ->orderByRaw('CASE WHEN tasks.id = (CASE WHEN (SELECT p.parent_task_id FROM tasks p WHERE p.id = tasks.parent_task_id) IS NOT NULL THEN tasks.parent_task_id ELSE tasks.id END) THEN 0 ELSE 1 END ASC')
            ->orderBy('tasks.due_date', 'asc')
            ->orderBy('tasks.id', 'asc')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Task $t) => [
                'id' => $t->id,
                'task_number' => $t->task_number,
                'title' => $t->title,
                'project' => $t->project === null ? null : ['id' => $t->project->id, 'label' => "{$t->project->project_number} · {$t->project->name}"],
                'assignee' => $t->assignee?->name,
                'owner' => $t->owner?->name,
                'status' => $t->status,
                'status_label' => $labels[$t->status] ?? $t->status,
                'priority' => $t->priority,
                'due_date' => $t->due_date?->toDateString(),
                'overdue' => $t->isOverdue(),
                'due_soon' => $t->isDueSoon(),
                'parent_task_id' => $t->parent_task_id,
                'parent_task' => $t->parentTask === null ? null : [
                    'id' => $t->parentTask->id,
                    'task_number' => $t->parentTask->task_number,
                    'title' => $t->parentTask->title,
                ],
                'subtasks_total' => (int) $t->subtasks_total,
                'subtasks_done' => (int) $t->subtasks_done,
                'progress' => $this->progress->percent($t->status, (int) $t->checklist_done, (int) $t->checklist_total, (int) $t->subtasks_done, (int) $t->subtasks_total),
            ]);

        return Inertia::render('tasks/index', [
            'tasks' => $tasks,
            'filters' => ['search' => $search, 'status' => $status, 'priority' => $priority, 'project' => $projectId, 'mine' => $mine, 'deadline' => $deadline, 'unit' => $unitId, 'awaiting' => $awaiting, 'open' => $open],
            'units' => OrganizationalUnit::query()
                ->whereIn('id', Task::query()->visibleTo($actor)->select('tasks.organizational_unit_id'))
                ->orderBy('name')->get(['id', 'name'])->map(fn (OrganizationalUnit $u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'statuses' => $labels,
            'priorities' => (array) config('tasks.priorities'),
            'can' => ['create' => $actor->can('create', Task::class), 'workflow' => $actor->can('workflow.view')],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Task $task): Response
    {
        Gate::authorize('update', $task);

        return $this->form($request, $task);
    }

    public function store(TaskRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        $project = empty($data['project_id']) ? null : Project::query()->findOrFail($data['project_id']);

        // The project must be one the person can see at all (a hidden project looks like it does not exist).
        if ($project !== null) {
            abort_unless($this->projectAccess->allows($actor, 'projects.view', $project), 403);
        }

        $canAssign = $actor->can('tasks.assign');

        if (! $canAssign) {
            if (! empty($data['owner_user_id']) && (int) $data['owner_user_id'] !== (int) $actor->id) {
                abort(403);
            }

            if (! empty($data['assignee_user_id']) && (int) $data['assignee_user_id'] !== (int) $actor->id) {
                abort(403);
            }

            $data['owner_user_id'] = $actor->id;
            $data['assignee_user_id'] = $actor->id;

            if ($project === null) {
                $actorUnitId = $this->resolveActorUnitId($actor);

                if ($actorUnitId !== null) {
                    if (! empty($data['organizational_unit_id']) && (int) $data['organizational_unit_id'] !== $actorUnitId) {
                        abort(403);
                    }

                    $data['organizational_unit_id'] = $actorUnitId;
                }
            }
        }

        // A new task must land somewhere the creator may create tasks.
        $draft = new Task([
            'project_id' => $project?->id,
            'organizational_unit_id' => $project?->organizational_unit_id ?? ($data['organizational_unit_id'] ?? null),
            'assignee_user_id' => $data['assignee_user_id'] ?? $actor->id,
            'owner_user_id' => $data['owner_user_id'] ?? $actor->id,
        ]);
        abort_unless($this->resolver->allows($actor, 'tasks.create', $draft), 403);

        // Naming someone else as owner or assignee of the new task is assigning.
        if (
            (! empty($data['owner_user_id']) && (int) $data['owner_user_id'] !== (int) $actor->id)
            || (! empty($data['assignee_user_id']) && (int) $data['assignee_user_id'] !== (int) $actor->id)
        ) {
            abort_unless($this->resolver->allows($actor, 'tasks.assign', $draft), 403);
        }

        // A subtask changes how its parent can be completed, so the person must be able to edit the parent too.
        if (! empty($data['parent_task_id'])) {
            $parent = Task::query()->findOrFail($data['parent_task_id']);
            abort_unless($actor->can('update', $parent), 403);
        }

        try {
            $task = $this->tasks->create($data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('tasks.show', $task)->with('status', 'Task created.');
    }

    public function update(TaskRequest $request, Task $task): RedirectResponse
    {
        Gate::authorize('update', $task);

        $data = $request->validated();

        if ($this->touchesPeople($data, $task)) {
            Gate::authorize('assign', $task);
        }

        if (array_key_exists('parent_task_id', $data) && (int) $data['parent_task_id'] !== (int) $task->parent_task_id && ! empty($data['parent_task_id'])) {
            abort_unless($request->user()->can('update', Task::query()->findOrFail($data['parent_task_id'])), 403);
        }

        try {
            $this->tasks->update($task, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('tasks.show', $task)->with('status', 'Task saved.');
    }

    public function show(Request $request, Task $task): Response
    {
        $actor = $request->user();
        $labels = $this->statuses->labels('task');
        $locked = $task->project !== null && ($task->project->isArchived() || $task->project->isClosed());
        $editable = ! $locked && ! $task->isClosed();

        $task->load(['project:id,project_number,name,status,archived_at,visibility', 'parentTask:id,task_number,title', 'subtasks:id,parent_task_id,task_number,title,status,due_date,progress_weight', 'milestone:id,title', 'deliverable:id,title', 'organizationalUnit:id,name',
            'owner:id,name', 'assignee:id,name', 'reviewer:id,name', 'collaborators:id,name', 'checklistItems', 'attachments.uploader:id,name',
            'statusHistory.changedBy:id,name', 'comments.author:id,name', 'deadlineChanges.requester:id,name', 'deadlineChanges.decider:id,name',
            'recurringParent:id,task_number,title', 'recurringInstances:id,recurrence_parent_id,task_number,title,status,due_date']);

        $requirements = $this->statuses->requirementsFrom('task', (string) $task->status);
        $hasPending = $task->deadlineChanges->contains('status', TaskDeadlineChange::PENDING);

        return Inertia::render('tasks/show', [
            'task' => [
                'id' => $task->id,
                'task_number' => $task->task_number,
                'title' => $task->title,
                'description' => $task->description,
                'project' => $task->project === null ? null : ['id' => $task->project->id, 'label' => "{$task->project->project_number} · {$task->project->name}"],
                'parent_task' => $task->parentTask === null ? null : ['id' => $task->parentTask->id, 'label' => "{$task->parentTask->task_number} · {$task->parentTask->title}"],
                'subtasks' => $task->subtasks->map(fn (Task $subtask) => ['id' => $subtask->id, 'task_number' => $subtask->task_number, 'title' => $subtask->title, 'status' => $subtask->status, 'status_label' => $labels[$subtask->status] ?? $subtask->status, 'due_date' => $subtask->due_date?->toDateString()])->values(),
                'progress_weight' => (float) $task->progress_weight,
                'has_subtasks' => $task->subtasks->isNotEmpty(),
                'milestone' => $task->milestone?->title,
                'deliverable' => $task->deliverable?->title,
                'unit' => $task->organizationalUnit?->name,
                'owner' => $task->owner?->name,
                'assignee' => $task->assignee?->name,
                'reviewer' => $task->reviewer?->name,
                'collaborators' => $task->collaborators->pluck('name')->values()->all(),
                'estimated_hours' => $task->estimated_hours,
                'expected_output' => $task->expected_output,
                'priority' => $task->priority,
                'status' => $task->status,
                'status_label' => $labels[$task->status] ?? $task->status,
                'start_date' => $task->start_date?->toDateString(),
                'due_date' => $task->due_date?->toDateString(),
                'original_due_date' => $task->original_due_date?->toDateString(),
                'completed_at' => $task->completed_at?->toDateString(),
                'delay_days' => $task->delayDays(),
                'delay_days_original' => $task->delayDaysAgainstOriginal(),
                'delay_reason' => $task->delay_reason,
                'overdue' => $task->isOverdue(),
                'due_soon' => $task->isDueSoon(),
                'closed' => $task->isClosed(),
                'locked' => $locked,
                'is_recurring' => (bool) $task->is_recurring,
                'recurrence_pattern' => $task->recurrence_pattern,
                'recurrence_interval' => (int) ($task->recurrence_interval ?? 1),
                'recurrence_days_of_week' => $task->recurrence_days_of_week ?? [],
                'recurrence_ends_at' => $task->recurrence_ends_at?->toDateString(),
                'next_recurrence_date' => $task->next_recurrence_date?->toDateString(),
                'last_recurrence_at' => $task->last_recurrence_at?->toDateTimeString(),
                'recurring_parent' => $task->recurringParent === null ? null : ['id' => $task->recurringParent->id, 'task_number' => $task->recurringParent->task_number, 'title' => $task->recurringParent->title],
                'recurring_instances' => $task->recurringInstances->map(fn (Task $inst) => [
                    'id' => $inst->id,
                    'task_number' => $inst->task_number,
                    'title' => $inst->title,
                    'status' => $inst->status,
                    'status_label' => $labels[$inst->status] ?? $inst->status,
                    'due_date' => $inst->due_date?->toDateString(),
                ])->values(),
            ],
            'progress' => $this->progress->for($task),
            // Review and approval are only offered to people who may take them (the service enforces it too).
            'next_statuses' => $locked ? [] : $this->statuses->allowedFrom('task', $task->status)
                ->map(function ($s) use ($task, $actor, $requirements): array {
                    $rule = $requirements[$s->key] ?? ['required_fields' => [], 'required_permission' => null];

                    return [
                        'key' => $s->key,
                        'label' => $s->label,
                        'decision' => $this->tasks->decisionKind($task, $s->key),
                        'allowed' => $this->tasks->mayDecide($task, $actor, $s->key),
                        'needs_reviewer' => in_array('reviewer_user_id', $rule['required_fields'], true) && $task->reviewer_user_id === null,
                    ];
                })
                ->filter(fn (array $s) => $s['allowed'])
                ->values()
                ->all(),
            'reason_required' => [
                ...(array) config('tasks.statuses.reason_required'),
                ...(in_array($task->status, [config('tasks.review.status'), config('tasks.review.reviewed')], true) ? (array) config('tasks.review.return') : []),
                ...($task->isClosed() && config('tasks.reopen_requires_reason', true) ? $this->statuses->allowedFrom('task', $task->status)->pluck('key')->all() : []),
            ],
            'delay_reason_status' => [config('tasks.review.status'), config('tasks.statuses.completed')],
            'comments' => $task->comments->map(fn ($c) => ['id' => $c->id, 'body' => $c->body, 'by' => $c->author?->name, 'at' => $c->created_at?->toDateTimeString()])->values(),
            'deadline_changes' => $task->deadlineChanges->map(fn ($c) => [
                'id' => $c->id,
                'from' => $c->from_date?->toDateString(),
                'to' => $c->to_date?->toDateString(),
                'reason' => $c->reason,
                'status' => $c->status,
                'requested_by' => $c->requester?->name,
                'decided_by' => $c->decider?->name,
                'decided_at' => $c->decided_at?->toDateTimeString(),
                'note' => $c->decision_note,
                'at' => $c->created_at?->toDateTimeString(),
            ])->values(),
            'checklist' => $task->checklistItems->map(fn ($i) => ['id' => $i->id, 'title' => $i->title, 'is_done' => $i->is_done])->values(),
            'attachments' => $task->attachments->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'original_name' => $a->original_name,
                'size' => $a->size,
                'uploaded_by' => $a->uploader?->name,
            ])->values(),
            'attachment_rules' => [
                'max_kb' => (int) config('tasks.attachments.max_kb'),
                'mimes' => (array) config('tasks.attachments.mimes'),
            ],
            'dependencies' => $this->dependencies($actor, $task, $labels),
            'dependency_options' => Gate::allows('update', $task) && $editable
                ? Task::query()->visibleTo($actor)->whereKeyNot($task->id)->orderBy('title')->limit(300)->get(['id', 'task_number', 'title'])
                    ->map(fn (Task $t) => ['id' => $t->id, 'label' => "{$t->task_number} · {$t->title}"])->all()
                : [],
            'history' => $task->statusHistory->map(fn ($h) => [
                'id' => $h->id,
                'from' => $h->from_status === null ? null : ($labels[$h->from_status] ?? $h->from_status),
                'to' => $labels[$h->to_status] ?? $h->to_status,
                'reason' => $h->reason,
                'decision' => $h->decision,
                'by' => $h->changedBy?->name,
                'at' => $h->created_at?->toDateTimeString(),
            ])->values(),
            'related_tickets' => $this->relatedTickets($actor, $task->id),
            'can' => [
                'update' => $editable && Gate::allows('update', $task),
                'changeStatus' => ! $locked && Gate::allows('changeStatus', $task),
                'tick' => ! $locked && Gate::allows('changeStatus', $task),
                'comment' => ! $locked,
                'requestDeadline' => $editable && ! $hasPending && Gate::allows('changeStatus', $task),
                'decideDeadline' => $editable && Gate::allows('update', $task),
                'createTicket' => $actor->can('tickets.create'),
                'addSubtask' => $editable && $actor->can('update', $task) && $this->resolver->allows($actor, 'tasks.create', new Task(['project_id' => $task->project_id, 'organizational_unit_id' => $task->organizational_unit_id, 'owner_user_id' => $actor->id])),
            ],
        ]);
    }

    public function changeStatus(Request $request, Task $task): RedirectResponse
    {
        Gate::authorize('changeStatus', $task);

        $data = $request->validate([
            'status' => ['required', 'string', 'max:50'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->tasks->changeStatus($task, $data['status'], $data['reason'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        $labels = $this->statuses->labels('task');
        $label = $labels[$data['status']] ?? $data['status'];

        return back()->with('status', "Task status updated to \"{$label}\".");
    }

    /**
     * True when the submitted owner or assignee differs from what the task has now.
     *
     * @param  array<string, mixed>  $data
     */
    private function touchesPeople(array $data, Task $task): bool
    {
        return (array_key_exists('owner_user_id', $data) && (int) $data['owner_user_id'] !== (int) $task->owner_user_id)
            || (array_key_exists('assignee_user_id', $data) && (int) $data['assignee_user_id'] !== (int) $task->assignee_user_id);
    }

    private function form(Request $request, ?Task $task): Response
    {
        $actor = $request->user();
        $creating = $task === null;
        $canAssign = $creating ? $actor->can('tasks.assign') : Gate::allows('assign', $task);
        $actorUnitId = $creating && ! $canAssign ? $this->resolveActorUnitId($actor) : null;

        $existingTaskUserIds = $task === null ? [] : array_filter([$task->owner_user_id, $task->assignee_user_id, $task->reviewer_user_id]);
        $users = fn () => User::query()->activeWithAnyPermission(['tasks.view', 'tasks.create', 'tasks.update', 'tasks.review', 'tasks.approve'], $existingTaskUserIds)->with('employeeProfile:id,user_id,full_name')->orderBy('name')->limit(500)->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->employeeProfile?->full_name ?? $u->name])->all();

        $projects = [];
        $units = [];
        $milestones = [];
        $deliverables = [];

        if ($creating) {
            $reach = $this->resolver->reach($actor, 'tasks.create');

            // Open projects the person can see and may create tasks in, with the people who can be assigned.
            $projects = Project::query()->visibleTo($actor)->whereNull('archived_at')
                ->whereNotIn('status', (array) config('projects.statuses.closed'))
                ->with(['members:id,project_id,user_id', 'milestones:id,project_id,title', 'deliverables:id,project_id,title'])
                ->orderBy('name')->limit(200)->get()
                ->filter(fn (Project $p) => $reach->covers(new Task(['project_id' => $p->id, 'organizational_unit_id' => $p->organizational_unit_id, 'owner_user_id' => $actor->id])))
                ->map(fn (Project $p) => [
                    'id' => $p->id,
                    'label' => "{$p->project_number} · {$p->name}",
                    'start_date' => $p->start_date?->toDateString(),
                    'planned_end_date' => $p->planned_end_date?->toDateString(),
                    'people' => $this->projectPeople($p),
                    'milestones' => $p->milestones->map(fn ($m) => ['id' => $m->id, 'title' => $m->title])->all(),
                    'deliverables' => $p->deliverables->map(fn ($d) => ['id' => $d->id, 'title' => $d->title])->all(),
                    'tasks' => $p->tasks()->whereNotIn('status', (array) config('tasks.statuses.closed'))->orderBy('title')->limit(300)->get(['id', 'task_number', 'title'])->map(fn (Task $parent) => ['id' => $parent->id, 'label' => "{$parent->task_number} · {$parent->title}"])->all(),
                ])->values()->all();

            $units = $canAssign
                ? OrganizationalUnit::query()->operating()->orderBy('name')->get(['id', 'name'])
                    ->filter(fn (OrganizationalUnit $u) => $reach->covers(new Task(['organizational_unit_id' => $u->id, 'assignee_user_id' => $actor->id, 'owner_user_id' => $actor->id])))
                    ->map(fn (OrganizationalUnit $u) => ['id' => $u->id, 'name' => $u->name])->values()->all()
                : ($actorUnitId !== null
                    ? OrganizationalUnit::query()->whereKey($actorUnitId)->get(['id', 'name'])
                        ->map(fn (OrganizationalUnit $u) => ['id' => $u->id, 'name' => $u->name])->values()->all()
                    : []);
        } elseif ($task->project !== null) {
            $milestones = $task->project->milestones()->get(['id', 'title'])->map(fn ($m) => ['id' => $m->id, 'title' => $m->title])->all();
            $deliverables = $task->project->deliverables()->get(['id', 'title'])->map(fn ($d) => ['id' => $d->id, 'title' => $d->title])->all();
        }

        $allUsers = $users();
        $people = $creating || $task->project === null ? null : $this->projectPeople($task->project);

        return Inertia::render('tasks/form', [
            'task' => $creating ? null : [
                'id' => $task->id,
                'task_number' => $task->task_number,
                'title' => $task->title,
                'description' => $task->description,
                'project_label' => $task->project === null ? null : "{$task->project->project_number} · {$task->project->name}",
                'project_start_date' => $task->project?->start_date?->toDateString(),
                'project_planned_end_date' => $task->project?->planned_end_date?->toDateString(),
                'milestone_id' => $task->milestone_id,
                'deliverable_id' => $task->deliverable_id,
                'parent_task_id' => $task->parent_task_id,
                'owner_user_id' => $task->owner_user_id,
                'assignee_user_id' => $task->assignee_user_id,
                'reviewer_user_id' => $task->reviewer_user_id,
                'collaborator_ids' => $task->collaborators()->pluck('users.id')->all(),
                'estimated_hours' => $task->estimated_hours,
                'progress_weight' => (float) $task->progress_weight,
                'expected_output' => $task->expected_output,
                'priority' => $task->priority,
                'start_date' => $task->start_date?->toDateString(),
                'due_date' => $task->due_date?->toDateString(),
                'is_recurring' => (bool) $task->is_recurring,
                'recurrence_pattern' => $task->recurrence_pattern,
                'recurrence_interval' => (int) ($task->recurrence_interval ?? 1),
                'recurrence_days_of_week' => $task->recurrence_days_of_week ?? [],
                'recurrence_ends_at' => $task->recurrence_ends_at?->toDateString(),
            ],
            'recurrence_patterns' => [
                'daily' => 'Daily',
                'weekly' => 'Weekly',
                'biweekly' => 'Bi-weekly',
                'monthly' => 'Monthly',
                'quarterly' => 'Quarterly',
                'yearly' => 'Yearly',
            ],
            'projects' => $projects,
            'units' => $units,
            'users' => $allUsers,
            'editable_people' => $people,
            'milestones' => $milestones,
            'deliverables' => $deliverables,
            // Possible parents: open tasks of the same project, never the task itself or anything below it.
            'parent_tasks' => $creating || $task->project_id === null ? [] : $task->project->tasks()->whereNotIn('id', $this->descendantIds($task))->whereNotIn('status', (array) config('tasks.statuses.closed'))->orderBy('title')->limit(300)->get(['id', 'task_number', 'title'])->map(fn (Task $parent) => ['id' => $parent->id, 'label' => "{$parent->task_number} · {$parent->title}"])->all(),
            'priorities' => (array) config('tasks.priorities'),
            'can' => ['assign' => $canAssign],
            'defaults' => [
                'owner_user_id' => $actor->id,
                'assignee_user_id' => $canAssign ? null : $actor->id,
                'organizational_unit_id' => $actorUnitId,
                'project_id' => $request->integer('project') ?: null,
                'parent_task_id' => $request->integer('parent') ?: null,
            ],
        ]);
    }

    private function resolveActorUnitId(User $actor): ?int
    {
        $profile = $actor->employeeProfile()->first(['id', 'organizational_unit_id']);

        if ($profile?->organizational_unit_id !== null) {
            return (int) $profile->organizational_unit_id;
        }

        $membershipUnitId = $profile?->memberships()
            ->whereNull('ended_at')
            ->orderByDesc('is_primary')
            ->value('organizational_unit_id');

        return $membershipUnitId !== null ? (int) $membershipUnitId : null;
    }

    /**
     * People who can be given work in the project: owner, lead, members and people of participating
     * organizations (not observers). Same rule the service enforces.
     *
     * @return list<int>
     */
    private function projectPeople(Project $project): array
    {
        $participating = $project->participatingOrganizations()
            ->where('role', '!=', ProjectOrganization::OBSERVER)
            ->pluck('organizational_unit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return collect($this->projectAccess->userIdsInUnits($participating))
            ->merge([$project->owner_user_id, $project->lead_user_id])
            ->merge($project->members()->pluck('user_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<int> ids of every task below the given one, including the task itself */
    private function descendantIds(Task $task): array
    {
        $all = [$task->id];
        $frontier = [$task->id];

        while ($frontier !== []) {
            $frontier = Task::query()->whereIn('parent_task_id', $frontier)->pluck('id')->all();
            $all = [...$all, ...$frontier];
        }

        return $all;
    }

    /**
     * Both directions of the dependency list. A task the viewer cannot see is shown as "restricted".
     *
     * @param  array<string, string>  $labels
     * @return array{depends_on: list<array<string, mixed>>, required_by: list<array<string, mixed>>}
     */
    private function dependencies(User $actor, Task $task, array $labels): array
    {
        $upstream = $task->dependencies()->with('dependsOn')->get();
        $downstream = $task->dependents()->with('task')->get();

        $ids = $upstream->pluck('depends_on_task_id')->merge($downstream->pluck('task_id'))->unique()->all();
        $visible = $ids === [] ? [] : Task::query()->visibleTo($actor)->whereIn('tasks.id', $ids)->pluck('tasks.id')->map(fn ($id) => (int) $id)->all();

        $closedStatuses = (array) config('tasks.statuses.closed', ['completed', 'cancelled']);
        $describe = fn (?Task $other, ?int $dependencyId) => in_array((int) $other?->id, $visible, true)
            ? [
                'id' => $dependencyId,
                'task_id' => $other->id,
                'task_number' => $other->task_number,
                'title' => $other->title,
                'status' => $other->status,
                'status_label' => $labels[$other->status] ?? $other->status,
                'is_completed' => in_array($other->status, $closedStatuses, true),
                'due_date' => $other->due_date?->toDateString(),
                'restricted' => false,
            ]
            : [
                'id' => $dependencyId,
                'task_id' => null,
                'task_number' => null,
                'title' => null,
                'status' => null,
                'status_label' => null,
                'is_completed' => false,
                'due_date' => null,
                'restricted' => true,
            ];

        return [
            'depends_on' => $upstream->map(fn ($d) => $describe($d->dependsOn, $d->id))->values()->all(),
            'required_by' => $downstream->map(fn ($d) => $describe($d->task, null))->values()->all(),
        ];
    }

    /**
     * @return list<array{id: int, ticket_number: string, title: string, status: string, status_label: string, type: ?string, kind: ?string}>
     */
    private function relatedTickets(User $actor, int $taskId): array
    {
        if (! $actor->can('tickets.view')) {
            return [];
        }

        $labels = $this->statuses->labels('ticket');

        return Ticket::query()
            ->visibleTo($actor)
            ->where('task_id', $taskId)
            ->with('type:id,name,kind')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (Ticket $t) => [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'title' => $t->title,
                'status' => $t->status,
                'status_label' => $labels[$t->status] ?? $t->status,
                'type' => $t->type?->name,
                'kind' => $t->type?->kind,
            ])->all();
    }
}
