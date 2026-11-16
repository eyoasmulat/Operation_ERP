<?php

namespace App\Http\Controllers\Tickets;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Tickets\TicketRequest;
use App\Models\Customer;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use App\Services\StatusTransitions;
use App\Services\Tasks\TaskAccess;
use App\Services\Tickets\TicketService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TicketController extends AccessController
{
    public function __construct(
        private readonly TicketService $tickets,
        private readonly StatusTransitions $statuses,
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $projectAccess,
        private readonly TaskAccess $taskAccess,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $search = Str::lower(trim((string) $request->query('search', '')));
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $severity = trim((string) $request->query('severity', ''));
        $typeId = $request->integer('type') ?: null;
        $kind = trim((string) $request->query('kind', ''));
        $projectId = $request->integer('project') ?: null;
        $taskId = $request->integer('task') ?: null;
        $customerId = $request->integer('customer') ?: null;
        $mine = $request->boolean('mine');
        $unitId = $request->integer('unit') ?: null;
        $labels = $this->statuses->labels('ticket');
        $closed = (array) config('tickets.statuses.closed');
        $today = now()->toDateString();
        $deadline = trim((string) $request->query('deadline', ''));
        $open = $request->boolean('open'); // every ticket that is not closed (dashboard drill-down)

        $tickets = Ticket::query()
            ->visibleTo($actor)
            ->with(['type:id,name,code,kind', 'project:id,project_number,name', 'owner:id,name', 'reporter:id,name', 'customer'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(tickets.title) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(tickets.ticket_number) LIKE ?', ["%{$search}%"])))
            ->when($status !== '', fn (Builder $q) => $q->where('tickets.status', $status))
            ->when($priority !== '', fn (Builder $q) => $q->where('tickets.priority', $priority))
            ->when($severity !== '', fn (Builder $q) => $q->where('tickets.severity', $severity))
            ->when($typeId !== null, fn (Builder $q) => $q->where('tickets.ticket_type_id', $typeId))
            ->when($kind !== '', fn (Builder $q) => $q->whereHas('type', fn (Builder $t) => $t->where('kind', $kind)))
            ->when($projectId !== null, fn (Builder $q) => $q->where('tickets.project_id', $projectId))
            ->when($taskId !== null, fn (Builder $q) => $q->where('tickets.task_id', $taskId))
            ->when($customerId !== null, fn (Builder $q) => $q->where('tickets.customer_id', $customerId))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('tickets.owner_user_id', $actor->id)
                ->orWhere('tickets.reporter_user_id', $actor->id)))
            ->when($unitId !== null, fn (Builder $q) => $q->where('tickets.organizational_unit_id', $unitId))
            ->when($deadline === 'overdue', fn (Builder $q) => $q->whereNotIn('tickets.status', $closed)->where('tickets.target_resolution_on', '<', $today))
            ->when($open, fn (Builder $q) => $q->whereNotIn('tickets.status', $closed))
            ->orderByDesc('tickets.id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Ticket $t) => [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'title' => $t->title,
                'type' => $t->type === null ? null : ['name' => $t->type->name, 'kind' => $t->type->kind],
                'project' => $t->project === null ? null : ['id' => $t->project->id, 'label' => "{$t->project->project_number} · {$t->project->name}"],
                'owner' => $t->owner?->name,
                'customer' => $t->customer?->displayName(),
                'reporter' => $t->reporter?->name,
                'status' => $t->status,
                'status_label' => $labels[$t->status] ?? $t->status,
                'priority' => $t->priority,
                'severity' => $t->severity,
                'target_resolution_on' => $t->target_resolution_on?->toDateString(),
                'overdue' => $t->isOverdue(),
            ]);

        return Inertia::render('tickets/index', [
            'tickets' => $tickets,
            'filters' => [
                'search' => $search, 'status' => $status, 'priority' => $priority, 'severity' => $severity,
                'type' => $typeId, 'kind' => $kind, 'project' => $projectId, 'task' => $taskId,
                'mine' => $mine, 'unit' => $unitId, 'deadline' => $deadline, 'open' => $open,
            ],
            'types' => TicketType::query()->orderBy('name')->get(['id', 'name', 'kind', 'is_active'])
                ->map(fn (TicketType $t) => ['id' => $t->id, 'name' => $t->name, 'kind' => $t->kind, 'is_active' => $t->is_active])->all(),
            'kinds' => (array) config('tickets.kinds'),
            'statuses' => $labels,
            'priorities' => (array) config('tickets.priorities'),
            'severities' => (array) config('tickets.severities'),
            'units' => OrganizationalUnit::query()
                ->whereIn('id', Ticket::query()->visibleTo($actor)->select('tickets.organizational_unit_id'))
                ->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'can' => [
                'create' => $actor->can('create', Ticket::class),
                'manageTypes' => $actor->can('tickets.manage_types'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Ticket $ticket): Response
    {
        return $this->form($request, $ticket);
    }

    public function store(TicketRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        $project = empty($data['project_id']) ? null : Project::query()->findOrFail($data['project_id']);
        $task = empty($data['task_id']) ? null : Task::query()->findOrFail($data['task_id']);

        if ($project !== null) {
            abort_unless($this->projectAccess->allows($actor, 'projects.view', $project), 403);
        }

        if ($task !== null) {
            abort_unless($this->taskAccess->allows($actor, 'tasks.view', $task), 403);
        }

        $draft = new Ticket([
            'project_id' => $project?->id ?? $task?->project_id,
            'organizational_unit_id' => $project?->organizational_unit_id ?? ($data['organizational_unit_id'] ?? $task?->organizational_unit_id),
            'owner_user_id' => $data['owner_user_id'] ?? $actor->id,
            'reporter_user_id' => $actor->id,
        ]);
        abort_unless($this->resolver->allows($actor, 'tickets.create', $draft), 403);

        try {
            $ticket = $this->tickets->create($data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('tickets.show', $ticket)->with('status', 'Ticket created.');
    }

    public function update(TicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validated();

        if ($this->touchesPeople($data, $ticket)) {
            Gate::authorize('assign', $ticket);
        }

        try {
            $this->tickets->update($ticket, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('tickets.show', $ticket)->with('status', 'Ticket saved.');
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        $actor = $request->user();
        $labels = $this->statuses->labels('ticket');

        $ticket->load([
            'type:id,name,code,kind', 'project:id,project_number,name', 'task:id,task_number,title',
            'organizationalUnit:id,name', 'reporter:id,name', 'owner:id,name', 'reviewer:id,name', 'customer',
            'statusHistory.changedBy:id,name', 'comments.user:id,name',
        ]);

        $next = $this->statuses->allowedFrom('ticket', $ticket->status)
            ->map(fn ($s) => ['key' => $s->key, 'label' => $s->label])
            ->values()->all();

        return Inertia::render('tickets/show', [
            'ticket' => [
                'id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'title' => $ticket->title,
                'description' => $ticket->description,
                'status' => $ticket->status,
                'status_label' => $labels[$ticket->status] ?? $ticket->status,
                'severity' => $ticket->severity,
                'priority' => $ticket->priority,
                'type' => $ticket->type === null ? null : [
                    'id' => $ticket->type->id,
                    'name' => $ticket->type->name,
                    'code' => $ticket->type->code,
                    'kind' => $ticket->type->kind,
                ],
                'unit' => $ticket->organizationalUnit?->name,
                'project' => $ticket->project === null ? null : ['id' => $ticket->project->id, 'label' => "{$ticket->project->project_number} · {$ticket->project->name}"],
                'task' => $ticket->task === null ? null : ['id' => $ticket->task->id, 'label' => "{$ticket->task->task_number} · {$ticket->task->title}"],
                'customer' => $ticket->customer === null ? null : ['id' => $ticket->customer->id, 'label' => $ticket->customer->displayName()],
                'reporter' => $ticket->reporter?->name,
                'owner' => $ticket->owner?->name,
                'reviewer' => $ticket->reviewer?->name,
                'reported_on' => $ticket->reported_on?->toDateString(),
                'target_resolution_on' => $ticket->target_resolution_on?->toDateString(),
                'likelihood' => $ticket->likelihood,
                'impact' => $ticket->impact,
                'investigation_notes' => $ticket->investigation_notes,
                'root_cause' => $ticket->root_cause,
                'resolution' => $ticket->resolution,
                'closure_notes' => $ticket->closure_notes,
                'overdue' => $ticket->isOverdue(),
                'closed' => $ticket->isClosed(),
                'first_response_due_at' => $ticket->first_response_due_at?->toIso8601String(),
                'first_responded_at' => $ticket->first_responded_at?->toIso8601String(),
                'resolution_due_at' => $ticket->resolution_due_at?->toIso8601String(),
                'sla_status' => $ticket->sla_status,
                'sla_breached' => (bool) $ticket->sla_breached,
                'sla_breached_at' => $ticket->sla_breached_at?->toIso8601String(),
                'is_response_breached' => $ticket->isResponseBreached(),
                'is_resolution_breached' => $ticket->isResolutionBreached(),
                'history' => $ticket->statusHistory->map(fn ($h) => [
                    'id' => $h->id,
                    'from' => $h->from_status,
                    'to' => $h->to_status,
                    'reason' => $h->reason,
                    'by' => $h->changedBy?->name,
                    'at' => $h->created_at?->toIso8601String(),
                ])->all(),
                'comments' => $ticket->comments->map(fn ($c) => [
                    'id' => $c->id,
                    'body' => $c->body,
                    'by' => $c->user?->name,
                    'at' => $c->created_at?->toIso8601String(),
                ])->all(),
            ],
            'next_statuses' => $next,
            'can' => [
                'update' => ! $ticket->isClosed() && Gate::allows('update', $ticket),
                'changeStatus' => Gate::allows('changeStatus', $ticket),
                'comment' => Gate::allows('view', $ticket),
            ],
        ]);
    }

    public function changeStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'max:50'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->tickets->changeStatus($ticket, $data['status'], $data['reason'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Ticket status updated.');
    }

    public function storeComment(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        try {
            $this->tickets->addComment($ticket, $data['body'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Comment added.');
    }

    private function form(Request $request, ?Ticket $ticket): Response
    {
        $actor = $request->user();
        $prefillProject = $request->integer('project') ?: null;
        $prefillTask = $request->integer('task') ?: null;

        return Inertia::render('tickets/form', [
            'ticket' => $ticket === null ? null : [
                'id' => $ticket->id,
                'ticket_type_id' => $ticket->ticket_type_id,
                'title' => $ticket->title,
                'description' => $ticket->description,
                'severity' => $ticket->severity,
                'priority' => $ticket->priority,
                'organizational_unit_id' => $ticket->organizational_unit_id,
                'project_id' => $ticket->project_id,
                'task_id' => $ticket->task_id,
                'customer_id' => $ticket->customer_id,
                'owner_user_id' => $ticket->owner_user_id,
                'reviewer_user_id' => $ticket->reviewer_user_id,
                'reported_on' => $ticket->reported_on?->toDateString(),
                'target_resolution_on' => $ticket->target_resolution_on?->toDateString(),
                'likelihood' => $ticket->likelihood,
                'impact' => $ticket->impact,
                'investigation_notes' => $ticket->investigation_notes,
                'root_cause' => $ticket->root_cause,
                'resolution' => $ticket->resolution,
                'closure_notes' => $ticket->closure_notes,
                'first_response_due_at' => $ticket->first_response_due_at?->toDateTimeLocalString(),
                'resolution_due_at' => $ticket->resolution_due_at?->toDateTimeLocalString(),
            ],
            'defaults' => [
                'project_id' => $prefillProject,
                'task_id' => $prefillTask,
                'customer_id' => $request->integer('customer_id') ?: null,
            ],
            'types' => TicketType::query()->active()->orderBy('name')->get(['id', 'name', 'code', 'kind'])
                ->map(fn (TicketType $t) => ['id' => $t->id, 'name' => $t->name, 'code' => $t->code, 'kind' => $t->kind])->all(),
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'tasks' => Task::query()->visibleTo($actor)->orderByDesc('id')->limit(300)->get(['id', 'task_number', 'title', 'project_id'])
                ->map(fn (Task $t) => ['id' => $t->id, 'label' => "{$t->task_number} · {$t->title}", 'project_id' => $t->project_id])->all(),
            'users' => User::query()->whereNull('deactivated_at')->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all(),
            'priorities' => (array) config('tickets.priorities'),
            'severities' => (array) config('tickets.severities'),
            'sla_policies' => (array) config('tickets.sla'),
            'customers' => $actor->can('viewAny', Customer::class)
                ? Customer::query()->orderBy('id')->limit(500)->get()->map(fn (Customer $c) => ['id' => $c->id, 'label' => $c->displayName()])->all()
                : [],
            'likelihoods' => (array) config('tickets.likelihood'),
            'impacts' => (array) config('tickets.impact'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function touchesPeople(array $data, Ticket $ticket): bool
    {
        foreach (['owner_user_id', 'reviewer_user_id'] as $field) {
            if (array_key_exists($field, $data) && (int) ($data[$field] ?? 0) !== (int) ($ticket->{$field} ?? 0)) {
                return true;
            }
        }

        return false;
    }
}
