<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lookup;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Crm\CrmTicketService;
use App\Services\StatusTransitions;
use App\Services\Tickets\TicketPayloads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    public function __construct(
        private readonly CrmTicketService $crmTickets,
        private readonly StatusTransitions $statuses,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.view') || $actor->can('crm_customers.view'))) {
            abort(403);
        }

        $filters = [
            'queue' => $request->query('queue', ''),
            'search' => $request->query('search', ''),
            'status' => $request->query('status', ''),
            'priority' => $request->query('priority', ''),
            'channel' => $request->query('channel', ''),
            'sla_status' => $request->query('sla_status', ''),
            'customer_id' => $request->integer('customer_id') ?: null,
            'organization_id' => $request->integer('organization_id') ?: null,
            'category' => $request->integer('category') ?: null,
        ];

        $priorities = Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities');
        $severities = Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities');

        return Inertia::render('crm/tickets/index', [
            'filters' => $filters,
            'metrics' => $this->crmTickets->metrics($actor),
            'channels' => CrmTicketService::CHANNELS,
            'priorities' => $priorities,
            'severities' => $severities,
            'statuses' => $this->statuses->labels('ticket'),
            'categories' => $this->crmCategoriesPayload(),
            'fieldDefinitions' => $this->activeFieldDefinitionsPayload(),
            'types' => TicketType::query()->active()->orderBy('name')->get(['id', 'name', 'code', 'kind'])
                ->map(fn (TicketType $t) => ['id' => $t->id, 'name' => $t->name, 'code' => $t->code, 'kind' => $t->kind])->all(),
            'users' => $actor && ($actor->can('tickets.assign') || $actor->can('crm_customers.view'))
                ? User::query()->whereNull('deactivated_at')->orderBy('name')->limit(500)->get(['id', 'name'])
                    ->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->all()
                : [],
            'customers' => $actor && $actor->can('viewAny', Customer::class)
                ? Customer::query()->with(['organization:id,name', 'contact:id,first_name,last_name'])->limit(500)->get()
                    ->map(fn (Customer $c) => ['id' => $c->id, 'label' => $c->displayName()])->all()
                : [],
            'organizations' => $actor && $actor->can('crm_organizations.view')
                ? Organization::query()->orderBy('name')->limit(300)->get(['id', 'name'])
                    ->map(fn (Organization $o) => ['id' => $o->id, 'label' => $o->name])->all()
                : [],
            'can' => [
                'create' => $actor ? ($actor->can('tickets.create') || $actor->can('crm_customers.update')) : false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.create') || $actor->can('crm_customers.update'))) {
            abort(403);
        }

        $customerId = $request->integer('customer_id') ?: null;
        $organizationId = $request->integer('organization_id') ?: null;
        $contactId = $request->integer('contact_id') ?: null;
        $leadId = $request->integer('lead_id') ?: null;
        $opportunityId = $request->integer('opportunity_id') ?: null;

        $customers = Customer::query()
            ->with(['organization:id,name', 'contact:id,first_name,last_name'])
            ->get()
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->displayName(),
                'account_number' => $c->account_number,
                'contact_id' => $c->contact_id,
            ]);

        $organizations = Organization::query()
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name'])
            ->map(fn (Organization $o) => [
                'id' => $o->id,
                'name' => $o->name,
            ]);

        $contacts = Contact::query()
            ->with('organization:id,name')
            ->get()
            ->map(fn (Contact $ct) => [
                'id' => $ct->id,
                'name' => $ct->fullName(),
                'email' => $ct->email,
                'organization' => $ct->organization?->name,
            ]);

        $ticketTypes = TicketType::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'kind']);

        $users = User::query()
            ->whereNull('deactivated_at')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('crm/tickets/create', [
            'customers' => $customers,
            'organizations' => $organizations,
            'contacts' => $contacts,
            'ticketTypes' => $ticketTypes,
            'categories' => $this->crmCategoriesPayload(),
            'fieldDefinitions' => $this->activeFieldDefinitionsPayload(),
            'users' => $users,
            'channels' => CrmTicketService::CHANNELS,
            'priorities' => Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'),
            'severities' => Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities'),
            'likelihoods' => (array) config('tickets.likelihood'),
            'impacts' => (array) config('tickets.impact'),
            'preselected' => [
                'customer_id' => $customerId,
                'organization_id' => $organizationId,
                'contact_id' => $contactId,
                'lead_id' => $leadId,
                'opportunity_id' => $opportunityId,
                'priority' => $request->query('priority', 'medium'),
                'channel' => $request->query('channel', 'email'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.create') || $actor->can('crm_customers.update'))) {
            abort(403);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'ticket_type_id' => ['nullable', 'integer', 'exists:ticket_types,id'],
            'priority' => ['required', 'string', Rule::in(Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'))],
            'severity' => ['required', 'string', Rule::in(Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities'))],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'opportunity_id' => ['nullable', 'integer', 'exists:opportunities,id'],
            'channel' => ['nullable', 'string', 'in:email,portal,phone,chat,in_person'],
            'likelihood' => ['nullable', 'string', Rule::in((array) config('tickets.likelihood'))],
            'impact' => ['nullable', 'string', Rule::in((array) config('tickets.impact'))],
            'owner_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'target_resolution_on' => ['nullable', 'date'],
            'sla_response_due_at' => ['nullable', 'date'],
            'ticket_category_id' => ['nullable', 'integer', Rule::exists('ticket_categories', 'id')->where('is_active', true)],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
            'field_values' => ['nullable', 'array'],
            'field_values.*' => ['nullable', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:5120', TicketAttachment::mimesRule()],
        ]);

        if (! empty($data['assignee_ids']) || (! empty($data['owner_user_id']) && (int) $data['owner_user_id'] !== (int) $actor?->id)) {
            $draft = new Ticket([
                'owner_user_id' => $actor?->id,
                'reporter_user_id' => $actor?->id,
                'organizational_unit_id' => $actor?->organizational_unit_id,
            ]);
            Gate::authorize('assign', $draft);
        }

        $ticket = $this->crmTickets->create($data, $actor);

        if ($request->boolean('redirect_to_customer') && ! empty($data['customer_id'])) {
            return redirect()->route('crm.customers.show.section', ['customer' => $data['customer_id'], 'section' => 'tickets'])
                ->with('success', "Ticket {$ticket->ticket_number} created successfully.");
        }

        return redirect()->route('crm.tickets.show', $ticket)
            ->with('success', "Ticket {$ticket->ticket_number} created successfully.");
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        Gate::authorize('view', $ticket);
        $actor = $request->user();

        $ticket->load([
            'crmMeta.organization:id,name',
            'crmMeta.contact',
            'crmMeta.lead',
            'crmMeta.opportunity',
            'customer.organization',
            'customer.contact',
            'type',
            'category:id,name,code,color',
            'assignees:id,name',
            'fieldValues.definition:id,key,name,field_type',
            'attachments.uploader:id,name',
            'project:id,project_number,name',
            'task:id,task_number,title',
            'owner',
            'reporter',
            'comments.user',
            'statusHistory.changedBy',
        ]);

        if ($ticket->crmMeta !== null) {
            $ticket->crmMeta->setRelation('ticket', $ticket);
        }

        $allowedTransitions = $this->statuses->allowedFrom('ticket', $ticket->status)->pluck('key')->all();

        $openTicketCount = 0;
        if ($ticket->customer_id !== null) {
            $openTicketCount = Ticket::query()
                ->where('customer_id', $ticket->customer_id)
                ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])
                ->count();
        } elseif ($ticket->crmMeta?->organization_id !== null) {
            $orgId = (int) $ticket->crmMeta->organization_id;
            $openTicketCount = Ticket::query()
                ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])
                ->whereHas('crmMeta', fn ($q) => $q->where('organization_id', $orgId))
                ->count();
        }

        return Inertia::render('crm/tickets/show', [
            'ticket' => [
                'id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'title' => $ticket->title,
                'description' => $ticket->description,
                'status' => $ticket->status,
                'priority' => $ticket->priority,
                'severity' => $ticket->severity,
                'reported_on' => $ticket->reported_on?->toDateString(),
                'target_resolution_on' => $ticket->target_resolution_on?->toDateString(),
                'resolved_at' => $ticket->resolved_at?->toIso8601String(),
                'closed_at' => $ticket->closed_at?->toIso8601String(),
                'first_responded_at' => $ticket->first_responded_at?->toIso8601String(),
                'first_response_due_at' => $ticket->first_response_due_at?->toIso8601String(),
                'resolution_due_at' => $ticket->resolution_due_at?->toIso8601String(),
                'sla_status' => $ticket->sla_status,
                'sla_breached' => (bool) $ticket->sla_breached,
                'sla_paused_at' => $ticket->sla_paused_at?->toIso8601String(),
                'sla_paused_seconds' => (int) ($ticket->sla_paused_seconds ?? 0),
                'resolution' => $ticket->resolution,
                'likelihood' => $ticket->likelihood,
                'impact' => $ticket->impact,
                'type' => $ticket->type ? [
                    'id' => $ticket->type->id,
                    'name' => $ticket->type->name,
                    'code' => $ticket->type->code,
                    'kind' => $ticket->type->kind,
                ] : null,
                'project' => $ticket->project ? [
                    'id' => $ticket->project->id,
                    'project_number' => $ticket->project->project_number,
                    'name' => $ticket->project->name,
                ] : null,
                'task' => $ticket->task ? [
                    'id' => $ticket->task->id,
                    'task_number' => $ticket->task->task_number,
                    'title' => $ticket->task->title,
                ] : null,
                'customer' => $ticket->customer ? [
                    'id' => $ticket->customer->id,
                    'name' => $ticket->customer->displayName(),
                    'account_number' => $ticket->customer->account_number,
                    'type' => $ticket->customer->type,
                    'open_ticket_count' => $openTicketCount,
                ] : null,
                'owner' => $ticket->owner ? ['id' => $ticket->owner->id, 'name' => $ticket->owner->name] : null,
                'reporter' => $ticket->reporter ? ['id' => $ticket->reporter->id, 'name' => $ticket->reporter->name] : null,
                'category' => $ticket->category === null ? null : [
                    'id' => $ticket->category->id,
                    'name' => $ticket->category->name,
                    'code' => $ticket->category->code,
                    'color' => $ticket->category->color,
                ],
                'assignees' => $ticket->assignees->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->all(),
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
                'crm_meta' => $ticket->crmMeta ? [
                    'id' => $ticket->crmMeta->id,
                    'channel' => $ticket->crmMeta->channel,
                    'organization' => $ticket->crmMeta->organization ? [
                        'id' => $ticket->crmMeta->organization->id,
                        'name' => $ticket->crmMeta->organization->name,
                        'open_ticket_count' => $openTicketCount,
                    ] : null,
                    'first_response_at' => $ticket->crmMeta->first_response_at?->toIso8601String(),
                    'sla_response_due_at' => $ticket->crmMeta->sla_response_due_at?->toIso8601String(),
                    'is_sla_breached' => $ticket->crmMeta->isSlaBreached(),
                    'sla_status' => $ticket->crmMeta->slaStatus(),
                    'contact' => $ticket->crmMeta->contact ? [
                        'id' => $ticket->crmMeta->contact->id,
                        'name' => $ticket->crmMeta->contact->fullName(),
                        'email' => $ticket->crmMeta->contact->email,
                        'phone' => $ticket->crmMeta->contact->phone,
                    ] : null,
                    'lead' => $ticket->crmMeta->lead ? [
                        'id' => $ticket->crmMeta->lead->id,
                        'lead_number' => $ticket->crmMeta->lead->lead_number,
                        'name' => $ticket->crmMeta->lead->fullName(),
                    ] : null,
                    'opportunity' => $ticket->crmMeta->opportunity ? [
                        'id' => $ticket->crmMeta->opportunity->id,
                        'opportunity_number' => $ticket->crmMeta->opportunity->opportunity_number,
                        'name' => $ticket->crmMeta->opportunity->name,
                    ] : null,
                ] : null,
                'comments' => $ticket->comments
                    ->filter(fn ($c) => ($c->visibility ?? TicketComment::VISIBILITY_PUBLIC) === TicketComment::VISIBILITY_PUBLIC || ($actor && $actor->can('tickets.view')))
                    ->values()
                    ->map(fn ($c) => [
                        'id' => $c->id,
                        'body' => $c->body,
                        'visibility' => $c->visibility ?? TicketComment::VISIBILITY_PUBLIC,
                        'mentioned_user_ids' => $c->mentioned_user_ids ?? [],
                        'created_at' => $c->created_at->toIso8601String(),
                        'user' => $c->user ? ['id' => $c->user->id, 'name' => $c->user->name] : null,
                    ]),
                'history' => $ticket->statusHistory->map(fn ($h) => [
                    'id' => $h->id,
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'reason' => $h->reason,
                    'created_at' => $h->created_at->toIso8601String(),
                    'changer' => $h->changedBy ? ['id' => $h->changedBy->id, 'name' => $h->changedBy->name] : null,
                ]),
            ],
            'channels' => CrmTicketService::CHANNELS,
            'allowedTransitions' => $allowedTransitions,
            'statusLabels' => $this->statuses->labels('ticket'),
            'can' => [
                'update' => $actor ? (! $ticket->isClosed() && (Gate::forUser($actor)->allows('update', $ticket) || $actor->can('crm_customers.update'))) : false,
                'changeStatus' => $actor ? (Gate::forUser($actor)->allows('changeStatus', $ticket) || $actor->can('crm_customers.update')) : false,
                'comment' => $actor ? (Gate::forUser($actor)->allows('view', $ticket) || $actor->can('crm_customers.update')) : false,
                'edit' => $actor ? (! $ticket->isClosed() && Gate::forUser($actor)->allows('update', $ticket)) : false,
            ],
        ]);
    }

    public function firstResponse(Request $request, Ticket $ticket): RedirectResponse
    {
        $actor = $request->user();
        if ($actor && ! (! $ticket->isClosed() && (Gate::forUser($actor)->allows('update', $ticket) || $actor->can('crm_customers.update')))) {
            abort(403);
        }

        $this->crmTickets->recordFirstResponse($ticket, now(), $actor);

        return back()->with('success', 'First response recorded.');
    }

    public function addComment(Request $request, Ticket $ticket): RedirectResponse
    {
        $actor = $request->user();
        if ($actor && ! (Gate::forUser($actor)->allows('view', $ticket) || $actor->can('crm_customers.update'))) {
            abort(403);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'visibility' => ['nullable', 'string', Rule::in(TicketComment::VISIBILITIES)],
        ]);

        $this->crmTickets->addComment(
            $ticket,
            $data['body'],
            $actor,
            (string) ($data['visibility'] ?? TicketComment::VISIBILITY_PUBLIC)
        );

        return back()->with('success', 'Comment added.');
    }

    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $actor = $request->user();
        if ($actor && ! (Gate::forUser($actor)->allows('changeStatus', $ticket) || $actor->can('crm_customers.update'))) {
            abort(403);
        }

        $data = $request->validate([
            'status' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->crmTickets->changeStatus($ticket, $data['status'], $data['reason'] ?? null, $actor);

        return back()->with('success', "Ticket status updated to {$data['status']}.");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function crmCategoriesPayload(): array
    {
        return TicketPayloads::crmCategories();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activeFieldDefinitionsPayload(): array
    {
        return TicketPayloads::activeFieldDefinitions();
    }
}
