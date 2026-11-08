<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\LeaveTableFilterRequest;
use App\Models\LeaveRequest;
use App\Services\Leave\LeaveTableQuery;
use App\Support\DataTableHtml;
use App\Support\DataTableOrder;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class LeaveTableController extends Controller
{
    public function __construct(private readonly LeaveTableQuery $tableQuery) {}

    public function __invoke(LeaveTableFilterRequest $request): JsonResponse
    {
        $actor = $request->user();

        $query = $this->tableQuery->baseQuery($actor);
        $query = $this->tableQuery->applyFilters($query, $request->filters(), $actor);

        $model = new LeaveRequest;
        $days = fn (float $value): string => floor($value) === $value ? (string) (int) $value : number_format($value, 1);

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
            ->addColumn('actions', fn (LeaveRequest $r) => DataTableHtml::eyeLink('/leave/'.$r->id, 'View request'))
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
            ->filterColumn('employee', fn ($q, string $keyword) => $q->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where(function ($w) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $w->whereRaw('LOWER(full_name) LIKE ?', [$like])->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
            })))
            ->orderColumn('employee', fn ($q, string $dir) => $q->orderBy(DataTableOrder::byRelation($model->employee(), 'full_name'), $dir))
            ->orderColumn('type', fn ($q, string $dir) => $q->orderBy(DataTableOrder::byRelation($model->type(), 'name'), $dir))
            ->rawColumns(['employee', 'type', 'start_date', 'end_date', 'days', 'status', 'actions', 'cal'])
            ->only(['employee', 'type', 'start_date', 'end_date', 'days', 'status', 'actions', 'cal'])
            ->toJson();
    }
}
