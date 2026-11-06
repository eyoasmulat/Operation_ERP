<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Crm\CrmTicketService;
use App\Services\StatusTransitions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'search' => $request->query('search', ''),
            'status' => $request->query('status', ''),
            'priority' => $request->query('priority', ''),
            'channel' => $request->query('channel', ''),
            'sla_status' => $request->query('sla_status', ''),
            'customer_id' => $request->integer('customer_id') ?: null,
        ];

        $tickets = $this->crmTickets->query($filters, $actor)
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Ticket $t) => [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'title' => $t->title,
                'status' => $t->status,
                'priority' => $t->priority,
                'severity' => $t->severity,
                'reported_on' => $t->reported_on?->toDateString(),
                'target_resolution_on' => $t->target_resolution_on?->toDateString(),
                'type' => $t->type ? ['id' => $t->type->id, 'name' => $t->type->name, 'kind' => $t->type->kind] : null,
                'customer' => $t->customer ? [
                    'id' => $t->customer->id,
                    'name' => $t->customer->displayName(),
                    'account_number' => $t->customer->account_number,
                ] : null,
                'contact' => $t->crmMeta?->contact ? [
                    'id' => $t->crmMeta->contact->id,
                    'name' => $t->crmMeta->contact->fullName(),
                    'email' => $t->crmMeta->contact->email,
                ] : null,
                'owner' => $t->owner ? ['id' => $t->owner->id, 'name' => $t->owner->name] : null,
                'crm_meta' => $t->crmMeta ? [
                    'channel' => $t->crmMeta->channel,
                    'first_response_at' => $t->crmMeta->first_response_at?->toIso8601String(),
                    'sla_response_due_at' => $t->crmMeta->sla_response_due_at?->toIso8601String(),
                    'is_sla_breached' => $t->crmMeta->isSlaBreached(),
                    'sla_status' => $t->crmMeta->slaStatus(),
                ] : null,
            ]);

        return Inertia::render('crm/tickets/index', [
            'tickets' => $tickets,
            'filters' => $filters,
            'metrics' => $this->crmTickets->metrics(),
            'channels' => CrmTicketService::CHANNELS,
            'priorities' => ['low', 'medium', 'high', 'critical'],
            'statuses' => $this->statuses->labels('ticket'),
        ]);
    }

    public function create(Request $request): Response
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.create') || $actor->can('crm_customers.update'))) {
            abort(403);
        }

        $customerId = $request->integer('customer_id') ?: null;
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
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('crm/tickets/create', [
            'customers' => $customers,
            'contacts' => $contacts,
            'ticketTypes' => $ticketTypes,
            'users' => $users,
            'channels' => CrmTicketService::CHANNELS,
            'priorities' => ['low', 'medium', 'high', 'critical'],
            'severities' => ['low', 'medium', 'high', 'critical'],
            'preselected' => [
                'customer_id' => $customerId,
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
            'priority' => ['required', 'string', 'in:low,medium,high,critical'],
            'severity' => ['required', 'string', 'in:low,medium,high,critical'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'opportunity_id' => ['nullable', 'integer', 'exists:opportunities,id'],
            'channel' => ['nullable', 'string', 'in:email,portal,phone,chat,in_person'],
            'owner_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'target_resolution_on' => ['nullable', 'date'],
            'sla_response_due_at' => ['nullable', 'date'],
        ]);

        $ticket = $this->crmTickets->create($data, $actor);

        if ($request->boolean('redirect_to_customer') && ! empty($data['customer_id'])) {
            return redirect()->route('crm.customers.show.section', ['customer' => $data['customer_id'], 'section' => 'tickets'])
                ->with('success', "Ticket {$ticket->ticket_number} created successfully.");
        }

        return redirect()->route('crm.tickets.show', $ticket)
            ->with('success', "Ticket {$ticket->ticket_number} created successfully.");
    }

    public function show(Ticket $ticket): Response
    {
        $ticket->load([
            'crmMeta.contact',
            'crmMeta.lead',
            'crmMeta.opportunity',
            'customer.organization',
            'customer.contact',
            'type',
            'owner',
            'reporter',
            'comments.user',
            'statusHistory.changedBy',
        ]);

        $allowedTransitions = $this->statuses->allowedFrom('ticket', $ticket->status)->pluck('key')->all();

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
                'type' => $ticket->type ? [
                    'id' => $ticket->type->id,
                    'name' => $ticket->type->name,
                    'code' => $ticket->type->code,
                    'kind' => $ticket->type->kind,
                ] : null,
                'customer' => $ticket->customer ? [
                    'id' => $ticket->customer->id,
                    'name' => $ticket->customer->displayName(),
                    'account_number' => $ticket->customer->account_number,
                    'type' => $ticket->customer->type,
                ] : null,
                'owner' => $ticket->owner ? ['id' => $ticket->owner->id, 'name' => $ticket->owner->name] : null,
                'reporter' => $ticket->reporter ? ['id' => $ticket->reporter->id, 'name' => $ticket->reporter->name] : null,
                'crm_meta' => $ticket->crmMeta ? [
                    'id' => $ticket->crmMeta->id,
                    'channel' => $ticket->crmMeta->channel,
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
                'comments' => $ticket->comments->map(fn ($c) => [
                    'id' => $c->id,
                    'body' => $c->body,
                    'created_at' => $c->created_at->toIso8601String(),
                    'user' => $c->user ? ['id' => $c->user->id, 'name' => $c->user->name] : null,
                ]),
                'history' => $ticket->statusHistory->map(fn ($h) => [
                    'id' => $h->id,
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'created_at' => $h->created_at->toIso8601String(),
                    'changer' => $h->changedBy ? ['id' => $h->changedBy->id, 'name' => $h->changedBy->name] : null,
                ]),
            ],
            'channels' => CrmTicketService::CHANNELS,
            'allowedTransitions' => $allowedTransitions,
            'statusLabels' => $this->statuses->labels('ticket'),
        ]);
    }

    public function firstResponse(Request $request, Ticket $ticket): RedirectResponse
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.update', $ticket) || $actor->can('crm_customers.update'))) {
            abort(403);
        }

        $this->crmTickets->recordFirstResponse($ticket, now(), $actor);

        return back()->with('success', 'First response recorded.');
    }

    public function addComment(Request $request, Ticket $ticket): RedirectResponse
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.update', $ticket) || $actor->can('crm_customers.update'))) {
            abort(403);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $this->crmTickets->addComment($ticket, $data['body'], $actor);

        return back()->with('success', 'Comment added.');
    }

    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.change_status', $ticket) || $actor->can('crm_customers.update'))) {
            abort(403);
        }

        $data = $request->validate([
            'status' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->crmTickets->changeStatus($ticket, $data['status'], $data['reason'] ?? null, $actor);

        return back()->with('success', "Ticket status updated to {$data['status']}.");
    }
}
