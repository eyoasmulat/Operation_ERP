<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Hr\WorkCalendar;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Attendance records. People record their own day by clocking in and out (the
 * server's clock is the only clock that counts). Someone else may add or correct
 * a record, but only with a reason, and every such change keeps its history in
 * attendance_adjustments. Nobody changes their own record this way, and records
 * are never deleted.
 *
 * Callers authorize the acting user (policies / permissions).
 */
final class AttendanceService
{
    /** How far into the future a manually entered time may be (clock differences). */
    private const FUTURE_TOLERANCE_MINUTES = 5;

    public function __construct(private readonly WorkCalendar $calendar) {}

    public function clockIn(EmployeeProfile $employee, User $actor): AttendanceRecord
    {
        $this->assertCanBeRecorded($employee);

        $date = $this->calendar->today();

        if ($this->onFullDayLeave($employee, $date)) {
            throw new DomainException('You are on approved leave today, so there is nothing to clock in.');
        }

        try {
            return DB::transaction(function () use ($employee, $actor, $date): AttendanceRecord {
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

                return AttendanceRecord::query()->create([
                    'employee_profile_id' => $employee->getKey(),
                    'work_date' => $date,
                    'check_in_at' => $now,
                    'status' => $this->calendar->isLate($now) ? 'late' : 'present',
                    'source' => AttendanceRecord::SOURCE_CLOCK,
                    'recorded_by' => $actor->getKey(),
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

        return DB::transaction(function () use ($employee): AttendanceRecord {
            $record = AttendanceRecord::query()
                ->where('employee_profile_id', $employee->getKey())
                ->where('work_date', $this->calendar->today())
                ->lockForUpdate()
                ->first();

            if ($record === null || $record->check_in_at === null) {
                throw new DomainException('You have not clocked in today.');
            }

            if ($record->check_out_at !== null) {
                throw new DomainException('You have already clocked out today.');
            }

            $record->forceFill(['check_out_at' => now()])->save();

            return $record;
        });
    }

    /**
     * Adds a record for someone else for a past or current working date.
     *
     * @param  array{work_date: string, status: string, check_in_at?: CarbonInterface|null, check_out_at?: CarbonInterface|null, note?: string|null, reason: string}  $data
     */
    public function record(EmployeeProfile $employee, array $data, User $actor): AttendanceRecord
    {
        $this->assertCanBeRecorded($employee);
        $this->assertNotOwn($employee, $actor);
        $this->assertValid($data, $data['work_date']);

        try {
            return DB::transaction(function () use ($employee, $data, $actor): AttendanceRecord {
                $record = AttendanceRecord::query()->create([
                    'employee_profile_id' => $employee->getKey(),
                    'work_date' => $data['work_date'],
                    'check_in_at' => $data['check_in_at'] ?? null,
                    'check_out_at' => $data['check_out_at'] ?? null,
                    'status' => $data['status'],
                    'source' => AttendanceRecord::SOURCE_MANUAL,
                    'note' => $this->clean($data['note'] ?? null),
                    'recorded_by' => $actor->getKey(),
                ]);

                $record->adjustments()->create([
                    'changed_by' => $actor->getKey(),
                    'action' => 'created',
                    'before' => null,
                    'after' => $this->snapshot($record),
                    'reason' => trim($data['reason']),
                ]);

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('There is already an attendance record for that person on that date. Edit it instead.');
        }
    }

    /**
     * Corrects an existing record. The employee and the date never change.
     *
     * @param  array{status: string, check_in_at?: CarbonInterface|null, check_out_at?: CarbonInterface|null, note?: string|null, reason: string}  $data
     */
    public function correct(AttendanceRecord $record, array $data, User $actor): AttendanceRecord
    {
        return DB::transaction(function () use ($record, $data, $actor): AttendanceRecord {
            $locked = AttendanceRecord::query()->lockForUpdate()->findOrFail($record->getKey());
            $employee = EmployeeProfile::withTrashed()->findOrFail($locked->employee_profile_id);

            $this->assertNotOwn($employee, $actor);
            $this->assertValid($data, $locked->work_date->toDateString());

            $before = $this->snapshot($locked);

            $locked->forceFill([
                'status' => $data['status'],
                'check_in_at' => $data['check_in_at'] ?? null,
                'check_out_at' => $data['check_out_at'] ?? null,
                'note' => $this->clean($data['note'] ?? null),
            ])->save();

            $locked->adjustments()->create([
                'changed_by' => $actor->getKey(),
                'action' => 'corrected',
                'before' => $before,
                'after' => $this->snapshot($locked),
                'reason' => trim($data['reason']),
            ]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertValid(array $data, string $workDate): void
    {
        if (! in_array($data['status'] ?? null, (array) config('hr.attendance.statuses'), true)) {
            throw new DomainException('That attendance status is not allowed.');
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

        foreach ([$in, $out] as $moment) {
            if ($moment !== null && $moment->gt($limit)) {
                throw new DomainException('Times cannot be in the future.');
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
        if ($employee->user_id !== null && (int) $employee->user_id === (int) $actor->getKey()) {
            throw new DomainException('You cannot add or change your own attendance this way. Clock in and out yourself, or ask your manager.');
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
    private function snapshot(AttendanceRecord $record): array
    {
        return [
            'status' => $record->status,
            'check_in_at' => $record->check_in_at?->toIso8601String(),
            'check_out_at' => $record->check_out_at?->toIso8601String(),
            'note' => $record->note,
        ];
    }

    private function clean(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
