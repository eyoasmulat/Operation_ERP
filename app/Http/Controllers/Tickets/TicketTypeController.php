<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Tickets\TicketTypeRequest;
use App\Models\TicketType;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Ticket types are configuration. Guarded by tickets.manage_types. Deactivate, never delete. */
class TicketTypeController extends AccessController
{
    public function index(): Response
    {
        return Inertia::render('tickets/types/index', [
            'types' => TicketType::query()->withCount('tickets')->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (TicketType $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'code' => $t->code,
                    'kind' => $t->kind,
                    'description' => $t->description,
                    'is_active' => $t->is_active,
                    'tickets_count' => $t->tickets_count,
                ])->all(),
            'kinds' => (array) config('tickets.kinds'),
        ]);
    }

    public function store(TicketTypeRequest $request): RedirectResponse
    {
        $type = TicketType::query()->create($request->validated() + ['is_active' => true]);

        return redirect()->route('tickets.types.index')->with('status', "Ticket type {$type->name} created.");
    }

    public function update(TicketTypeRequest $request, TicketType $ticketType): RedirectResponse
    {
        $ticketType->update($request->validated());

        return redirect()->route('tickets.types.index')->with('status', "Ticket type {$ticketType->name} saved.");
    }

    public function activate(TicketType $ticketType): RedirectResponse
    {
        $ticketType->update(['is_active' => true]);

        return redirect()->route('tickets.types.index')->with('status', "{$ticketType->name} is available again.");
    }

    public function deactivate(TicketType $ticketType): RedirectResponse
    {
        $ticketType->update(['is_active' => false]);

        return redirect()->route('tickets.types.index')->with('status', "{$ticketType->name} can no longer be chosen. Existing tickets are unchanged.");
    }
}
