<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;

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

    /** Only the person the leave belongs to, while it is pending or approved. */
    public function cancel(User $actor, LeaveRequest $request): bool
    {
        return $this->isOwn($actor, $request)
            && in_array($request->status, LeaveRequest::COMMITTED, true)
            && $actor->can('leave.request');
    }

    private function isOwn(User $actor, LeaveRequest $request): bool
    {
        $owner = $request->employee?->user_id;

        return $owner !== null && (int) $owner === (int) $actor->getKey();
    }
}
