<?php

namespace App\Services\Attendance;

use App\Exceptions\ScheduleNotConfiguredException;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\Lookup;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Hr\WorkCalendar;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Attendance records. People record their own day by clocking in and out and by starting and ending
 * breaks (the server's clock is the only clock that counts). Someone else may add or correct a
 * record, but only with a reason, and every such change keeps its history in attendance_adjustments.
 * Nobody changes their own record this way, and records are never deleted.
 *
 * Working hours are never known here: they come from the employee's work schedule (ScheduleResolver),
 * are copied onto the record when it is made, and are judged by AttendanceCalculator. If no usable
 * schedule exists, every operation stops with ScheduleNotConfiguredException.
 *
 * Callers authorize the acting user (policies / permissions).
 */
final class AttendanceService
{
    /** How far into the future a manually entered time may be (clock differences). */
    private const FUTURE_TOLERANCE_MINUTES = 5;

    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly ScheduleResolver $schedules,
        private readonly AttendanceCalculator $calculator,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * The record of the shift happening now (breaks loaded), if there is one.
     *
     * @throws ScheduleNotConfiguredException
     */
    public function currentRecord(EmployeeProfile $employee): ?AttendanceRecord
    {
        $date = $this->currentWorkDate($employee);

        return AttendanceRecord::query()
            ->with('breaks')
            ->where('employee_profile_id', $employee->getKey())
            ->where('work_date', $date)
            ->first();
    }

    public function clockIn(EmployeeProfile $employee, User $actor): AttendanceRecord
    {
        $this->assertCanBeRecorded($employee);

        $schedule = $this->schedules->forEmployee($employee);
        $snapshot = $schedule->snapshot();
        $date = $this->calculator->workDateFor(now(), $snapshot);

        if ($this->onFullDayLeave($employee, $date)) {
            throw new DomainException('You are on approved leave today, so there is nothing to clock in.');
        }

        try {
            return DB::transaction(function () use ($employee, $actor, $schedule, $snapshot, $date): AttendanceRecord {
                $existing = AttendanceRecord::query()
                    ->where('employee_profile_id', $employee->getKey())
                    ->where('work_date', $date)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    throw new DomainException($existing->check_in_at !== null
                        ? 'You have already clocked in today.'
                        : 'An attendance record already exists for today. Ask your manager to correct it.');
                }

                $now = now();
                $late = $this->calculator->lateMinutes($now, $date, $snapshot);

                return AttendanceRecord::query()->create([
                    'employee_profile_id' => $employee->getKey(),
                    'work_date' => $date,
                    'check_in_at' => $now,
                    'status' => $late > 0 ? 'late' : 'present',
                    'source' => AttendanceRecord::SOURCE_CLOCK,
                    'recorded_by' => $actor->getKey(),
                    'work_schedule_id' => $schedule->getKey(),
                    'schedule_snapshot' => $snapshot,
                    'late_minutes' => $late,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Two clock-ins at the same moment: the database kept only one.
            throw new DomainException('You have already clocked in today.');
        }
    }

    public function clockOut(EmployeeProfile $employee, User $actor): AttendanceRecord
    {
        $this->assertCanBeRecorded($employee);

        $schedule = $this->schedules->forEmployee($employee);
        $date = $this->calculator->workDateFor(now(), $schedule->snapshot());

        return DB::transaction(function () use ($employee, $schedule, $date): AttendanceRecord {
            $record = AttendanceRecord::query()
                ->where('employee_profile_id', $employee->getKey())
                ->where('work_date', $date)
                ->lockForUpdate()
                ->first();

            if ($record === null || $record->check_in_at === null) {
                throw new DomainException('You have not clocked in today.');
            }

            if ($record->check_out_at !== null) {
                throw new DomainException('You have already clocked out today.');
            }

            if ($record->breaks()->whereNull('ended_at')->exists()) {
                throw new DomainException('You are on a break. End your break before clocking out.');
            }

            $now = now();
            $snapshot = $record->schedule_snapshot ?? $schedule->snapshot();

            $record->forceFill([
                'check_out_at' => $now,
                'early_departure_minutes' => $this->calculator->earlyDepartureMinutes($now, $date, $snapshot),
            ])->save();

            return $record;
        });
    }

    public function startBreak(EmployeeProfile $employee, User $actor): AttendanceBreak
    {
        $this->assertCanBeRecorded($employee);

        $date = $this->currentWorkDate($employee);

        try {
            return DB::transaction(function () use ($employee, $actor, $date): AttendanceBreak {
                $record = $this->lockedRecord($employee, $date);

                if ($record === null || $record->check_in_at === null) {
                    throw new DomainException('Clock in before you start a break.');
                }

                if ($record->check_out_at !== null) {
                    throw new DomainException('You have already clocked out, so a break cannot be started.');
                }

                if ($record->breaks()->whereNull('ended_at')->exists()) {
                    throw new DomainException('You are already on a break. End it before starting another.');
                }

                return $record->breaks()->create([
                    'started_at' => now(),
                    'recorded_by' => $actor->getKey(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Two "start break" requests at the same moment: the database kept only one.
            throw new DomainException('You are already on a break. End it before starting another.');
        }
    }

    public function endBreak(EmployeeProfile $employee, User $actor): AttendanceBreak
    {
        $this->assertCanBeRecorded($employee);

        $date = $this->currentWorkDate($employee);

        return DB::transaction(function () use ($employee, $date): AttendanceBreak {
            $record = $this->lockedRecord($employee, $date);

            if ($record === null || $record->check_in_at === null) {
                throw new DomainException('You have not clocked in today.');
            }

            $break = $record->breaks()->whereNull('ended_at')->lockForUpdate()->first();

            if ($break === null) {
                throw new DomainException('You are not on a break.');
            }

            $break->forceFill(['ended_at' => now()])->save();

            return $break;
        });
    }

    /**
     * Adds a record for someone else for a past or current working date.
     *
     * @param  array{
     *     work_date: string,
     *     status: string,
     *     check_in_at?: CarbonInterface|null,
     *     check_out_at?: CarbonInterface|null,
     *     note?: string|null,
     *     reason: string
     * }  $data
     */
    public function record(EmployeeProfile $employee, array $data, User $actor): AttendanceRecord
    {
        $this->assertCanBeRecorded($employee);
        $this->assertNotOwn($employee, $actor);
        $this->validateEntry($data, $data['work_date']);

        $schedule = $this->schedules->forEmployee($employee, $data['work_date']);
        $snapshot = $schedule->snapshot();
        $in = $data['check_in_at'] ?? null;
        $out = $data['check_out_at'] ?? null;

        try {
            return DB::transaction(function () use ($employee, $data, $actor, $schedule, $snapshot, $in, $out): AttendanceRecord {
                $record = AttendanceRecord::query()->create([
                    'employee_profile_id' => $employee->getKey(),
                    'work_date' => $data['work_date'],
                    'check_in_at' => $in,
                    'check_out_at' => $out,
                    'status' => $data['status'],
                    'source' => AttendanceRecord::SOURCE_MANUAL,
                    'note' => $this->clean($data['note'] ?? null),
                    'recorded_by' => $actor->getKey(),
                    'work_schedule_id' => $schedule->getKey(),
                    'schedule_snapshot' => $snapshot,
                    'late_minutes' => $in === null
                        ? null
                        : $this->calculator->lateMinutes($in, $data['work_date'], $snapshot),
                    'early_departure_minutes' => $out === null
                        ? null
                        : $this->calculator->earlyDepartureMinutes($out, $data['work_date'], $snapshot),
                ]);

                $record->load('breaks');
                $after = $this->snapshot($record);

                $record->adjustments()->create([
                    'changed_by' => $actor->getKey(),
                    'action' => 'created',
                    'before' => null,
                    'after' => $after,
                    'reason' => trim($data['reason']),
                ]);

                $this->audit->record(
                    'attendance.record_created',
                    $record,
                    null,
                    $after,
                    trim($data['reason']),
                    $actor
                );

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('There is already an attendance record for that person on that date. Edit it instead.');
        }
    }

    /**
     * Corrects an existing record directly. The employee and the date never change.
     *
     * @param  array{
     *     status: string,
     *     check_in_at?: CarbonInterface|null,
     *     check_out_at?: CarbonInterface|null,
     *     open_break_ended_at?: CarbonInterface|null,
     *     note?: string|null,
     *     reason: string
     * }  $data
     */
    public function correct(AttendanceRecord $record, array $data, User $actor): AttendanceRecord
    {
        $this->applyCorrection($record, $data, $actor);

        return $record->refresh();
    }

    /**
     * The one controlled way a record changes after it was made: validated, applied under a lock,
     * and written to the history with the previous and the new values and the reason. Both a manager's
     * direct correction and an approved correction request end up here.
     *
     * @param  array{
     *     status: string,
     *     check_in_at?: CarbonInterface|null,
     *     check_out_at?: CarbonInterface|null,
     *     open_break_ended_at?: CarbonInterface|null,
     *     note?: string|null,
     *     reason: string
     * }  $data
     */
    public function applyCorrection(AttendanceRecord $record, array $data, User $actor): AttendanceAdjustment
    {
        return DB::transaction(function () use ($record, $data, $actor): AttendanceAdjustment {
            $locked = AttendanceRecord::query()
                ->lockForUpdate()
                ->findOrFail($record->getKey());

            $employee = EmployeeProfile::withTrashed()
                ->findOrFail($locked->employee_profile_id);

            $date = $locked->work_date->toDateString();

            $this->assertNotOwn($employee, $actor);
            $this->validateEntry($data, $date);

            $locked->load('breaks');
            $before = $this->snapshot($locked);

            $in = $data['check_in_at'] ?? null;
            $out = $data['check_out_at'] ?? null;
            $closing = $data['open_break_ended_at'] ?? null;

            $this->assertBreaksFit($locked, $in, $out, $closing);

            if ($closing !== null) {
                $open = $locked->openBreak();

                if ($open === null) {
                    throw new DomainException('There is no open break to close on this record.');
                }

                $open->forceFill(['ended_at' => $closing])->save();
            }

            $changes = [
                'status' => $data['status'],
                'check_in_at' => $in,
                'check_out_at' => $out,
                'note' => $this->clean($data['note'] ?? null),
            ];

            // Judged against the schedule the record was made under, never today's version of it.
            $schedule = $locked->schedule_snapshot;

            if ($schedule !== null) {
                $changes['late_minutes'] = $in === null
                    ? null
                    : $this->calculator->lateMinutes($in, $date, $schedule);

                $changes['early_departure_minutes'] = $out === null
                    ? null
                    : $this->calculator->earlyDepartureMinutes($out, $date, $schedule);
            }

            $locked->forceFill($changes)->save();
            $locked->load('breaks');
            $after = $this->snapshot($locked);

            $adjustment = $locked->adjustments()->create([
                'changed_by' => $actor->getKey(),
                'action' => 'corrected',
                'before' => $before,
                'after' => $after,
                'reason' => trim($data['reason']),
            ]);

            $this->audit->record(
                'attendance.record_corrected',
                $locked,
                $before,
                $after,
                trim($data['reason']),
                $actor
            );

            return $adjustment;
        });
    }

    /**
     * Validates a manual entry, a correction or a proposed correction.
     *
     * Attendance statuses come from the active attendance_statuses lookup records.
     *
     * @param  array<string, mixed>  $data
     */
    public function validateEntry(array $data, string $workDate): void
    {
        $allowedStatuses = Lookup::valuesFor('attendance_statuses');

        if (! in_array($data['status'] ?? null, $allowedStatuses, true)) {
            throw new DomainException('That attendance status is not allowed. Select an active attendance status.');
        }

        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw new DomainException('Please give a reason for this entry.');
        }

        if ($workDate > $this->calendar->today()) {
            throw new DomainException('Attendance cannot be recorded for a future date.');
        }

        $in = $data['check_in_at'] ?? null;
        $out = $data['check_out_at'] ?? null;

        if ($out !== null && $in === null) {
            throw new DomainException('A check-out time needs a check-in time.');
        }

        if ($in !== null && $out !== null && $out->lte($in)) {
            throw new DomainException('The check-out time must be after the check-in time.');
        }

        $limit = now()->addMinutes(self::FUTURE_TOLERANCE_MINUTES);

        foreach ([$in, $out, $data['open_break_ended_at'] ?? null] as $moment) {
            if ($moment !== null && $moment->gt($limit)) {
                throw new DomainException('Times cannot be in the future.');
            }
        }
    }

    private function currentWorkDate(EmployeeProfile $employee): string
    {
        return $this->calculator->workDateFor(
            now(),
            $this->schedules->forEmployee($employee)->snapshot()
        );
    }

    private function lockedRecord(EmployeeProfile $employee, string $date): ?AttendanceRecord
    {
        return AttendanceRecord::query()
            ->where('employee_profile_id', $employee->getKey())
            ->where('work_date', $date)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Recorded breaks must sit inside the check-in and check-out times, and a break being closed must
     * end after it started. An open break on a finished day is allowed here: it is flagged for review.
     */
    private function assertBreaksFit(
        AttendanceRecord $record,
        ?CarbonInterface $in,
        ?CarbonInterface $out,
        ?CarbonInterface $closingEnd
    ): void {
        foreach ($record->breaks as $break) {
            $end = $break->ended_at ?? ($break->isOpen() ? $closingEnd : null);

            if (
                $in === null
                || $break->started_at->lt($in)
                || (
                    $out !== null
                    && (
                        $break->started_at->gt($out)
                        || ($end !== null && $end->gt($out))
                    )
                )
            ) {
                throw new DomainException(
                    'The recorded breaks must fall between the check-in and check-out times. Adjust the times, or ask for the break to be corrected.'
                );
            }

            if ($break->isOpen() && $closingEnd !== null && $closingEnd->lte($break->started_at)) {
                throw new DomainException('The break must end after it started.');
            }
        }
    }

    private function assertCanBeRecorded(EmployeeProfile $employee): void
    {
        if ($employee->trashed()) {
            throw new DomainException('This employee record is archived, so attendance cannot be recorded.');
        }
    }

    private function assertNotOwn(EmployeeProfile $employee, User $actor): void
    {
        if (
            $employee->user_id !== null
            && (int) $employee->user_id === (int) $actor->getKey()
        ) {
            throw new DomainException(
                'You cannot add or change your own attendance this way. Clock in and out yourself, or ask your manager.'
            );
        }
    }

    /** True when approved leave covers the whole of that day (a half day does not). */
    private function onFullDayLeave(EmployeeProfile $employee, string $date): bool
    {
        return LeaveRequest::query()
            ->where('employee_profile_id', $employee->getKey())
            ->where('status', LeaveRequest::APPROVED)
            ->where('is_half_day', false)
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(AttendanceRecord $record): array
    {
        $record->loadMissing('breaks');

        return [
            'status' => $record->status,
            'check_in_at' => $record->check_in_at?->toIso8601String(),
            'check_out_at' => $record->check_out_at?->toIso8601String(),
            'note' => $record->note,
            'breaks' => $record->breaks->map(fn (AttendanceBreak $break) => [
                'started_at' => $break->started_at->toIso8601String(),
                'ended_at' => $break->ended_at?->toIso8601String(),
            ])->all(),
        ];
    }

    private function clean(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
