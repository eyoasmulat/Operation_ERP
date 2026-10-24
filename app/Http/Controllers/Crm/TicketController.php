<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Crm\Concerns\LoadsCrmLookups;
use App\Http\Requests\Crm\StoreTicketCommentRequest;
use App\Http\Requests\Crm\StoreTicketRequest;
use App\Http\Requests\Crm\UpdateTicketRequest;
use App\Models\CrmTicket;
use App\Services\Crm\NumberSequenceService;
use App\Support\CrmListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use App\Enums\TicketStatus;
use App\Http\Requests\Crm\ChangeStatusRequest;
use Illuminate\Validation\ValidationException;
use App\Models\Customer;
use App\Models\User;

class TicketController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(private readonly NumberSequenceService $numbers) {}

   public function index(Request $request): Response
{
    $this->authorize('viewAny', CrmTicket::class);

    return Inertia::render('crm/tickets/index', [
        'filters' => ['status' => (string) $request->query('status', '')],
        'statuses' => collect(TicketStatus::cases())
            ->map(fn (TicketStatus $s) => [
                'value' => $s->value,
                'label' => str_replace('_', ' ', $s->value),
            ])
            ->values(),
    ]);
}

public function create(Request $request): Response
{
    $this->authorize('create', CrmTicket::class);

    return Inertia::render('crm/tickets/create', [
        'customers' => Customer::query()
            ->with(['organization:id,name', 'contact:id,first_name,last_name'])
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (Customer $c) => ['id' => $c->id, 'label' => "{$c->number} — {$c->displayName()}"])
            ->values(),
        'users' => User::query()->orderBy('name')->get(['id', 'name']),
        'preselectedCustomerId' => $request->integer('customer_id') ?: null,
    ]);
}

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $this->authorize('create', CrmTicket::class);

        $ticket = CrmTicket::query()->create([
            ...$request->validated(),
            'number' => $this->numbers->next('ticket'),
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('crm.tickets.show', $ticket)->with('success', 'Ticket created.');
    }
public function show(CrmTicket $ticket): Response
{
    $this->authorize('view', $ticket);
    $ticket->load(['customer.organization', 'customer.contact', 'creator', 'assignedTo', 'comments.user']);

    return Inertia::render('crm/tickets/show', [
        'ticket' => $ticket,
        'customerName' => $ticket->customer?->displayName(),
        'allowedStatuses' => collect($ticket->status->allowedTransitions())
            ->map(fn (TicketStatus $s) => [
                'value' => $s->value,
                'label' => str_replace('_', ' ', $s->value),
            ])
            ->values(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
    ]);
}
    public function update(UpdateTicketRequest $request, CrmTicket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);
        $ticket->update($request->validated());

        return back()->with('success', 'Ticket updated.');
    }

    public function comment(StoreTicketCommentRequest $request, CrmTicket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $ticket->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
        ]);

        return back()->with('success', 'Comment added.');
    }

        public function updateStatus(ChangeStatusRequest $request, CrmTicket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $newStatus = TicketStatus::tryFrom($request->validated('status'));

        if ($newStatus === null) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }

        if ($ticket->status !== $newStatus && ! in_array($newStatus, $ticket->status->allowedTransitions(), true)) {
            throw ValidationException::withMessages(['status' => 'That status transition is not allowed.']);
        }

        $ticket->update(['status' => $newStatus]);

        return back()->with('success', 'Ticket status updated.');
    }
}