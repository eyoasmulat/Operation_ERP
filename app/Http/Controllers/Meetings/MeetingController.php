<?php

namespace App\Http\Controllers\Meetings;

use App\Authorization\AccessResolver;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Meetings\MeetingNotesRequest;
use App\Http\Requests\Meetings\MeetingRequest;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Models\Organization;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Meetings\MeetingService;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MeetingController extends AccessController
{
    public function __construct(
        private readonly MeetingService $meetings,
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
        $taskId = $request->integer('task') ?: null;
        $mine = $request->boolean('mine');
        $labels = $this->statuses->labels('meeting');

        if ($taskId !== null && $projectId === null) {
            $task = Task::query()->find($taskId);
            if ($task?->project_id !== null) {
                $projectId = (int) $task->project_id;
            }
        }

        $meetings = Meeting::query()
            ->visibleTo($actor)
            ->with(['organizationalUnit:id,name', 'project:id,project_number,name', 'organizer:id,name'])
            ->withCount(['participants', 'actionItems'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(meetings.title) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(meetings.meeting_number) LIKE ?', ["%{$search}%"])))
            ->when($status !== '', fn (Builder $q) => $q->where('meetings.status', $status))
            ->when($projectId !== null, fn (Builder $q) => $q->where('meetings.project_id', $projectId))
            ->when($unitId !== null, fn (Builder $q) => $q->where('meetings.organizational_unit_id', $unitId))
            ->when($taskId !== null, fn (Builder $q) => $q->whereHas('actionItems', fn (Builder $a) => $a->where('task_id', $taskId)))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('meetings.organizer_user_id', $actor->id)
                ->orWhereHas('participants', fn (Builder $p) => $p->where('user_id', $actor->id))))
            ->orderByDesc('meetings.starts_at')
            ->orderByDesc('meetings.id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Meeting $m) => [
                'id' => $m->id,
                'meeting_number' => $m->meeting_number,
                'title' => $m->title,
                'starts_at' => $m->starts_at?->toDateTimeString(),
                'ends_at' => $m->ends_at?->toDateTimeString(),
                'location' => $m->location,
                'unit' => $m->organizationalUnit?->name,
                'project' => $m->project === null ? null : ['id' => $m->project->id, 'label' => "{$m->project->project_number} · {$m->project->name}"],
                'organizer' => $m->organizer?->name,
                'status' => $m->status,
                'status_label' => $labels[$m->status] ?? $m->status,
                'participants_count' => $m->participants_count,
                'action_items_count' => $m->action_items_count,
            ]);

        return Inertia::render('meetings/index', [
            'meetings' => $meetings,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'project' => $projectId,
                'unit' => $unitId,
                'task' => $taskId,
                'mine' => $mine,
            ],
            'statuses' => $labels,
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'can' => ['create' => $actor->can('create', Meeting::class)],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer'],
            'exclude_meeting_id' => ['nullable', 'integer'],
        ]);

        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $data['user_ids'] ?? []),
            fn (int $id): bool => $id > 0,
        )));

        if ($userIds === []) {
            $userIds = [(int) $request->user()->getKey()];
        }

        $excludeId = isset($data['exclude_meeting_id']) ? (int) $data['exclude_meeting_id'] : null;
        $date = Carbon::parse($data['date']);

        $busySlots = $this->meetings->busySlotsForDate($date, $userIds, $excludeId);
        $conflicts = [];

        if (! empty($data['starts_at'])) {
            $start = Carbon::parse($data['starts_at']);
            $end = ! empty($data['ends_at']) ? Carbon::parse($data['ends_at']) : null;
            $conflicts = $this->meetings->findScheduleConflicts($start, $end, $userIds, $excludeId);
        }

        return response()->json([
            'busy_slots' => $busySlots,
            'conflicts' => $conflicts,
        ]);
    }

    public function edit(Request $request, Meeting $meeting): Response
    {
        abort_if($meeting->isCancelled(), 403);

        return $this->form($request, $meeting);
    }

    public function store(MeetingRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();

        $draft = new Meeting([
            'organizational_unit_id' => $data['organizational_unit_id'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'organizer_user_id' => $data['organizer_user_id'] ?? $actor->id,
        ]);
        abort_unless($this->resolver->allows($actor, 'meetings.create', $draft), 403);

        try {
            $meeting = $this->meetings->create($data, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('meetings.show', $meeting)->with('status', 'Meeting created.');
    }

    public function update(MeetingRequest $request, Meeting $meeting): RedirectResponse
    {
        try {
            $this->meetings->update($meeting, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('meetings.show', $meeting)->with('status', 'Meeting saved.');
    }

    public function show(Request $request, Meeting $meeting): Response
    {
        $actor = $request->user();
        $labels = $this->statuses->labels('meeting');

        $meeting->load([
            'organizationalUnit:id,name',
            'project:id,project_number,name',
            'lead:id,number,first_name,last_name,company_name',
            'organization:id,number,name',
            'customer:id,number,organization_id,contact_id',
            'customer.organization:id,name',
            'customer.contact:id,first_name,last_name',
            'organizer:id,name',
            'participants.user:id,name',
            'actionItems.owner:id,name',
            'agendaItems',
            'actionItems.task:id,task_number,title',
            'attachments.uploader:id,name',
            'statusHistory.changedBy:id,name',
        ]);

        $next = $this->statuses->allowedFrom('meeting', $meeting->status)
            ->map(fn ($s) => ['key' => $s->key, 'label' => $s->label])
            ->values()->all();

        return Inertia::render('meetings/show', [
            'meeting' => [
                'id' => $meeting->id,
                'meeting_number' => $meeting->meeting_number,
                'title' => $meeting->title,
                'description' => $meeting->description,
                'starts_at' => $meeting->starts_at?->toDateTimeString(),
                'ends_at' => $meeting->ends_at?->toDateTimeString(),
                'location' => $meeting->location,
                'unit' => $meeting->organizationalUnit?->name,
                'project' => $meeting->project === null ? null : [
                    'id' => $meeting->project->id,
                    'label' => "{$meeting->project->project_number} · {$meeting->project->name}",
                ],
                'crm' => match ($meeting->crm_context_type) {
                    'customer' => $meeting->customer ? [
                        'type' => 'customer',
                        'id' => $meeting->customer->id,
                        'label' => "Customer {$meeting->customer->number} · {$meeting->customer->displayName()}",
                        'url' => "/crm/customers/{$meeting->customer->id}",
                    ] : null,
                    'lead' => $meeting->lead ? [
                        'type' => 'lead',
                        'id' => $meeting->lead->id,
                        'label' => "Lead {$meeting->lead->number} · {$meeting->lead->fullName()}",
                        'url' => "/crm/leads/{$meeting->lead->id}",
                    ] : null,
                    'organization' => $meeting->organization ? [
                        'type' => 'organization',
                        'id' => $meeting->organization->id,
                        'label' => "Organization {$meeting->organization->number} · {$meeting->organization->name}",
                        'url' => "/crm/organizations/{$meeting->organization->id}",
                    ] : null,
                    default => null,
                },
                'organizer' => $meeting->organizer?->name,
                'organizer_user_id' => $meeting->organizer_user_id,
                'agenda' => $meeting->agenda,
                'notes' => $meeting->notes,
                'decisions' => $meeting->decisions,
                'status' => $meeting->status,
                'status_label' => $labels[$meeting->status] ?? $meeting->status,
            ],
            'agenda_items' => $meeting->agendaItems->map(fn ($item) => [
                'id' => $item->id,
                'topic' => $item->topic,
                'decision' => $item->decision,
                'sort_order' => $item->sort_order,
            ])->values()->all(),
            'participants' => $meeting->participants->map(fn ($p) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'name' => $p->user?->name,
                'role' => $p->role,
            ])->values()->all(),
            'action_items' => $meeting->actionItems->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'notes' => $a->notes,
                'owner' => $a->owner?->name,
                'owner_user_id' => $a->owner_user_id,
                'due_date' => $a->due_date?->toDateString(),
                'status' => $a->status,
                'task' => $a->task === null ? null : ['id' => $a->task->id, 'label' => "{$a->task->task_number} · {$a->task->title}"],
                'terminal' => $a->isTerminal(),
            ])->values()->all(),
            'attachments' => $meeting->attachments->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'original_name' => $a->original_name,
                'size' => $a->size,
                'uploaded_by' => $a->uploader?->name,
            ])->values()->all(),
            'history' => $meeting->statusHistory->map(fn ($h) => [
                'id' => $h->id,
                'from' => $h->from_status === null ? null : ($labels[$h->from_status] ?? $h->from_status),
                'to' => $labels[$h->to_status] ?? $h->to_status,
                'reason' => $h->reason,
                'by' => $h->changedBy?->name,
                'at' => $h->created_at?->toDateTimeString(),
            ])->values()->all(),
            'next_statuses' => $next,
            'reason_required' => (array) config('meetings.statuses.reason_required'),
            'attachment_rules' => [
                'max_kb' => (int) config('meetings.attachments.max_kb'),
                'mimes' => (array) config('meetings.attachments.mimes'),
            ],
            'users' => User::query()->activeWithAnyPermission(['meetings.view', 'meetings.create', 'meetings.update', 'tasks.view'])->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all(),
            'can' => [
                'update' => Gate::allows('update', $meeting),
                'manageParticipants' => Gate::allows('manageParticipants', $meeting),
                'manageNotes' => Gate::allows('manageNotes', $meeting),
                'viewNotes' => Gate::allows('viewAny', MeetingNote::class),
                'createNote' => Gate::allows('createNote', $meeting),
                'manageActionItems' => Gate::allows('manageActionItems', $meeting),
                'changeStatus' => Gate::allows('changeStatus', $meeting),
                'manageAttachments' => Gate::allows('manageAttachments', $meeting),
                'createTask' => $actor->can('tasks.create'),
            ],
        ]);
    }

    public function updateNotes(MeetingNotesRequest $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('manageNotes', $meeting);

        try {
            $this->meetings->updateNotes($meeting, $request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Agenda saved.');
    }

    public function changeStatus(Request $request, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('changeStatus', $meeting);
        $data = $request->validate([
            'status' => ['required', 'string', 'max:50'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->meetings->changeStatus($meeting, $data['status'], $data['reason'] ?? null, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        $labels = $this->statuses->labels('meeting');
        $label = $labels[$data['status']] ?? $data['status'];

        return back()->with('status', "Meeting status updated to \"{$label}\".");
    }

    private function form(Request $request, ?Meeting $meeting): Response
    {
        $actor = $request->user();
        $prefillProject = $request->integer('project') ?: null;
        $prefillUnit = $request->integer('unit') ?: null;
        $prefillTask = $request->integer('task') ?: null;

        $prefillCrmType = $request->query('crm_context_type');
        $prefillLead = $request->integer('lead_id') ?: null;
        $prefillOrg = $request->integer('organization_id') ?: null;
        $prefillCustomer = $request->integer('customer_id') ?: null;

        if ($prefillLead) {
            $prefillCrmType = 'lead';
        } elseif ($prefillOrg) {
            $prefillCrmType = 'organization';
        } elseif ($prefillCustomer) {
            $prefillCrmType = 'customer';
        }

        if ($prefillTask !== null && $prefillProject === null) {
            $task = Task::query()->find($prefillTask);
            $prefillProject = $task?->project_id;
            $prefillUnit ??= $task?->organizational_unit_id;
        }

        if ($meeting !== null) {
            $meeting->load('participants');
        }

        $startDate = $this->toCarbon($request->query('date'))?->setTime(10, 0) ?? now()->addDay()->setTime(10, 0);
        $endDate = (clone $startDate)->addHour();

        return Inertia::render('meetings/form', [
            'meeting' => $meeting === null ? null : [
                'id' => $meeting->id,
                'title' => $meeting->title,
                'description' => $meeting->description,
                'starts_at' => $meeting->starts_at?->format('Y-m-d\TH:i'),
                'ends_at' => $meeting->ends_at?->format('Y-m-d\TH:i'),
                'location' => $meeting->location,
                'organizational_unit_id' => $meeting->project_id || $meeting->crm_context_type ? null : $meeting->organizational_unit_id,
                'project_id' => $meeting->project_id,
                'crm_context_type' => $meeting->crm_context_type,
                'lead_id' => $meeting->lead_id,
                'organization_id' => $meeting->organization_id,
                'customer_id' => $meeting->customer_id,
                'organizer_user_id' => $meeting->organizer_user_id,
                'agenda' => $meeting->agenda,
                'notes' => $meeting->notes,
                'decisions' => $meeting->decisions,
                'participants' => $meeting->participants->map(fn ($p) => [
                    'user_id' => $p->user_id,
                    'role' => $p->role,
                ])->values()->all(),
            ],
            'defaults' => [
                'project_id' => $prefillProject,
                'organizational_unit_id' => ($prefillProject || $prefillCrmType) ? null : $prefillUnit,
                'crm_context_type' => $prefillCrmType,
                'lead_id' => $prefillLead,
                'organization_id' => $prefillOrg,
                'customer_id' => $prefillCustomer,
                'organizer_user_id' => $actor->id,
                'starts_at' => $startDate->format('Y-m-d\TH:i'),
                'ends_at' => $endDate->format('Y-m-d\TH:i'),
            ],
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
            'users' => User::query()->activeWithAnyPermission(['meetings.view', 'meetings.create', 'meetings.update', 'tasks.view'])->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all(),
            'crm_options' => [
                'customers' => Customer::query()->accessibleBy($actor, 'crm_customers.view')->with(['organization:id,name', 'contact:id,first_name,last_name'])->latest()->limit(200)->get()
                    ->map(fn (Customer $c) => ['id' => $c->id, 'label' => "{$c->number} — {$c->displayName()}"])->all(),
                'leads' => Lead::query()->accessibleBy($actor, 'crm_leads.view')->latest()->limit(200)->get(['id', 'number', 'first_name', 'last_name', 'company_name'])
                    ->map(fn (Lead $l) => ['id' => $l->id, 'label' => "{$l->number} — {$l->fullName()}".($l->company_name ? " ({$l->company_name})" : '')])->all(),
                'organizations' => Organization::query()->accessibleBy($actor, 'crm_organizations.view')->latest()->limit(200)->get(['id', 'number', 'name'])
                    ->map(fn (Organization $o) => ['id' => $o->id, 'label' => "{$o->number} — {$o->name}"])->all(),
            ],
            'participant_roles' => (array) config('meetings.participant_roles'),
        ]);
    }
}
