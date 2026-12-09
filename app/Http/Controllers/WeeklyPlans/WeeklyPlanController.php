<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\WeeklyPlans\PullWeeklyPlanTasksRequest;
use App\Http\Requests\WeeklyPlans\WeeklyPlanRequest;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Services\Dashboard\DashboardQueries;
use App\Services\StatusTransitions;
use App\Services\WeeklyPlans\WeeklyPlanMetrics;
use App\Services\WeeklyPlans\WeeklyPlanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class WeeklyPlanController extends AccessController
{
    public function __construct(
        private readonly WeeklyPlanService $plans,
        private readonly WeeklyPlanMetrics $metrics,
        private readonly StatusTransitions $statuses,
        private readonly AccessResolver $resolver,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $search = Str::lower(trim((string) $request->query('search', '')));
        $status = trim((string) $request->query('status', ''));
        $projectId = $request->integer('project') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $mine = $request->boolean('mine');
        $pastDue = $request->boolean('past_due');
        $week = $request->query('week') === 'current'; // plans running this week (dashboard drill-down)
        $labels = $this->statuses->labels('weekly_plan');

        $plans = WeeklyPlan::query()
            ->visibleTo($actor)
            ->with(['organizationalUnit:id,name', 'project:id,project_number,name', 'owner:id,name', 'reviewer:id,name'])
            ->withCount('commitments')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(weekly_plans.title) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(weekly_plans.plan_number) LIKE ?', ["%{$search}%"])))
            ->when($status !== '', fn (Builder $q) => $q->where('weekly_plans.status', $status))
            ->when($projectId !== null, fn (Builder $q) => $q->where('weekly_plans.project_id', $projectId))
            ->when($unitId !== null, fn (Builder $q) => $q->where('weekly_plans.organizational_unit_id', $unitId))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('weekly_plans.owner_user_id', $actor->id)
                ->orWhere('weekly_plans.reviewer_user_id', $actor->id)))
            ->when($pastDue, fn (Builder $q) => $q->where('weekly_plans.status', 'active')
                ->whereDate('weekly_plans.period_end', '<', now()->toDateString()))
            ->when($week, fn (Builder $q) => app(DashboardQueries::class)->constrainCurrentWeek($q))
            ->orderByDesc('weekly_plans.period_start')
            ->orderByDesc('weekly_plans.id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (WeeklyPlan $p) => [
                'id' => $p->id,
                'plan_number' => $p->plan_number,
                'title' => $p->title,
                'period_start' => $p->period_start?->toDateString(),
                'period_end' => $p->period_end?->toDateString(),
                'unit' => $p->organizationalUnit?->name,
                'project' => $p->project === null ? null : ['id' => $p->project->id, 'label' => "{$p->project->project_number} · {$p->project->name}"],
                'owner' => $p->owner?->name,
                'reviewer' => $p->reviewer?->name,
                'status' => $p->status,
                'status_label' => $labels[$p->status] ?? $p->status,
                'commitments_count' => $p->commitments_count,
                'past_due' => $p->isPastDueForClose(),
            ]);

        return Inertia::render('weekly-plans/index', [
            'plans' => $plans,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'project' => $projectId,
                'unit' => $unitId,
                'mine' => $mine,
                'past_due' => $pastDue,
                'week' => $week,
            ],
            'statuses' => $labels,
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'can' => ['create' => $actor->can('create', WeeklyPlan::class)],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, WeeklyPlan $weeklyPlan): Response
    {
        Gate::authorize('update', $weeklyPlan);

        return $this->form($request, $weeklyPlan);
    }

    public function store(WeeklyPlanRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        $draft = new WeeklyPlan([
            'organizational_unit_id' => $data['organizational_unit_id'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'owner_user_id' => $data['owner_user_id'] ?? $actor->id,
        ]);
        abort_unless($this->resolver->allows($actor, 'weekly_plans.create', $draft), 403);

        try {
            $plan = $this->plans->create($data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('weekly-plans.show', $plan)->with('status', 'Weekly plan created.');
    }

    public function update(WeeklyPlanRequest $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        try {
            $this->plans->update($weeklyPlan, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('weekly-plans.show', $weeklyPlan)->with('status', 'Weekly plan saved.');
    }

    public function show(Request $request, WeeklyPlan $weeklyPlan): Response
    {
        $actor = $request->user();
        $labels = $this->statuses->labels('weekly_plan');

        $weeklyPlan->load([
            'organizationalUnit:id,name',
            'project:id,project_number,name',
            'owner:id,name',
            'reviewer:id,name',
            'commitments.assignee:id,name',
            'commitments.responsibleEmployees:id,name',
            'commitments.dependencies.dependsOn:id,title,status',
            'commitments.task:id,task_number,title,status',
            'commitments.deliverable:id,title',
            'commitments.meeting:id,meeting_number,title',
            'commitments.carriedTo:id,weekly_plan_id',
            'commitments.carriedTo.plan:id,plan_number',
            'commitments.evidence.uploader:id,name',
            'commitments.reviewer:id,name',
            'statusHistory.changedBy:id,name',
        ]);

        $latestDecisionEntry = $weeklyPlan->statusHistory
            ->filter(fn ($h): bool => $h->to_status === 'active'
                || ($h->from_status === 'pending_approval' && $h->to_status === 'draft')
                || $h->to_status === 'cancelled')
            ->sortByDesc('id')
            ->first();

        $latestDecision = $latestDecisionEntry === null ? null : [
            'action' => match ($latestDecisionEntry->to_status) {
                'active' => 'approved',
                'cancelled' => 'cancelled',
                default => 'returned',
            },
            'by' => $latestDecisionEntry->changedBy?->name,
            'at' => $latestDecisionEntry->created_at?->toDateTimeString(),
            'reason' => $latestDecisionEntry->reason,
        ];

        $metrics = $this->metrics->for($weeklyPlan);
        $assigneeNames = User::query()
            ->whereIn('id', collect($metrics['assignee_load'])->pluck('assignee_user_id')->filter()->all())
            ->pluck('name', 'id');

        $tasksTree = $this->buildTasksTree($actor, $weeklyPlan->project_id, $weeklyPlan->organizational_unit_id, $weeklyPlan->isEmployeePlan());

        $pullTasks = Task::query()
            ->visibleTo($actor)
            ->whereNotIn('status', (array) config('tasks.statuses.closed', []))
            ->when($weeklyPlan->isEmployeePlan(), fn ($q) => $q->where('assignee_user_id', $weeklyPlan->owner_user_id))
            ->when(! $weeklyPlan->isEmployeePlan() && $weeklyPlan->project_id, fn ($q) => $q->where('project_id', $weeklyPlan->project_id))
            ->when(! $weeklyPlan->isEmployeePlan() && ! $weeklyPlan->project_id && $weeklyPlan->organizational_unit_id, fn ($q) => $q->where('organizational_unit_id', $weeklyPlan->organizational_unit_id))
            ->whereNotIn('id', $weeklyPlan->commitments->pluck('task_id')->filter()->all())
            ->orderBy('due_date')
            ->limit(50)
            ->get(['id', 'task_number', 'title', 'due_date', 'estimated_hours'])
            ->map(fn (Task $t) => [
                'id' => $t->id,
                'label' => "{$t->task_number} · {$t->title}",
                'due_date' => $t->due_date?->toDateString(),
                'estimated_hours' => $t->estimated_hours,
            ])->all();

        $pullDeliverables = $weeklyPlan->project_id
            ? ProjectDeliverable::query()
                ->where('project_id', $weeklyPlan->project_id)
                ->where('status', '!=', ProjectDeliverable::ACCEPTED)
                ->whereNotIn('id', $weeklyPlan->commitments->pluck('project_deliverable_id')->filter()->all())
                ->orderBy('title')
                ->limit(50)
                ->get(['id', 'title', 'due_date'])
                ->map(fn (ProjectDeliverable $d) => [
                    'id' => $d->id,
                    'label' => $d->title,
                    'due_date' => $d->due_date?->toDateString(),
                ])->all()
            : [];

        $pullActionItems = MeetingActionItem::query()
            ->where('status', 'open')
            ->when($weeklyPlan->isEmployeePlan(), fn ($q) => $q->where('owner_user_id', $weeklyPlan->owner_user_id))
            ->when(! $weeklyPlan->isEmployeePlan(), function ($q) use ($weeklyPlan): void {
                $q->whereHas('meeting', function ($w) use ($weeklyPlan): void {
                    $w->when($weeklyPlan->project_id, fn ($m) => $m->where('project_id', $weeklyPlan->project_id))
                        ->when(! $weeklyPlan->project_id && $weeklyPlan->organizational_unit_id, fn ($m) => $m->where('organizational_unit_id', $weeklyPlan->organizational_unit_id));
                });
            })
            ->with('meeting:id,meeting_number,title')
            ->orderBy('due_date')
            ->limit(50)
            ->get()
            ->map(fn (MeetingActionItem $i) => [
                'id' => $i->id,
                'label' => ($i->meeting?->meeting_number ? $i->meeting->meeting_number.' · ' : '').$i->title,
                'due_date' => $i->due_date?->toDateString(),
            ])->all();

        return Inertia::render('weekly-plans/show', [
            'plan' => [
                'id' => $weeklyPlan->id,
                'plan_number' => $weeklyPlan->plan_number,
                'plan_scope' => $weeklyPlan->plan_scope,
                'title' => $weeklyPlan->title,
                'notes' => $weeklyPlan->notes,
                'expected_weekly_deliverables' => $weeklyPlan->expected_weekly_deliverables,
                'period_start' => $weeklyPlan->period_start?->toDateString(),
                'period_end' => $weeklyPlan->period_end?->toDateString(),
                'include_saturday' => (bool) $weeklyPlan->include_saturday,
                'unit' => $weeklyPlan->organizationalUnit?->name,
                'project' => $weeklyPlan->project === null ? null : [
                    'id' => $weeklyPlan->project->id,
                    'label' => "{$weeklyPlan->project->project_number} · {$weeklyPlan->project->name}",
                ],
                'owner' => $weeklyPlan->owner?->name,
                'reviewer' => $weeklyPlan->reviewer?->name,
                'latest_decision' => $latestDecision,
                'capacity_hours_per_assignee' => $weeklyPlan->capacity_hours_per_assignee,
                'status' => $weeklyPlan->status,
                'status_label' => $labels[$weeklyPlan->status] ?? $weeklyPlan->status,
                'closed_at' => $weeklyPlan->closed_at?->toDateTimeString(),
                'past_due' => $weeklyPlan->isPastDueForClose(),
            ],
            'metrics' => [
                ...$metrics,
                'assignee_load' => collect($metrics['assignee_load'])->map(fn (array $row) => [
                    ...$row,
                    'name' => $row['assignee_user_id'] === null
                        ? 'Unassigned'
                        : ($assigneeNames[$row['assignee_user_id']] ?? 'User #'.$row['assignee_user_id']),
                ])->values()->all(),
            ],
            'commitments' => $weeklyPlan->commitments->map(fn (WeeklyCommitment $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'description' => $c->description,
                'expected_output' => $c->expected_output,
                'actual_output' => $c->actual_output,
                'actual_completed_date' => $c->actual_completed_date?->toDateString(),
                'assignee' => $c->assignee?->name,
                'assignee_user_id' => $c->assignee_user_id,
                'responsible_employees' => $c->responsibleEmployees->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->values()->all(),
                'priority' => $c->priority,
                'due_date' => $c->due_date?->toDateString(),
                'source' => $c->source ?? 'manual',
                'planned_start_date' => $c->planned_start_date?->toDateString(),
                'planned_end_date' => $c->planned_end_date?->toDateString(),
                'part_number' => $c->part_number,
                'part_label' => $c->part_label,
                'estimated_hours' => $c->estimated_hours,
                'progress_percent' => $c->progress_percent,
                'check_in_notes' => $c->check_in_notes,
                'checked_in_at' => $c->checked_in_at?->toDateTimeString(),
                'task' => $c->task === null ? null : [
                    'id' => $c->task->id,
                    'label' => "{$c->task->task_number} · {$c->task->title}",
                    'closed' => $c->task->isClosed(),
                ],
                'deliverable' => $c->deliverable?->title,
                'meeting' => $c->meeting === null ? null : [
                    'id' => $c->meeting->id,
                    'label' => "{$c->meeting->meeting_number} · {$c->meeting->title}",
                ],
                'requires_evidence' => $c->requires_evidence,
                'status' => $c->status,
                'submission_notes' => $c->submission_notes,
                'submitted_at' => $c->submitted_at?->toDateTimeString(),
                'review_notes' => $c->review_notes,
                'reviewed_at' => $c->reviewed_at?->toDateTimeString(),
                'reviewed_by' => $c->reviewer?->name,
                'variance_reason' => $c->variance_reason,
                'dependencies' => $c->dependencies->map(fn ($dependency): array => [
                    'id' => $dependency->id,
                    'commitment_id' => $dependency->dependsOn?->id,
                    'title' => $dependency->dependsOn?->title,
                    'status' => $dependency->dependsOn?->status,
                ])->values()->all(),
                'amendment_note' => $c->amendment_note,
                'carried_from_commitment_id' => $c->carried_from_commitment_id,
                'carried_to' => $c->carriedTo === null ? null : [
                    'commitment_id' => $c->carriedTo->id,
                    'plan_id' => $c->carriedTo->weekly_plan_id,
                    'plan_number' => $c->carriedTo->plan?->plan_number,
                ],
                'task_blocks_approve' => $c->linkedTaskBlocksApprove(),
                'task_ready_to_submit' => $c->linkedTaskIsClosed() && ! $c->isTerminal() && $c->status !== 'submitted',
                'overdue' => $c->isOverdue(),
                'terminal' => $c->isTerminal(),
                'evidence' => $c->evidence->map(fn ($e) => [
                    'id' => $e->id,
                    'title' => $e->title,
                    'original_name' => $e->original_name,
                    'size' => $e->size,
                    'uploaded_by' => $e->uploader?->name,
                ])->values()->all(),
            ])->values()->all(),
            'pull_options' => [
                'tasks' => $pullTasks,
                'tasks_tree' => $tasksTree,
                'deliverables' => $pullDeliverables,
                'action_items' => $pullActionItems,
            ],
            'history' => $weeklyPlan->statusHistory->map(fn ($h) => [
                'id' => $h->id,
                'from' => $h->from_status === null ? null : ($labels[$h->from_status] ?? $h->from_status),
                'to' => $labels[$h->to_status] ?? $h->to_status,
                'reason' => $h->reason,
                'by' => $h->changedBy?->name,
                'at' => $h->created_at?->toDateTimeString(),
            ])->values()->all(),
            'evidence_rules' => [
                'max_kb' => (int) config('weekly_plans.evidence.max_kb'),
                'mimes' => (array) config('weekly_plans.evidence.mimes'),
                'require_submission_notes' => (bool) config('weekly_plans.evidence.require_submission_notes'),
                'require_evidence_acknowledged_on_approve' => (bool) config('weekly_plans.evidence.require_evidence_acknowledged_on_approve'),
            ],
            'features' => [
                'check_in' => (bool) config('weekly_plans.check_in'),
                'mid_week_amendments' => (bool) config('weekly_plans.mid_week_amendments'),
            ],
            'can' => [
                'update' => Gate::allows('update', $weeklyPlan),
                'amendCommitments' => Gate::allows('amendCommitments', $weeklyPlan),
                'submitPlan' => $weeklyPlan->status === 'draft' && Gate::allows('update', $weeklyPlan),
                'approvePlan' => $weeklyPlan->status === 'pending_approval' && Gate::allows('approvePlan', $weeklyPlan),
                'returnPlan' => $weeklyPlan->status === 'pending_approval' && Gate::allows('approvePlan', $weeklyPlan),
                'close' => Gate::allows('close', $weeklyPlan),
                'cancel' => Gate::allows('cancel', $weeklyPlan),
                'submitCommitment' => Gate::allows('submitCommitment', $weeklyPlan),
                'reviewCommitment' => Gate::allows('reviewCommitment', $weeklyPlan),
                'manageEvidence' => Gate::allows('manageEvidence', $weeklyPlan),
                'manageDependencies' => Gate::allows('manageDependencies', $weeklyPlan),
            ],
        ]);
    }

    public function pull(Request $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('amendCommitments', $weeklyPlan);

        $data = $request->validate([
            'due_date' => ['nullable', 'date'],
            'tasks' => ['nullable', 'array'],
            'tasks.*.task_id' => ['required_with:tasks', 'integer', 'exists:tasks,id'],
            'tasks.*.parts' => ['nullable', 'array'],
            'tasks.*.parts.*.start' => ['nullable', 'date'],
            'tasks.*.parts.*.end' => ['nullable', 'date'],
            'tasks.*.parts.*.label' => ['nullable', 'string', 'max:255'],
            'tasks.*.parts.*.hours' => ['nullable', 'numeric', 'min:0', 'max:168'],
            'tasks.*.parts.*.expected_output' => ['nullable', 'string', 'max:5000'],
            'tasks.*.parts.*.part_number' => ['nullable', 'integer', 'min:1'],
            'task_ids' => ['nullable', 'array'],
            'task_ids.*' => ['integer', 'exists:tasks,id'],
            'deliverable_ids' => ['nullable', 'array'],
            'deliverable_ids.*' => ['integer', 'exists:project_deliverables,id'],
            'action_item_ids' => ['nullable', 'array'],
            'action_item_ids.*' => ['integer', 'exists:meeting_action_items,id'],
        ]);

        try {
            $created = $this->plans->pullCommitments($weeklyPlan, $data, $request->user(), $data['due_date'] ?? null);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', count($created) === 0
            ? 'Nothing new to pull.'
            : count($created).' commitment(s) pulled in.');
    }

    public function pullTasks(PullWeeklyPlanTasksRequest $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('amendCommitments', $weeklyPlan);

        try {
            $created = $this->plans->pullCommitments($weeklyPlan, [
                'tasks' => $request->validated('tasks'),
            ], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', count($created) === 0
            ? 'Nothing new to pull.'
            : count($created).' task part(s) pulled into plan.');
    }

    public function submit(Request $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('update', $weeklyPlan);

        try {
            $this->plans->submitForApproval($weeklyPlan, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Plan submitted for approval.');
    }

    public function approve(Request $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('approvePlan', $weeklyPlan);

        try {
            $this->plans->approvePlan($weeklyPlan, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Plan approved and now active.');
    }

    public function returnPlan(Request $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('approvePlan', $weeklyPlan);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);

        try {
            $this->plans->returnPlan($weeklyPlan, $data['reason'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Plan returned to draft.');
    }

    public function cancel(Request $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('cancel', $weeklyPlan);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        try {
            $this->plans->cancelPlan($weeklyPlan, $data['reason'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Plan cancelled.');
    }

    public function close(Request $request, WeeklyPlan $weeklyPlan): RedirectResponse
    {
        Gate::authorize('close', $weeklyPlan);
        $data = $request->validate([
            'carry_forward' => ['nullable', 'boolean'],
            'variance_reasons' => ['nullable', 'array'],
            'variance_reasons.*' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->plans->close($weeklyPlan, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Weekly plan closed.');
    }

    private function form(Request $request, ?WeeklyPlan $plan): Response
    {
        $actor = $request->user();
        $prefillProject = $request->integer('project') ?: null;
        $prefillUnit = $request->integer('unit') ?: null;

        if ($plan !== null) {
            $plan->load(['commitments.responsibleEmployees', 'commitments.task:id,task_number,title']);
        }

        $projects = Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name', 'organizational_unit_id']);
        $projectIds = $projects->pluck('id')->all();

        $canPlanProject = ($actor->can('planProject', [WeeklyPlan::class, $plan]) && $projects->isNotEmpty())
            || ($plan !== null && ($plan->plan_scope === 'project' || $plan->project_id !== null));
        $canPlanDepartment = $actor->can('planDepartment', [WeeklyPlan::class, $plan]);

        $defaultManagerId = $this->plans->resolveDefaultManagerUserId($actor);

        $defaultScope = 'employee';
        if ($prefillProject && $canPlanProject) {
            $defaultScope = 'project';
        } elseif ($prefillUnit && $canPlanDepartment) {
            $defaultScope = 'unit';
        }

        $isEmployeePlan = $plan ? $plan->isEmployeePlan() : ($defaultScope === 'employee');
        $planProjectId = $plan ? $plan->project_id : $prefillProject;
        $planUnitId = $plan ? $plan->organizational_unit_id : $prefillUnit;
        $tasksTree = $this->buildTasksTree($actor, $planProjectId, $planUnitId, $isEmployeePlan);

        return Inertia::render('weekly-plans/form', [
            'plan' => $plan === null ? null : [
                'id' => $plan->id,
                'status' => $plan->status,
                'plan_scope' => $plan->plan_scope,
                'title' => $plan->title,
                'notes' => $plan->notes,
                'expected_weekly_deliverables' => $plan->expected_weekly_deliverables,
                'period_start' => $plan->period_start?->toDateString(),
                'period_end' => $plan->period_end?->toDateString(),
                'include_saturday' => (bool) $plan->include_saturday,
                'organizational_unit_id' => $plan->project_id ? null : $plan->organizational_unit_id,
                'project_id' => $plan->project_id,
                'owner_user_id' => $plan->owner_user_id,
                'reviewer_user_id' => $plan->reviewer_user_id,
                'capacity_hours_per_assignee' => $plan->capacity_hours_per_assignee,
                'commitments' => $plan->commitments->map(fn ($c) => [
                    'id' => $c->id,
                    'title' => $c->title,
                    'description' => $c->description,
                    'expected_output' => $c->expected_output,
                    'actual_output' => $c->actual_output,
                    'actual_completed_date' => $c->actual_completed_date?->toDateString(),
                    'assignee_user_id' => $c->assignee_user_id,
                    'responsible_employee_ids' => $c->responsibleEmployees->pluck('id')->values()->all(),
                    'priority' => $c->priority,
                    'due_date' => $c->due_date?->toDateString(),
                    'source' => $c->source ?? 'manual',
                    'planned_start_date' => $c->planned_start_date?->toDateString(),
                    'planned_end_date' => $c->planned_end_date?->toDateString(),
                    'part_number' => $c->part_number,
                    'part_label' => $c->part_label,
                    'estimated_hours' => $c->estimated_hours,
                    'task_id' => $c->task_id,
                    'task' => $c->task ? [
                        'id' => $c->task->id,
                        'task_number' => $c->task->task_number,
                        'title' => $c->task->title,
                    ] : null,
                    'project_deliverable_id' => $c->project_deliverable_id,
                    'meeting_id' => $c->meeting_id,
                    'requires_evidence' => $c->requires_evidence,
                ])->values()->all(),
            ],
            'defaults' => [
                'plan_scope' => $defaultScope,
                'project_id' => $canPlanProject ? $prefillProject : null,
                'organizational_unit_id' => $canPlanDepartment ? $prefillUnit : null,
                'period_start' => now()->startOfWeek()->toDateString(),
                'period_end' => now()->startOfWeek()->addDays(4)->toDateString(),
                'include_saturday' => false,
                'owner_user_id' => $actor->id,
                'reviewer_user_id' => $defaultManagerId,
                'capacity_hours_per_assignee' => '',
            ],
            'seed_from_previous' => $request->boolean('from_previous')
                ? $this->plans->previousUnfinishedCommitmentPayloads([
                    'project_id' => $prefillProject ?: ($plan?->project_id),
                    'organizational_unit_id' => $prefillUnit ?: ($plan?->project_id ? null : ($plan?->organizational_unit_id)),
                    'period_start' => now()->startOfWeek()->toDateString(),
                ])
                : [],
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => $projects->map(fn (Project $p) => [
                'id' => $p->id,
                'label' => "{$p->project_number} · {$p->name}",
                'organizational_unit_id' => $p->organizational_unit_id,
            ])->all(),
            'users' => User::query()->activeWithAnyPermission(['weekly_plans.view', 'weekly_plans.create', 'weekly_plans.submit_commitment', 'weekly_plans.approve_plan', 'weekly_plans.review_commitment'])->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all(),
            'tasks' => Task::query()->visibleTo($actor)->orderBy('title')->limit(300)->get(['id', 'task_number', 'title', 'project_id', 'organizational_unit_id', 'estimated_hours'])
                ->map(fn (Task $t) => [
                    'id' => $t->id,
                    'label' => "{$t->task_number} · {$t->title}",
                    'project_id' => $t->project_id,
                    'organizational_unit_id' => $t->organizational_unit_id,
                    'estimated_hours' => $t->estimated_hours,
                ])->all(),
            'tasks_tree' => $tasksTree,
            'deliverables' => $projectIds === [] ? [] : ProjectDeliverable::query()
                ->whereIn('project_id', $projectIds)
                ->orderBy('title')
                ->get(['id', 'title', 'project_id'])
                ->map(fn (ProjectDeliverable $d) => ['id' => $d->id, 'label' => $d->title, 'project_id' => $d->project_id])
                ->all(),
            'meetings' => Meeting::query()->visibleTo($actor)->orderByDesc('id')->limit(200)->get(['id', 'meeting_number', 'title', 'project_id', 'organizational_unit_id'])
                ->map(fn (Meeting $m) => [
                    'id' => $m->id,
                    'label' => "{$m->meeting_number} · {$m->title}",
                    'project_id' => $m->project_id,
                    'organizational_unit_id' => $m->organizational_unit_id,
                ])->all(),
            'priorities' => (array) config('weekly_plans.priorities'),
            'can' => [
                'planProject' => (bool) $canPlanProject,
                'planDepartment' => (bool) $canPlanDepartment,
            ],
        ]);
    }

    /**
     * @return array{assigned: array<int, mixed>, owned: array<int, mixed>, reviewing: array<int, mixed>}
     */
    private function buildTasksTree(User $actor, ?int $projectId = null, ?int $unitId = null, bool $isEmployeePlan = true): array
    {
        $eligibleTasks = Task::query()
            ->visibleTo($actor)
            ->whereNotIn('status', (array) config('tasks.statuses.closed', []))
            ->where(function (Builder $q) use ($actor): void {
                $q->where('assignee_user_id', $actor->id)
                    ->orWhere('owner_user_id', $actor->id)
                    ->orWhere('reviewer_user_id', $actor->id);
            })
            ->when(! $isEmployeePlan && $projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when(! $isEmployeePlan && ! $projectId && $unitId, fn ($q) => $q->where('organizational_unit_id', $unitId))
            ->orderBy('due_date')
            ->get(['id', 'task_number', 'title', 'status', 'priority', 'start_date', 'due_date', 'estimated_hours', 'expected_output', 'parent_task_id', 'assignee_user_id', 'owner_user_id', 'reviewer_user_id']);

        $buildBranch = function ($tasks): array {
            $tasksById = [];
            foreach ($tasks as $t) {
                $tasksById[$t->id] = [
                    'id' => $t->id,
                    'task_number' => $t->task_number,
                    'title' => $t->title,
                    'label' => "{$t->task_number} · {$t->title}",
                    'status' => $t->status,
                    'priority' => $t->priority,
                    'start_date' => $t->start_date?->toDateString(),
                    'due_date' => $t->due_date?->toDateString(),
                    'estimated_hours' => $t->estimated_hours,
                    'expected_output' => $t->expected_output,
                    'parent_task_id' => $t->parent_task_id,
                    'subtasks' => [],
                ];
            }
            $tree = [];
            foreach ($tasksById as $id => &$node) {
                if ($node['parent_task_id'] && isset($tasksById[$node['parent_task_id']])) {
                    $tasksById[$node['parent_task_id']]['subtasks'][] = &$node;
                } else {
                    $tree[] = &$node;
                }
            }

            return $tree;
        };

        $assignedTasks = $eligibleTasks->filter(fn ($t) => (int) $t->assignee_user_id === (int) $actor->id);
        $ownedTasks = $eligibleTasks->filter(fn ($t) => (int) $t->owner_user_id === (int) $actor->id && (int) $t->assignee_user_id !== (int) $actor->id);
        $reviewingTasks = $eligibleTasks->filter(fn ($t) => (int) $t->reviewer_user_id === (int) $actor->id && (int) $t->assignee_user_id !== (int) $actor->id && (int) $t->owner_user_id !== (int) $actor->id);

        return [
            'assigned' => $buildBranch($assignedTasks),
            'owned' => $buildBranch($ownedTasks),
            'reviewing' => $buildBranch($reviewingTasks),
        ];
    }
}
