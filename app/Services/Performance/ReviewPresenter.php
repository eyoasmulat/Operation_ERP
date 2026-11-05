<?php

namespace App\Services\Performance;

use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceGoal;
use App\Models\PerformanceRating;
use App\Models\PerformanceReview;
use App\Models\PerformanceTrainingRecommendation;
use App\Models\User;
use App\Policies\PerformanceReviewPolicy;
use App\Services\Hr\WorkCalendar;
use App\Support\PerformanceSettings;

/**
 * Builds what one person may see of a review. The employee never receives the manager's ratings, summary,
 * considerations, evidence notes or return reasons before release: they are not just hidden in the UI, they are not sent.
 */
final class ReviewPresenter
{
    public function __construct(
        private readonly PerformanceReviewPolicy $policy,
        private readonly ReviewAssessmentService $assessments,
        private readonly GoalService $goals,
        private readonly FeedbackService $feedback,
        private readonly WorkCalendar $calendar,
    ) {}

    /** @return array<string, mixed> */
    public function present(PerformanceReview $review, User $viewer): array
    {
        $review->loadMissing(['employee.organizationalUnit:id,name', 'reviewer:id,name', 'approver:id,name', 'cycle:id,name,requires_self_assessment']);

        $isOwn = $this->policy->isOwn($viewer, $review);
        $seeManager = $this->policy->seeManagerContent($viewer, $review);
        $labels = PerformanceSettings::ratingLabels();

        return [
            'id' => $review->id,
            'title' => $review->title,
            'status' => $review->status,
            'legacy' => $review->legacy,
            'period_start' => $review->period_start?->toDateString(),
            'period_end' => $review->period_end?->toDateString(),
            'due_date' => $review->due_date?->toDateString(),
            'stage_due' => $review->currentStageDue(),
            'overdue' => $review->isOpen() && $review->currentStageDue() !== null && $review->currentStageDue() < $this->calendar->today(),
            'cycle' => $review->cycle?->only(['id', 'name']),
            'employee' => [
                'id' => $review->employee->id,
                'name' => $review->employee->full_name,
                'number' => $review->employee->employee_number,
                'job_title' => $review->employee->job_title,
                'unit' => $review->employee->organizationalUnit?->name,
                'deleted' => $review->employee->trashed(),
            ],
            'reviewer' => $review->reviewer?->only(['id', 'name']),
            'approver' => $seeManager ? $review->approver?->only(['id', 'name']) : null,
            'viewer' => [
                'is_employee' => $isOwn,
                'is_reviewer' => (int) $review->reviewer_id === (int) $viewer->getKey(),
                'is_approver' => (int) $review->approver_id === (int) $viewer->getKey(),
            ],
            'can' => [
                'start' => $viewer->can('start', $review),
                'update' => $viewer->can('update', $review),
                'assess_self' => $viewer->can('assessSelf', $review),
                'submit_manager' => $viewer->can('submitManager', $review),
                'approve' => $viewer->can('approve', $review),
                'release' => $viewer->can('release', $review),
                'amend' => $viewer->can('amend', $review),
                'acknowledge' => $viewer->can('acknowledge', $review),
                'cancel' => $viewer->can('cancel', $review),
                'reassign' => $viewer->can('reassign', $review),
                'manage_evidence' => $viewer->can('manageEvidence', $review),
                'manage_goals' => $viewer->can('manageGoals', $review),
            ],
            'criteria' => [
                'self' => $this->assessments->criteriaFor($review, PerformanceRating::SELF)->map->only(['id', 'name', 'description'])->values()->all(),
                'manager' => $this->assessments->criteriaFor($review, PerformanceRating::MANAGER)->map->only(['id', 'name', 'description'])->values()->all(),
            ],
            'self' => [
                'ratings' => $this->ratings($review, PerformanceRating::SELF),
                'summary' => $review->self_summary,
                'submitted_at' => $review->self_submitted_at?->toIso8601String(),
                'required' => (bool) ($review->cycle?->requires_self_assessment ?? false),
            ],
            'manager' => $seeManager ? [
                'ratings' => $this->ratings($review, PerformanceRating::MANAGER),
                'overall_rating' => $review->overall_rating,
                'overall_label' => $review->overall_rating === null ? null : ($labels[$review->overall_rating] ?? null),
                'summary' => $review->manager_summary,
                'comments' => $review->manager_comments,
                'considerations' => $review->considerations ?? array_fill_keys(array_keys(PerformanceSettings::considerationFactors()), ''),
                'submitted_at' => $review->manager_submitted_at?->toIso8601String(),
                'return_reason' => $review->status === PerformanceReview::RETURNED ? $review->return_reason : null,
            ] : null,
            'goals' => $this->goalRows($this->goals->forReview($review)),
            'pending_goals' => $seeManager || $isOwn ? $this->goalRows($this->goals->pendingForReview($review)) : [],
            'evidence' => $seeManager ? $review->evidence->map(fn ($e) => [
                'id' => $e->id,
                'source_type' => $e->source_type,
                'source_label' => EvidenceCollector::label($e->source_type),
                'snapshot' => $e->snapshot,
                'note' => $e->note,
                'goal_id' => $e->performance_goal_id,
            ])->values()->all() : [],
            'colleagues' => $viewer->can('manageGoals', $review) ? User::query()->whereNull('deactivated_at')->where('id', '!=', $review->employee?->user_id ?? 0)->orderBy('name')->limit(300)->get(['id', 'name'])->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->all() : [],
            'feedback' => $this->feedbackRows($review, $viewer),
            'feedback_requests' => $seeManager ? $review->feedbackRequests()->with('requestedFrom:id,name')->get()->map(fn ($r) => [
                'id' => $r->id, 'from' => $r->requestedFrom?->name, 'status' => $r->status, 'due_date' => $r->due_date?->toDateString(),
            ])->all() : [],
            'development' => $this->development($review, $viewer),
            'history' => $review->statusHistory()->with('actor:id,name')->get()->map(fn ($h) => [
                'id' => $h->id, 'from' => $h->from_status, 'to' => $h->to_status, 'at' => $h->created_at?->toIso8601String(),
                'by' => $h->actor?->name, 'reason' => $seeManager ? $h->reason : null,
            ])->all(),
            'snapshots' => $seeManager ? $review->snapshots()->get(['id', 'version', 'event', 'created_at'])->map(fn ($s) => [
                'version' => $s->version, 'event' => $s->event, 'at' => $s->created_at?->toIso8601String(),
            ])->all() : [],
            'acknowledged_at' => $review->acknowledged_at?->toIso8601String(),
            'acknowledgement_comment' => $isOwn || $seeManager ? $review->acknowledgement_comment : null,
            'config' => [
                'rating_labels' => $labels,
                'consideration_factors' => PerformanceSettings::considerationFactors(),
                'min_consideration_chars' => PerformanceSettings::minConsiderationChars(),
            ],
        ];
    }

