<?php

namespace App\Services\Leave;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Hr\WorkCalendar;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class LeaveTableQuery
{
    public function __construct(private readonly WorkCalendar $calendar) {}

    /**
     * @return Builder<LeaveRequest>
     */
    public function baseQuery(User $actor): Builder
    {
        return LeaveRequest::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'leave.view'))
            ->latest('id')
            ->with([
                'employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at',
                'employee.organizationalUnit:id,name',
                'type:id,name,day_counting',
            ]);
    }

    /**
     * @param  Builder<LeaveRequest>  $query
     * @param  array{
     *     status?: ?string,
     *     leave_type?: ?int,
     *     employee?: ?int,
     *     unit?: ?int,
     *     year?: ?int,
     *     mine?: bool,
     *     date?: ?string,
     *     month?: ?string,
     *     calendar?: bool
     * }  $filters
     * @return Builder<LeaveRequest>
     */
    public function applyFilters(Builder $query, array $filters, User $actor): Builder
    {
        $own = $actor->employeeProfile;
        $status = $filters['status'] ?? null;
        $typeId = $filters['leave_type'] ?? null;
        $employeeId = $filters['employee'] ?? null;
        $unitId = $filters['unit'] ?? null;
        $year = $filters['year'] ?? (int) $this->calendar->localNow()->year;
        $mine = ! empty($filters['mine']);
        $day = $filters['date'] ?? null;
        $calendar = ! empty($filters['calendar']);
        $month = $filters['month'] ?? null;

        if ($month) {
            $first = Carbon::parse("{$month}-01");
            $from = $first->copy()->startOfWeek(Carbon::SUNDAY)->toDateString();
            $to = $first->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY)->toDateString();
        } else {
            $from = sprintf('%04d-01-01', $year);
            $to = sprintf('%04d-12-31', $year);
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($typeId !== null) {
            $query->where('leave_type_id', $typeId);
        }

        if ($employeeId !== null) {
            $query->where('employee_profile_id', $employeeId);
        }

        if ($unitId !== null) {
            $query->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $unitId));
        }

        if ($mine) {
            if ($own === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('employee_profile_id', $own->getKey());
            }
        }

        if ($calendar) {
            $query->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED]);
        }

        if ($day) {
            $query->where('start_date', '<=', $day)->where('end_date', '>=', $day);
        }

        $query->where('start_date', '<=', $to)
            ->where('end_date', '>=', $from);

        return $query;
    }

    /**
     * @param  Builder<LeaveRequest>  $query
     * @return Builder<LeaveRequest>
     */
    public function applySearch(Builder $query, ?string $keyword): Builder
    {
        if (! $keyword) {
            return $query;
        }

        $like = '%'.Str::lower($keyword).'%';

        return $query->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where(function (Builder $w) use ($like): void {
            $w->whereRaw('LOWER(full_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(employee_number) LIKE ?', [$like]);
        }));
    }

    /**
     * @param  Builder<LeaveRequest>  $query
     * @return Builder<LeaveRequest>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new LeaveRequest;

        return DataTableOrder::apply(
            query: $query,
            column: $column,
            direction: $direction,
            allowedColumns: [
                'id' => 'leave_requests.id',
                'start_date' => 'leave_requests.start_date',
                'end_date' => 'leave_requests.end_date',
                'days' => 'leave_requests.days',
                'status' => 'leave_requests.status',
                'created_at' => 'leave_requests.created_at',
            ],
            defaultColumn: 'leave_requests.start_date',
            defaultDirection: 'desc',
            qualify: fn (string $col) => $model->qualifyColumn($col),
        );
    }
}
