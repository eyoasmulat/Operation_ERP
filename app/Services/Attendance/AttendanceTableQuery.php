<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\Hr\WorkCalendar;
use App\Support\DataTableOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AttendanceTableQuery
{
    public function __construct(private readonly WorkCalendar $calendar) {}

    /**
     * @return Builder<AttendanceRecord>
     */
    public function baseQuery(User $actor): Builder
    {
        return AttendanceRecord::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($actor, 'attendance.view'))
            ->with([
                'employee:id,employee_number,full_name,user_id,organizational_unit_id,deleted_at',
                'breaks',
                'correctionRequests' => fn ($q) => $q->where('status', 'pending'),
            ])
            ->withCount('adjustments')
            ->latest('work_date')->latest('id');
    }

    /**
     * @param  Builder<AttendanceRecord>  $query
     * @param  array{
     *     date?: ?string,
     *     month?: ?string,
     *     employee?: ?int,
     *     unit?: ?int,
     *     schedule?: ?int,
     *     status?: ?string
     * }  $filters
     * @return Builder<AttendanceRecord>
     */
    public function applyFilters(Builder $query, array $filters, User $actor): Builder
    {
        $date = $filters['date'] ?? null;
        $month = $filters['month'] ?? null;

        if ($date) {
            $from = $date;
            $to = $date;
        } else {
            if (! $month) {
                $month = $this->calendar->localNow()->format('Y-m');
            }

            $from = "{$month}-01";
            $to = Carbon::parse($from)->endOfMonth()->toDateString();
        }

        $query->whereBetween('work_date', [$from, $to]);

        if (! empty($filters['employee'])) {
            $query->where('employee_profile_id', $filters['employee']);
        }

        if (! empty($filters['unit'])) {
            $query->whereHas('employee', fn (Builder $e) => $e->withTrashed()->where('organizational_unit_id', $filters['unit']));
        }

        if (! empty($filters['schedule'])) {
            $query->where('work_schedule_id', $filters['schedule']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query;
    }

    /**
     * @param  Builder<AttendanceRecord>  $query
     * @return Builder<AttendanceRecord>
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
     * @param  Builder<AttendanceRecord>  $query
     * @return Builder<AttendanceRecord>
     */
    public function applyOrder(Builder $query, ?string $column, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $model = new AttendanceRecord;

        return DataTableOrder::apply(
            query: $query,
            column: $column,
            direction: $direction,
            allowedColumns: [
                'id' => 'attendance_records.id',
                'work_date' => 'attendance_records.work_date',
                'check_in_at' => 'attendance_records.check_in_at',
                'check_out_at' => 'attendance_records.check_out_at',
                'late_minutes' => 'attendance_records.late_minutes',
                'status' => 'attendance_records.status',
                'created_at' => 'attendance_records.created_at',
            ],
            defaultColumn: 'attendance_records.work_date',
            defaultDirection: 'desc',
            qualify: fn (string $col) => $model->qualifyColumn($col),
        );
    }
}
