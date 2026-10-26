<?php

namespace App\Services\Performance;

use App\Models\PerformanceRating;
use App\Models\PerformanceReview;
use App\Models\PerformanceReviewSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Writes the append-only history of a review: the whole review as it was at each important moment. */
final class ReviewSnapshotter
{
    public function __construct(private readonly GoalService $goals) {}

    public function take(PerformanceReview $review, string $event, ?User $actor): PerformanceReviewSnapshot
    {
        return DB::transaction(function () use ($review, $event, $actor): PerformanceReviewSnapshot {
            // Lock the review row so two simultaneous transitions cannot reuse a version number.
            PerformanceReview::query()->whereKey($review->getKey())->lockForUpdate()->first();
            $version = (int) PerformanceReviewSnapshot::query()->where('performance_review_id', $review->getKey())->max('version') + 1;

            return PerformanceReviewSnapshot::query()->create([
                'performance_review_id' => $review->getKey(),
                'version' => $version,
                'event' => $event,
                'payload' => $this->payload($review->fresh()),
                'created_by' => $actor?->getKey(),
            ]);
        });
    }

    /** @return array<string, mixed> */
    public function payload(PerformanceReview $review): array
    {
        $review->loadMissing(['ratings.criterion', 'evidence', 'employee', 'cycle']);

        return [
            'review' => [
                'id' => $review->id,
                'title' => $review->title,
                'status' => $review->status,
                'employee' => ['id' => $review->employee_profile_id, 'name' => $review->employee?->full_name, 'number' => $review->employee?->employee_number],
                'cycle' => $review->cycle?->only(['id', 'name']),
                'period_start' => $review->period_start?->toDateString(),
                'period_end' => $review->period_end?->toDateString(),
                'reviewer_id' => $review->reviewer_id,
                'approver_id' => $review->approver_id,
                'overall_rating' => $review->overall_rating,
                'manager_summary' => $review->manager_summary,
                'manager_comments' => $review->manager_comments,
                'self_summary' => $review->self_summary,
                'considerations' => $review->considerations,
                'legacy' => $review->legacy,
            ],
            'ratings' => $review->ratings->map(fn (PerformanceRating $rating) => [
                'kind' => $rating->kind,
                'criterion' => $rating->criterion?->name,
                'rating' => $rating->rating,
                'comment' => $rating->comment,
            ])->values()->all(),
            'goals' => $this->goals->forReview($review)->map(fn ($goal) => [
                'id' => $goal->id, 'type' => $goal->goal_type, 'title' => $goal->title, 'measure_type' => $goal->measure_type,
                'unit' => $goal->unit, 'baseline' => $goal->baseline, 'target_value' => $goal->target_value, 'current_value' => $goal->current_value,
                'weight' => $goal->weight, 'status' => $goal->status, 'progress_percent' => $goal->progressPercent(), 'deadline' => $goal->deadline?->toDateString(),
            ])->values()->all(),
            'evidence' => $review->evidence->map(fn ($e) => ['source_type' => $e->source_type, 'source_id' => $e->source_id, 'snapshot' => $e->snapshot, 'note' => $e->note])->values()->all(),
        ];
    }
}
