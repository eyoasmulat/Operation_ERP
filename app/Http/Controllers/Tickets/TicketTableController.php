<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tickets\TicketTableFilterRequest;
use App\Models\Ticket;
use App\Models\TicketFieldDefinition;
use App\Services\StatusTransitions;
use App\Services\Tickets\TicketTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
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
        $ticketLabels = $this->statuses->labels('ticket');
        $bpoLabels = $this->statuses->labels('bpo_ticket');

        $tickets = $tableQuery->baseQuery($actor);
        $tickets = $tableQuery->applyFilters($tickets, $filters, $actor);

        $tableFields = TicketFieldDefinition::query()
            ->active()
            ->where('show_in_table', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'key', 'name']);

        $model = new Ticket;

        $dataTable = DataTables::eloquent($tickets)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Always apply global search when a keyword is provided so both global and per-column filters work together.
                if ($keyword) {
                    $tableQuery->applySearch($query, (string) $keyword);
                }
            }, true)
            ->editColumn('title', fn (Ticket $t) => '<div class="min-w-0 max-w-[200px] lg:max-w-[260px]">'
                .'<div class="flex items-center gap-1.5">'
                .'<a data-inertia-link href="/tickets/'.e((string) $t->id).'" class="truncate font-semibold text-foreground hover:text-primary block" title="'.e($t->title).'">'.e(Str::limit($t->title, 34)).'</a>'
                .($t->isOverdue() ? DataTableHtml::badge('overdue', 'red') : '')
                .($t->isSlaBreached() ? DataTableHtml::badge('SLA Breached', 'red') : ($t->computeSlaStatus() === 'near_breach' ? DataTableHtml::badge('SLA Due Soon', 'amber') : ''))
                .'</div>'
                .($t->project !== null || $t->organizationalUnit !== null
                    ? '<div class="mt-0.5 truncate text-[11px] text-muted-foreground">'
                        .($t->project !== null ? '<span title="'.e($t->project->name).'">'.e($t->project->project_number.' · '.Str::limit($t->project->name, 20)).'</span>' : '')
                        .($t->organizationalUnit !== null ? '<span>'.e($t->organizationalUnit->name).'</span>' : '')
                        .'</div>'
                    : '')
                .'</div>')
            ->addColumn('reporter', function (Ticket $t): string {
                if ($t->reporter === null) {
                    return '<span class="text-muted-foreground">N/A</span>';
                }
                $parts = array_slice(array_values(array_filter(preg_split('/\s+/', trim($t->reporter->name)) ?: [])), 0, 2);
                $initials = implode('', array_map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)), $parts));

                return '<div class="flex items-center gap-2">'
                    .'<span class="grid size-7 shrink-0 place-items-center rounded-full bg-secondary text-[10px] font-bold text-primary">'.e($initials).'</span>'
                    .'<span class="min-w-0"><span class="block truncate text-xs font-semibold text-foreground max-w-[120px]" title="'.e($t->reporter->name).'">'.e($t->reporter->name).'</span></span>'
                    .'</div>';
            })
            ->addColumn('category', fn (Ticket $t): string => $t->category === null
                ? '<span class="text-muted-foreground">N/A</span>'
                : DataTableHtml::badge($t->category->name, $t->category->color ?: 'slate'))
            ->addColumn('type', fn (Ticket $t) => $t->type?->name ?? '—')
            ->addColumn('project', fn (Ticket $t) => $t->project === null
                ? '<span class="text-muted-foreground">N/A</span>'
                : '<a data-inertia-link href="/projects/'.e((string) $t->project->id).'" class="text-sm font-medium text-primary hover:underline">'
                    .e($t->project->name).'</a><div class="font-mono text-xs text-muted-foreground">'.e($t->project->project_number).'</div>')
            ->addColumn('owner', function (Ticket $t): string {
                if ($t->owner === null && $t->assignees->isEmpty()) {
                    return '<span class="text-muted-foreground text-xs">Unassigned</span>';
                }
                $name = $t->owner?->name ?? $t->assignees->first()?->name ?? 'Unassigned';
                $parts = array_slice(array_values(array_filter(preg_split('/\s+/', trim($name)) ?: [])), 0, 2);
                $initials = implode('', array_map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)), $parts));

                $extra = $t->assignees->reject(fn ($u) => (int) $u->id === (int) $t->owner_user_id);
                $extraCount = $extra->count();
                $extraHtml = $extraCount > 0 ? '<span class="text-[10px] text-muted-foreground" title="'.e($extra->pluck('name')->implode(', ')).'">+'.e((string) $extraCount).'</span>' : '';

                return '<div class="flex items-center gap-2">'
                    .'<span class="grid size-7 shrink-0 place-items-center rounded-full bg-secondary text-[10px] font-bold text-primary">'.e($initials).'</span>'
                    .'<span class="min-w-0 flex items-center gap-1"><span class="block truncate text-xs font-semibold text-foreground max-w-[110px]" title="'.e($name).'">'.e($name).'</span>'.$extraHtml.'</span>'
                    .'</div>';
            })
            ->addColumn('status', function (Ticket $t) use ($actor, $ticketLabels, $bpoLabels): string {
                $entityType = $t->statusEntityType();
                $rowLabels = $entityType === 'bpo_ticket' ? $bpoLabels : $ticketLabels;
                $currentLabel = $rowLabels[$t->status] ?? StatusTones::humanize((string) $t->status);
                $allowed = $actor->can('changeStatus', $t)
                    ? $this->statuses->allowedFrom($entityType, $t->status)
                    : collect();

                if ($allowed->isEmpty()) {
                    return DataTableHtml::badge($currentLabel, StatusTones::ticket((string) $t->status));
                }

                $options = '<option value="'.e((string) $t->status).'" selected>'.e($currentLabel).'</option>';
                foreach ($allowed as $next) {
                    $options .= '<option value="'.e((string) $next->key).'">'.e((string) $next->label).'</option>';
                }

                return '<select data-action="change-status" data-id="'.e((string) $t->id).'" data-current="'.e((string) $t->status).'" data-has-customer="'.($t->customer_id !== null ? '1' : '0').'" aria-label="Change status for '.e($t->ticket_number).'" class="h-8 cursor-pointer rounded-full border border-input bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:border-ring focus:border-ring focus:outline-none">'
                    .$options
                    .'</select>';
            })
            ->addColumn('priority', fn (Ticket $t) => DataTableHtml::badge(StatusTones::humanize((string) $t->priority), StatusTones::priority((string) $t->priority)))
            ->addColumn('created_at', function (Ticket $t): string {
                if ($t->created_at === null) {
                    return '<span class="text-muted-foreground">—</span>';
                }

                return '<div class="leading-tight whitespace-nowrap text-xs font-medium text-foreground" title="'.e($t->created_at->format('M d, Y h:i A')).'">'
                    .e($t->created_at->diffForHumans())
                    .'<div class="mt-0.5 text-[11px] font-normal text-muted-foreground">'.e($t->created_at->format('M d, Y')).'</div>'
                    .'</div>';
            })
            ->addColumn('actions', function (Ticket $t) use ($actor): string {
                $quickViewBtn = '<button type="button" data-action="quick-view" data-id="'.e((string) $t->id).'" aria-label="Quick view and reply" title="Quick view & reply" class="inline-grid h-7 w-8 place-items-center bg-cyan-500 text-white transition-colors hover:bg-cyan-600">'
                    .'<svg viewBox="0 0 24 24" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 9h8"/><path d="M8 13h5"/></svg>'
                    .'</button>';

                $editHref = ($actor->can('update', $t) && ! $t->isClosed())
                    ? '/tickets/'.e((string) $t->id).'/edit'
                    : '/tickets/'.e((string) $t->id);
                $editTitle = ($actor->can('update', $t) && ! $t->isClosed()) ? 'Edit ticket' : 'View ticket';

                $editBtn = '<a data-inertia-link href="'.$editHref.'" aria-label="'.$editTitle.'" title="'.$editTitle.'" class="inline-grid h-7 w-8 place-items-center bg-blue-600 text-white transition-colors hover:bg-blue-700">'
                    .'<svg viewBox="0 0 24 24" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>'
                    .'</a>';

                $deleteBtn = $actor->can('delete', $t)
                    ? '<button type="button" data-action="delete-ticket" data-id="'.e((string) $t->id).'" data-number="'.e($t->ticket_number).'" aria-label="Delete ticket" title="Delete ticket" class="inline-grid h-7 w-8 place-items-center bg-rose-500 text-white transition-colors hover:bg-rose-600">'
                        .'<svg viewBox="0 0 24 24" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>'
                        .'</button>'
                    : '';

                return '<div class="inline-flex items-center overflow-hidden rounded-md shadow-2xs">'
                    .$quickViewBtn
                    .$editBtn
                    .$deleteBtn
                    .'</div>';
            })
            ->filterColumn('ticket_number', fn ($query, string $keyword) => $query->whereRaw('LOWER(tickets.ticket_number) LIKE ?', ['%'.Str::lower($keyword).'%']))
            ->filterColumn('title', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(tickets.title) LIKE ?', [$like])->orWhereRaw('LOWER(tickets.ticket_number) LIKE ?', [$like]);
            }))
            ->filterColumn('reporter', fn ($query, string $keyword) => $query->whereHas('reporter', function (Builder $q) use ($keyword): void {
                $q->whereRaw('LOWER(users.name) LIKE ?', ['%'.Str::lower($keyword).'%']);
            }))
            ->filterColumn('owner', fn ($query, string $keyword) => $query->where(function (Builder $q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereHas('owner', fn (Builder $o) => $o->whereRaw('LOWER(users.name) LIKE ?', [$like]))
                    ->orWhereHas('assignees', fn (Builder $a) => $a->whereRaw('LOWER(users.name) LIKE ?', [$like]));
            }))
            ->filterColumn('status', fn ($query, string $keyword) => $query->whereRaw('LOWER(tickets.status) LIKE ?', ['%'.Str::lower(str_replace(' ', '_', $keyword)).'%']))
            ->filterColumn('priority', fn ($query, string $keyword) => $query->whereRaw('LOWER(tickets.priority) LIKE ?', ['%'.Str::lower($keyword).'%']))
            ->filterColumn('category', fn ($query, string $keyword) => $query->whereHas('category', function (Builder $q) use ($keyword): void {
                $q->whereRaw('LOWER(ticket_categories.name) LIKE ?', ['%'.Str::lower($keyword).'%']);
            }))
            ->filterColumn('project', fn ($query, string $keyword) => $query->whereHas('project', function (Builder $q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(projects.name) LIKE ?', [$like])->orWhereRaw('LOWER(projects.project_number) LIKE ?', [$like]);
            }))
            ->filterColumn('created_at', fn ($query, string $keyword) => $query->whereRaw('LOWER(CAST(tickets.created_at AS CHAR)) LIKE ?', ['%'.Str::lower($keyword).'%']))
            ->orderColumn('ticket_number', 'tickets.id $1')
            ->orderColumn('title', 'tickets.title $1')
            ->orderColumn('reporter', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->reporter(), 'name'), $dir))
            ->orderColumn('project', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->project(), 'name'), $dir))
            ->orderColumn('owner', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->owner(), 'name'), $dir))
            ->orderColumn('status', 'tickets.status $1')
            ->orderColumn('priority', 'tickets.priority $1')
            ->orderColumn('created_at', 'tickets.created_at $1');

        $rawCols = ['title', 'reporter', 'category', 'project', 'owner', 'status', 'priority', 'created_at', 'actions'];
        $onlyCols = ['ticket_number', 'title', 'reporter', 'category', 'type', 'project', 'owner', 'status', 'priority', 'created_at', 'actions'];

        foreach ($tableFields as $fieldDef) {
            $colKey = 'field_'.$fieldDef->key;
            $defId = (int) $fieldDef->id;

            $dataTable->addColumn($colKey, function (Ticket $t) use ($defId): string {
                $fv = $t->fieldValues->firstWhere('ticket_field_definition_id', $defId);
                $val = $fv?->displayValue();

                return ($val === null || trim($val) === '')
                    ? '<span class="text-muted-foreground">N/A</span>'
                    : '<span class="text-xs text-foreground">'.e($val).'</span>';
            });

            $dataTable->filterColumn($colKey, function ($query, string $keyword) use ($defId): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->whereHas('fieldValues', function (Builder $fv) use ($defId, $like): void {
                    $fv->where('ticket_field_definition_id', $defId)
                        ->where(function (Builder $sub) use ($like): void {
                            $sub->whereRaw("LOWER(COALESCE(value_text, '')) LIKE ?", [$like])
                                ->orWhereRaw("LOWER(COALESCE(value_long, '')) LIKE ?", [$like]);
                        });
                });
            });

            $rawCols[] = $colKey;
            $onlyCols[] = $colKey;
        }

        return $dataTable
            ->rawColumns($rawCols)
            ->only($onlyCols)
            ->toJson();
    }
}
