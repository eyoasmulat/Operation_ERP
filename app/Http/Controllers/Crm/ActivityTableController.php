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

        $activities = Activity::query()->accessibleBy($request->user(), 'crm_activities.view')
            ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($type !== '', fn (Builder $q) => $q->where('type', $type))
            ->orderBy('due_at')
            ->orderBy('id');

        return DataTables::eloquent($activities)
            ->editColumn('number', fn (Activity $activity) => '<a data-inertia-link href="/crm/activities/'.e((string) $activity->id).'" class="font-medium text-brand-teal hover:text-brand-teal-hover">'
                .e($activity->number).'</a>')
            ->editColumn('type', fn (Activity $activity) => StatusTones::humanize($activity->type->value))
            ->editColumn('subject', fn (Activity $activity) => $activity->subject)
            ->editColumn('status', function (Activity $activity): string {
                $value = $activity->status->value;

                return DataTableHtml::badge(StatusTones::humanize($value), match ($value) {
                    'completed' => 'green',
                    'cancelled' => 'red',
                    default => 'slate',
                });
            })
            ->editColumn('due_at', fn (Activity $activity) => $activity->due_at?->toDateTimeString() ?? '—')
            ->filterColumn('number', function ($query, string $keyword): void {
                $query->whereRaw('LOWER(number) LIKE ?', ['%'.Str::lower($keyword).'%']);
            })
            ->filterColumn('subject', function ($query, string $keyword): void {
                $query->whereRaw('LOWER(subject) LIKE ?', ['%'.Str::lower($keyword).'%']);
            })
            ->orderColumn('due_at', 'due_at $1')
            ->rawColumns(['number', 'status'])
            ->only(['number', 'type', 'subject', 'status', 'due_at'])
            ->toJson();
    }
}
