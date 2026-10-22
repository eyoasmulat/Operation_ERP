<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Services\Hr\WorkCalendar;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class AttendanceTableController extends Controller
{
    public function __construct(private readonly WorkCalendar $calendar) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();

        $month = (string) $request->query('month', '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = $this->calendar->localNow()->format('Y-m');
        }

        $from = "{$month}-01";
        $to = Carbon::parse($from)->endOfMonth()->toDateString();
        $employeeId = $request->integer('employee') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $scheduleId = $request->integer('schedule') ?: null;
        $status = in_array($request->query('status'), (array) config('hr.attendance.statuses'), true) ? (string) $request->query('status') : '';

        $records = AttendanceRecord::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'attendance.view'))
            ->whereBetween('work_date', [$from, $to])
            ->when($employeeId !== null, fn (Builder $q) => $q->where('employee_profile_id', $employeeId))
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $unitId)))
            ->when($scheduleId !== null, fn (Builder $q) => $q->where('work_schedule_id', $scheduleId))
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->with([
                'employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at',
                'breaks',
                'correctionRequests' => fn ($q) => $q->where('status', 'pending'),
            ])
            // Default order (used until the user clicks a column header): newest day first.
            ->orderByDesc('work_date')
            ->orderByDesc('id');

        $model = new AttendanceRecord;

        return DataTables::eloquent($records)
            ->editColumn('work_date', fn (AttendanceRecord $r) => '<span class="font-medium text-slate-900">'.e($r->work_date->toDateString()).'</span>')
            ->addColumn('employee', fn (AttendanceRecord $r) => '<span class="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">'
                .e($r->employee->full_name).'<span class="font-mono text-xs text-slate-500">'.e($r->employee->employee_number).'</span></span>')
            ->editColumn('status', fn (AttendanceRecord $r) => DataTableHtml::badge(str_replace('_', ' ', (string) $r->status), StatusTones::attendance((string) $r->status)))
            ->editColumn('check_in_at', fn (AttendanceRecord $r) => DataTableHtml::localTime($r->check_in_at))
            ->editColumn('check_out_at', fn (AttendanceRecord $r) => DataTableHtml::localTime($r->check_out_at))
            ->addColumn('break_minutes', fn (AttendanceRecord $r) => $r->breakMinutes() > 0 ? DataTableHtml::duration($r->breakMinutes()) : '-')
            ->addColumn('worked_minutes', fn (AttendanceRecord $r) => DataTableHtml::duration($r->workedMinutes()))
            ->editColumn('late_minutes', fn (AttendanceRecord $r) => $r->late_minutes ? "{$r->late_minutes} min" : '-')
            ->addColumn('schedule', fn (AttendanceRecord $r) => $r->schedule_snapshot['name'] ?? 'Before schedules')
            ->editColumn('source', fn (AttendanceRecord $r) => $r->source === 'manual' ? 'Entered by someone' : 'Clocked')
            ->addColumn('actions', fn (AttendanceRecord $r) => DataTableHtml::actions(array_values(array_filter([
                $actor->can('requestCorrection', $r) ? DataTableHtml::link("/attendance/records/{$r->id}/corrections/create", 'Request correction') : null,
                $actor->can('update', $r) ? DataTableHtml::link("/attendance/records/{$r->id}/edit", 'Correct') : null,
            ]))))
            // The employee column shows name + number, so search both (case-insensitive on any database).
            ->filterColumn('employee', fn ($query, string $keyword) => $query->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where(function ($w) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $w->whereRaw('LOWER(full_name) LIKE ?', [$like])->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
            })))
            ->orderColumn('employee', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->employee(), 'full_name'), $dir))
            ->rawColumns(['work_date', 'employee', 'status', 'check_in_at', 'check_out_at', 'break_minutes', 'worked_minutes', 'actions']) // only these are HTML
            ->only(['work_date', 'employee', 'status', 'check_in_at', 'check_out_at', 'break_minutes', 'worked_minutes', 'late_minutes', 'schedule', 'source', 'actions'])
            ->toJson();
    }
}
