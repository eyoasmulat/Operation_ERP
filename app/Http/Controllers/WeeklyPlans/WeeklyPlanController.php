<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\WeeklyPlans\WeeklyPlanRequest;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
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
            ]);

        return Inertia::render('weekly-plans/index', [
            'plans' => $plans,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'project' => $projectId,
                'unit' => $unitId,
                'mine' => $mine,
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
        abort_unless($weeklyPlan->isEditable(), 403);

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
            'commitments.task:id,task_number,title',
            'commitments.deliverable:id,title',
            'commitments.evidence.uploader:id,name',
            'statusHistory.changedBy:id,name',
        ]);

        return Inertia::render('weekly-plans/show', [
            'plan' => [
                'id' => $weeklyPlan->id,
                'plan_number' => $weeklyPlan->plan_number,
                'title' => $weeklyPlan->title,
                'notes' => $weeklyPlan->notes,
                'period_start' => $weeklyPlan->period_start?->toDateString(),
                'period_end' => $weeklyPlan->period_end?->toDateString(),
                'unit' => $weeklyPlan->organizationalUnit?->name,
                'project' => $weeklyPlan->project === null ? null : [
                    'id' => $weeklyPlan->project->id,
                    'label' => "{$weeklyPlan->project->project_number} · {$weeklyPlan->project->name}",
                ],
                'owner' => $weeklyPlan->owner?->name,
                'reviewer' => $weeklyPlan->reviewer?->name,
                'status' => $weeklyPlan->status,
                'status_label' => $labels[$weeklyPlan->status] ?? $weeklyPlan->status,
                'closed_at' => $weeklyPlan->closed_at?->toDateTimeString(),
            ],
            'metrics' => $this->metrics->for($weeklyPlan),
            'commitments' => $weeklyPlan->commitments->map(fn ($c) => [
                'id' => $c->id,
                'title' => $c->title,
                'description' => $c->description,
                'expected_output' => $c->expected_output,
                'assignee' => $c->assignee?->name,
                'assignee_user_id' => $c->assignee_user_id,
                'priority' => $c->priority,
                'due_date' => $c->due_date?->toDateString(),
                'task' => $c->task === null ? null : ['id' => $c->task->id, 'label' => "{$c->task->task_number} · {$c->task->title}"],
                'deliverable' => $c->deliverable?->title,
                'requires_evidence' => $c->requires_evidence,
                'status' => $c->status,
                'submission_notes' => $c->submission_notes,
                'submitted_at' => $c->submitted_at?->toDateTimeString(),
                'review_notes' => $c->review_notes,
                'reviewed_at' => $c->reviewed_at?->toDateTimeString(),
                'variance_reason' => $c->variance_reason,
                'carried_from_commitment_id' => $c->carried_from_commitment_id,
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
            ],
            'can' => [
                'update' => Gate::allows('update', $weeklyPlan),
                'submitPlan' => $weeklyPlan->status === 'draft' && Gate::allows('update', $weeklyPlan),
                'approvePlan' => $weeklyPlan->status === 'pending_approval' && Gate::allows('approvePlan', $weeklyPlan),
                'returnPlan' => $weeklyPlan->status === 'pending_approval' && Gate::allows('approvePlan', $weeklyPlan),
                'close' => Gate::allows('close', $weeklyPlan),
                'cancel' => Gate::allows('cancel', $weeklyPlan),
                'submitCommitment' => Gate::allows('submitCommitment', $weeklyPlan),
                'reviewCommitment' => Gate::allows('reviewCommitment', $weeklyPlan),
                'manageEvidence' => Gate::allows('manageEvidence', $weeklyPlan),
            ],
        ]);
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
            $plan->load('commitments');
        }

        $projects = Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name', 'organizational_unit_id']);
        $projectIds = $projects->pluck('id')->all();

        return Inertia::render('weekly-plans/form', [
            'plan' => $plan === null ? null : [
                'id' => $plan->id,
                'title' => $plan->title,
                'notes' => $plan->notes,
                'period_start' => $plan->period_start?->toDateString(),
                'period_end' => $plan->period_end?->toDateString(),
                'organizational_unit_id' => $plan->project_id ? null : $plan->organizational_unit_id,
                'project_id' => $plan->project_id,
                'owner_user_id' => $plan->owner_user_id,
                'reviewer_user_id' => $plan->reviewer_user_id,
                'commitments' => $plan->commitments->map(fn ($c) => [
                    'id' => $c->id,
                    'title' => $c->title,
                    'description' => $c->description,
                    'expected_output' => $c->expected_output,
                    'assignee_user_id' => $c->assignee_user_id,
                    'priority' => $c->priority,
                    'due_date' => $c->due_date?->toDateString(),
                    'task_id' => $c->task_id,
                    'project_deliverable_id' => $c->project_deliverable_id,
                    'requires_evidence' => $c->requires_evidence,
                ])->values()->all(),
            ],
            'defaults' => [
                'project_id' => $prefillProject,
                'organizational_unit_id' => $prefillUnit,
                'period_start' => now()->startOfWeek()->toDateString(),
                'period_end' => now()->endOfWeek()->toDateString(),
                'owner_user_id' => $actor->id,
                'reviewer_user_id' => $actor->id,
            ],
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => $projects->map(fn (Project $p) => [
                'id' => $p->id,
                'label' => "{$p->project_number} · {$p->name}",
                'organizational_unit_id' => $p->organizational_unit_id,
            ])->all(),
            'users' => User::query()->whereNull('deactivated_at')->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all(),
            'tasks' => Task::query()->visibleTo($actor)->orderBy('title')->limit(300)->get(['id', 'task_number', 'title', 'project_id', 'organizational_unit_id'])
                ->map(fn (Task $t) => [
                    'id' => $t->id,
                    'label' => "{$t->task_number} · {$t->title}",
                    'project_id' => $t->project_id,
                    'organizational_unit_id' => $t->organizational_unit_id,
                ])->all(),
            'deliverables' => $projectIds === [] ? [] : ProjectDeliverable::query()
                ->whereIn('project_id', $projectIds)
                ->orderBy('title')
                ->get(['id', 'title', 'project_id'])
                ->map(fn (ProjectDeliverable $d) => ['id' => $d->id, 'label' => $d->title, 'project_id' => $d->project_id])
                ->all(),
            'priorities' => (array) config('weekly_plans.priorities'),
        ]);
    }
}
