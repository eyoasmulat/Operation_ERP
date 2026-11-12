<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ActivityTableFilterRequest;
use App\Models\Activity;
use App\Services\Crm\ActivityTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\Facades\DataTables;

class ActivityTableController extends Controller
{
    public function __invoke(ActivityTableFilterRequest $request, ActivityTableQuery $tableQuery): JsonResponse
    {
        $this->authorize('viewAny', Activity::class);

        $filters = $request->filters();
        $activities = $tableQuery->baseQuery($request->user());
        $activities = $tableQuery->applyFilters($activities, $filters);
        $model = new Activity;

        return DataTables::eloquent($activities)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->editColumn('subject', fn (Activity $activity) => DataTableHtml::personLink('/crm/activities/'.$activity->id, (string) $activity->subject, $activity->number, true))
            ->editColumn('type', fn (Activity $activity) => StatusTones::humanize($activity->type?->value ?? (string) $activity->type))
            ->editColumn('status', function (Activity $activity): string {
                $value = $activity->status?->value ?? (string) $activity->status;

                if ($activity->completed_at === null && $value !== 'cancelled' && $activity->due_at !== null && $activity->due_at->isPast()) {
                    return DataTableHtml::badge('Overdue', 'red');
                }

                return DataTableHtml::badge(StatusTones::humanize($value), match ($value) {
                    'completed' => 'emerald',
                    'cancelled' => 'red',
                    default => 'blue',
                });
            })
            ->editColumn('due_at', fn (Activity $activity) => $activity->due_at?->format('j M Y, H:i') ?? '—')
            ->addColumn('assigned', fn (Activity $activity) => $activity->assignedTo?->name ?? '—')
            ->addColumn('actions', fn (Activity $activity) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/activities/'.$activity->id, 'View activity'),
                DataTableHtml::editLink('/crm/activities/'.$activity->id.'/edit', 'Edit activity'),
            ]))
            ->filterColumn('subject', fn ($query, string $keyword) => $tableQuery->applySearch($query, $keyword))
            ->orderColumn('subject', 'subject $1')
            ->orderColumn('type', 'type $1')
            ->orderColumn('due_at', 'due_at $1')
            ->orderColumn('status', 'status $1')
            ->orderColumn('assigned', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->assignedTo(), 'name'), $dir))
            ->rawColumns(['subject', 'status', 'actions'])
            ->only(['subject', 'type', 'due_at', 'assigned', 'status', 'actions'])
            ->toJson();
    }
}
