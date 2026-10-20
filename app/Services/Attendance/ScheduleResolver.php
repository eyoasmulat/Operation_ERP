<?php

namespace App\Services\Attendance;

use App\Exceptions\ScheduleNotConfiguredException;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleAssignment;
use App\Services\Hr\WorkCalendar;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which schedule applies to an employee on a date:
 *   1. an assignment to the employee,
 *   2. else an assignment to their unit, or the nearest parent unit that has one,
 *   3. else the default schedule.
 *
 * A schedule that is missing, incomplete or inactive is never silently replaced by another one: attendance
 * stops with an explanation instead. That is what stops operations before the first-time setup is done.
 */
final class ScheduleResolver
{
    private const MAX_UNIT_DEPTH = 25;

    public function __construct(private readonly WorkCalendar $calendar) {}

    /**
     * @throws ScheduleNotConfiguredException
     */
    public function forEmployee(EmployeeProfile $employee, ?string $date = null): WorkSchedule
    {
        $date ??= $this->calendar->today();

        $assigned = $this->assignedSchedule($employee, $date);

        if ($assigned !== null) {
            if (! $assigned->isUsable()) {
                throw new ScheduleNotConfiguredException("The work schedule \"{$assigned->name}\" assigned to this employee is not active. Ask an administrator to fix it.");
            }

            return $assigned;
        }

        $default = WorkSchedule::query()->where('is_default', true)->first();

        if ($default === null || ! $default->isUsable()) {
            throw new ScheduleNotConfiguredException('Attendance cannot be used yet: the default work schedule has not been configured and activated. Ask an administrator to set it up under Attendance > Work schedules.');
        }

        return $default;
    }

    /** True when attendance can run for this employee today. */
    public function isReady(EmployeeProfile $employee, ?string $date = null): bool
    {
        try {
            $this->forEmployee($employee, $date);

            return true;
        } catch (ScheduleNotConfiguredException) {
            return false;
        }
    }

    private function assignedSchedule(EmployeeProfile $employee, string $date): ?WorkSchedule
    {
        $own = $this->activeAssignments($date)
            ->where('employee_profile_id', $employee->getKey())
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->first();

        if ($own !== null) {
            return $own->schedule;
        }

        foreach ($this->unitChain($employee) as $unitId) {
            $assignment = $this->activeAssignments($date)
                ->where('organizational_unit_id', $unitId)
                ->orderByDesc('effective_from')->orderByDesc('id')
                ->first();

            if ($assignment !== null) {
                return $assignment->schedule;
            }
        }

        return null;
    }

    /**
     * @return Builder<WorkScheduleAssignment>
     */
    private function activeAssignments(string $date): Builder
    {
        return WorkScheduleAssignment::query()
            ->with('schedule')
            ->where('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date));
    }

    /**
     * The employee's unit and its parents, nearest first.
     *
     * @return list<int>
     */
    private function unitChain(EmployeeProfile $employee): array
    {
        $chain = [];
        $unitId = $employee->organizational_unit_id === null ? null : (int) $employee->organizational_unit_id;

        while ($unitId !== null && ! in_array($unitId, $chain, true) && count($chain) < self::MAX_UNIT_DEPTH) {
            $chain[] = $unitId;
            $parent = OrganizationalUnit::query()->whereKey($unitId)->value('parent_id');
            $unitId = $parent === null ? null : (int) $parent;
        }

        return $chain;
    }
}
