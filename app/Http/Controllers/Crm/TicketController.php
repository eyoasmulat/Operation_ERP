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

class TicketController extends Controller
{
    use LoadsCrmLookups;

    public function __construct(private readonly NumberSequenceService $numbers) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CrmTicket::class);

        $query = CrmTicket::query()->with(['customer.organization', 'customer.contact', 'assignedTo']);
        CrmListQuery::apply(
            $query,
            $request,
            ['number', 'subject'],
            ['number' => 'number', 'status' => 'status', 'created' => 'created_at'],
            'created',
        );

        return Inertia::render('crm/tickets/index', [
            'filters' => $request->only(['search', 'status', 'sort', 'direction']),
            'tickets' => $query->paginate(15)->withQueryString(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', CrmTicket::class);

        return Inertia::render('crm/tickets/create', $this->lookups());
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
            ...$this->lookups(),
            'ticket' => $ticket,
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
}