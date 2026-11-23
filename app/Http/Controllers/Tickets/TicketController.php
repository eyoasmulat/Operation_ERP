<?php

namespace App\Http\Controllers\Tickets;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Tickets\TicketRequest;
use App\Models\Customer;
use App\Models\Lookup;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Status;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Audit\AuditAccessLogger;
use App\Services\Projects\ProjectAccess;
use App\Services\StatusTransitions;
use App\Services\Tasks\TaskAccess;
use App\Services\Tickets\TicketAccess;
use App\Services\Tickets\TicketPayloads;
use App\Services\Tickets\TicketService;
use App\Services\Tickets\TicketTableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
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
        $isBpoOnly = app(TicketTableQuery::class)->isBpoOnlyUser($actor);
        $workflowArea = $isBpoOnly ? Ticket::WORKFLOW_BPO : trim((string) $request->query('workflow_area', ''));
        $ticketLabels = $this->statuses->labels('ticket');
        $bpoLabels = $this->statuses->labels('bpo_ticket');
        $labels = $workflowArea === Ticket::WORKFLOW_BPO
            ? $bpoLabels
            : ($workflowArea !== '' ? $ticketLabels : [...$ticketLabels, ...$bpoLabels]);
        $closed = array_values(array_unique([
            ...Status::closedKeys('ticket', (array) config('tickets.statuses.closed', ['closed', 'cancelled'])),
            ...Status::closedKeys('bpo_ticket', []),
        ]));
        $today = now()->toDateString();
        $deadline = trim((string) $request->query('deadline', ''));
        $open = $request->boolean('open'); // every ticket that is not closed (dashboard drill-down)
        $categoryId = $request->integer('category') ?: null;
        $assigneeId = $request->integer('assignee') ?: null;
        $slaStatus = trim((string) $request->query('sla_status', ''));

        $tickets = Ticket::query()
            ->visibleTo($actor)
            ->with(['type:id,name,code,kind', 'category:id,name,code,color', 'project:id,project_number,name', 'owner:id,name', 'reporter:id,name', 'assignees:id,name', 'customer'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(tickets.title) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(tickets.ticket_number) LIKE ?', ["%{$search}%"])))
            ->when($workflowArea !== '', fn (Builder $q) => $q->where('tickets.workflow_area', $workflowArea))
            ->when($status !== '', fn (Builder $q) => $q->where('tickets.status', $status))
            ->when($priority !== '', fn (Builder $q) => $q->where('tickets.priority', $priority))
            ->when($severity !== '', fn (Builder $q) => $q->where('tickets.severity', $severity))
            ->when($typeId !== null, fn (Builder $q) => $q->where('tickets.ticket_type_id', $typeId))
            ->when($kind !== '', fn (Builder $q) => $q->whereHas('type', fn (Builder $t) => $t->where('kind', $kind)))
            ->when($projectId !== null, fn (Builder $q) => $q->where('tickets.project_id', $projectId))
            ->when($taskId !== null, fn (Builder $q) => $q->where('tickets.task_id', $taskId))
            ->when($customerId !== null, fn (Builder $q) => $q->where('tickets.customer_id', $customerId))
            ->when($categoryId !== null, fn (Builder $q) => $q->where('tickets.ticket_category_id', $categoryId))
            ->when($assigneeId !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('tickets.owner_user_id', $assigneeId)
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $assigneeId))))
            ->when($slaStatus !== '', fn (Builder $q) => $slaStatus === 'breached'
                ? $q->where('tickets.sla_breached', true)
                : $q->where('tickets.sla_status', $slaStatus))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('tickets.owner_user_id', $actor->id)
                ->orWhere('tickets.reporter_user_id', $actor->id)
                ->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $actor->id))))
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
                'category' => $t->category === null ? null : ['id' => $t->category->id, 'name' => $t->category->name, 'color' => $t->category->color],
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
                'search' => $search, 'status' => $status, 'workflow_area' => $workflowArea, 'priority' => $priority, 'severity' => $severity,
                'type' => $typeId, 'kind' => $kind, 'project' => $projectId, 'task' => $taskId,
                'mine' => $mine, 'unit' => $unitId, 'deadline' => $deadline, 'open' => $open,
                'category' => $categoryId, 'assignee' => $assigneeId, 'sla_status' => $slaStatus,
            ],
            'isBpoOnly' => $isBpoOnly,
            'types' => TicketType::query()->orderBy('name')->get(['id', 'name', 'kind', 'is_active'])
                ->map(fn (TicketType $t) => ['id' => $t->id, 'name' => $t->name, 'kind' => $t->kind, 'is_active' => $t->is_active])->all(),
            'statuses' => $labels,
            'reasonRequiredStatuses' => $workflowArea === Ticket::WORKFLOW_BPO
                ? Status::reasonRequiredKeys('bpo_ticket', [])
                : array_values(array_unique([
                    ...Status::reasonRequiredKeys('ticket', (array) config('tickets.statuses.reason_required', [])),
                    ...Status::reasonRequiredKeys('bpo_ticket', []),
                ])),
            'resolvedStatuses' => $workflowArea === Ticket::WORKFLOW_BPO
                ? Status::resolvedKeys('bpo_ticket', [])
                : array_values(array_unique([
                    ...Status::resolvedKeys('ticket', ['resolved']),
                    ...Status::resolvedKeys('bpo_ticket', []),
                ])),
            'priorities' => Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'),
            'severities' => Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities'),
            'units' => OrganizationalUnit::query()
                ->whereIn('id', Ticket::query()->visibleTo($actor)->select('tickets.organizational_unit_id'))
                ->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'categories' => $this->activeCategoriesPayload(),
            'fieldDefinitions' => $this->activeFieldDefinitionsPayload(),
            'users' => User::query()
                ->activeWithAnyPermission($workflowArea === Ticket::WORKFLOW_BPO
                    ? ['bpo_tickets.view', 'bpo_tickets.view_all', 'bpo_tickets.create', 'bpo_tickets.manage']
                    : ['tickets.view', 'tickets.create', 'bpo_tickets.view', 'bpo_tickets.create', 'bpo_tickets.manage'])
                ->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all(),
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

        $ticketAccess = app(TicketAccess::class);
        $isBpoCreate = ($data['workflow_area'] ?? null) === Ticket::WORKFLOW_BPO
            || (empty($data['workflow_area']) && $project === null && $task === null && empty($data['ticket_type_id']));

        $draft = new Ticket([
            'workflow_area' => $isBpoCreate ? Ticket::WORKFLOW_BPO : ($data['workflow_area'] ?? ($project !== null || $task !== null ? Ticket::WORKFLOW_PROJECT : Ticket::WORKFLOW_DEPARTMENT)),
            'project_id' => $project?->id ?? $task?->project_id,
            'organizational_unit_id' => $project?->organizational_unit_id ?? ($data['organizational_unit_id'] ?? $task?->organizational_unit_id),
            'owner_user_id' => $actor->id,
            'reporter_user_id' => $actor->id,
        ]);

        if ($isBpoCreate) {
            abort_unless($ticketAccess->hasBpoCreate($actor), 403);
            $data['workflow_area'] = Ticket::WORKFLOW_BPO;
        } else {
            abort_unless($this->resolver->allows($actor, 'tickets.create', $draft), 403);
        }

        $this->authorizePeopleChanges($data, $draft);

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

        $this->authorizePeopleChanges($data, $ticket);

        try {
            $this->tickets->update($ticket, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('tickets.show', $ticket)->with('status', 'Ticket saved.');
    }

    public function destroy(Request $request, Ticket $ticket): RedirectResponse
    {
        try {
            $this->tickets->delete($ticket, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('tickets.index')->with('status', 'Ticket deleted.');
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        return Inertia::render('tickets/show', $this->ticketDetailPayload($ticket));
    }

    public function quick(Ticket $ticket): JsonResponse
    {
        return response()->json($this->ticketDetailPayload($ticket));
    }

    public function storeAttachment(Request $request, Ticket $ticket): RedirectResponse
    {
        $request->validate([
            'attachment' => ['required', 'file', 'max:5120', TicketAttachment::mimesRule()],
            'kind' => ['nullable', 'string', 'in:attachment,evidence'],
        ]);

        try {
            $this->tickets->storeAttachment(
                $ticket,
                $request->file('attachment'),
                $request->user(),
                (string) $request->input('kind', TicketAttachment::KIND_ATTACHMENT)
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Attachment uploaded.');
    }

    public function downloadAttachment(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        abort_unless((int) $attachment->ticket_id === (int) $ticket->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        app(AuditAccessLogger::class)->downloaded('ticket.attachment_downloaded', $attachment, request()->user(), [
            'filename' => $attachment->original_name,
            'ticket_id' => $ticket->id,
        ]);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }

    public function destroyAttachment(Request $request, Ticket $ticket, TicketAttachment $attachment): RedirectResponse
    {
        abort_unless((int) $attachment->ticket_id === (int) $ticket->id, 404);

        try {
            $this->tickets->deleteAttachment($attachment, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Attachment removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketDetailPayload(Ticket $ticket): array
    {
        $actor = request()->user();
        $entityType = $ticket->statusEntityType();
        $labels = $this->statuses->labels($entityType);

        $ticket->load([
            'type:id,name,code,kind',
            'category:id,name,code,color,scope',
            'project:id,project_number,name',
            'task:id,task_number,title',
            'organizationalUnit:id,name',
            'reporter:id,name',
            'owner:id,name',
            'reviewer:id,name',
            'assignees:id,name',
            'customer',
            'fieldValues.definition:id,key,name,field_type',
            'attachments.uploader:id,name',
            'escalationLogs.rule:id,name,trigger_type',
            'statusHistory.changedBy:id,name',
            'comments.user:id,name',
        ]);

        $next = $this->statuses->allowedFrom($entityType, $ticket->status)
            ->map(fn ($s) => ['key' => $s->key, 'label' => $s->label])
            ->values()->all();

        return [
            'ticket' => [
                'id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'workflow_area' => $ticket->workflow_area,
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
                'category' => $ticket->category === null ? null : [
                    'id' => $ticket->category->id,
                    'name' => $ticket->category->name,
                    'code' => $ticket->category->code,
                    'color' => $ticket->category->color,
                ],
                'unit' => $ticket->organizationalUnit?->name,
                'project' => $ticket->project === null ? null : ['id' => $ticket->project->id, 'label' => "{$ticket->project->project_number} · {$ticket->project->name}"],
                'task' => $ticket->task === null ? null : ['id' => $ticket->task->id, 'label' => "{$ticket->task->task_number} · {$ticket->task->title}"],
                'customer' => $ticket->customer === null ? null : ['id' => $ticket->customer->id, 'label' => $ticket->customer->displayName()],
                'reporter' => $ticket->reporter?->name,
                'owner' => $ticket->owner?->name,
                'reviewer' => $ticket->reviewer?->name,
                'assignees' => $ticket->assignees->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->all(),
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
                'field_values' => $ticket->fieldValues->map(fn ($fv) => [
                    'id' => $fv->id,
                    'definition_id' => $fv->ticket_field_definition_id,
                    'key' => $fv->definition?->key,
                    'name' => $fv->definition?->name,
                    'value' => $fv->displayValue(),
                ])->all(),
                'attachments' => $ticket->attachments->map(fn (TicketAttachment $a) => [
                    'id' => $a->id,
                    'original_name' => $a->original_name,
                    'mime_type' => $a->mime_type,
                    'size_bytes' => $a->size_bytes,
                    'kind' => $a->kind,
                    'uploaded_by' => $a->uploader?->name,
                    'created_at' => $a->created_at?->toIso8601String(),
                    'download_url' => route('tickets.attachments.download', [$ticket->id, $a->id]),
                ])->all(),
                'escalation_logs' => $ticket->escalationLogs->map(fn ($log) => [
                    'id' => $log->id,
                    'rule_name' => $log->rule?->name,
                    'trigger_type' => $log->rule?->trigger_type,
                    'triggered_at' => $log->triggered_at?->toIso8601String(),
                ])->all(),
                'history' => $ticket->statusHistory->map(fn ($h) => [
                    'id' => $h->id,
                    'from' => $h->from_status,
                    'to' => $h->to_status,
                    'reason' => $h->reason,
                    'by' => $h->changedBy?->name,
                    'at' => $h->created_at?->toIso8601String(),
                ])->all(),
                'comments' => $ticket->comments
                    ->filter(fn ($c) => ($c->visibility ?? TicketComment::VISIBILITY_PUBLIC) === TicketComment::VISIBILITY_PUBLIC || ($actor && $actor->can('tickets.view')))
                    ->values()
                    ->map(fn ($c) => [
                        'id' => $c->id,
                        'body' => $c->body,
                        'visibility' => $c->visibility ?? TicketComment::VISIBILITY_PUBLIC,
                        'mentioned_user_ids' => $c->mentioned_user_ids ?? [],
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
        ];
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

        $labels = $this->statuses->labels($ticket->statusEntityType());
        $label = $labels[$data['status']] ?? $data['status'];

        return back()->with('status', "Ticket status updated to \"{$label}\".");
    }

    public function storeComment(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'visibility' => ['nullable', 'string', Rule::in(TicketComment::VISIBILITIES)],
        ]);

        try {
            $this->tickets->addComment(
                $ticket,
                $data['body'],
                $request->user(),
                (string) ($data['visibility'] ?? TicketComment::VISIBILITY_PUBLIC)
            );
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

        $ticket?->loadMissing(['assignees:id', 'fieldValues']);

        $fieldValuesMap = [];
        if ($ticket !== null) {
            foreach ($ticket->fieldValues as $fv) {
                $fieldValuesMap[(string) $fv->ticket_field_definition_id] = $fv->displayValue();
            }
        }

        $ticketAccess = app(TicketAccess::class);

        return Inertia::render('tickets/form', [
            'ticket' => $ticket === null ? null : [
                'id' => $ticket->id,
                'workflow_area' => $ticket->workflow_area,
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
                'ticket_category_id' => $ticket->ticket_category_id,
                'assignee_ids' => $ticket->assignees->pluck('id')->all(),
                'field_values' => $fieldValuesMap,
            ],
            'defaults' => [
                'project_id' => $prefillProject,
                'task_id' => $prefillTask,
                'customer_id' => $request->integer('customer_id') ?: null,
            ],
            'canCreateBpo' => $ticketAccess->hasBpoCreate($actor),
            'canCreateRegular' => $ticketAccess->hasRegularCreate($actor) || $actor->can('tickets.create'),
            'types' => TicketType::query()->active()->orderBy('name')->get(['id', 'name', 'code', 'kind'])
                ->map(fn (TicketType $t) => ['id' => $t->id, 'name' => $t->name, 'code' => $t->code, 'kind' => $t->kind])->all(),
            'categories' => $this->activeCategoriesPayload(),
            'fieldDefinitions' => $this->activeFieldDefinitionsPayload(),
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'tasks' => Task::query()->visibleTo($actor)->orderByDesc('id')->limit(300)->get(['id', 'task_number', 'title', 'project_id'])
                ->map(fn (Task $t) => ['id' => $t->id, 'label' => "{$t->task_number} · {$t->title}", 'project_id' => $t->project_id])->all(),
            'users' => User::query()
                ->activeWithAnyPermission(['tickets.change_status', 'tickets.update', 'tickets.assign', 'bpo_tickets.manage'], array_filter([$ticket?->reviewer_user_id]))
                ->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all(),
            'bpoAssignees' => $ticketAccess->assignableUsersFor($actor, Ticket::WORKFLOW_BPO, $ticket),
            'regularAssignees' => $ticketAccess->assignableUsersFor($actor, Ticket::WORKFLOW_PROJECT, $ticket),
            'priorities' => Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'),
            'severities' => Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities'),
            'sla_policies' => (array) config('tickets.sla'),
            'customers' => $actor->can('viewAny', Customer::class)
                ? Customer::query()->orderBy('id')->limit(500)->get()->map(fn (Customer $c) => ['id' => $c->id, 'label' => $c->displayName()])->all()
                : [],
            'likelihoods' => (array) config('tickets.likelihood'),
            'impacts' => (array) config('tickets.impact'),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activeCategoriesPayload(): array
    {
        return TicketPayloads::activeCategories();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activeFieldDefinitionsPayload(): array
    {
        return TicketPayloads::activeFieldDefinitions();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function authorizePeopleChanges(array $data, Ticket $ticket): void
    {
        if ($this->touchesPeople($data, $ticket)) {
            Gate::authorize('assign', $ticket);
        }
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

        if (array_key_exists('assignee_ids', $data)) {
            $incoming = array_values(array_map('intval', (array) ($data['assignee_ids'] ?? [])));
            sort($incoming);
            $existing = $ticket->exists ? $ticket->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all() : [];
            sort($existing);

            // Allow a create-only user to self-assign without needing tickets.assign / bpo_tickets.manage.
            $isSelfOnlyOnCreate = ! $ticket->exists && $incoming === [(int) $ticket->owner_user_id];

            if (! $isSelfOnlyOnCreate && $incoming !== $existing) {
                return true;
            }
        }

        return false;
    }
}
