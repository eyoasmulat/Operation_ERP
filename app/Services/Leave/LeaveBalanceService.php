<?php

namespace App\Services\Leave;

use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Hr\WorkCalendar;
use DomainException;
use Illuminate\Support\Carbon;

/**
 * Leave usage and balances, always calculated from the requests themselves (never
 * from a stored counter). Per calendar year, per leave type:
 *
 *   remaining = annual allowance - approved days - pending days
 *
 * A request that spans New Year is split between the two years. A type without an
 * annual allowance has no limit; its usage is still reported. Rejected and cancelled
 * requests are ignored, so they never reduce the available balance.
 */
final class LeaveBalanceService
{
    public function __construct(private readonly WorkCalendar $calendar) {}

    /**
     * @return list<array{leave_type_id: int, name: string, code: string, entitlement: float|null, used: float, pending: float, remaining: float|null}>
     */
    public function forEmployee(EmployeeProfile $employee, int $year): array
    {
        $requests = $this->requestsInYear($employee, $year)
            ->whereIn('status', LeaveRequest::COMMITTED)
            ->with('type')
            ->get();

        return LeaveType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (LeaveType $type) use ($requests, $year): array {
                $mine = $requests->where('leave_type_id', $type->id);
                $used = $this->sum($mine->where('status', LeaveRequest::APPROVED), $year);
                $pending = $this->sum($mine->where('status', LeaveRequest::PENDING), $year);

                return [
                    'leave_type_id' => $type->id,
                    'name' => $type->name,
                    'code' => $type->code,
                    'entitlement' => $type->annual_days,
                    'used' => $used,
                    'pending' => $pending,
                    'remaining' => $type->annual_days === null ? null : $type->annual_days - $used - $pending,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Days the request needs in total, using the leave type's counting mode.
     */
    public function daysFor(LeaveType $type, Carbon $start, Carbon $end, bool $halfDay): float
    {
        if ($halfDay) {
            if ($type->countsWorkingDays()) {
                return $this->calendar->isWorkingDay($start) ? 0.5 : 0.0;
            }

            return 0.5;
        }

        return $type->countsWorkingDays()
            ? (float) $this->calendar->workingDays($start, $end)
            : (float) $this->calendar->calendarDays($start, $end);
    }

    /**
     * Throws when the request would take the employee past the annual allowance in any year
     * it touches. $ignore is the request being re-checked (so it does not count against itself).
     */
    public function assertSufficient(EmployeeProfile $employee, LeaveType $type, Carbon $start, Carbon $end, bool $halfDay, ?LeaveRequest $ignore = null): void
    {
        if (! $type->tracksBalance()) {
            return;
        }

        for ($year = $start->year; $year <= $end->year; $year++) {
            $needed = $this->daysInYear($type, $start, $end, $halfDay, $year);

            if ($needed <= 0) {
                continue;
            }

            $committed = $this->sum(
                $this->requestsInYear($employee, $year)
                    ->where('leave_type_id', $type->id)
                    ->whereIn('status', LeaveRequest::COMMITTED)
                    ->when($ignore !== null, fn ($q) => $q->where('id', '!=', $ignore->id))
                    ->with('type')
                    ->get(),
                $year,
            );

            $remaining = (float) $type->annual_days - $committed;

            if ($needed > $remaining + 0.0001) {
                throw new DomainException(sprintf(
                    'Not enough %s leave for %d: %s day(s) left, %s requested.',
                    $type->name,
                    $year,
                    rtrim(rtrim(number_format(max(0, $remaining), 1), '0'), '.') ?: '0',
                    rtrim(rtrim(number_format($needed, 1), '0'), '.'),
                ));
            }
        }
    }

    /**
     * Days of a stored request that fall inside one calendar year.
     */
    public function daysInYear(LeaveType $type, Carbon $start, Carbon $end, bool $halfDay, int $year): float
    {
        if ($halfDay) {
            if ($start->year !== $year) {
                return 0.0;
            }

            if ($type->countsWorkingDays()) {
                return $this->calendar->isWorkingDay($start) ? 0.5 : 0.0;
            }

            return 0.5;
        }

        $from = $start->year < $year ? Carbon::create($year, 1, 1) : $start->copy();
        $to = $end->year > $year ? Carbon::create($year, 12, 31) : $end->copy();

        if ($from->gt($to)) {
            return 0.0;
        }

        return $type->countsWorkingDays()
            ? (float) $this->calendar->workingDays($from, $to)
            : (float) $this->calendar->calendarDays($from, $to);
    }

    private function requestsInYear(EmployeeProfile $employee, int $year)
    {
        // Plain Y-m-d strings: the date columns are compared as text on SQLite.
        return LeaveRequest::query()
            ->where('employee_profile_id', $employee->getKey())
            ->where('start_date', '<=', sprintf('%04d-12-31', $year))
            ->where('end_date', '>=', sprintf('%04d-01-01', $year));
    }

    /**
     * @param  iterable<LeaveRequest>  $requests
     */
    private function sum(iterable $requests, int $year): float
    {
        $total = 0.0;

        foreach ($requests as $request) {
            $type = $request->type ?? LeaveType::query()->find($request->leave_type_id);

            if ($type === null) {
                continue;
            }

            $total += $this->daysInYear($type, $request->start_date, $request->end_date, $request->is_half_day, $year);
        }

        return $total;
    }
}
