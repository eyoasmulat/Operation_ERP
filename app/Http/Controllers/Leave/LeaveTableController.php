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
use Illuminate\Support\Carbon;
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
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? (string) $request->query('date') : '';

        // Calendar mode: the leave calendar asks this same endpoint for one month (plus the days of the
        // neighbouring weeks that its grid shows), pending and approved leave only. Otherwise: the chosen year.
        $calendar = $request->boolean('calendar');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? (string) $request->query('month') : '';

        if ($month !== '') {
            $first = Carbon::parse("{$month}-01");
            $from = $first->copy()->startOfWeek(Carbon::SUNDAY)->toDateString();
            $to = $first->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY)->toDateString();
        } else {
            $from = sprintf('%04d-01-01', $year);
            $to = sprintf('%04d-12-31', $year);
        }

        $requests = LeaveRequest::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'leave.view'))
            ->with(['employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at', 'employee.organizationalUnit:id,name', 'type:id,name,day_counting'])
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($typeId !== null, fn (Builder $q) => $q->where('leave_type_id', $typeId))
            ->when($employeeId !== null, fn (Builder $q) => $q->where('employee_profile_id', $employeeId))
            ->when($unitId !== null, fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $unitId)))
            ->when($mine, fn (Builder $q) => $own === null ? $q->whereRaw('1 = 0') : $q->where('employee_profile_id', $own->getKey()))
            ->when($calendar, fn (Builder $q) => $q->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED]))
            ->when($day !== '', fn (Builder $q) => $q->where('start_date', '<=', $day)->where('end_date', '>=', $day))
            ->where('start_date', '<=', $to)
            ->where('end_date', '>=', $from)
            // Default order (used until the user clicks a column header): latest first.
            ->orderByDesc('start_date')
            ->orderByDesc('id');

        $model = new LeaveRequest;
        $days = fn (float $value): string => floor($value) === $value ? (string) (int) $value : number_format($value, 1);

        return DataTables::eloquent($requests)
            ->addColumn('employee', fn (LeaveRequest $r) => DataTableHtml::person($r->employee->full_name, $r->employee->employee_number))
            ->addColumn('type', fn (LeaveRequest $r) => '<span class="inline-flex h-6 items-center rounded-md bg-muted px-2 text-xs font-semibold text-[#33466b]">'.e($r->type->name).'</span>')
            ->editColumn('start_date', fn (LeaveRequest $r) => DataTableHtml::dateTile($r->start_date))
            ->editColumn('end_date', fn (LeaveRequest $r) => DataTableHtml::dateTile($r->end_date))
            ->editColumn('days', function (LeaveRequest $r) use ($days): string {
                $label = $r->is_half_day ? '0.5 day (half)' : $days((float) $r->days).' '.($days((float) $r->days) === '1' ? 'day' : 'days');

                return '<span class="font-semibold text-foreground">'.e($label).'</span>';
            })
            ->addColumn('status', fn (LeaveRequest $r) => '<span class="inline-flex items-center gap-1.5">'
                .DataTableHtml::badge((string) $r->status, StatusTones::leave((string) $r->status))
                .($actor->can('approve', $r) ? DataTableHtml::badge('needs your decision', 'amber') : '').'</span>')
            ->addColumn('actions', fn (LeaveRequest $r) => DataTableHtml::actions([DataTableHtml::linkButton("/leave/{$r->id}", 'Open')]))
            // Raw (unescaped) JSON for the calendar view; React renders these as text, never as HTML.
            ->addColumn('cal', fn (LeaveRequest $r) => [
                'id' => $r->id,
                'employee' => $r->employee->full_name,
                'employee_number' => $r->employee->employee_number,
                'unit' => $r->employee->organizationalUnit?->name,
                'type' => $r->type->name,
                'days' => (float) $r->days,
                'day_counting' => $r->type->day_counting,
                'start_date' => $r->start_date->toDateString(),
                'end_date' => $r->end_date->toDateString(),
                'status' => $r->status,
                'half_day' => (bool) $r->is_half_day,
            ])
            // The employee column shows name + number, so search both (case-insensitive on any database).
            ->filterColumn('employee', fn ($query, string $keyword) => $query->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where(function ($w) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $w->whereRaw('LOWER(full_name) LIKE ?', [$like])->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
            })))
            ->orderColumn('employee', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->employee(), 'full_name'), $dir))
            ->orderColumn('type', fn ($query, string $dir) => $query->orderBy(DataTableOrder::byRelation($model->type(), 'name'), $dir))
            ->rawColumns(['employee', 'type', 'start_date', 'end_date', 'days', 'status', 'actions', 'cal']) // only these are HTML; the rest is escaped by Yajra
            ->only(['employee', 'type', 'start_date', 'end_date', 'days', 'status', 'actions', 'cal'])
            ->toJson();
    }
}
