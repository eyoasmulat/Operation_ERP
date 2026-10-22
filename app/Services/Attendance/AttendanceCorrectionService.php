<?php

namespace App\Services\Attendance;

use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Notifications\OperationalNotifier;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Requests to correct an attendance record, and the decision on them.
 *
 * The record is not touched when a request is made. Approval applies the change through
 * AttendanceService::applyCorrection(), the same controlled path a manager's direct correction uses, so
 * the original evidence stays in the history. Nobody decides their own request, and nobody decides a
 * request about their own attendance.
 *
 * There is no shared Workflow Engine in the application yet. When it exists, its approval stage calls
 * approve()/reject() here instead of this service growing a second approval system.
 *
 * Callers authorize the acting user (policies / permissions).
 */
final class AttendanceCorrectionService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AuditTrail $audit,
        private readonly OperationalNotifier $notifier,
    ) {}

    /**
     * @param  array{status: string, check_in_at?: CarbonInterface|null, check_out_at?: CarbonInterface|null, open_break_ended_at?: CarbonInterface|null, note?: string|null}  $proposed
     */
    public function request(AttendanceRecord $record, array $proposed, string $reason, User $actor): AttendanceCorrectionRequest
    {
        try {
            $request = DB::transaction(function () use ($record, $proposed, $reason, $actor): AttendanceCorrectionRequest {
                $locked = AttendanceRecord::query()->lockForUpdate()->findOrFail($record->getKey());
                $employee = EmployeeProfile::withTrashed()->findOrFail($locked->employee_profile_id);

                if ($employee->user_id === null || (int) $employee->user_id !== (int) $actor->getKey()) {
                    throw new DomainException('You can only ask for a correction to your own attendance.');
                }

                if ($employee->trashed()) {
                    throw new DomainException('This employee record is archived.');
                }

                $this->attendance->validateEntry([...$proposed, 'reason' => $reason], $locked->work_date->toDateString());

                if ($locked->correctionRequests()->where('status', AttendanceCorrectionRequest::PENDING)->exists()) {
                    throw new DomainException('There is already a correction request waiting for review on this record.');
                }

                $request = $locked->correctionRequests()->create([
                    'requested_by' => $actor->getKey(),
                    'proposed' => $this->storable($proposed),
                    'reason' => trim($reason),
                    'status' => AttendanceCorrectionRequest::PENDING,
                ]);

                $this->audit->record('attendance.correction_requested', $request, null, $request->proposed, trim($reason), $actor);

                return $request;
            });

            $employee = EmployeeProfile::withTrashed()->find($record->employee_profile_id);

            if ($employee !== null) {
                $this->notifier->attendanceCorrectionRequested($request, $employee);
            }

            return $request;
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('There is already a correction request waiting for review on this record.');
        }
    }

    public function approve(AttendanceCorrectionRequest $request, User $reviewer, ?string $note = null): AttendanceCorrectionRequest
    {
        return DB::transaction(function () use ($request, $reviewer, $note): AttendanceCorrectionRequest {
            $locked = $this->lockPending($request, $reviewer);
            $record = AttendanceRecord::query()->findOrFail($locked->attendance_record_id);

            $adjustment = $this->attendance->applyCorrection($record, [
                ...$this->usable($locked->proposed),
                'reason' => "Correction request #{$locked->getKey()} approved. Requested because: {$locked->reason}",
            ], $reviewer);

            $locked->forceFill([
                'status' => AttendanceCorrectionRequest::APPROVED,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'review_note' => $this->clean($note),
                'applied_at' => now(),
                'attendance_adjustment_id' => $adjustment->getKey(),
            ])->save();

            $this->audit->record('attendance.correction_approved', $locked, ['status' => AttendanceCorrectionRequest::PENDING], ['status' => AttendanceCorrectionRequest::APPROVED], $this->clean($note), $reviewer);

            return $locked;
        });
    }

    public function reject(AttendanceCorrectionRequest $request, User $reviewer, string $note): AttendanceCorrectionRequest
    {
        if (trim($note) === '') {
            throw new DomainException('Please say why the request is rejected.');
        }

        return DB::transaction(function () use ($request, $reviewer, $note): AttendanceCorrectionRequest {
            $locked = $this->lockPending($request, $reviewer);

            $locked->forceFill([
                'status' => AttendanceCorrectionRequest::REJECTED,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'review_note' => trim($note),
            ])->save();

            $this->audit->record('attendance.correction_rejected', $locked, ['status' => AttendanceCorrectionRequest::PENDING], ['status' => AttendanceCorrectionRequest::REJECTED], trim($note), $reviewer);

            return $locked;
        });
    }

    /** The requester withdraws their own request. */
    public function cancel(AttendanceCorrectionRequest $request, User $actor): AttendanceCorrectionRequest
    {
        return DB::transaction(function () use ($request, $actor): AttendanceCorrectionRequest {
            $locked = AttendanceCorrectionRequest::query()->lockForUpdate()->findOrFail($request->getKey());

            if (! $locked->isPending()) {
                throw new DomainException('This request has already been decided.');
            }

            if ((int) $locked->requested_by !== (int) $actor->getKey()) {
                throw new DomainException('Only the person who asked can withdraw a request.');
            }

            $locked->forceFill(['status' => AttendanceCorrectionRequest::CANCELLED])->save();

            $this->audit->record('attendance.correction_cancelled', $locked, ['status' => AttendanceCorrectionRequest::PENDING], ['status' => AttendanceCorrectionRequest::CANCELLED], null, $actor);

            return $locked;
        });
    }

    private function lockPending(AttendanceCorrectionRequest $request, User $reviewer): AttendanceCorrectionRequest
    {
        $locked = AttendanceCorrectionRequest::query()->lockForUpdate()->findOrFail($request->getKey());

        if (! $locked->isPending()) {
            throw new DomainException('This request has already been decided.');
        }

        if ((int) $locked->requested_by === (int) $reviewer->getKey()) {
            throw new DomainException('You cannot decide your own request.');
        }

        $employee = EmployeeProfile::withTrashed()->findOrFail(
            AttendanceRecord::query()->whereKey($locked->attendance_record_id)->value('employee_profile_id'),
        );

        if ($employee->user_id !== null && (int) $employee->user_id === (int) $reviewer->getKey()) {
            throw new DomainException('You cannot decide a request about your own attendance.');
        }

        return $locked;
    }

    /**
     * Times are stored as ISO-8601 text so the request keeps exactly what was asked for.
     *
     * @param  array<string, mixed>  $proposed
     * @return array<string, mixed>
     */
    private function storable(array $proposed): array
    {
        return [
            'status' => $proposed['status'],
            'check_in_at' => ($proposed['check_in_at'] ?? null)?->toIso8601String(),
            'check_out_at' => ($proposed['check_out_at'] ?? null)?->toIso8601String(),
            'open_break_ended_at' => ($proposed['open_break_ended_at'] ?? null)?->toIso8601String(),
            'note' => $this->clean($proposed['note'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    private function usable(array $stored): array
    {
        $moment = fn (?string $value): ?CarbonInterface => $value === null ? null : Carbon::parse($value)->setTimezone((string) config('app.timezone'));

        return [
            'status' => $stored['status'],
            'check_in_at' => $moment($stored['check_in_at'] ?? null),
            'check_out_at' => $moment($stored['check_out_at'] ?? null),
            'open_break_ended_at' => $moment($stored['open_break_ended_at'] ?? null),
            'note' => $stored['note'] ?? null,
        ];
    }

    private function clean(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
