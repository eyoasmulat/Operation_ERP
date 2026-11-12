<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\TicketTableFilterRequest;
use App\Models\Ticket;
use App\Services\StatusTransitions;
use App\Services\Tickets\TicketTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class TicketTableController extends Controller
{
    public function __construct(private readonly StatusTransitions $statuses) {}

    public function __invoke(TicketTableFilterRequest $request, TicketTableQuery $tableQuery): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewAny', Ticket::class);

        $filters = $request->filters();
        $labels = $this->statuses->labels('ticket');

        $tickets = $tableQuery->baseQuery($actor);
        $tickets = $tableQuery->applyFilters($tickets, $filters, $actor);

        $model = new Ticket;

        return DataTables::eloquent($tickets)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->editColumn('title', fn (Ticket $t) => '<div class="min-w-0"><div class="flex flex-wrap items-center gap-2">'
                .'<a data-inertia-link href="/tickets/'.e((string) $t->id).'" class="font-semibold text-foreground hover:text-primary">'.e($t->title).'</a>'
                .($t->isOverdue() ? DataTableHtml::badge('overdue', 'red') : '')
                .($t->isSlaBreached() ? DataTableHtml::badge('SLA Breached', 'red') : ($t->computeSlaStatus() === 'near_breach' ? DataTableHtml::badge('SLA Due Soon', 'amber') : ''))
                .'</div>'
                .'<div class="mt-0.5 flex flex-wrap items-center gap-2"><span class="font-mono text-xs text-muted-foreground">'.e($t->ticket_number).'</span>'
                .($t->customer === null ? '' : '<span class="text-xs text-muted-foreground">· '.e((string) ($t->customer->display_name ?? $t->customer->name ?? ('Customer #'.$t->customer->id))).'</span>')
                .($t->type === null ? '' : '<span class="inline-flex h-5 items-center rounded-md bg-muted px-1.5 text-[11px] font-semibold text-[#33466b]">'.e($t->type->name).'</span>'
                    .'<span class="text-xs capitalize text-muted-foreground">'.e((string) $t->type->kind).'</span>').'</div></div>')
            ->addColumn('type', fn (Ticket $t) => $t->type?->name ?? '—')
            ->addColumn('project', fn (Ticket $t) => $t->project === null
                ? '<span class="text-muted-foreground">—</span>'
                : '<a data-inertia-link href="/projects/'.e((string) $t->project->id).'" class="text-sm font-medium text-primary hover:underline">'
                    .e($t->project->name).'</a><div class="font-mono text-xs text-muted-foreground">'.e($t->project->project_number).'</div>')
            ->addColumn('owner', fn (Ticket $t) => $t->owner === null ? '<span class="text-muted-foreground">Unassigned</span>' : DataTableHtml::person($t->owner->name))
            ->addColumn('status', fn (Ticket $t) => DataTableHtml::badge($labels[$t->status] ?? $t->status, StatusTones::ticket((string) $t->status)))
            ->addColumn('priority', fn (Ticket $t) => DataTableHtml::badge(StatusTones::humanize((string) $t->priority), StatusTones::priority((string) $t->priority)))
            ->addColumn('actions', fn (Ticket $t) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/tickets/'.$t->id, 'View ticket'),
            ]))
            ->filterColumn('title', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(tickets.title) LIKE ?', [$like])->orWhereRaw('LOWER(tickets.ticket_number) LIKE ?', [$like]);
            }))
            ->orderColumn('title', 'tickets.title $1')
            ->orderColumn('project', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $dir))
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->orderColumn('status', 'tickets.status $1')
            ->orderColumn('priority', 'tickets.priority $1')
            ->rawColumns(['title', 'project', 'owner', 'status', 'priority', 'actions'])
            ->only(['ticket_number', 'title', 'type', 'project', 'owner', 'status', 'priority', 'actions'])
            ->toJson();
    }
}
