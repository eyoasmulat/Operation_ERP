<?php

namespace App\Services\Performance;

use App\Models\EmployeeProfile;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceFeedbackRequest;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Support\PerformanceSettings;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** Feedback never carries a rating. Visibility and giver anonymity are decided here, in one place. */
final class FeedbackService
{
    public function __construct(private readonly PerformanceNotifier $notifier) {}

    /** @param  array{kind: string, visibility: string, body: string, performance_review_id?: int|null, performance_goal_id?: int|null}  $data */
    public function give(EmployeeProfile $employee, array $data, User $giver): PerformanceFeedback
    {
        if ((int) $employee->user_id === (int) $giver->getKey()) {
            throw new DomainException('You cannot give feedback to yourself.');
        }

        if (! in_array($data['kind'], ['praise', 'constructive'], true)) {
            throw ValidationException::withMessages(['kind' => 'Choose praise or constructive feedback.']);
        }

        return PerformanceFeedback::query()->create([...$data, 'employee_profile_id' => $employee->getKey(), 'giver_user_id' => $giver->getKey()]);
    }

    /** The reviewer invites colleagues to comment on the employee for this review. @param  list<int>  $userIds */
    public function request(PerformanceReview $review, array $userIds, ?string $dueDate, User $actor): int
    {
        $employeeUserId = (int) ($review->employee?->user_id ?? 0);
        $created = 0;

        foreach (array_unique($userIds) as $userId) {
            if ((int) $userId === $employeeUserId) {
                throw ValidationException::withMessages(['user_ids' => 'The employee cannot be asked for feedback about themselves.']);
            }

            $request = PerformanceFeedbackRequest::query()->firstOrCreate(
                ['performance_review_id' => $review->getKey(), 'requested_from_user_id' => $userId],
                ['employee_profile_id' => $review->employee_profile_id, 'requested_by' => $actor->getKey(), 'due_date' => $dueDate, 'status' => PerformanceFeedbackRequest::PENDING],
            );

            if ($request->wasRecentlyCreated) {
                $created++;
                $this->notifier->feedbackRequested($request->load('requestedFrom', 'review'));
            }
        }

        return $created;
    }

    public function respond(PerformanceFeedbackRequest $request, string $body, User $giver): PerformanceFeedback
    {
        if ((int) $request->requested_from_user_id !== (int) $giver->getKey()) {
            throw new DomainException('This request was addressed to someone else.');
        }

        if ($request->status !== PerformanceFeedbackRequest::PENDING) {
            throw new DomainException('This request was already answered.');
        }

        $feedback = PerformanceFeedback::query()->create([
            'employee_profile_id' => $request->employee_profile_id,
            'giver_user_id' => $giver->getKey(),
            'performance_review_id' => $request->performance_review_id,
            'performance_feedback_request_id' => $request->getKey(),
            'kind' => 'requested',
            'visibility' => PerformanceFeedback::SHARED,
            'body' => $body,
        ]);

        $request->forceFill(['status' => PerformanceFeedbackRequest::ANSWERED, 'answered_at' => now()])->save();

        return $feedback;
    }

    public function decline(PerformanceFeedbackRequest $request, User $actor): void
    {
        if ((int) $request->requested_from_user_id !== (int) $actor->getKey() || $request->status !== PerformanceFeedbackRequest::PENDING) {
            throw new DomainException('This request cannot be declined.');
        }

        $request->forceFill(['status' => PerformanceFeedbackRequest::DECLINED, 'answered_at' => now()])->save();
    }

    /**
     * Feedback the viewer may read:
     *  - the recipient: shared feedback (and requested feedback once the linked review is released);
     *  - the giver: their own;
     *  - the recipient's reviewer/manager side (performance.view in reach): everything except other people's private notes;
     *  - private notes are visible to the giver and to the recipient's direct manager only.
     *
     * @param  Builder<PerformanceFeedback>  $query
     * @return Builder<PerformanceFeedback>
     */
    public function visibleTo(Builder $query, User $viewer): Builder
    {
        $ownProfileId = $viewer->employeeProfile()->value('id');

        return $query->where(function (Builder $q) use ($viewer, $ownProfileId): void {
            $q->where('giver_user_id', $viewer->getKey());

            if ($ownProfileId !== null) {
                $q->orWhere(fn (Builder $own) => $own->where('employee_profile_id', $ownProfileId)
                    ->where('visibility', PerformanceFeedback::SHARED)
                    ->where(fn (Builder $linked) => $linked->whereNull('performance_review_id')
                        ->orWhereHas('review', fn (Builder $r) => $r->where('status', PerformanceReview::RELEASED))));
            }

            $q->orWhere(fn (Builder $manager) => $manager
                ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($viewer, 'performance.view')
                    ->when($ownProfileId !== null, fn (Builder $x) => $x->where('employee_profiles.id', '!=', $ownProfileId)))
                ->where('visibility', '!=', PerformanceFeedback::PRIVATE_TO_REVIEWER));

            $q->orWhere(fn (Builder $private) => $private
                ->where('visibility', PerformanceFeedback::PRIVATE_TO_REVIEWER)
                ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->whereIn('reporting_manager_id', $viewer->employeeProfile()->select('id'))));
        });
    }

    /** Whether the giver's name may be shown to this viewer. */
    public function giverVisibleTo(PerformanceFeedback $feedback, User $viewer): bool
    {
        if ($feedback->kind !== 'requested' || ! PerformanceSettings::anonymousPeerFeedback()) {
            return true;
        }

        $employeeUserId = (int) ($feedback->employee?->user_id ?? 0);

        return (int) $viewer->getKey() !== $employeeUserId;
    }
}
