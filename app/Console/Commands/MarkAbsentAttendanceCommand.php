<?php

namespace App\Console\Commands;

use App\Exceptions\ScheduleNotConfiguredException;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\ScheduleResolver;
use App\Services\Hr\WorkCalendar;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\UniqueConstraintViolationException;

class MarkAbsentAttendanceCommand extends Command
{
    protected $signature = 'attendance:mark-absent {--date= : Work date to process (Y-m-d)}';

    protected $description = 'Automatically create absent attendance records after assigned shifts end';

    public function handle(
        AttendanceCalculator $calculator,
        ScheduleResolver $schedules,
        WorkCalendar $calendar
    ): int {
        $now = now();

        $baseDate = $this->option('date')
            ? Carbon::parse($this->option('date'))->toDateString()
            : $calendar->today();

        // Include yesterday for overnight shifts ending this morning.
        $dates = [
            Carbon::parse($baseDate)->subDay()->toDateString(),
            $baseDate,
        ];

        $created = 0;
        $skipped = 0;

        EmployeeProfile::query()
            ->where('employment_status', 'active')
            ->chunkById(100, function ($employees) use (
                $dates,
                $now,
                $calculator,
                $schedules,
                $calendar,
                &$created,
                &$skipped
            ): void {
                foreach ($employees as $employee) {
                    foreach ($dates as $workDate) {
                        if (
                            $employee->start_date !== null
                            && $employee->start_date->toDateString() > $workDate
                        ) {
                            continue;
                        }

                        if (
                            $employee->end_date !== null
                            && $employee->end_date->toDateString() < $workDate
                        ) {
                            continue;
                        }

                        $date = Carbon::parse($workDate);

                        if ($calendar->isHoliday($date)) {
                            continue;
                        }

                        try {
                            $schedule = $schedules->forEmployee(
                                $employee,
                                $workDate
                            );

                            $snapshot = $schedule->snapshot();

                            if (! $calculator->isWorkingDay($workDate, $snapshot)) {
                                continue;
                            }

                            if (! $calculator->shiftHasEnded(
                                $workDate,
                                $snapshot,
                                $now
                            )) {
                                continue;
                            }

                            $onLeave = LeaveRequest::query()
                                ->where('employee_profile_id', $employee->id)
                                ->where('status', LeaveRequest::APPROVED)
                                ->where('is_half_day', false)
                                ->whereDate('start_date', '<=', $workDate)
                                ->whereDate('end_date', '>=', $workDate)
                                ->exists();

                            if ($onLeave) {
                                continue;
                            }

                            $exists = AttendanceRecord::query()
                                ->where('employee_profile_id', $employee->id)
                                ->whereDate('work_date', $workDate)
                                ->exists();

                            if ($exists) {
                                continue;
                            }

                            try {
                                DB::transaction(function () use (
                                    $employee,
                                    $schedule,
                                    $snapshot,
                                    $workDate
                                ): void {
                                    AttendanceRecord::query()->create([
                                        'employee_profile_id' => $employee->id,
                                        'work_date' => $workDate,
                                        'status' => 'absent',
                                        'source' => 'system',
                                        'recorded_by' => null,
                                        'work_schedule_id' => $schedule->id,
                                        'schedule_snapshot' => $snapshot,
                                        'note' => 'Automatically marked absent after the assigned work schedule ended.',
                                    ]);
                                });

                                $created++;
                            } catch (UniqueConstraintViolationException) {
                                // Another process created the record first.
                            }
                        } catch (ScheduleNotConfiguredException $exception) {
                            $skipped++;

                            $this->warn(
                                "Skipped {$employee->employee_number}: {$exception->getMessage()}"
                            );
                        }
                    }
                }
            });

        $this->info("Absence records created: {$created}");

        if ($skipped > 0) {
            $this->warn("Employees skipped due to missing schedules: {$skipped}");
        }

        return self::SUCCESS;
    }
}
