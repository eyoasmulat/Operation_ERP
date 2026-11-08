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

        // Default order (used until the user clicks a column header): newest day first.
        $records->orderByDesc('work_date')->orderByDesc('id');

        $model = new AttendanceRecord;

        return DataTables::eloquent($records)
            ->filter(function ($query) use ($request): void {
                $search = $request->input('search.value') ?? $request->input('search');
                if ($search && is_string($search)) {
                    $this->tableQuery->applySearch($query, $search);
                }
            }, true)
            ->editColumn('work_date', fn (AttendanceRecord $r) => '<span class="font-medium text-foreground" title="'.e($r->work_date->format('l, j F Y')).'">'.e($r->work_date->format('j M')).'</span>')
            ->addColumn('employee', fn (AttendanceRecord $r) => DataTableHtml::person($r->employee->full_name))
            ->editColumn('status', fn (AttendanceRecord $r) => DataTableHtml::badge(str_replace('_', ' ', (string) $r->status), StatusTones::attendance((string) $r->status)))
            ->editColumn('check_in_at', fn (AttendanceRecord $r) => DataTableHtml::localTime($r->check_in_at))
            ->editColumn('check_out_at', fn (AttendanceRecord $r) => DataTableHtml::localTime($r->check_out_at))
            ->addColumn('break_minutes', fn (AttendanceRecord $r) => $r->check_in_at === null ? '<span class="text-muted-foreground">&mdash;</span>' : '<span class="text-muted-foreground">'.e(DataTableHtml::duration($r->breakMinutes())).'</span>')
            ->addColumn('worked_minutes', fn (AttendanceRecord $r) => '<span class="font-bold text-foreground">'.e($this->workedLabel($r)).'</span>')
            ->editColumn('late_minutes', fn (AttendanceRecord $r) => $r->late_minutes ? "{$r->late_minutes} min" : '-')
            ->addColumn('schedule', fn (AttendanceRecord $r) => $r->schedule_snapshot['name'] ?? 'Before schedules')
            ->editColumn('source', fn (AttendanceRecord $r) => DataTableHtml::chip($this->sourceLabel($r)))
            ->addColumn('actions', function (AttendanceRecord $r) use ($actor): string {
                $canRequest = $actor->can('requestCorrection', $r);
                $canCorrect = $actor->can('update', $r);

                // One "..." menu per row; the page builds the links from the id, so nothing is shown without permission.
                return $canRequest || $canCorrect
                    ? DataTableHtml::rowMenu(['id' => $r->id, 'can-request' => $canRequest ? '1' : '0', 'can-correct' => $canCorrect ? '1' : '0'])
                    : '';
            })
            // The employee column shows name + number, so search both (case-insensitive on any database).
            ->filterColumn('employee', fn ($query, string $keyword) => $query->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where(function ($w) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $w->whereRaw('LOWER(full_name) LIKE ?', [$like])->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
            })))
            ->orderColumn('employee', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->employee(), 'full_name'), $dir))
            ->rawColumns(['work_date', 'employee', 'status', 'check_in_at', 'check_out_at', 'break_minutes', 'worked_minutes', 'source', 'actions']) // only these are HTML
            ->only(['work_date', 'employee', 'status', 'check_in_at', 'check_out_at', 'break_minutes', 'worked_minutes', 'late_minutes', 'schedule', 'source', 'actions'])
            ->toJson();
    }

    private function sourceLabel(AttendanceRecord $record): string
    {
        if ($record->source === AttendanceRecord::SOURCE_MANUAL) {
            return 'Manual';
        }

        return $record->adjustments_count > 0 ? 'Correction' : 'Clock';
    }

    /** Recorded time, or the running total for today's open record; a past day with no clock-out stays unknown. */
    private function workedLabel(AttendanceRecord $record): string
    {
        if ($record->check_in_at === null) {
            return DataTableHtml::duration(0);
        }

        $minutes = $record->workedMinutes();

        if ($minutes === null && $record->work_date->toDateString() === $this->calendar->today()) {
            $minutes = max(0, (int) $record->check_in_at->diffInMinutes(now(), true) - $record->breakMinutes());
        }

        return $minutes === null ? '-' : DataTableHtml::duration($minutes);
    }
}
