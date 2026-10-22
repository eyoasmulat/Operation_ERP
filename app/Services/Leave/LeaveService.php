<?php

namespace App\Services\Leave;

use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Hr\WorkCalendar;
use App\Services\Notifications\OperationalNotifier;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Leave requests: submit, approve, reject, cancel, and early return. Every status
 * change writes a history row (leave_request_events) in the same transaction, and
 * reports to the central AuditTrail integration point.
 *
 * Balances are derived from committed requests (see LeaveBalanceService), so reject,
 * cancel, and early return restore unused days without a separate ledger.
 *
 * There is no shared Workflow Engine in the application yet. When it exists, its
 * approval stage should call approve()/reject() here instead of growing a second
 * approval system — the same pattern as attendance corrections.
 *
 * Callers authorize the acting user (LeaveRequestPolicy / permissions). The rules
 * that protect the data themselves are repeated here so no caller can skip them.
 */
final class LeaveService
{
    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly LeaveBalanceService $balances,
        private readonly AuditTrail $audit,
        private readonly OperationalNotifier $notifier,
    ) {}

    /**
     * @param  array{leave_type_id: int|string, start_date: string, end_date: string, is_half_day?: bool|null, reason?: string|null, attachment?: UploadedFile|null}  $data
     */
    public function submit(EmployeeProfile $employee, User $actor, array $data): LeaveRequest
    {
        if ($employee->trashed()) {
            throw new DomainException('This employee record is archived, so leave cannot be requested.');
        }

        $type = LeaveType::query()->find($data['leave_type_id']);

        if ($type === null || ! $type->is_active) {
            throw new DomainException('That leave type is not available.');
        }

        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->startOfDay();
        $half = (bool) ($data['is_half_day'] ?? false);
        $attachment = Arr::get($data, 'attachment');

        if ($end->lt($start)) {
            throw new DomainException('The end date cannot be before the start date.');
        }

        if ($start->diffInDays($end) + 1 > (int) config('hr.leave.max_request_days', 366)) {
            throw new DomainException('That period is too long for one request.');
        }

        if ($half) {
            if (! $type->allows_half_day) {
                throw new DomainException("{$type->name} cannot be taken as a half day.");
            }

            if (! $start->isSameDay($end)) {
                throw new DomainException('A half day must be a single date.');
            }
        }

        if ($type->requires_document && ! $attachment instanceof UploadedFile) {
            throw new DomainException("{$type->name} requires a supporting document.");
        }

        $earliest = Carbon::parse($this->calendar->today())->subDays((int) config('hr.leave.max_backdate_days', 7));

        if ($start->lt($earliest)) {
            throw new DomainException('That start date is too far in the past. Ask someone in HR for help with it.');
        }

        $days = $this->balances->daysFor($type, $start, $end, $half);

        if ($days <= 0) {
            throw new DomainException($type->countsWorkingDays()
                ? 'The chosen dates contain no working days.'
                : 'The chosen dates are not valid.');
        }

        $request = DB::transaction(function () use ($employee, $actor, $type, $start, $end, $half, $days, $data, $attachment): LeaveRequest {
            EmployeeProfile::withTrashed()->whereKey($employee->getKey())->lockForUpdate()->first();

            $overlaps = LeaveRequest::query()
                ->where('employee_profile_id', $employee->getKey())
                ->whereIn('status', LeaveRequest::COMMITTED)
                ->where('start_date', '<=', $end->toDateString())
                ->where('end_date', '>=', $start->toDateString())
                ->exists();

            if ($overlaps) {
                throw new DomainException('There is already a pending or approved leave request on some of those dates.');
            }

            $this->balances->assertSufficient($employee, $type, $start, $end, $half);

            $auto = ! $type->requires_approval;
            $status = $auto ? LeaveRequest::APPROVED : LeaveRequest::PENDING;
            $stored = $this->storeAttachment($attachment);

            $request = LeaveRequest::query()->create([
                'employee_profile_id' => $employee->getKey(),
                'leave_type_id' => $type->getKey(),
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'is_half_day' => $half,
                'days' => $days,
                'reason' => $this->clean(Arr::get($data, 'reason')),
                'attachment_path' => $stored['path'],
                'attachment_original_name' => $stored['name'],
                'status' => $status,
                'requested_by' => $actor->getKey(),
                'reviewed_at' => $auto ? now() : null,
            ]);

            $this->log($request, $actor, $auto ? 'auto_approved' : 'submitted', null, $status);
            $this->audit->record(
                $auto ? 'leave.auto_approved' : 'leave.submitted',
                $request,
                null,
                $this->summary($request),
                $request->reason,
                $actor,
            );

            return $request;
        });

        $this->notifier->leaveSubmitted($request);

        return $request;
    }

    public function approve(LeaveRequest $request, User $reviewer, ?string $comment = null): LeaveRequest
    {
        $decided = DB::transaction(function () use ($request, $reviewer, $comment): LeaveRequest {
            $locked = $this->lockPending($request);
            $employee = $this->employeeOf($locked);

            $this->assertNotOwn($employee, $reviewer, 'approve');

            if ($employee->trashed()) {
                throw new DomainException('This employee record is archived, so the request cannot be approved. It can still be rejected.');
            }

            $this->balances->assertSufficient($employee, $locked->type, $locked->start_date, $locked->end_date, $locked->is_half_day, $locked);

            $decided = $this->decide($locked, $reviewer, LeaveRequest::APPROVED, 'approved', $comment);
            $this->audit->record('leave.approved', $decided, ['status' => LeaveRequest::PENDING], $this->summary($decided), $this->clean($comment), $reviewer);

            return $decided;
        });

        $this->notifier->leaveDecided($decided, LeaveRequest::APPROVED);

        return $decided;
    }

    public function reject(LeaveRequest $request, User $reviewer, string $comment): LeaveRequest
    {
        if (trim($comment) === '') {
            throw new DomainException('Please give a reason for rejecting the request.');
        }

        $decided = DB::transaction(function () use ($request, $reviewer, $comment): LeaveRequest {
            $locked = $this->lockPending($request);

            $this->assertNotOwn($this->employeeOf($locked), $reviewer, 'reject');

            $decided = $this->decide($locked, $reviewer, LeaveRequest::REJECTED, 'rejected', $comment);
            $this->audit->record('leave.rejected', $decided, ['status' => LeaveRequest::PENDING], $this->summary($decided), trim($comment), $reviewer);

            return $decided;
        });

        $this->notifier->leaveDecided($decided, LeaveRequest::REJECTED);

        return $decided;
    }

    /**
     * Only the person who owns the request can cancel it: while pending, or while approved
     * leave has not started yet. Started approved leave uses recordReturn() instead.
     */
    public function cancel(LeaveRequest $request, User $actor, ?string $reason = null): LeaveRequest
    {
        return DB::transaction(function () use ($request, $actor, $reason): LeaveRequest {
            $locked = LeaveRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $employee = $this->employeeOf($locked);

            if ($employee->user_id === null || (int) $employee->user_id !== (int) $actor->getKey()) {
                throw new DomainException('Only the person the leave belongs to can cancel it.');
            }

            if (! in_array($locked->status, LeaveRequest::COMMITTED, true)) {
                throw new DomainException("This request is already {$locked->status}.");
            }

            if ($locked->status === LeaveRequest::APPROVED && $locked->start_date->toDateString() <= $this->calendar->today()) {
                throw new DomainException('Approved leave that has already started cannot be cancelled. Record an early return instead.');
            }

            $from = $locked->status;
            $before = $this->summary($locked);
            $locked->forceFill(['status' => LeaveRequest::CANCELLED])->save();
            $this->log($locked, $actor, 'cancelled', $from, LeaveRequest::CANCELLED, $this->clean($reason));
            $this->audit->record('leave.cancelled', $locked, $before, $this->summary($locked), $this->clean($reason), $actor);

            return $locked;
        });
    }

    /**
     * Shorten approved leave that has started (or already ended) to the last day actually
     * taken. Unused days drop out of the derived balance automatically.
     */
    public function recordReturn(LeaveRequest $request, User $actor, string $returnDate, ?string $note = null): LeaveRequest
    {
        return DB::transaction(function () use ($request, $actor, $returnDate, $note): LeaveRequest {
            $locked = LeaveRequest::query()->with('type')->lockForUpdate()->findOrFail($request->getKey());

            if ($locked->status !== LeaveRequest::APPROVED) {
                throw new DomainException('Only approved leave can record a return date.');
            }

            if ($locked->actual_return_date !== null) {
                throw new DomainException('A return date has already been recorded for this leave.');
            }

            if ($locked->is_half_day) {
                throw new DomainException('Half-day leave cannot be shortened. Cancel it before it starts, or leave it as recorded.');
            }

            if ($locked->start_date->toDateString() > $this->calendar->today()) {
                throw new DomainException('This leave has not started yet. Cancel it instead of recording a return.');
            }

            $returnedOn = Carbon::parse($returnDate)->startOfDay();

            if ($returnedOn->lt($locked->start_date) || $returnedOn->gt($locked->end_date)) {
                throw new DomainException('The return date must fall on or between the leave start and end dates.');
            }

            $type = $locked->type;
            $days = $this->balances->daysFor($type, $locked->start_date, $returnedOn, false);

            if ($days <= 0) {
                throw new DomainException('That return date would leave no countable leave days. Cancel the request instead if it never started.');
            }

            $before = $this->summary($locked);
            $from = $locked->status;

            $locked->forceFill([
                'end_date' => $returnedOn->toDateString(),
                'actual_return_date' => $returnedOn->toDateString(),
                'days' => $days,
            ])->save();

            $this->log($locked, $actor, 'returned', $from, LeaveRequest::APPROVED, $this->clean($note));
            $this->audit->record('leave.returned', $locked, $before, $this->summary($locked), $this->clean($note), $actor);

            return $locked;
        });
    }

    private function lockPending(LeaveRequest $request): LeaveRequest
    {
        $locked = LeaveRequest::query()->with('type')->lockForUpdate()->findOrFail($request->getKey());

        if (! $locked->isPending()) {
            throw new DomainException("This request is already {$locked->status}.");
        }

        return $locked;
    }

    private function employeeOf(LeaveRequest $request): EmployeeProfile
    {
        return EmployeeProfile::withTrashed()->findOrFail($request->employee_profile_id);
    }

    private function assertNotOwn(EmployeeProfile $employee, User $reviewer, string $verb): void
    {
        if ($employee->user_id !== null && (int) $employee->user_id === (int) $reviewer->getKey()) {
            throw new DomainException("You cannot {$verb} your own leave request.");
        }
    }

    private function decide(LeaveRequest $request, User $reviewer, string $status, string $action, ?string $comment): LeaveRequest
    {
        $from = $request->status;

        $request->forceFill([
            'status' => $status,
            'reviewed_by' => $reviewer->getKey(),
            'reviewed_at' => now(),
            'review_comment' => $this->clean($comment),
        ])->save();

        $this->log($request, $reviewer, $action, $from, $status, $this->clean($comment));

        return $request;
    }

    private function log(LeaveRequest $request, ?User $actor, string $action, ?string $from, string $to, ?string $comment = null): void
    {
        $request->events()->create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'comment' => $comment,
        ]);
    }

    /**
     * @return array{path: string|null, name: string|null}
     */
    private function storeAttachment(mixed $attachment): array
    {
        if (! $attachment instanceof UploadedFile) {
            return ['path' => null, 'name' => null];
        }

        $path = $attachment->store('leave-attachments', 'local');

        if ($path === false) {
            throw new DomainException('The supporting document could not be stored.');
        }

        return [
            'path' => $path,
            'name' => $attachment->getClientOriginalName(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(LeaveRequest $request): array
    {
        return [
            'status' => $request->status,
            'leave_type_id' => $request->leave_type_id,
            'employee_profile_id' => $request->employee_profile_id,
            'start_date' => $request->start_date?->toDateString(),
            'end_date' => $request->end_date?->toDateString(),
            'actual_return_date' => $request->actual_return_date?->toDateString(),
            'days' => $request->days,
            'is_half_day' => $request->is_half_day,
            'has_attachment' => $request->hasAttachment(),
        ];
    }

    private function clean(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
