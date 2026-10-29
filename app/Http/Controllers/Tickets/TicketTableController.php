<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class TicketTableController extends Controller
{
    public function __construct(private readonly StatusTransitions $statuses) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $severity = trim((string) $request->query('severity', ''));
        $typeId = $request->integer('type') ?: null;
        $kind = trim((string) $request->query('kind', ''));
        $projectId = $request->integer('project') ?: null;
        $taskId = $request->integer('task') ?: null;
        $mine = $request->boolean('mine');
        $unitId = $request->integer('unit') ?: null;
        $customerId = $request->integer('customer') ?: null;
        $deadline = trim((string) $request->query('deadline', ''));
        $open = $request->boolean('open'); // every ticket that is not closed (dashboard drill-down)
        $labels = $this->statuses->labels('ticket');
        $closed = (array) config('tickets.statuses.closed');
        $today = now()->toDateString();

        $tickets = Ticket::query()
            ->visibleTo($actor)
            ->with(['type:id,name,code,kind', 'project:id,project_number,name', 'owner:id,name', 'reporter:id,name', 'customer'])
            ->when($status !== '', fn (Builder $q) => $q->where('tickets.status', $status))
            ->when($priority !== '', fn (Builder $q) => $q->where('tickets.priority', $priority))
            ->when($severity !== '', fn (Builder $q) => $q->where('tickets.severity', $severity))
            ->when($typeId !== null, fn (Builder $q) => $q->where('tickets.ticket_type_id', $typeId))
            ->when($kind !== '', fn (Builder $q) => $q->whereHas('type', fn (Builder $t) => $t->where('kind', $kind)))
            ->when($projectId !== null, fn (Builder $q) => $q->where('tickets.project_id', $projectId))
            ->when($taskId !== null, fn (Builder $q) => $q->where('tickets.task_id', $taskId))
            ->when($customerId !== null, fn (Builder $q) => $q->where('tickets.customer_id', $customerId))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('tickets.owner_user_id', $actor->id)
                ->orWhere('tickets.reporter_user_id', $actor->id)))
            ->when($unitId !== null, fn (Builder $q) => $q->where('tickets.organizational_unit_id', $unitId))
            ->when($deadline === 'overdue', fn (Builder $q) => $q->whereNotIn('tickets.status', $closed)->where('tickets.target_resolution_on', '<', $today))
            // Default order (used until the user clicks a column header): newest first.
            ->when($open, fn (Builder $q) => $q->whereNotIn('tickets.status', $closed))
            ->orderByDesc('tickets.id');

        $model = new Ticket;

        return DataTables::eloquent($tickets)
            ->editColumn('title', fn (Ticket $t) => '<div class="min-w-0"><div class="flex flex-wrap items-center gap-2">'
                .'<a data-inertia-link href="/tickets/'.e((string) $t->id).'" class="font-semibold text-foreground hover:text-primary">'.e($t->title).'</a>'
                .($t->isOverdue() ? DataTableHtml::badge('overdue', 'red') : '').'</div>'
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
            ->addColumn('actions', fn (Ticket $t) => DataTableHtml::actions([DataTableHtml::linkButton("/tickets/{$t->id}", 'Open')]))
            // The first column shows title + number + type, so search title and number (case-insensitive on any database).
            ->filterColumn('title', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(tickets.title) LIKE ?', [$like])->orWhereRaw('LOWER(tickets.ticket_number) LIKE ?', [$like]);
            }))
            ->orderColumn('project', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $dir))
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->rawColumns(['title', 'project', 'owner', 'status', 'priority', 'actions']) // only these are HTML
            ->only(['ticket_number', 'title', 'type', 'project', 'owner', 'status', 'priority', 'actions'])
            ->toJson();
    }
}