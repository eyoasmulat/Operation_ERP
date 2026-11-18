<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceTableFilterRequest;
use App\Models\AttendanceRecord;
use App\Services\Attendance\AttendanceTableQuery;
use App\Services\Hr\WorkCalendar;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class AttendanceTableController extends Controller
{
    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly AttendanceTableQuery $tableQuery
    ) {}

    public function __invoke(AttendanceTableFilterRequest $request): JsonResponse
    {
        $actor = $request->user();

        $records = $this->tableQuery->baseQuery($actor);
        $this->tableQuery->applyFilters($records, $request->filters(), $actor);

        // Default order: newest day first until the user sorts a column.
        $records->orderByDesc('work_date')->orderByDesc('id');

        $model = new AttendanceRecord;

        return DataTables::eloquent($records)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');

                if ($search && is_string($search)) {
                    $this->tableQuery->applySearch($query, $search);
                }
            }, true)

            ->editColumn('work_date', fn (AttendanceRecord $r) =>
                '<span class="font-medium text-foreground" title="'.
                e($r->work_date->format('l, j F Y')).
                '">'.
                e($r->work_date->format('j M')).
                '</span>'
            )

            ->addColumn('employee', fn (AttendanceRecord $r) =>
                DataTableHtml::person($r->employee->full_name)
            )

            ->editColumn('status', fn (AttendanceRecord $r) =>
                DataTableHtml::badge(
                    str_replace('_', ' ', (string) $r->status),
                    StatusTones::attendance((string) $r->status)
                )
            )

            ->editColumn('check_in_at', fn (AttendanceRecord $r) =>
                DataTableHtml::localTime($r->check_in_at)
            )

            ->editColumn('check_out_at', fn (AttendanceRecord $r) =>
                DataTableHtml::localTime($r->check_out_at)
            )

            ->addColumn('break_minutes', fn (AttendanceRecord $r) =>
                $r->check_in_at === null
                    ? '<span class="text-muted-foreground">&mdash;</span>'
                    : '<span class="text-muted-foreground">'.
                        e(DataTableHtml::duration($r->breakMinutes())).
                        '</span>'
            )

            ->addColumn('worked_minutes', fn (AttendanceRecord $r) =>
                '<span class="font-bold text-foreground">'.
                e($this->workedLabel($r)).
                '</span>'
            )

            ->editColumn('late_minutes', fn (AttendanceRecord $r) =>
                $r->late_minutes ? "{$r->late_minutes} min" : '-'
            )

            ->addColumn('schedule', fn (AttendanceRecord $r) =>
                $r->schedule_snapshot['name'] ?? 'Before schedules'
            )

            ->editColumn('source', fn (AttendanceRecord $r) =>
                DataTableHtml::chip($this->sourceLabel($r))
            )

            // Icon-only actions replace the old three-dot menu.
            ->addColumn('actions', function (AttendanceRecord $r) use ($actor): string {
                $canRequest = $actor->can('requestCorrection', $r);
                $canCorrect = $actor->can('update', $r);

                $actions = [];

                if ($canRequest) {
                    $url = '/attendance/records/'.$r->id.'/corrections/create';

                    $actions[] = sprintf(
                        '<a data-inertia-link href="%s" title="Request correction" aria-label="Request correction" class="inline-flex size-9 items-center justify-center rounded-lg text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h3"/><path d="M8 17h5"/><path d="m16 13 2 2-4 4-2 1 1-2z"/></svg></a>',
                        e($url)
                    );
                }

                if ($canCorrect) {
                    $url = '/attendance/records/'.$r->id.'/edit';

                    $actions[] = sprintf(
                        '<a data-inertia-link href="%s" title="Correct record" aria-label="Correct record" class="inline-flex size-9 items-center justify-center rounded-lg text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 4 4 4"/><path d="M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z"/></svg></a>',
                        e($url)
                    );
                }

                return '<div class="flex items-center justify-end gap-1">'.
                    implode('', $actions).
                    '</div>';
            })

            // Search employee name and employee number.
            ->filterColumn('employee', fn ($query, string $keyword) =>
                $query->whereHas('employee', fn (Builder $e) =>
                    $e->withTrashed()->where(function ($w) use ($keyword): void {
                        $like = '%'.Str::lower($keyword).'%';

                        $w->whereRaw('LOWER(full_name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
                    })
                )
            )

            ->orderColumn('employee', fn ($query, string $dir) =>
                $query->orderBy(
                    DataTableOrder::byRelation($model->employee(), 'full_name'),
                    $dir
                )
            )

            ->rawColumns([
                'work_date',
                'employee',
                'status',
                'check_in_at',
                'check_out_at',
                'break_minutes',
                'worked_minutes',
                'source',
                'actions',
            ])

            ->only([
                'work_date',
                'employee',
                'status',
                'check_in_at',
                'check_out_at',
                'break_minutes',
                'worked_minutes',
                'late_minutes',
                'schedule',
                'source',
                'actions',
            ])

            ->toJson();
    }

    private function sourceLabel(AttendanceRecord $record): string
    {
        if ($record->source === AttendanceRecord::SOURCE_MANUAL) {
            return 'Manual';
        }

        return $record->adjustments_count > 0 ? 'Correction' : 'Clock';
    }

    /**
     * Recorded time, or the running total for today's open record.
     * A past day with no clock-out stays unknown.
     */
    private function workedLabel(AttendanceRecord $record): string
    {
        if ($record->check_in_at === null) {
            return DataTableHtml::duration(0);
        }

        $minutes = $record->workedMinutes();

        if (
            $minutes === null &&
            $record->work_date->toDateString() === $this->calendar->today()
        ) {
            $minutes = max(
                0,
                (int) $record->check_in_at->diffInMinutes(now(), true)
                    - $record->breakMinutes()
            );
        }

        return $minutes === null
            ? '-'
            : DataTableHtml::duration($minutes);
    }
}
