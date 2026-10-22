<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Services\Hr\WorkCalendar;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class LeaveTableController extends Controller
{
    private const STATUSES = [LeaveRequest::PENDING, LeaveRequest::APPROVED, LeaveRequest::REJECTED, LeaveRequest::CANCELLED];

    public function __construct(private readonly WorkCalendar $calendar) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        $own = $actor->employeeProfile;

        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : '';
        $typeId = $request->integer('leave_type') ?: null;
        $employeeId = $request->integer('employee') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $year = $request->integer('year') ?: (int) $this->calendar->localNow()->year;
        $mine = $request->boolean('mine');

        $requests = LeaveRequest::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'leave.view'))
            ->with(['employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at', 'type:id,name'])
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($typeId !== null, fn (Builder $q) => $q->where('leave_type_id', $typeId))
            ->when($employeeId !== null, fn (Builder $q) => $q->where('employee_profile_id', $employeeId))
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $unitId)))
            ->when($mine, fn (Builder $q) => $own === null ? $q->whereRaw('1 = 0') : $q->where('employee_profile_id', $own->getKey()))
            ->where('start_date', '<=', sprintf('%04d-12-31', $year))
            ->where('end_date', '>=', sprintf('%04d-01-01', $year))
            // Default order (used until the user clicks a column header): latest first.
            ->orderByDesc('start_date')
            ->orderByDesc('id');

        $model = new LeaveRequest;
        $days = fn (float $value): string => floor($value) === $value ? (string) (int) $value : number_format($value, 1);

        return DataTables::eloquent($requests)
            ->addColumn('employee', fn (LeaveRequest $r) => '<span class="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">'
                .e($r->employee->full_name).'<span class="font-mono text-xs text-slate-500">'.e($r->employee->employee_number).'</span></span>')
            ->addColumn('type', fn (LeaveRequest $r) => $r->type->name)
            ->editColumn('start_date', fn (LeaveRequest $r) => $r->start_date->toDateString())
            ->editColumn('end_date', fn (LeaveRequest $r) => $r->end_date->toDateString())
            ->editColumn('days', fn (LeaveRequest $r) => $r->is_half_day ? '0.5 (half day)' : $days((float) $r->days))
            ->addColumn('status', fn (LeaveRequest $r) => '<span class="inline-flex items-center gap-1.5">'
                .DataTableHtml::badge((string) $r->status, StatusTones::leave((string) $r->status))
                .($actor->can('approve', $r) ? DataTableHtml::badge('needs your decision', 'indigo') : '').'</span>')
            ->addColumn('actions', fn (LeaveRequest $r) => DataTableHtml::actions([DataTableHtml::link("/leave/{$r->id}", 'Open')]))
            // The employee column shows name + number, so search both (case-insensitive on any database).
            ->filterColumn('employee', fn ($query, string $keyword) => $query->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where(function ($w) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $w->whereRaw('LOWER(full_name) LIKE ?', [$like])->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
            })))
            ->orderColumn('employee', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->employee(), 'full_name'), $dir))
            ->orderColumn('type', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->type(), 'name'), $dir))
            ->rawColumns(['employee', 'status', 'actions']) // only these are HTML; the rest is escaped by Yajra
            ->only(['employee', 'type', 'start_date', 'end_date', 'days', 'status', 'actions'])
            ->toJson();
    }
}
