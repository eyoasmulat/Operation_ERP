<?php

namespace App\Services\Performance;

use App\Models\PerformanceRating;
use App\Models\PerformanceReview;
use App\Models\PerformanceReviewStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that moves a review between states. One transition map, one guard per move, and every
 * move writes the status history, a snapshot and an audit entry. Narrative text (reasons, comments) goes to the
 * encrypted history and snapshots, never to the audit trail.
 */
final class ReviewWorkflow
{
    /** @var array<string, list<string>> */
    public const TRANSITIONS = [
        PerformanceReview::DRAFT => [PerformanceReview::SELF_ASSESSMENT, PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::CANCELLED],
        PerformanceReview::SELF_ASSESSMENT => [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::CANCELLED],
        PerformanceReview::MANAGER_ASSESSMENT => [PerformanceReview::PENDING_APPROVAL, PerformanceReview::CANCELLED],
        PerformanceReview::PENDING_APPROVAL => [PerformanceReview::APPROVED, PerformanceReview::RETURNED, PerformanceReview::CANCELLED],
        PerformanceReview::RETURNED => [PerformanceReview::PENDING_APPROVAL, PerformanceReview::CANCELLED],
        PerformanceReview::APPROVED => [PerformanceReview::RELEASED],
        PerformanceReview::RELEASED => [],
        PerformanceReview::CANCELLED => [],
    ];

    public function __construct(
        private readonly ReviewAssessmentService $assessments,
        private readonly ReviewSnapshotter $snapshots,
        private readonly ApproverResolver $approvers,
        private readonly PerformanceNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    public static function canMove(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** Draft -> self-assessment (when the cycle asks for one) or straight to the manager stage. */
    public function start(PerformanceReview $review, User $actor): PerformanceReview
    {
        $this->assertNotEmployee($review, $actor);

        $needsSelf = (bool) ($review->cycle?->requires_self_assessment ?? false);
        $to = $needsSelf ? PerformanceReview::SELF_ASSESSMENT : PerformanceReview::MANAGER_ASSESSMENT;

        return $this->move($review, $to, $actor, 'started', null, function (PerformanceReview $r) use ($actor): void {
            $r->reviewer_id ??= $actor->getKey();
        });
    }

    public function submitSelf(PerformanceReview $review, User $actor): PerformanceReview
    {
        $this->assertIsEmployee($review, $actor);
        $this->assessments->assertReadyForSelfSubmission($review);

        return $this->move($review, PerformanceReview::MANAGER_ASSESSMENT, $actor, 'self_submitted', null, function (PerformanceReview $r): void {
            $r->self_submitted_at = now();
        }, snapshot: 'self_submitted');
    }

    public function submitManager(PerformanceReview $review, User $actor): PerformanceReview
    {
        $this->assertNotEmployee($review, $actor);
        $this->assessments->assertReadyForManagerSubmission($review);

        // Resolve the approver as if this actor were the reviewer, so the three-people rule holds from the start.
        $review->manager_submitted_by = $actor->getKey();
        $approver = $this->approvers->resolve($review);

        $review = $this->move($review, PerformanceReview::PENDING_APPROVAL, $actor, 'manager_submitted', null, function (PerformanceReview $r) use ($actor, $approver): void {
            $r->reviewer_id ??= $actor->getKey();
            $r->manager_submitted_at = now();
            $r->manager_submitted_by = $actor->getKey();
            $r->approver_id = $approver->getKey();
            $r->return_reason = null;
        }, snapshot: 'manager_submitted');

        $this->notifier->approvalRequested($review, [$approver]);

        return $review;
    }

    public function approve(PerformanceReview $review, User $actor): PerformanceReview
    {
        $this->assertApprover($review, $actor);

        return $this->move($review, PerformanceReview::APPROVED, $actor, 'approved', null, function (PerformanceReview $r) use ($actor): void {
            $r->approved_at = now();
            $r->approved_by = $actor->getKey();
            $r->approver_id = $actor->getKey();
        }, snapshot: 'approved');
    }

    public function returnToManager(PerformanceReview $review, User $actor, string $reason): PerformanceReview
    {
        $this->assertApprover($review, $actor);

        if (mb_strlen(trim($reason)) < 5) {
            throw ValidationException::withMessages(['reason' => 'Give the reason for returning the review.']);
        }

        $review = $this->move($review, PerformanceReview::RETURNED, $actor, 'returned', trim($reason), function (PerformanceReview $r) use ($reason): void {
            $r->return_reason = trim($reason);
        }, snapshot: 'returned');

        $this->notifier->reviewReturned($review);

        return $review;
    }

    /** Release makes the review visible to the employee. A separate step from approval, by the approver or someone with the approve permission. */
    public function release(PerformanceReview $review, User $actor): PerformanceReview
    {
        $this->assertNotEmployee($review, $actor);

        $review = $this->move($review, PerformanceReview::RELEASED, $actor, 'released', null, function (PerformanceReview $r) use ($actor): void {
            $r->released_at = now();
            $r->released_by = $actor->getKey();
            $r->completed_at = now();
            $r->completed_by = $actor->getKey();
        }, snapshot: 'released');

        $this->notifier->reviewReleased($review);

        return $review;
    }

    public function cancel(PerformanceReview $review, User $actor, string $reason): PerformanceReview
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw ValidationException::withMessages(['reason' => 'Give the reason for cancelling the review.']);
        }

        return $this->move($review, PerformanceReview::CANCELLED, $actor, 'cancelled', trim($reason), function (PerformanceReview $r): void {
            $r->cancelled_at = now();
        });
    }

