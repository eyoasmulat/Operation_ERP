<?php

namespace App\Policies;

use App\Models\EmployeeProfile;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceFeedbackRequest;
use App\Models\User;
use App\Services\Performance\FeedbackService;

class PerformanceFeedbackPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('performance.view') || $actor->can('performance.feedback') || $actor->employeeProfile()->exists();
    }

    /** Giving feedback needs the feedback permission and never targets yourself. */
    public function giveTo(User $actor, EmployeeProfile $employee): bool
    {
        return $actor->can('performance.feedback') && (int) $employee->user_id !== (int) $actor->getKey();
    }

    public function respond(User $actor, PerformanceFeedbackRequest $request): bool
    {
        return (int) $request->requested_from_user_id === (int) $actor->getKey() && $request->status === PerformanceFeedbackRequest::PENDING;
    }

    public function view(User $actor, PerformanceFeedback $feedback): bool
    {
        return app(FeedbackService::class)->visibleTo(PerformanceFeedback::query()->whereKey($feedback->getKey()), $actor)->exists();
    }
}
