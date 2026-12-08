<?php

namespace App\Http\Controllers\Projects;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Projects\ProjectRequest;
use App\Models\Meeting;
use App\Models\MonthlyPlan;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectMilestone;
use App\Models\ProjectOrganization;
use App\Models\ProjectRisk;
use App\Models\ProjectScopeChange;
use App\Models\ProjectTaskEscalation;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Dashboard\DashboardQueries;
use App\Services\Projects\ProjectAccess;
use App\Services\Projects\ProjectProgress;
use App\Services\Projects\ProjectService;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ProjectController extends AccessController
{
    public function __construct(
        private readonly ProjectService $projects,
        private readonly ProjectProgress $progress,
        private readonly StatusTransitions $statuses,
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $search = Str::lower(trim((string) $request->query('search', '')));
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $unit = $request->integer('unit') ?: null;
        $mine = $request->boolean('mine');
        $open = $request->boolean('open'); // not completed or cancelled (dashboard drill-down)
        $risk = $request->boolean('risk'); // at risk, or open past the planned end date (dashboard drill-down)
        $archived = $request->boolean('archived') && $actor->can('projects.archive');
        $labels = $this->statuses->labels('project');

        $projects = Project::query()
            ->visibleTo($actor)
            ->withProgressCounts()
            ->with(['organizationalUnit:id,name', 'owner:id,name', 'lead:id,name'])
            ->when($archived, fn (Builder $q) => $q->whereNotNull('projects.archived_at'), fn (Builder $q) => $q->whereNull('projects.archived_at'))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(projects.name) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(projects.project_number) LIKE ?', ["%{$search}%"])))
            ->when($status !== '', fn (Builder $q) => $q->where('projects.status', $status))
            ->when($priority !== '', fn (Builder $q) => $q->where('projects.priority', $priority))
            ->when($unit !== null, fn (Builder $q) => $q->where('projects.organizational_unit_id', $unit))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('projects.owner_user_id', $actor->id)
                ->orWhere('projects.lead_user_id', $actor->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('user_id', $actor->id))))
            ->when($open, fn (Builder $q) => $q->whereNotIn('projects.status', (array) config('projects.statuses.closed')))
            ->when($risk, fn (Builder $q) => app(DashboardQueries::class)->constrainProjectsAtRisk($q))
            ->orderByDesc('projects.id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Project $p) => [
                'id' => $p->id,
                'project_number' => $p->project_number,
                'name' => $p->name,
                'unit' => $p->organizationalUnit?->name,
                'owner' => $p->owner?->name,
                'lead' => $p->lead?->name,
                'status' => $p->status,
                'status_label' => $labels[$p->status] ?? $p->status,
                'priority' => $p->priority,
                'start_date' => $p->start_date?->toDateString(),
                'planned_end_date' => $p->planned_end_date?->toDateString(),
                'progress' => $this->progress->for($p)['percent'],
                'overdue' => $p->isOverdue(),
                'restricted' => $p->visibility === Project::VISIBILITY_RESTRICTED,
                'archived' => $p->isArchived(),
            ]);

        return Inertia::render('projects/index', [
            'projects' => $projects,
            'filters' => ['search' => $search, 'status' => $status, 'priority' => $priority, 'unit' => $unit, 'mine' => $mine, 'archived' => $archived, 'open' => $open, 'risk' => $risk],
            'units' => OrganizationalUnit::query()->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'statuses' => $labels,
            'priorities' => (array) config('projects.priorities'),
            'can' => [
                'create' => $actor->can('create', Project::class),
                'viewArchived' => $actor->can('projects.archive'),
                'workflow' => $actor->can('workflow.view'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Project $project): Response
    {
        return $this->form($request, $project);
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        // A new project must land somewhere the creator may work in (not just anywhere).
        $draft = new Project([
            'organizational_unit_id' => $data['organizational_unit_id'],
            'owner_user_id' => $data['owner_user_id'],
        ]);
        abort_unless($this->resolver->allows($actor, 'projects.create', $draft), 403);
        if (! empty($data['participating_unit_ids'])) {
            abort_unless($this->resolver->allows($actor, 'projects.manage_access', $draft), 403);
        }

        try {
            $project = $this->projects->create($data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('projects.show', $project)->with('status', 'Project created.');
    }

    public function update(ProjectRequest $request, Project $project): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();
        unset($data['member_ids']); // members have their own routes

        // Moving a project to another unit needs rights over the destination as well.
        $newUnit = $data['organizational_unit_id'];
        if ((int) $newUnit !== (int) $project->organizational_unit_id) {
            $moved = $project->replicate();
            $moved->organizational_unit_id = (int) $newUnit;
            abort_unless($this->resolver->allows($actor, 'projects.update', $moved), 403);
        }

        if ($this->touchesAccess($data, $project)) {
            Gate::authorize('manageAccess', $project);
        }

        try {
            $this->projects->update($project, $data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('projects.show', $project)->with('status', 'Project saved.');
    }

    public function show(Request $request, Project $project, string $section = 'overview'): Response
    {
        $actor = $request->user();
        $labels = $this->statuses->labels('project');
        $editable = ! $project->isArchived() && ! $project->isClosed();

        $project->load([
            'organizationalUnit:id,name',
            'owner:id,name',
            'lead:id,name',
            'members.user:id,name',
            'participatingOrganizations.organizationalUnit:id,name',
            'risks.owner:id,name',
            'risks.histories.changedBy:id,name',
            'scopeChanges.requester:id,name',
            'scopeChanges.decider:id,name',
            'taskEscalations.task:id,task_number,title,status,priority,due_date,assignee_user_id',
            'taskEscalations.task.assignee:id,name',
            'taskEscalations.submitter:id,name',
            'taskEscalations.reviewer:id,name',
            'taskEscalations.questions.asker:id,name',
            'taskEscalations.questions.answerer:id,name',
            'milestones',
            'deliverables',
            'statusHistory.changedBy:id,name',
        ]);

        $canViewDocuments = Gate::allows('viewDocuments', $project);

        return Inertia::render('projects/show', [
            'section' => $section,
            'project' => [
                'id' => $project->id,
                'project_number' => $project->project_number,
                'name' => $project->name,
                'description' => $project->description,
                'business_objective' => $project->business_objective,
                'unit' => $project->organizationalUnit?->name,
                'owner' => $project->owner?->name,
                'lead' => $project->lead?->name,
                'start_date' => $project->start_date?->toDateString(),
                'planned_end_date' => $project->planned_end_date?->toDateString(),
                'original_planned_end_date' => $project->original_planned_end_date?->toDateString(),
                'actual_end_date' => $project->actual_end_date?->toDateString(),
                'priority' => $project->priority,
                'status' => $project->status,
                'status_label' => $labels[$project->status] ?? $project->status,
                'visibility' => $project->visibility,
                'reporting_frequency' => $project->reporting_frequency,
                'reporting_requirements' => $project->reporting_requirements,
                'overdue' => $project->isOverdue(),
                'closed' => $project->isClosed(),
                'archived' => $project->isArchived(),
            ],
            'progress' => $this->progress->for($project),
            'next_statuses' => $project->isArchived() ? [] : $this->nextStatuses($actor, $project),
            'reason_required' => (array) config('projects.statuses.reason_required'),
            'members' => $project->members->map(fn ($m) => [
                'id' => $m->id,
                'user_id' => $m->user_id,
                'name' => $m->user?->name,
                'role_label' => $m->role_label,
            ])->values(),
            'milestones' => $project->milestones->map(fn (ProjectMilestone $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'description' => $m->description,
                'due_date' => $m->due_date?->toDateString(),
                'status' => $m->status,
                'progress_weight' => (float) $m->progress_weight,
                'completed_at' => $m->completed_at?->toDateString(),
                'overdue' => $m->isOverdue(),
            ])->values(),
            'deliverables' => $project->deliverables->map(fn (ProjectDeliverable $d) => [
                'id' => $d->id,
                'title' => $d->title,
                'description' => $d->description,
                'due_date' => $d->due_date?->toDateString(),
                'status' => $d->status,
                'progress_weight' => (float) $d->progress_weight,
                'milestone_id' => $d->milestone_id,
                'overdue' => $d->isOverdue(),
            ])->values(),
            'timeline_tasks' => $project->tasks()
                ->select(['id', 'project_id', 'task_number', 'title', 'status', 'priority', 'start_date', 'due_date', 'milestone_id', 'deliverable_id', 'assignee_user_id'])
                ->with([
                    'assignee:id,name',
                    'dependencies:id,task_id,depends_on_task_id',
                ])
                ->orderBy('due_date')
                ->get()
                ->map(fn (Task $t) => [
                    'id' => $t->id,
                    'task_number' => $t->task_number,
                    'title' => $t->title,
                    'status' => $t->status,
                    'priority' => $t->priority,
                    'start_date' => $t->start_date?->toDateString(),
                    'due_date' => $t->due_date?->toDateString(),
                    'milestone_id' => $t->milestone_id,
                    'deliverable_id' => $t->deliverable_id,
                    'assignee' => $t->assignee?->name,
                    'predecessor_ids' => $t->dependencies->pluck('depends_on_task_id')->map(fn ($id) => (int) $id)->all(),
                ])->values(),
            'dependencies' => $this->dependencies($actor, $project),
            'participating_organizations' => $project->participatingOrganizations->map(fn ($organization) => [
                'id' => $organization->id,
                'organizational_unit_id' => $organization->organizational_unit_id,
                'name' => $organization->organizationalUnit?->name,
                'role' => $organization->role,
            ])->values(),
            'risks' => $project->risks->map(fn (ProjectRisk $risk) => [
                'id' => $risk->id,
                'title' => $risk->title,
                'description' => $risk->description,
                'category' => $risk->category,
                'probability' => $risk->probability,
                'impact' => $risk->impact,
                'score' => $risk->score(),
                'severity' => $risk->severity(),
                'status' => $risk->status,
                'owner' => $risk->owner?->name,
                'owner_user_id' => $risk->owner_user_id,
                'mitigation_plan' => $risk->mitigation_plan,
                'contingency_plan' => $risk->contingency_plan,
                'target_resolution_date' => $risk->target_resolution_date?->toDateString(),
                'overdue' => $risk->isOverdue(),
                'resolved' => $risk->isResolved(),
                'history' => $risk->histories->map(fn ($h) => [
                    'id' => $h->id,
                    'event' => $h->event,
                    'from' => $h->from_status,
                    'to' => $h->to_status,
                    'score' => $h->score,
                    'note' => $h->note,
                    'by' => $h->changedBy?->name,
                    'at' => $h->created_at?->toDateTimeString(),
                ])->values(),
            ])->values(),
            'risk_options' => [
                'categories' => (array) config('projects.risks.categories'),
                'statuses' => ProjectRisk::STATUSES,
                'note_required' => ProjectRisk::NOTE_REQUIRED,
                'scale' => (array) config('projects.risks.scale', [1, 5]),
                'owners' => Gate::allows('manageRisks', $project) ? $this->contributorOptions($project) : [],
            ],
            'scope_changes' => $project->scopeChanges->map(fn (ProjectScopeChange $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'description' => $c->description,
                'business_justification' => $c->business_justification,
                'status' => $c->status,
                'requested_planned_end_date' => $c->requested_planned_end_date?->toDateString(),
                'impacts' => collect(ProjectScopeChange::IMPACTS)->map(fn (string $label, string $key) => ['label' => $label, 'text' => $c->{$key}])->filter(fn ($i) => filled($i['text']))->values(),
                'requested_by' => $c->requester?->name,
                'requested_by_id' => $c->requested_by,
                'requested_at' => $c->created_at?->toDateTimeString(),
                'decided_by' => $c->decider?->name,
                'decided_at' => $c->decided_at?->toDateTimeString(),
                'decision_note' => $c->decision_note,
                'applied' => $c->applied_at !== null,
            ])->values(),
            'task_escalations' => $project->taskEscalations->map(fn (ProjectTaskEscalation $e): array => [
                'id' => $e->id,
                'escalation_number' => $e->escalation_number,
                'item_type' => $e->isProjectLevel() ? 'project' : 'task',
                'task_id' => $e->task_id,
                'task_number' => $e->task?->task_number,
                'task_title' => $e->task?->title,
                'task_status' => $e->task?->status,
                'task_priority' => $e->task?->priority,
                'task_due_date' => $e->task?->due_date?->toDateString(),
                'task_assignee' => $e->task?->assignee?->name,
                'curated_title' => $e->curated_title,
                'summary' => $e->summary,
                'urgency' => $e->urgency,
                'status' => $e->status,
                'status_label' => ProjectTaskEscalation::STATUSES[$e->status] ?? $e->status,
                'submitted_by' => $e->submitter?->name,
                'submitted_at' => $e->created_at?->toDateTimeString(),
                'reviewed_by' => $e->reviewer?->name,
                'reviewed_at' => $e->reviewed_at?->toDateTimeString(),
                'review_note' => $e->review_note,
                'editable' => $e->isEditableBySubmitter(),
                'questions' => $e->questions->map(fn ($q): array => [
                    'id' => $q->id,
                    'question' => $q->question,
                    'asked_by' => $q->asker?->name,
                    'asked_at' => $q->created_at?->toDateTimeString(),
                    'answer' => $q->answer,
                    'answered_by' => $q->answerer?->name,
                    'answered_at' => $q->answered_at?->toDateTimeString(),
                    'is_answered' => $q->isAnswered(),
                ])->values(),
            ])->values(),
            // Document names are only sent to people who may read the documents.
            'documents' => $canViewDocuments ? $project->documents()->with('uploader:id,name')->get()->map(fn ($d) => [
                'id' => $d->id,
                'title' => $d->title,
                'original_name' => $d->original_name,
                'size' => $d->size,
                'uploaded_by' => $d->uploader?->name,
                'uploaded_at' => $d->created_at?->toDateString(),
            ])->values() : null,
            'document_rules' => ['max_kb' => (int) config('projects.documents.max_kb'), 'mimes' => (array) config('projects.documents.mimes')],
            'history' => $project->statusHistory->map(fn ($h) => [
                'id' => $h->id,
                'from' => $h->from_status === null ? null : ($labels[$h->from_status] ?? $h->from_status),
                'to' => $labels[$h->to_status] ?? $h->to_status,
                'reason' => $h->reason,
                'by' => $h->changedBy?->name,
                'at' => $h->created_at?->toDateTimeString(),
            ])->values(),
            'options' => [
                'milestone_statuses' => ProjectMilestone::STATUSES,
                'deliverable_statuses' => ProjectDeliverable::STATUSES,
                'users' => Gate::allows('manageMembers', $project) && $editable ? $this->memberOptions($project) : [],
                'projects' => Gate::allows('update', $project) && $editable ? $this->dependencyOptions($actor, $project) : [],
            ],
            'related_tickets' => $this->relatedTickets($actor, $project->id),
            'related_weekly_plans' => $this->relatedWeeklyPlans($actor, $project->id),
            'related_monthly_plans' => $this->relatedMonthlyPlans($actor, $project->id),
            'related_meetings' => $this->relatedMeetings($actor, $project->id),
            'can' => [
                'update' => $editable && Gate::allows('update', $project),
                'manageMembers' => $editable && Gate::allows('manageMembers', $project),
                'changeStatus' => ! $project->isArchived() && Gate::allows('changeStatus', $project),
                'archive' => Gate::allows('archive', $project),
                'viewDocuments' => $canViewDocuments,
                'manageDocuments' => ! $project->isArchived() && Gate::allows('manageDocuments', $project),
                'manageRisks' => ! $project->isArchived() && Gate::allows('manageRisks', $project),
                'manageScope' => $editable && Gate::allows('manageScope', $project),
                'approveScope' => $editable && Gate::allows('approveScope', $project),
                'escalateTasks' => ! $project->isArchived() && Gate::allows('escalateTasks', $project),
                'reviewEscalations' => $actor->can('projects.review_escalations'),
                'createTicket' => $actor->can('tickets.create'),
                'createWeeklyPlan' => $actor->can('weekly_plans.create'),
                'createMonthlyPlan' => $actor->can('monthly_plans.create'),
                'createMeeting' => $actor->can('meetings.create'),
            ],
        ]);
    }

    public function changeStatus(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'max:50'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->projects->changeStatus($project, $data['status'], $data['reason'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        $labels = $this->statuses->labels('project');
        $label = $labels[$data['status']] ?? $data['status'];

        return back()->with('status', "Project status updated to \"{$label}\".");
    }

    public function archive(Request $request, Project $project): RedirectResponse
    {
        try {
            $this->projects->archive($project, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('projects.index')->with('status', 'Project archived. Nothing was deleted.');
    }

    public function restore(Request $request, Project $project): RedirectResponse
    {
        try {
            $this->projects->restore($project, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('projects.show', $project)->with('status', 'Project restored.');
    }

    /**
     * True when the submitted owner, lead or visibility differs from what the project has now.
     * Changing who owns, leads or can see an existing project is access management (projects.manage_access).
     * When creating a project the creator sets them freely: that only ever gives access.
     *
     * @param  array<string, mixed>  $data
     */
    private function touchesAccess(array $data, Project $project): bool
    {
        return (array_key_exists('owner_user_id', $data) && (int) $data['owner_user_id'] !== (int) $project->owner_user_id)
            || (array_key_exists('lead_user_id', $data) && (int) $data['lead_user_id'] !== (int) $project->lead_user_id)
            || (array_key_exists('visibility', $data) && $data['visibility'] !== $project->visibility)
            || (array_key_exists('participating_unit_ids', $data) && $this->participationDiffers($data['participating_unit_ids'] ?? [], $project));
    }

    /** @param  array<int, mixed>  $submitted */
    private function participationDiffers(array $submitted, Project $project): bool
    {
        $wanted = collect($submitted)->map(fn ($id) => (int) $id)->reject(fn (int $id) => $id === (int) $project->organizational_unit_id)->unique()->sort()->values()->all();
        $current = $project->participatingOrganizations()->pluck('organizational_unit_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        return $wanted !== $current;
    }

    private function form(Request $request, ?Project $project): Response
    {
        $actor = $request->user();
        $canManageAccess = $project === null ? $actor->can('projects.manage_access') : Gate::allows('manageAccess', $project);
        $reach = $this->resolver->reach($actor, $project === null ? 'projects.create' : 'projects.update');

        // Only units the person may create (or keep) projects in.
        $units = OrganizationalUnit::query()->operating()->orderBy('name')->get(['id', 'name'])
            ->filter(fn (OrganizationalUnit $u) => $project?->organizational_unit_id === $u->id
                || $reach->covers(new Project(['organizational_unit_id' => $u->id, 'owner_user_id' => $project?->owner_user_id ?? $actor->id])))
            ->map(fn (OrganizationalUnit $u) => ['id' => $u->id, 'name' => $u->name])->values()->all();

        return Inertia::render('projects/form', [
            'project' => $project === null ? null : [
                'id' => $project->id,
                'project_number' => $project->project_number,
                'name' => $project->name,
                'description' => $project->description,
                'business_objective' => $project->business_objective,
                'organizational_unit_id' => $project->organizational_unit_id,
                'owner_user_id' => $project->owner_user_id,
                'lead_user_id' => $project->lead_user_id,
                'start_date' => $project->start_date?->toDateString(),
                'planned_end_date' => $project->planned_end_date?->toDateString(),
                'priority' => $project->priority,
                'visibility' => $project->visibility,
                'reporting_frequency' => $project->reporting_frequency,
                'reporting_requirements' => $project->reporting_requirements,
                'participating_unit_ids' => $project->participatingOrganizations()->pluck('organizational_unit_id')->map(fn ($id) => (int) $id)->all(),
            ],
            'units' => $units,
            // Participation is how other departments join, so any operating organization can be chosen; who
            // may then be added as a member is still limited to the owning and participating organizations.
            'participating_units' => $canManageAccess
                ? OrganizationalUnit::query()->operating()->orderBy('name')->get(['id', 'name'])->map(fn (OrganizationalUnit $u) => ['id' => $u->id, 'name' => $u->name])->values()->all()
                : [],
            'users' => $this->userOptions(),
            'priorities' => (array) config('projects.priorities'),
            'visibilities' => (array) config('projects.visibility'),
            'frequencies' => (array) config('projects.reporting_frequencies'),
            'can' => ['manageAccess' => $canManageAccess],
            'defaults' => ['owner_user_id' => $actor->id],
        ]);
    }

    /**
     * Status moves out of the current status, with what each needs and whether this person may make it
     * (so the screen can say "needs approval" instead of failing after the click).
     *
     * @return list<array{key: string, label: string, requires_reason: bool, allowed: bool, needs: string|null}>
     */
    private function nextStatuses(User $actor, Project $project): array
    {
        $requirements = $this->statuses->requirementsFrom('project', (string) $project->status);

        return $this->statuses->allowedFrom('project', (string) $project->status)
            ->map(function ($s) use ($requirements, $actor, $project): array {
                $rule = $requirements[$s->key] ?? ['required_fields' => [], 'required_permission' => null];
                $permission = $rule['required_permission'];

                return [
                    'key' => $s->key,
                    'label' => $s->label,
                    'requires_reason' => in_array('reason', $rule['required_fields'], true),
                    'allowed' => $permission === null || $this->access->allows($actor, $permission, $project),
                    'needs' => $permission,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Who can be added as a member. The widest reach may pick anyone; everyone else only people of the
     * owning and participating organizations.
     *
     * @return list<array{id: int, label: string}>
     */
    private function memberOptions(Project $project): array
    {
        if ($this->resolver->reach(request()->user(), 'projects.manage_members')->unrestricted) {
            return $this->userOptions();
        }

        return $this->userOptions($this->access->eligibleMemberIds($project));
    }

    /**
     * People who can own a risk: involved in the project or from a participating organization.
     *
     * @return list<array{id: int, label: string}>
     */
    private function contributorOptions(Project $project): array
    {
        $participating = $project->participatingOrganizations()
            ->where('role', '!=', ProjectOrganization::OBSERVER)
            ->pluck('organizational_unit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $ids = collect($this->access->userIdsInUnits($participating))
            ->push((int) $project->owner_user_id)
            ->push((int) $project->lead_user_id)
            ->merge($project->members->pluck('user_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $this->userOptions($ids);
    }

    /**
     * People that can be chosen as owner, lead or member: active accounts, shown by name only.
     * Pass ids to narrow the list.
     *
     * @param  list<int>|null  $onlyIds
     * @return list<array{id: int, label: string}>
     */
    /**
     * People that can be chosen as owner, lead or member: active accounts, with their units and job title.
     * Pass ids to narrow the list.
     *
     * @param  list<int>|null  $onlyIds
     * @return list<array{id: int, label: string, sublabel?: string|null, unit_ids?: list<int>}>
     */
    private function userOptions(?array $onlyIds = null): array
    {
        return User::query()
            ->when(
                $onlyIds !== null,
                fn (Builder $q) => $q->whereNull('deactivated_at')->whereIn('users.id', $onlyIds === [] ? [0] : $onlyIds),
                fn (Builder $q) => $q->activeWithAnyPermission(['projects.view', 'projects.create', 'projects.update', 'tasks.view']),
            )
            ->with([
                'employeeProfile' => fn ($q) => $q->select(['id', 'user_id', 'full_name', 'job_title', 'organizational_unit_id'])
                    ->with(['memberships' => fn ($m) => $m->whereNull('ended_at')->select(['id', 'employee_profile_id', 'organizational_unit_id'])]),
            ])
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name', 'email'])
            ->map(function (User $u): array {
                $unitIds = [];
                if ($u->employeeProfile?->organizational_unit_id) {
                    $unitIds[] = (int) $u->employeeProfile->organizational_unit_id;
                }
                if ($u->employeeProfile?->memberships) {
                    foreach ($u->employeeProfile->memberships as $membership) {
                        if ($membership->organizational_unit_id) {
                            $unitIds[] = (int) $membership->organizational_unit_id;
                        }
                    }
                }

                return [
                    'id' => $u->id,
                    'label' => $u->employeeProfile?->full_name ?? $u->name,
                    'sublabel' => $u->employeeProfile?->job_title ?? $u->email,
                    'unit_ids' => array_values(array_unique($unitIds)),
                ];
            })
            ->all();
    }

    /**
     * Projects this one may depend on: only ones the person can see themselves.
     *
     * @return list<array{id: int, label: string}>
     */
    private function dependencyOptions(User $actor, Project $project): array
    {
        return Project::query()
            ->visibleTo($actor)
            ->whereNull('archived_at')
            ->whereKeyNot($project->id)
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'project_number', 'name'])
            ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])
            ->all();
    }

    /**
     * Both directions of the dependency list. A project the viewer cannot see is shown as
     * "restricted", never by name.
     *
     * @return array{depends_on: list<array<string, mixed>>, required_by: list<array<string, mixed>>}
     */
    private function dependencies(User $actor, Project $project): array
    {
        $labels = $this->statuses->labels('project');
        $upstream = $project->dependencies()->with('dependsOn')->get();
        $downstream = $project->dependents()->with('project')->get();

        $ids = $upstream->pluck('depends_on_project_id')->merge($downstream->pluck('project_id'))->unique()->all();
        $visible = $ids === [] ? [] : Project::query()->visibleTo($actor)->whereIn('projects.id', $ids)->pluck('projects.id')->map(fn ($id) => (int) $id)->all();

        $describe = fn (?Project $other, ?int $dependencyId, ?string $note) => in_array((int) $other?->id, $visible, true)
            ? [
                'id' => $dependencyId,
                'project_id' => $other->id,
                'project_number' => $other->project_number,
                'name' => $other->name,
                'status_label' => $labels[$other->status] ?? $other->status,
                'note' => $note,
                'restricted' => false,
            ]
            : ['id' => $dependencyId, 'project_id' => null, 'project_number' => null, 'name' => null, 'status_label' => null, 'note' => $note, 'restricted' => true];

        return [
            'depends_on' => $upstream->map(fn ($d) => $describe($d->dependsOn, $d->id, $d->note))->values()->all(),
            'required_by' => $downstream->map(fn ($d) => $describe($d->project, null, $d->note))->values()->all(),
        ];
    }

    /**
     * @return list<array{id: int, ticket_number: string, title: string, status: string, status_label: string, type: ?string, kind: ?string}>
     */
    private function relatedTickets(User $actor, int $projectId): array
    {
        if (! $actor->can('tickets.view')) {
            return [];
        }

        $labels = $this->statuses->labels('ticket');

        return Ticket::query()
            ->visibleTo($actor)
            ->where('project_id', $projectId)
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

    /**
     * @return list<array{id: int, plan_number: string, title: ?string, period_start: ?string, period_end: ?string, status: string, status_label: string}>
     */
    private function relatedWeeklyPlans(User $actor, int $projectId): array
    {
        if (! $actor->can('weekly_plans.view')) {
            return [];
        }

        $labels = $this->statuses->labels('weekly_plan');

        return WeeklyPlan::query()
            ->visibleTo($actor)
            ->where('project_id', $projectId)
            ->latest('period_start')
            ->limit(5)
            ->get()
            ->map(fn (WeeklyPlan $p) => [
                'id' => $p->id,
                'plan_number' => $p->plan_number,
                'title' => $p->title,
                'period_start' => $p->period_start?->toDateString(),
                'period_end' => $p->period_end?->toDateString(),
                'status' => $p->status,
                'status_label' => $labels[$p->status] ?? $p->status,
            ])->all();
    }

    /**
     * @return list<array{id: int, plan_number: string, title: ?string, period_start: ?string, period_end: ?string, status: string, status_label: string}>
     */
    private function relatedMonthlyPlans(User $actor, int $projectId): array
    {
        if (! $actor->can('monthly_plans.view')) {
            return [];
        }

        $labels = $this->statuses->labels('monthly_plan');

        return MonthlyPlan::query()
            ->visibleTo($actor)
            ->where('project_id', $projectId)
            ->latest('period_start')
            ->limit(5)
            ->get()
            ->map(fn (MonthlyPlan $p) => [
                'id' => $p->id,
                'plan_number' => $p->plan_number,
                'title' => $p->title,
                'period_start' => $p->period_start?->toDateString(),
                'period_end' => $p->period_end?->toDateString(),
                'status' => $p->status,
                'status_label' => $labels[$p->status] ?? $p->status,
            ])->all();
    }

    /**
     * @return list<array{id: int, meeting_number: string, title: string, starts_at: ?string, status: string, status_label: string}>
     */
    private function relatedMeetings(User $actor, int $projectId): array
    {
        if (! $actor->can('meetings.view')) {
            return [];
        }

        $labels = $this->statuses->labels('meeting');

        return Meeting::query()
            ->visibleTo($actor)
            ->where('project_id', $projectId)
            ->latest('starts_at')
            ->limit(5)
            ->get()
            ->map(fn (Meeting $m) => [
                'id' => $m->id,
                'meeting_number' => $m->meeting_number,
                'title' => $m->title,
                'starts_at' => $m->starts_at?->toDateTimeString(),
                'status' => $m->status,
                'status_label' => $labels[$m->status] ?? $m->status,
            ])->all();
    }
}