    /**
     * Corrects a RELEASED review. The released snapshot is kept; a new "amended" snapshot is added, a reason is required.
     *
     * @param  array<int|string, array{rating?: mixed, comment?: mixed}>  $ratings
     */
    public function amend(PerformanceReview $review, User $actor, string $reason, ?int $overallRating, ?string $summary, array $ratings = []): PerformanceReview
    {
        $this->assertNotEmployee($review, $actor);

        if ($review->status !== PerformanceReview::RELEASED) {
            throw new DomainException('Only a released review can be amended.');
        }

        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages(['reason' => 'Explain why the released review is being amended.']);
        }

        if ($overallRating !== null && ($overallRating < 1 || $overallRating > 5)) {
            throw ValidationException::withMessages(['overall_rating' => 'The overall rating must be between 1 and 5.']);
        }

        return DB::transaction(function () use ($review, $actor, $reason, $overallRating, $summary, $ratings): PerformanceReview {
            foreach ($ratings as $criterionId => $row) {
                if (($row['rating'] ?? null) === null || $row['rating'] === '') {
                    continue;
                }

                if (! is_numeric($row['rating']) || (int) $row['rating'] < 1 || (int) $row['rating'] > 5) {
                    throw ValidationException::withMessages(['ratings' => 'Ratings must be between 1 and 5.']);
                }

                PerformanceRating::query()->where(['performance_review_id' => $review->getKey(), 'performance_criterion_id' => (int) $criterionId, 'kind' => PerformanceRating::MANAGER])
                    ->get()->each(fn (PerformanceRating $rating) => $rating->update(['rating' => (int) $row['rating'], 'comment' => blank($row['comment'] ?? null) ? $rating->comment : (string) $row['comment']]));
            }

            $review->forceFill([
                'overall_rating' => $overallRating ?? $review->overall_rating,
                'manager_summary' => $summary === null || $summary === '' ? $review->manager_summary : $summary,
            ])->save();

            $this->history($review, PerformanceReview::RELEASED, PerformanceReview::RELEASED, trim($reason), $actor);
            $this->snapshots->take($review, 'amended', $actor);
            $this->audit->record('performance_review.amended', $review, null, ['status' => $review->status], null, $actor);

            return $review->refresh();
        });
    }

    /** The employee confirms they have read the released review. Never blocks anything. */
    public function acknowledge(PerformanceReview $review, User $actor, ?string $comment): PerformanceReview
    {
        $this->assertIsEmployee($review, $actor);

        if ($review->status !== PerformanceReview::RELEASED) {
            throw new DomainException('Only a released review can be acknowledged.');
        }

        $review->forceFill([
            'acknowledged_at' => $review->acknowledged_at ?? now(),
            'acknowledgement_comment' => blank($comment) ? $review->acknowledgement_comment : $comment,
        ])->save();

        $this->audit->record('performance_review.acknowledged', $review, null, null, null, $actor);

        return $review;
    }

    /** Employee, reviewer and approver stay three different people. */
    public function reassign(PerformanceReview $review, User $actor, ?int $reviewerId, ?int $approverId): PerformanceReview
    {
        if (! $review->isOpen()) {
            throw new DomainException('Reviewer and approver can only be changed while the review is open.');
        }

        $employeeUserId = (int) ($review->employee?->user_id ?? 0);
        $reviewerId ??= $review->reviewer_id;
        $approverId ??= $review->approver_id;

        foreach (['reviewer' => $reviewerId, 'approver' => $approverId] as $role => $id) {
            if ($id !== null && (int) $id === $employeeUserId) {
                throw ValidationException::withMessages([$role => 'The employee cannot be their own '.$role.'.']);
            }
        }

        if ($reviewerId !== null && $approverId !== null && (int) $reviewerId === (int) $approverId) {
            throw ValidationException::withMessages(['approver' => 'The reviewer and the approver must be different people.']);
        }

        if ($approverId !== null) {
            $approver = User::query()->findOrFail($approverId);

            if (! $this->approvers->isValid($approver, $review, (int) $reviewerId)) {
                throw ValidationException::withMessages(['approver' => 'This person cannot approve the review (they need the approve permission and must not be the employee or reviewer).']);
            }
        }

        $review->forceFill(['reviewer_id' => $reviewerId, 'approver_id' => $approverId])->save();
        $this->audit->record('performance_review.reassigned', $review, null, ['reviewer_id' => $reviewerId, 'approver_id' => $approverId], null, $actor);

        return $review;
    }

    /**
     * @param  callable(PerformanceReview): void  $apply
     */
    private function move(PerformanceReview $review, string $to, User $actor, string $event, ?string $reason, callable $apply, ?string $snapshot = null): PerformanceReview
    {
        $from = $review->status;

        if (! self::canMove($from, $to)) {
            throw new DomainException("A review cannot move from {$from} to {$to}.");
        }

        return DB::transaction(function () use ($review, $from, $to, $actor, $event, $reason, $apply, $snapshot): PerformanceReview {
            // Re-read under lock: two people acting at once must not both succeed.
            $fresh = PerformanceReview::query()->whereKey($review->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->status !== $from) {
                throw new DomainException('This review was changed by someone else. Reload and try again.');
            }

            $fresh->fill($review->getDirty());
            $apply($fresh);
            $fresh->status = $to;
            $fresh->save();

            $this->history($fresh, $from, $to, $reason, $actor);

            if ($snapshot !== null) {
                $this->snapshots->take($fresh, $snapshot, $actor);
            }

            $this->audit->record("performance_review.{$event}", $fresh, ['status' => $from], ['status' => $to], null, $actor);

            return $fresh;
        });
    }

    private function history(PerformanceReview $review, ?string $from, string $to, ?string $reason, User $actor): void
    {
        PerformanceReviewStatusHistory::query()->create([
            'performance_review_id' => $review->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'changed_by' => $actor->getKey(),
        ]);
    }

    private function assertIsEmployee(PerformanceReview $review, User $actor): void
    {
        if ((int) ($review->employee?->user_id ?? 0) !== (int) $actor->getKey()) {
            throw new DomainException('Only the employee can do this.');
        }
    }

    private function assertNotEmployee(PerformanceReview $review, User $actor): void
    {
        if ((int) ($review->employee?->user_id ?? 0) === (int) $actor->getKey()) {
            throw new DomainException('Nobody can act on their own review as a reviewer or approver.');
        }
    }

    /** The approver is neither the employee nor the person who submitted the manager assessment. */
    private function assertApprover(PerformanceReview $review, User $actor): void
    {
        $this->assertNotEmployee($review, $actor);

        if ($review->manager_submitted_by !== null && (int) $review->manager_submitted_by === (int) $actor->getKey()) {
            throw new DomainException('The reviewer cannot approve their own assessment. A different person must approve it.');
        }

        if ($review->approver_id !== null && (int) $review->approver_id !== (int) $actor->getKey()) {
            throw new DomainException('This review is assigned to another approver.');
        }
    }
}
