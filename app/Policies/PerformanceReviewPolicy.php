<?php

namespace App\Policies;

use App\Models\PerformanceReview;
use App\Models\User;

/**
 * Who may do what with a review. Employee, reviewer and approver are always different people:
 * nobody reviews or approves their own review, and the person who submitted the manager assessment cannot approve it.
 */
class PerformanceReviewPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('performance.view')
            || $actor->employeeProfile()->exists()
            || PerformanceReview::query()->where(fn ($q) => $q->where('reviewer_id', $actor->getKey())->orWhere('approver_id', $actor->getKey()))->exists();
    }

    public function view(User $actor, PerformanceReview $review): bool
    {
        if ($this->isOwn($actor, $review)) {
            return in_array($review->status, PerformanceReview::EMPLOYEE_VISIBLE, true);
        }

        return $this->isAssigned($actor, $review) || $actor->can('performance.view', $review->employee);
    }

    public function create(User $actor): bool
    {
        return $actor->can('performance.create');
    }

    /** Starting a draft review. */
    public function start(User $actor, PerformanceReview $review): bool
    {
        return $review->status === PerformanceReview::DRAFT && $this->canManage($actor, $review);
    }

    /** Editing the manager assessment, evidence and goals of the review while the manager stage is open. */
    public function update(User $actor, PerformanceReview $review): bool
    {
        return in_array($review->status, [PerformanceReview::DRAFT, PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED], true)
            && $this->canManage($actor, $review);
    }

    /** The employee's own self-assessment. */
    public function assessSelf(User $actor, PerformanceReview $review): bool
    {
        return $this->isOwn($actor, $review) && $review->status === PerformanceReview::SELF_ASSESSMENT;
    }

    public function submitManager(User $actor, PerformanceReview $review): bool
    {
        return in_array($review->status, [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED], true) && $this->canManage($actor, $review);
    }

    public function approve(User $actor, PerformanceReview $review): bool
    {
        return $review->status === PerformanceReview::PENDING_APPROVAL && $this->canDecide($actor, $review);
    }

    public function release(User $actor, PerformanceReview $review): bool
    {
        return $review->status === PerformanceReview::APPROVED && ! $this->isOwn($actor, $review) && $actor->can('performance.approve', $review->employee);
    }

    public function amend(User $actor, PerformanceReview $review): bool
    {
        return $review->status === PerformanceReview::RELEASED && ! $this->isOwn($actor, $review) && $actor->can('performance.approve', $review->employee);
    }

    public function acknowledge(User $actor, PerformanceReview $review): bool
    {
        return $this->isOwn($actor, $review) && $review->status === PerformanceReview::RELEASED;
    }

    public function cancel(User $actor, PerformanceReview $review): bool
    {
        return $review->isOpen() && $this->canManage($actor, $review);
    }

    public function reassign(User $actor, PerformanceReview $review): bool
    {
        return $review->isOpen() && ! $this->isOwn($actor, $review) && ($actor->can('performance.update', $review->employee) || $actor->can('performance.approve', $review->employee));
    }

    /** Goals, evidence and feedback requests are managed by the reviewing side while the review is open. */
    public function manageGoals(User $actor, PerformanceReview $review): bool
    {
        return $this->canManage($actor, $review);
    }

    public function manageEvidence(User $actor, PerformanceReview $review): bool
    {
        return $review->isOpen() && $this->canManage($actor, $review);
    }

    /** Whether the viewer sees the manager's content (ratings, summary, considerations, evidence notes). */
    public function seeManagerContent(User $actor, PerformanceReview $review): bool
    {
        return ! $this->isOwn($actor, $review) || $review->status === PerformanceReview::RELEASED;
    }

    public function isOwn(User $actor, PerformanceReview $review): bool
    {
        $owner = $review->employee?->user_id;

        return $owner !== null && (int) $owner === (int) $actor->getKey();
    }

    private function isAssigned(User $actor, PerformanceReview $review): bool
    {
        return (int) $review->reviewer_id === (int) $actor->getKey() || (int) $review->approver_id === (int) $actor->getKey();
    }

    /** The assigned reviewer, or anyone holding performance.update for this employee; never the employee. */
    private function canManage(User $actor, PerformanceReview $review): bool
    {
        if ($this->isOwn($actor, $review)) {
            return false;
        }

        return (int) $review->reviewer_id === (int) $actor->getKey() || $actor->can('performance.update', $review->employee);
    }

    private function canDecide(User $actor, PerformanceReview $review): bool
    {
        if ($this->isOwn($actor, $review) || ! $actor->can('performance.approve', $review->employee)) {
            return false;
        }

        if ($review->manager_submitted_by !== null && (int) $review->manager_submitted_by === (int) $actor->getKey()) {
            return false;
        }

        return $review->approver_id === null || (int) $review->approver_id === (int) $actor->getKey();
    }
}
