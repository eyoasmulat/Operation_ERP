<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CrmTicketTableFilterRequest;
use App\Models\Ticket;
use App\Models\User;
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
        abort_unless($actor && ($actor->can('tickets.view') || $actor->can('crm_customers.view')), 403);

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
                $orgName = $t->crmMeta?->organization?->name;
                if (! $t->customer && ! $orgName) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                $name = e($t->customer ? $t->customer->displayName() : (string) $orgName);
                $sub = $t->customer?->account_number
                    ? '<span class="text-xs text-muted-foreground">'.e($t->customer->account_number).'</span>'
                    : ($orgName ? '<span class="text-xs text-muted-foreground">Organization</span>' : '');

                return '<div class="flex flex-col"><span class="font-medium text-foreground">'.$name.'</span>'.$sub.'</div>';
            })
            ->addColumn('type', fn (Ticket $t): string => $t->type === null
                ? '<span class="text-muted-foreground">—</span>'
                : '<span class="text-xs font-medium text-foreground">'.e($t->type->name).'</span>')
            ->addColumn('category', fn (Ticket $t): string => $t->category === null
                ? '<span class="text-muted-foreground">—</span>'
                : DataTableHtml::badge($t->category->name, $t->category->color ?: 'slate'))
            ->addColumn('owner', function (Ticket $t): string {
                $parts = [];
                if ($t->owner !== null) {
                    $parts[] = DataTableHtml::person($t->owner->name);
                }
                if ($t->assignees->isNotEmpty()) {
                    $extra = $t->assignees
                        ->reject(fn (User $u): bool => (int) $u->id === (int) $t->owner_user_id)
                        ->pluck('name')
                        ->implode(', ');
                    if ($extra !== '') {
                        $parts[] = '<div class="mt-0.5 text-[11px] text-muted-foreground">+ '.e($extra).'</div>';
                    }
                }

                return $parts === [] ? '<span class="text-muted-foreground">Unassigned</span>' : implode('', $parts);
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
            ->editColumn('severity', function (Ticket $t): string {
                $s = $t->severity;
                $tone = match ($s) {
                    'critical' => 'red',
                    'high' => 'orange',
                    'medium' => 'amber',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst($s), $tone);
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
            ->addColumn('actions', fn (Ticket $t) => '<div class="inline-flex items-center justify-end gap-1.5">'
                .'<button type="button" data-action="quick-view" data-id="'.e((string) $t->id).'" class="inline-flex h-7 items-center rounded-md border border-border bg-card px-2 text-xs font-medium text-foreground hover:bg-muted">Quick View</button>'
                .DataTableHtml::eyeLink('/crm/tickets/'.$t->id, 'View ticket')
                .'</div>')
            ->rawColumns(['ticket_number', 'customer', 'type', 'category', 'owner', 'priority', 'severity', 'status', 'sla_status', 'channel', 'reported_on', 'actions'])
            ->only(['ticket_number', 'customer', 'type', 'category', 'owner', 'priority', 'severity', 'status', 'sla_status', 'channel', 'reported_on', 'actions'])
            ->toJson();
    }
}
