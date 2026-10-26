<?php

namespace App\Services\Performance;

use App\Models\EmployeeProfile;
use App\Models\PerformanceCycle;
use App\Models\PerformanceDevelopmentItem;
use App\Models\PerformanceFeedbackRequest;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;

/**
 * Performance notifications. They only say that something needs attention: no ratings, comments or
 * feedback text ever appear in a notification.
 */
final class PerformanceNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function cycleOpened(PerformanceCycle $cycle, PerformanceReview $review): void
    {
        $this->send('performance.cycle_opened', [$review->employee?->user, $review->reviewer], 'Performance review cycle opened',
            "The cycle “{$cycle->name}” is open. Your review is ready.", $review, "cycle-opened:{$review->id}");
    }

    public function selfAssessmentDue(PerformanceReview $review, string $when): void
    {
        $this->send('performance.self_assessment_due', [$review->employee?->user], 'Self-assessment '.$when,
            "Your self-assessment for “{$review->title}” is {$when}.", $review, "self-due:{$review->id}:{$when}:".now()->toDateString());
    }

    public function managerAssessmentDue(PerformanceReview $review, string $when): void
    {
        $this->send('performance.manager_assessment_due', [$review->reviewer], 'Manager assessment '.$when,
            "A manager assessment for “{$review->title}” is {$when}.", $review, "manager-due:{$review->id}:{$when}:".now()->toDateString());
    }

    /** @param  list<User>  $approvers */
    public function approvalRequested(PerformanceReview $review, array $approvers): void
    {
        $this->send('performance.approval_requested', $approvers, 'Performance review awaiting approval',
            "A review (“{$review->title}”) is waiting for your approval.", $review, "approval:{$review->id}:{$review->manager_submitted_at?->timestamp}");
    }

    public function approvalOverdue(PerformanceReview $review): void
    {
        $this->send('performance.approval_requested', $review->approver === null ? [] : [$review->approver], 'Performance approval overdue',
            "The approval of “{$review->title}” is overdue.", $review, "approval-overdue:{$review->id}:".now()->toDateString());
    }

    public function reviewReturned(PerformanceReview $review): void
    {
        $this->send('performance.review_returned', [$review->reviewer], 'Performance review returned',
            "“{$review->title}” was returned to you for changes.", $review, "returned:{$review->id}:".now()->timestamp);
    }

    public function reviewReleased(PerformanceReview $review): void
    {
        $this->send('performance.review_released', [$review->employee?->user], 'Your performance review is available',
            "“{$review->title}” has been released to you.", $review, "released:{$review->id}");
    }

    public function feedbackRequested(PerformanceFeedbackRequest $request): void
    {
        $this->send('performance.feedback_requested', [$request->requestedFrom], 'Feedback requested',
            'You were asked to give feedback about a colleague.', $request->review, "feedback-request:{$request->id}");
    }

    /** @param  list<User|null>  $recipients */
    public function goalProposed(PerformanceGoal $goal, array $recipients): void
    {
        $this->send('performance.goal_proposed', $recipients, 'Goal proposed for agreement',
            "The goal “{$goal->title}” is waiting for your agreement.", null, "goal-proposed:{$goal->id}:".now()->timestamp, '/performance/goals');
    }

    public function developmentDue(PerformanceDevelopmentItem $item, ?EmployeeProfile $employee): void
    {
        $this->send('performance.development_due', [$employee?->user], 'Development action due',
            "A development action (“{$item->area}”) is due.", null, "development-due:{$item->id}:".now()->toDateString(), '/performance/development');
    }

    /** @param  array<int, User|null>  $users */
    private function send(string $event, array $users, string $title, string $body, ?PerformanceReview $review, string $dedupe, ?string $url = null): void
    {
        $this->dispatcher->send(
            $event,
            array_values(array_filter($users)),
            $title,
            $body,
            $url ?? ($review === null ? '/performance' : "/performance/{$review->id}"),
            [],
            $review?->getMorphClass(),
            $review?->getKey(),
            $dedupe,
        );
    }
}
