<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Hr\WorkCalendar;

/**
 * Leave access follows the EMPLOYEE record the request belongs to, through the
 * same permission resolver as everything else (data scopes, grants, denials,
 * cross-department rules).
 */
class LeaveRequestPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('leave.view');
    }

    public function view(User $actor, LeaveRequest $request): bool
    {
        return $actor->can('leave.view', $request->employee);
    }

    /** Decide a pending request: inside your reach, never your own. */
    public function approve(User $actor, LeaveRequest $request): bool
    {
        return $request->isPending()
            && ! $this->isOwn($actor, $request)
            && $actor->can('leave.approve', $request->employee);
    }

    /**
     * Only the person the leave belongs to, while pending or approved-but-not-started.
     * Started approved leave uses recordReturn instead.
     */
    public function cancel(User $actor, LeaveRequest $request): bool
    {
        if (! $this->isOwn($actor, $request) || ! $actor->can('leave.request')) {
            return false;
        }

        if ($request->status === LeaveRequest::PENDING) {
            return true;
        }

        if ($request->status === LeaveRequest::APPROVED) {
            return $request->start_date->toDateString() > app(WorkCalendar::class)->today();
        }

        return false;
    }

    /**
     * Record an early return for approved leave that has already started.
     * The owner may do it; so may anyone who can approve that employee's leave.
     */
    public function recordReturn(User $actor, LeaveRequest $request): bool
    {
        if ($request->status !== LeaveRequest::APPROVED || $request->actual_return_date !== null || $request->is_half_day) {
            return false;
        }

        if ($request->start_date->toDateString() > app(WorkCalendar::class)->today()) {
            return false;
        }

        return ($this->isOwn($actor, $request) && $actor->can('leave.request'))
            || $actor->can('leave.approve', $request->employee);
    }

    private function isOwn(User $actor, LeaveRequest $request): bool
    {
        $owner = $request->employee?->user_id;

        return $owner !== null && (int) $owner === (int) $actor->getKey();
    }
}
