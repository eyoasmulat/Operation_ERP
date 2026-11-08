<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CrmTicketTableFilterRequest;
use App\Models\Ticket;
use App\Services\Crm\CrmTicketService;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class CrmTicketTableController extends Controller
{
    public function __invoke(CrmTicketTableFilterRequest $request, CrmTicketService $ticketService): JsonResponse
    {
        $actor = $request->user();
        if ($actor && ! ($actor->can('tickets.view') || $actor->can('crm_customers.view'))) {
            abort(403);
        }

        $filters = $request->filters();
        $query = $ticketService->query($filters, $actor);

        return DataTables::eloquent($query)
            ->filter(fn () => null)
            ->addColumn('ticket_number', function (Ticket $t): string {
                $url = '/crm/tickets/'.$t->id;

                return '<div class="flex flex-col">'
                    .'<a data-inertia-link href="'.e($url).'" class="font-bold text-[#0A1F44] hover:text-[#0057C6] transition-colors">'.e($t->title).'</a>'
                    .'<span class="font-mono text-xs text-muted-foreground">'.e($t->ticket_number).'</span>'
                    .'</div>';
            })
            ->addColumn('customer', function (Ticket $t): string {
                if (! $t->customer) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                $name = e($t->customer->displayName());
                $acc = $t->customer->account_number ? '<span class="text-xs text-muted-foreground">'.e($t->customer->account_number).'</span>' : '';

                return '<div class="flex flex-col"><span class="font-medium text-foreground">'.$name.'</span>'.$acc.'</div>';
            })
            ->editColumn('priority', function (Ticket $t): string {
                $p = $t->priority;
                $tone = match ($p) {
                    'critical' => 'red',
                    'high' => 'orange',
                    'medium' => 'amber',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst($p), $tone);
            })
            ->editColumn('status', function (Ticket $t): string {
                $s = $t->status;
                $tone = match ($s) {
                    'resolved', 'closed' => 'emerald',
                    'in_progress' => 'blue',
                    'blocked' => 'red',
                    default => 'slate',
                };

                return DataTableHtml::badge(StatusTones::humanize($s), $tone);
            })
            ->addColumn('sla_status', function (Ticket $t): string {
                $meta = $t->crmMeta;
                if (! $meta) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                $status = $meta->slaStatus();
                $tone = match ($status) {
                    'responded' => 'emerald',
                    'breached' => 'red',
                    default => 'amber',
                };

                return DataTableHtml::badge(ucfirst($status), $tone);
            })
            ->addColumn('channel', function (Ticket $t): string {
                $channel = $t->crmMeta?->channel;
                if (! $channel) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                return '<span class="text-xs text-foreground font-medium">'.e(CrmTicketService::CHANNELS[$channel] ?? ucfirst($channel)).'</span>';
            })
            ->editColumn('reported_on', fn (Ticket $t) => DataTableHtml::shortDate($t->reported_on))
            ->addColumn('actions', fn (Ticket $t) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/tickets/'.$t->id, 'View ticket'),
            ]))
            ->rawColumns(['ticket_number', 'customer', 'priority', 'status', 'sla_status', 'channel', 'reported_on', 'actions'])
            ->only(['ticket_number', 'customer', 'priority', 'status', 'sla_status', 'channel', 'reported_on', 'actions'])
            ->toJson();
    }
}
