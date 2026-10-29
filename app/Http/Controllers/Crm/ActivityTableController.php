<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ActivityTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Activity::class);

        $status = trim((string) $request->query('status', ''));
        $type = trim((string) $request->query('type', ''));
        $assignedId = $request->integer('assigned_to_id') ?: null;

        $activities = Activity::query()->accessibleBy($request->user(), 'crm_activities.view')
            ->with(['assignedTo:id,name'])
            ->when($assignedId !== null, fn (Builder $q) => $q->where('assigned_to_id', $assignedId))
            ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($type !== '', fn (Builder $q) => $q->where('type', $type))
            ->orderBy('due_at')
            ->orderBy('id');

        return DataTables::eloquent($activities)
            ->editColumn('subject', fn (Activity $activity) => DataTableHtml::personLink('/crm/activities/'.$activity->id, (string) $activity->subject, $activity->number, true))
            ->editColumn('type', fn (Activity $activity) => StatusTones::humanize($activity->type->value))
            ->editColumn('status', function (Activity $activity): string {
                $value = $activity->status->value;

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
            ->filterColumn('subject', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(subject) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(number) LIKE ?', [$like]);
                });
            })
            ->orderColumn('due_at', 'due_at $1')
            ->rawColumns(['subject', 'status'])
            ->only(['subject', 'type', 'due_at', 'assigned', 'status'])
            ->toJson();
    }
}
