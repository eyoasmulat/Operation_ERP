<?php

namespace App\Services\Performance;

use App\Models\PerformanceCriterion;
use App\Models\PerformanceRating;
use App\Models\PerformanceReview;
use App\Support\PerformanceSettings;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stores self and manager assessments. Every number comes from a person: nothing here computes, suggests or
 * pre-fills a rating from task counts or any other metric (SRS 15).
 */
final class ReviewAssessmentService
{
    /** Criteria that apply to a review: the cycle's set when it has one, otherwise every active criterion. @return Collection<int, PerformanceCriterion> */
    public function criteriaFor(PerformanceReview $review, string $kind): Collection
    {
        $query = PerformanceCriterion::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id');

        if ($review->performance_cycle_id !== null && $review->cycle?->criteria()->exists()) {
            $query->whereIn('id', $review->cycle->criteria()->pluck('performance_criteria.id'));
        }

        if ($kind === PerformanceRating::SELF) {
            $query->where('applies_to_self', true);
        }

        return $query->get();
    }

    /**
     * @param  array<int|string, array{rating?: mixed, comment?: mixed}>  $ratings  keyed by criterion id
     */
    public function saveSelf(PerformanceReview $review, array $ratings, ?string $summary): PerformanceReview
    {
        if ($review->status !== PerformanceReview::SELF_ASSESSMENT) {
            throw new DomainException('The self-assessment can only be edited while the review is in the self-assessment stage.');
        }

        return DB::transaction(function () use ($review, $ratings, $summary): PerformanceReview {
            $this->storeRatings($review, PerformanceRating::SELF, $ratings);
            $review->forceFill(['self_summary' => $summary === '' ? null : $summary])->save();

            return $review;
        });
    }

    /**
     * @param  array<int|string, array{rating?: mixed, comment?: mixed}>  $ratings
     * @param  array<string, mixed>  $considerations  the five factors from config('performance.consideration_factors')
     */
    public function saveManager(PerformanceReview $review, array $ratings, ?int $overallRating, ?string $summary, array $considerations, ?string $comments = null): PerformanceReview
    {
        if (! in_array($review->status, [PerformanceReview::MANAGER_ASSESSMENT, PerformanceReview::RETURNED], true)) {
            throw new DomainException('The manager assessment can only be edited while the review is in the manager stage.');
        }

        if ($overallRating !== null && ($overallRating < 1 || $overallRating > 5)) {
            throw ValidationException::withMessages(['overall_rating' => 'The overall rating must be between 1 and 5.']);
        }

        return DB::transaction(function () use ($review, $ratings, $overallRating, $summary, $considerations, $comments): PerformanceReview {
            $this->storeRatings($review, PerformanceRating::MANAGER, $ratings);

            $review->forceFill([
                'overall_rating' => $overallRating,
                'manager_summary' => $summary === '' ? null : $summary,
                'manager_comments' => $comments === '' ? null : $comments,
                'considerations' => $this->cleanConsiderations($considerations),
            ])->save();

            return $review;
        });
    }

    /** Throws a ValidationException that names every reason the self-assessment cannot be submitted yet. */
    public function assertReadyForSelfSubmission(PerformanceReview $review): void
    {
        $errors = [];

        $missing = $this->unratedCriteria($review, PerformanceRating::SELF);

        if ($missing->isNotEmpty()) {
            $errors['ratings'] = 'Rate every criterion before submitting: '.$missing->pluck('name')->implode(', ').'.';
        }

        if (blank($review->self_summary)) {
            $errors['self_summary'] = 'Write a short summary of your own performance.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The manager assessment cannot be submitted until every criterion is rated, an overall rating and summary
     * exist, and the manager has written down how each factor was weighed. A rating is never derived from counts.
     */
    public function assertReadyForManagerSubmission(PerformanceReview $review): void
    {
        $errors = [];
        $missing = $this->unratedCriteria($review, PerformanceRating::MANAGER);

        if ($missing->isNotEmpty()) {
            $errors['ratings'] = 'Rate every criterion before submitting: '.$missing->pluck('name')->implode(', ').'.';
        }

        if ($review->overall_rating === null) {
            $errors['overall_rating'] = 'Choose the overall rating.';
        }

        if (blank($review->manager_summary)) {
            $errors['manager_summary'] = 'Write the summary that explains the rating.';
        }

        $min = PerformanceSettings::minConsiderationChars();
        $considerations = (array) ($review->considerations ?? []);

        foreach (PerformanceSettings::considerationFactors() as $key => $label) {
            $text = trim((string) ($considerations[$key] ?? ''));
            $explicitNone = $key === 'scope_changes' && in_array(mb_strtolower($text), ['none', 'no scope changes', 'n/a'], true);

            if (! $explicitNone && mb_strlen($text) < $min) {
                $errors["considerations.{$key}"] = "Write how you weighed this factor (at least {$min} characters): {$label}";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @return Collection<int, PerformanceCriterion> */
    private function unratedCriteria(PerformanceReview $review, string $kind): Collection
    {
        $rated = PerformanceRating::query()->where('performance_review_id', $review->getKey())->where('kind', $kind)->whereNotNull('rating')->pluck('performance_criterion_id');

        return $this->criteriaFor($review, $kind)->reject(fn (PerformanceCriterion $c) => $rated->contains($c->getKey()))->values();
    }

    /** @param  array<int|string, array{rating?: mixed, comment?: mixed}>  $ratings */
    private function storeRatings(PerformanceReview $review, string $kind, array $ratings): void
    {
        $allowed = $this->criteriaFor($review, $kind)->pluck('id')->all();

        foreach ($ratings as $criterionId => $row) {
            if (! in_array((int) $criterionId, $allowed, true)) {
                throw ValidationException::withMessages(['ratings' => 'One of the ratings is for a criterion that does not apply to this review.']);
            }

            $value = $row['rating'] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            if (! is_numeric($value) || (int) $value < 1 || (int) $value > 5) {
                throw ValidationException::withMessages(['ratings' => 'Ratings must be between 1 and 5.']);
            }

            PerformanceRating::query()->updateOrCreate(
                ['performance_review_id' => $review->getKey(), 'performance_criterion_id' => (int) $criterionId, 'kind' => $kind],
                ['rating' => (int) $value, 'comment' => blank($row['comment'] ?? null) ? null : (string) $row['comment']],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $considerations
     * @return array<string, string>
     */
    private function cleanConsiderations(array $considerations): array
    {
        $clean = [];

        foreach (array_keys(PerformanceSettings::considerationFactors()) as $key) {
            $clean[$key] = trim((string) ($considerations[$key] ?? ''));
        }

        return $clean;
    }
}
