<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Meetings\MeetingTableFilterRequest;
use App\Models\Meeting;
use App\Services\Meetings\MeetingTableQuery;
use App\Services\StatusTransitions;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class MeetingTableController extends Controller
{
    public function __construct(
        private readonly StatusTransitions $statuses,
        private readonly MeetingTableQuery $tableQuery
    ) {}

    public function __invoke(MeetingTableFilterRequest $request): JsonResponse
    {
        $actor = $request->user();
        $labels = $this->statuses->labels('meeting');

        $query = $this->tableQuery->baseQuery($actor);
        $query = $this->tableQuery->applyFilters($query, $request->filters(), $actor);

        return DataTables::eloquent($query)
            ->filter(function ($q) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $this->tableQuery->applySearch($q, $keyword);
                }
            }, true)
            ->editColumn('meeting_number', fn (Meeting $m) => '<div class="min-w-0"><a data-inertia-link href="/meetings/'.e((string) $m->id).'" class="font-semibold text-foreground hover:text-primary">'
                .e($m->title).'</a><div class="font-mono text-xs text-muted-foreground">'.e($m->meeting_number).'</div></div>')
            ->editColumn('starts_at', fn (Meeting $m) => $m->starts_at === null
                ? '<span class="text-muted-foreground">—</span>'
                : '<div class="flex items-center gap-3">'.DataTableHtml::dateTile($m->starts_at)
                    .'<span class="text-sm text-muted-foreground">'.e($m->starts_at->format('H:i').($m->ends_at === null ? '' : ' to '.$m->ends_at->format('H:i'))).'</span></div>')
            ->addColumn('scope', function (Meeting $m): string {
                if ($m->crm_context_type) {
                    $label = match ($m->crm_context_type) {
                        'customer' => $m->customer ? "Customer: {$m->customer->displayName()}" : 'CRM: Customer',
                        'lead' => $m->lead ? "Lead: {$m->lead->fullName()}" : 'CRM: Lead',
                        'organization' => $m->organization ? "Org: {$m->organization->name}" : 'CRM: Organization',
                        default => 'CRM',
                    };

                    return '<span class="inline-flex items-center gap-1 rounded-md bg-purple-50 px-2 py-0.5 text-xs font-medium text-purple-700">'.e($label).'</span>';
                }

                $parts = array_filter([
                    $m->organizationalUnit?->name,
                    $m->project === null ? null : "{$m->project->project_number} · {$m->project->name}",
                ]);

                return '<span class="text-muted-foreground">'.($parts === [] ? '—' : e(implode(' · ', $parts))).'</span>';
            })
            ->addColumn('organizer', fn (Meeting $m) => $m->organizer === null ? '<span class="text-muted-foreground">—</span>' : DataTableHtml::person($m->organizer->name))
            ->addColumn('status', fn (Meeting $m) => DataTableHtml::badge($labels[$m->status] ?? $m->status, StatusTones::meeting((string) $m->status)))
            ->addColumn('people', fn (Meeting $m) => '<span class="text-muted-foreground">'.e("{$m->participants_count} people · {$m->action_items_count} actions").'</span>')
            ->addColumn('actions', function (Meeting $meeting): string {
                $buttons = [
                    DataTableHtml::eyeLink('/meetings/'.$meeting->id, 'View meeting'),
                    DataTableHtml::editLink('/meetings/'.$meeting->id.'/edit', 'Edit meeting'),
                ];

                return DataTableHtml::actions($buttons);
            })
            // Raw (unescaped) JSON for the calendar view; React renders these as text, never as HTML.
            ->addColumn('cal', function (Meeting $m) {
                $schoolName = $m->organization?->name
                    ?? $m->customer?->displayName()
                    ?? $m->lead?->company_name
                    ?? $m->project?->name;

                $assignedNames = $m->participants->pluck('user.name')->filter()->unique()->implode(', ');

                return [
                    'id' => $m->id,
                    'title' => $m->title,
                    'date' => $m->starts_at?->format('Y-m-d'),
                    'start' => $m->starts_at?->format('H:i'),
                    'end' => $m->ends_at?->format('H:i'),
                    'starts_at' => $m->starts_at?->toIso8601String(),
                    'ends_at' => $m->ends_at?->toIso8601String(),
                    'status' => $m->status,
                    'school_name' => $schoolName,
                    'assigned_name' => $assignedNames ?: ($m->organizer?->name),
                    'assigned_by' => $m->organizer?->name ?? $m->creator?->name,
                    'created_at' => $m->created_at?->toIso8601String(),
                    'updated_at' => $m->updated_at?->toIso8601String(),
                    'updated_by_name' => $m->organizer?->name,
                ];
            })
            ->filterColumn('meeting_number', function (Builder $query, string $keyword): void {
                $keyword = '%'.mb_strtolower($keyword).'%';
                $query->where(fn (Builder $w) => $w
                    ->whereRaw('LOWER(meetings.meeting_number) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(meetings.title) LIKE ?', [$keyword]));
            })
            ->rawColumns(['meeting_number', 'starts_at', 'scope', 'organizer', 'status', 'people', 'actions', 'cal'])
            ->toJson();
    }
}
