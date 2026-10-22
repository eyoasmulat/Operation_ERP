<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmTicket;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class TicketTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CrmTicket::class);

        $status = trim((string) $request->query('status', ''));

        $tickets = CrmTicket::query()->accessibleBy($request->user(), 'crm_tickets.view')
            ->with(['customer.organization', 'customer.contact', 'assignedTo'])
            ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->orderByDesc('id');

        return DataTables::eloquent($tickets)
            ->editColumn('number', fn (CrmTicket $t) => '<a data-inertia-link href="/crm/tickets/'.e((string) $t->id).'" class="font-medium text-brand-teal hover:text-brand-teal-hover">'
                .e($t->number).'</a>')
            ->addColumn('customer', fn (CrmTicket $t) => $t->customer?->displayName() ?? '—')
            ->addColumn('assigned', fn (CrmTicket $t) => $t->assignedTo?->name ?? '—')
            ->editColumn('priority', fn (CrmTicket $t) => DataTableHtml::badge(StatusTones::humanize($t->priority), match ($t->priority) {
                'high' => 'red',
                'medium' => 'indigo',
                default => 'slate',
            }))
            ->editColumn('status', function (CrmTicket $t): string {
                $value = $t->status->value;

                return DataTableHtml::badge(StatusTones::humanize($value), match ($value) {
                    'resolved', 'closed' => 'green',
                    'in_progress' => 'indigo',
                    default => 'slate',
                });
            })
            ->editColumn('created_at', fn (CrmTicket $t) => $t->created_at?->toDateString() ?? '—')
            ->addColumn('actions', fn (CrmTicket $t) => DataTableHtml::actions([
                DataTableHtml::link("/crm/tickets/{$t->id}", 'View'),
            ]))
            ->orderColumn('customer', 'customer_id $1')
            ->orderColumn('assigned', 'assigned_to_id $1')
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['number', 'priority', 'status', 'actions'])
            ->only(['number', 'subject', 'customer', 'priority', 'status', 'assigned', 'created_at', 'actions'])
            ->toJson();
    }
}