    /** @return array<int, array{rating: int|null, comment: string|null}> */
    private function ratings(PerformanceReview $review, string $kind): array
    {
        return PerformanceRating::query()->where('performance_review_id', $review->getKey())->where('kind', $kind)->get()
            ->mapWithKeys(fn (PerformanceRating $r) => [$r->performance_criterion_id => ['rating' => $r->rating, 'comment' => $r->comment]])->all();
    }

    /** @param  iterable<PerformanceGoal>  $goals  @return list<array<string, mixed>> */
    public function goalRows(iterable $goals): array
    {
        $rows = [];

        foreach ($goals as $goal) {
            $rows[] = [
                'id' => $goal->id,
                'type' => $goal->goal_type,
                'title' => $goal->title,
                'description' => $goal->description,
                'measure_type' => $goal->measure_type,
                'unit' => $goal->unit,
                'baseline' => $goal->baseline,
                'target_value' => $goal->target_value,
                'current_value' => $goal->current_value,
                'progress_percent' => $goal->progressPercent(),
                'weight' => $goal->weight,
                'deadline' => $goal->deadline?->toDateString(),
                'status' => $goal->status,
                'overdue' => in_array($goal->status, PerformanceGoal::ACTIVE, true) && $goal->deadline !== null && $goal->deadline->toDateString() < $this->calendar->today(),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function feedbackRows(PerformanceReview $review, User $viewer): array
    {
        $query = $this->feedback->visibleTo(PerformanceFeedback::query()->where('employee_profile_id', $review->employee_profile_id), $viewer)
            ->with('giver:id,name')->latest('id')->limit(50);

        return $query->get()->map(fn (PerformanceFeedback $f) => [
            'id' => $f->id,
            'kind' => $f->kind,
            'visibility' => $f->visibility,
            'body' => $f->body,
            'giver' => $this->feedback->giverVisibleTo($f, $viewer) ? $f->giver?->name : null,
            'at' => $f->created_at?->toIso8601String(),
        ])->all();
    }

    /** @return array<string, mixed> */
    private function development(PerformanceReview $review, User $viewer): array
    {
        $plan = PerformanceDevelopmentPlan::query()->where('employee_profile_id', $review->employee_profile_id)
            ->where(fn ($q) => $q->where('performance_review_id', $review->getKey())->orWhere('performance_cycle_id', $review->performance_cycle_id))
            ->with('items')->first();

        $canSeePlan = $plan !== null && $viewer->can('view', $plan);

        return [
            'plan' => $canSeePlan ? [
                'id' => $plan->id, 'title' => $plan->title, 'status' => $plan->status, 'summary' => $plan->summary,
                'items' => $plan->items->map(fn ($i) => ['id' => $i->id, 'area' => $i->area, 'action' => $i->action, 'item_type' => $i->item_type, 'target_date' => $i->target_date?->toDateString(), 'status' => $i->status])->all(),
            ] : null,
            'recommendations' => PerformanceTrainingRecommendation::query()->where('employee_profile_id', $review->employee_profile_id)
                ->latest('id')->limit(20)->get()
                ->filter(fn ($r) => $this->policy->isOwn($viewer, $review) ? true : $viewer->can('performance.view', $review->employee))
                ->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'provider' => $r->provider, 'priority' => $r->priority, 'status' => $r->status, 'rationale' => $r->rationale])->values()->all(),
        ];
    }
}
