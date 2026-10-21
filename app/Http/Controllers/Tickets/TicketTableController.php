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
        $deadline = trim((string) $request->query('deadline', ''));
        $labels = $this->statuses->labels('ticket');
        $closed = (array) config('tickets.statuses.closed');
        $today = now()->toDateString();

        $tickets = Ticket::query()
            ->visibleTo($actor)
            ->with(['type:id,name,code,kind', 'project:id,project_number,name', 'owner:id,name', 'reporter:id,name'])
            ->when($status !== '', fn (Builder $q) => $q->where('tickets.status', $status))
            ->when($priority !== '', fn (Builder $q) => $q->where('tickets.priority', $priority))
            ->when($severity !== '', fn (Builder $q) => $q->where('tickets.severity', $severity))
            ->when($typeId !== null, fn (Builder $q) => $q->where('tickets.ticket_type_id', $typeId))
            ->when($kind !== '', fn (Builder $q) => $q->whereHas('type', fn (Builder $t) => $t->where('kind', $kind)))
            ->when($projectId !== null, fn (Builder $q) => $q->where('tickets.project_id', $projectId))
            ->when($taskId !== null, fn (Builder $q) => $q->where('tickets.task_id', $taskId))
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('tickets.owner_user_id', $actor->id)
                ->orWhere('tickets.reporter_user_id', $actor->id)))
            ->when($unitId !== null, fn (Builder $q) => $q->where('tickets.organizational_unit_id', $unitId))
            ->when($deadline === 'overdue', fn (Builder $q) => $q->whereNotIn('tickets.status', $closed)->where('tickets.target_resolution_on', '<', $today))
            // Default order (used until the user clicks a column header): newest first.
            ->orderByDesc('tickets.id');

        $model = new Ticket;

        return DataTables::eloquent($tickets)
            ->editColumn('ticket_number', fn (Ticket $t) => '<span class="font-mono text-xs text-slate-600">'.e($t->ticket_number).'</span>')
            ->editColumn('title', fn (Ticket $t) => '<span class="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">'
                .e($t->title).($t->isOverdue() ? DataTableHtml::badge('overdue', 'red') : '').'</span>')
            ->addColumn('type', fn (Ticket $t) => $t->type === null
                ? '—'
                : '<span class="text-sm text-slate-700">'.e($t->type->name).' <span class="text-xs capitalize text-slate-400">('.e((string) $t->type->kind).')</span></span>')
            ->addColumn('project', fn (Ticket $t) => $t->project === null
                ? '<span class="text-slate-400">—</span>'
                : '<a data-inertia-link href="/projects/'.e((string) $t->project->id).'" class="text-indigo-600 hover:text-indigo-800">'
                    .e("{$t->project->project_number} · {$t->project->name}").'</a>')
            ->addColumn('owner', fn (Ticket $t) => $t->owner?->name ?? 'Unassigned')
            ->addColumn('status', fn (Ticket $t) => DataTableHtml::badge($labels[$t->status] ?? $t->status, StatusTones::ticket((string) $t->status)))
            ->addColumn('priority', fn (Ticket $t) => DataTableHtml::badge(StatusTones::humanize((string) $t->priority), StatusTones::priority((string) $t->priority)))
            ->addColumn('actions', fn (Ticket $t) => DataTableHtml::actions([DataTableHtml::link("/tickets/{$t->id}", 'View')]))
            ->orderColumn('type', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->type(), 'name'), $dir))
            ->orderColumn('project', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $dir))
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->rawColumns(['ticket_number', 'title', 'type', 'project', 'status', 'priority', 'actions']) // only these are HTML
            ->only(['ticket_number', 'title', 'type', 'project', 'owner', 'status', 'priority', 'actions'])
            ->toJson();
    }
}
