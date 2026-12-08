<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\MonthlyPlans\MonthlyPlanRequest;
use App\Http\Requests\MonthlyPlans\PullMonthlyPlanTasksRequest;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\Task;
use App\Models\User;
use App\Services\Dashboard\DashboardQueries;
use App\Services\MonthlyPlans\MonthlyPlanMetrics;
use App\Services\MonthlyPlans\MonthlyPlanService;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MonthlyPlanController extends AccessController
{
    public function __construct(
        private readonly MonthlyPlanService $plans,
        private readonly MonthlyPlanMetrics $metrics,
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
        $month = $request->query('month') === 'current'; // plans running this month (dashboard drill-down)
        $labels = $this->statuses->labels('monthly_plan');

        $plans = MonthlyPlan::query()
            ->visibleTo($actor)
            ->with(['organizationalUnit:id,name', 'project:id,project_number,name', 'owner:id,name', 'reviewer:id,name'])
            ->withCount('commitments')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(monthly_plans.title) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(monthly_plans.plan_number) LIKE ?', ["%{$search}%"])))
            ->when($status !== '', fn (Builder $q) => $q->where('monthly_plans.status', $status))
            ->when($projectId !== null, fn (Builder $q) => $q->where('monthly_plans.project_id', $projectId))
            ->when($unitId !== null, fn (Builder $q) => $q->where('monthly_plans.organizational_unit_id', $unitId))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('monthly_plans.owner_user_id', $actor->id)
                ->orWhere('monthly_plans.reviewer_user_id', $actor->id)))
            ->when($pastDue, fn (Builder $q) => $q->where('monthly_plans.status', 'active')
                ->whereDate('monthly_plans.period_end', '<', now()->toDateString()))
            ->when($month, fn (Builder $q) => app(DashboardQueries::class)->constrainCurrentMonth($q))
            ->orderByDesc('monthly_plans.period_start')
            ->orderByDesc('monthly_plans.id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (MonthlyPlan $p) => [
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

        return Inertia::render('monthly-plans/index', [
            'plans' => $plans,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'project' => $projectId,
                'unit' => $unitId,
                'mine' => $mine,
                'past_due' => $pastDue,
                'month' => $month,
            ],
            'statuses' => $labels,
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'can' => ['create' => $actor->can('create', MonthlyPlan::class)],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, MonthlyPlan $monthlyPlan): Response
    {
        Gate::authorize('update', $monthlyPlan);

        return $this->form($request, $monthlyPlan);
    }

    public function store(MonthlyPlanRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        $draft = new MonthlyPlan([
            'organizational_unit_id' => $data['organizational_unit_id'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'owner_user_id' => $data['owner_user_id'] ?? $actor->id,
        ]);
        abort_unless($this->resolver->allows($actor, 'monthly_plans.create', $draft), 403);

        try {
            $plan = $this->plans->create($data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('monthly-plans.show', $plan)->with('status', 'Monthly plan created.');
    }

    public function update(MonthlyPlanRequest $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        try {
            $this->plans->update($monthlyPlan, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('monthly-plans.show', $monthlyPlan)->with('status', 'Monthly plan saved.');
    }

    public function show(Request $request, MonthlyPlan $monthlyPlan): Response
    {
        $actor = $request->user();
        $labels = $this->statuses->labels('monthly_plan');

        $monthlyPlan->load([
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
            'commitments.carriedTo:id,monthly_plan_id',
            'commitments.carriedTo.plan:id,plan_number',
            'commitments.evidence.uploader:id,name',
            'commitments.reviewer:id,name',
            'statusHistory.changedBy:id,name',
        ]);

        $latestDecisionEntry = $monthlyPlan->statusHistory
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

        $metrics = $this->metrics->for($monthlyPlan);
        $assigneeNames = User::query()
            ->whereIn('id', collect($metrics['assignee_load'])->pluck('assignee_user_id')->filter()->all())
            ->pluck('name', 'id');

        $tasksTree = $this->buildTasksTree($actor, $monthlyPlan->project_id, $monthlyPlan->organizational_unit_id, $monthlyPlan->isEmployeePlan());

        $pullTasks = Task::query()
            ->visibleTo($actor)
            ->whereNotIn('status', (array) config('tasks.statuses.closed', []))
            ->when($monthlyPlan->isEmployeePlan(), fn ($q) => $q->where('assignee_user_id', $monthlyPlan->owner_user_id))
            ->when(! $monthlyPlan->isEmployeePlan() && $monthlyPlan->project_id, fn ($q) => $q->where('project_id', $monthlyPlan->project_id))
            ->when(! $monthlyPlan->isEmployeePlan() && ! $monthlyPlan->project_id && $monthlyPlan->organizational_unit_id, fn ($q) => $q->where('organizational_unit_id', $monthlyPlan->organizational_unit_id))
            ->whereNotIn('id', $monthlyPlan->commitments->pluck('task_id')->filter()->all())
            ->orderBy('due_date')
            ->limit(50)
            ->get(['id', 'task_number', 'title', 'due_date', 'estimated_hours'])
            ->map(fn (Task $t) => [
                'id' => $t->id,
                'label' => "{$t->task_number} · {$t->title}",
                'due_date' => $t->due_date?->toDateString(),
                'estimated_hours' => $t->estimated_hours,
            ])->all();

        $pullDeliverables = $monthlyPlan->project_id
            ? ProjectDeliverable::query()
                ->where('project_id', $monthlyPlan->project_id)
                ->where('status', '!=', ProjectDeliverable::ACCEPTED)
                ->whereNotIn('id', $monthlyPlan->commitments->pluck('project_deliverable_id')->filter()->all())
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
            ->when($monthlyPlan->isEmployeePlan(), fn ($q) => $q->where('owner_user_id', $monthlyPlan->owner_user_id))
            ->when(! $monthlyPlan->isEmployeePlan(), function ($q) use ($monthlyPlan): void {
                $q->whereHas('meeting', function ($w) use ($monthlyPlan): void {
                    $w->when($monthlyPlan->project_id, fn ($m) => $m->where('project_id', $monthlyPlan->project_id))
                        ->when(! $monthlyPlan->project_id && $monthlyPlan->organizational_unit_id, fn ($m) => $m->where('organizational_unit_id', $monthlyPlan->organizational_unit_id));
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

        return Inertia::render('monthly-plans/show', [
            'plan' => [
                'id' => $monthlyPlan->id,
                'plan_number' => $monthlyPlan->plan_number,
                'plan_scope' => $monthlyPlan->plan_scope,
                'title' => $monthlyPlan->title,
                'notes' => $monthlyPlan->notes,
                'expected_monthly_deliverables' => $monthlyPlan->expected_monthly_deliverables,
                'period_start' => $monthlyPlan->period_start?->toDateString(),
                'period_end' => $monthlyPlan->period_end?->toDateString(),
                'unit' => $monthlyPlan->organizationalUnit?->name,
                'project' => $monthlyPlan->project === null ? null : [
                    'id' => $monthlyPlan->project->id,
                    'label' => "{$monthlyPlan->project->project_number} · {$monthlyPlan->project->name}",
                ],
                'owner' => $monthlyPlan->owner?->name,
                'reviewer' => $monthlyPlan->reviewer?->name,
                'latest_decision' => $latestDecision,
                'capacity_hours_per_assignee' => $monthlyPlan->capacity_hours_per_assignee,
                'status' => $monthlyPlan->status,
                'status_label' => $labels[$monthlyPlan->status] ?? $monthlyPlan->status,
                'closed_at' => $monthlyPlan->closed_at?->toDateTimeString(),
                'past_due' => $monthlyPlan->isPastDueForClose(),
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
            'commitments' => $monthlyPlan->commitments->map(fn (MonthlyCommitment $c) => [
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
                    'plan_id' => $c->carriedTo->monthly_plan_id,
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
            'history' => $monthlyPlan->statusHistory->map(fn ($h) => [
                'id' => $h->id,
                'from' => $h->from_status === null ? null : ($labels[$h->from_status] ?? $h->from_status),
                'to' => $labels[$h->to_status] ?? $h->to_status,
                'reason' => $h->reason,
                'by' => $h->changedBy?->name,
                'at' => $h->created_at?->toDateTimeString(),
            ])->values()->all(),
            'evidence_rules' => [
                'max_kb' => (int) config('monthly_plans.evidence.max_kb'),
                'mimes' => (array) config('monthly_plans.evidence.mimes'),
                'require_submission_notes' => (bool) config('monthly_plans.evidence.require_submission_notes'),
                'require_evidence_acknowledged_on_approve' => (bool) config('monthly_plans.evidence.require_evidence_acknowledged_on_approve'),
            ],
            'features' => [
                'check_in' => (bool) config('monthly_plans.check_in'),
                'mid_month_amendments' => (bool) config('monthly_plans.mid_month_amendments'),
            ],
            'can' => [
                'update' => Gate::allows('update', $monthlyPlan),
                'amendCommitments' => Gate::allows('amendCommitments', $monthlyPlan),
                'submitPlan' => $monthlyPlan->status === 'draft' && Gate::allows('update', $monthlyPlan),
                'approvePlan' => $monthlyPlan->status === 'pending_approval' && Gate::allows('approvePlan', $monthlyPlan),
                'returnPlan' => $monthlyPlan->status === 'pending_approval' && Gate::allows('approvePlan', $monthlyPlan),
                'close' => Gate::allows('close', $monthlyPlan),
                'cancel' => Gate::allows('cancel', $monthlyPlan),
                'submitCommitment' => Gate::allows('submitCommitment', $monthlyPlan),
                'reviewCommitment' => Gate::allows('reviewCommitment', $monthlyPlan),
                'manageEvidence' => Gate::allows('manageEvidence', $monthlyPlan),
                'manageDependencies' => Gate::allows('manageDependencies', $monthlyPlan),
            ],
        ]);
    }

    public function pull(Request $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        Gate::authorize('amendCommitments', $monthlyPlan);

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
            $created = $this->plans->pullCommitments($monthlyPlan, $data, $request->user(), $data['due_date'] ?? null);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', count($created) === 0
            ? 'Nothing new to pull.'
            : count($created).' commitment(s) pulled in.');
    }

    public function pullTasks(PullMonthlyPlanTasksRequest $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        Gate::authorize('amendCommitments', $monthlyPlan);

        try {
            $created = $this->plans->pullCommitments($monthlyPlan, [
                'tasks' => $request->validated('tasks'),
            ], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', count($created) === 0
            ? 'Nothing new to pull.'
            : count($created).' task part(s) pulled into plan.');
    }

    public function submit(Request $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        Gate::authorize('update', $monthlyPlan);

        try {
            $this->plans->submitForApproval($monthlyPlan, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Plan submitted for approval.');
    }

    public function approve(Request $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        Gate::authorize('approvePlan', $monthlyPlan);

        try {
            $this->plans->approvePlan($monthlyPlan, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Plan approved and now active.');
    }

    public function returnPlan(Request $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        Gate::authorize('approvePlan', $monthlyPlan);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);

        try {
            $this->plans->returnPlan($monthlyPlan, $data['reason'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Plan returned to draft.');
    }

    public function cancel(Request $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        Gate::authorize('cancel', $monthlyPlan);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        try {
            $this->plans->cancelPlan($monthlyPlan, $data['reason'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Plan cancelled.');
    }

    public function close(Request $request, MonthlyPlan $monthlyPlan): RedirectResponse
    {
        Gate::authorize('close', $monthlyPlan);
        $data = $request->validate([
            'carry_forward' => ['nullable', 'boolean'],
            'variance_reasons' => ['nullable', 'array'],
            'variance_reasons.*' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->plans->close($monthlyPlan, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Monthly plan closed.');
    }

    private function form(Request $request, ?MonthlyPlan $plan): Response
    {
        $actor = $request->user();
        $prefillProject = $request->integer('project') ?: null;
        $prefillUnit = $request->integer('unit') ?: null;

        if ($plan !== null) {
            $plan->load(['commitments.responsibleEmployees', 'commitments.task:id,task_number,title']);
        }

        $projects = Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name', 'organizational_unit_id']);
        $projectIds = $projects->pluck('id')->all();

        $canPlanProject = ($actor->can('planProject', [MonthlyPlan::class, $plan]) && $projects->isNotEmpty())
            || ($plan !== null && ($plan->plan_scope === 'project' || $plan->project_id !== null));
        $canPlanDepartment = $actor->can('planDepartment', [MonthlyPlan::class, $plan]);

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

        return Inertia::render('monthly-plans/form', [
            'plan' => $plan === null ? null : [
                'id' => $plan->id,
                'status' => $plan->status,
                'plan_scope' => $plan->plan_scope,
                'title' => $plan->title,
                'notes' => $plan->notes,
                'expected_monthly_deliverables' => $plan->expected_monthly_deliverables,
                'period_start' => $plan->period_start?->toDateString(),
                'period_end' => $plan->period_end?->toDateString(),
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
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
                'owner_user_id' => $actor->id,
                'reviewer_user_id' => $defaultManagerId,
                'capacity_hours_per_assignee' => '',
            ],
            'seed_from_previous' => $request->boolean('from_previous')
                ? $this->plans->previousUnfinishedCommitmentPayloads([
                    'project_id' => $prefillProject ?: ($plan?->project_id),
                    'organizational_unit_id' => $prefillUnit ?: ($plan?->project_id ? null : ($plan?->organizational_unit_id)),
                    'period_start' => now()->startOfMonth()->toDateString(),
                ])
                : [],
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => $projects->map(fn (Project $p) => [
                'id' => $p->id,
                'label' => "{$p->project_number} · {$p->name}",
                'organizational_unit_id' => $p->organizational_unit_id,
            ])->all(),
            'users' => User::query()->activeWithAnyPermission(['monthly_plans.view', 'monthly_plans.create', 'monthly_plans.submit_commitment', 'monthly_plans.approve_plan', 'monthly_plans.review_commitment'])->orderBy('name')->limit(500)->get(['id', 'name'])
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
            'priorities' => (array) config('monthly_plans.priorities'),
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
