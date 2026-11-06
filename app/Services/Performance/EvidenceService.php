<?php

namespace App\Services\Performance;

use App\Models\PerformanceEvidence;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Support\PerformanceSettings;
use DomainException;
use Illuminate\Validation\ValidationException;

/** Attaches approved work to a review as a snapshot. The collector decides what is allowed. */
final class EvidenceService
{
    public function __construct(private readonly EvidenceCollector $collector) {}

    public function attach(PerformanceReview $review, string $type, int $id, ?string $note, ?int $goalId, User $actor): PerformanceEvidence
    {
        if (! in_array($type, PerformanceSettings::evidenceSources(), true)) {
            throw ValidationException::withMessages(['source_type' => 'Unknown kind of evidence.']);
        }

        if (! in_array($review->status, [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED, PerformanceReview::SELF_ASSESSMENT, PerformanceReview::DRAFT], true)) {
            throw new DomainException('Evidence can only be changed while the review is being worked on.');
        }

        $candidate = $this->collector->find($review, $type, $id, $actor);

        if ($candidate === null) {
            throw ValidationException::withMessages(['source_id' => 'This item cannot be attached: it is not approved or completed work of this employee in the review period, or you are not allowed to see it.']);
        }

        if ($goalId !== null && ! PerformanceGoal::query()->whereKey($goalId)->where('employee_profile_id', $review->employee_profile_id)->exists()) {
            throw ValidationException::withMessages(['performance_goal_id' => 'That goal does not belong to this employee.']);
        }

        return PerformanceEvidence::query()->updateOrCreate(
            ['performance_review_id' => $review->getKey(), 'source_type' => $type, 'source_id' => $id],
            [
                'performance_goal_id' => $goalId,
                'snapshot' => [
                    'title' => $candidate['title'],
                    'completed_on' => $candidate['completed_on'],
                    'context' => $candidate['context'],
                    'captured_at' => now()->toIso8601String(),
                ],
                'note' => blank($note) ? null : $note,
                'added_by' => $actor->getKey(),
            ],
        );
    }

    public function remove(PerformanceEvidence $evidence): void
    {
        $review = $evidence->review;

        if (! $review->isOpen()) {
            throw new DomainException('Evidence can only be changed while the review is being worked on.');
        }

        $evidence->delete();
    }
}
