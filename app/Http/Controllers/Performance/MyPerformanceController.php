<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceFeedbackRequest;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\PerformanceTrainingRecommendation;
use App\Services\Hr\WorkCalendar;
use App\Services\Performance\FeedbackService;
use App\Services\Performance\ReviewPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MyPerformanceController extends Controller
{
    public function __construct(
        private readonly ReviewPresenter $presenter,
        private readonly FeedbackService $feedback,
        private readonly WorkCalendar $calendar,
    ) {}

    public function __invoke(Request $request): Response
    {
        $actor = $request->user();
        $profile = $actor->employeeProfile()->first();
        $today = $this->calendar->today();

        if ($profile === null) {
            return Inertia::render('performance/me', ['has_profile' => false, 'reviews' => [], 'goals' => [], 'pending_goals' => [], 'feedback' => [], 'requests' => [], 'plans' => [], 'recommendations' => [], 'actions' => []]);
        }

        $reviews = PerformanceReview::query()->where('employee_profile_id', $profile->id)->whereIn('status', PerformanceReview::EMPLOYEE_VISIBLE)
            ->with(['cycle:id,name', 'reviewer:id,name'])->orderByDesc('period_end')->get();

        $goals = PerformanceGoal::query()->with('employee')->where(fn ($q) => $q->where('employee_profile_id', $profile->id)
            ->orWhere(fn ($t) => $t->where('goal_type', PerformanceGoal::TEAM)->where('organizational_unit_id', $profile->organizational_unit_id)))
            ->whereNotIn('status', [PerformanceGoal::CANCELLED])->orderBy('deadline')->get();

        return Inertia::render('performance/me', [
            'has_profile' => true,
            'employee_id' => $profile->id,
            'reviews' => $reviews->map(fn (PerformanceReview $r) => [
                'id' => $r->id,
                'title' => $r->cycle?->name ?? $r->title,
                'status' => $r->status,
                'period_start' => $r->period_start?->toDateString(),
                'period_end' => $r->period_end?->toDateString(),
                'reviewer' => $r->reviewer?->name,
                'stage_due' => $r->currentStageDue(),
                'overdue' => $r->isOpen() && $r->currentStageDue() !== null && $r->currentStageDue() < $today,
                'released' => $r->status === PerformanceReview::RELEASED,
                'overall_rating' => $r->status === PerformanceReview::RELEASED ? $r->overall_rating : null,
                'acknowledged' => $r->acknowledged_at !== null,
                'needs_self_assessment' => $r->status === PerformanceReview::SELF_ASSESSMENT,
            ])->all(),
            'goals' => $this->presenter->goalRows($goals->filter(fn ($g) => $g->agreed_at !== null)),
            'pending_goals' => $this->presenter->goalRows($goals->filter(fn ($g) => $g->agreed_at === null)),
            'feedback' => $this->feedback->visibleTo(PerformanceFeedback::query()->where('employee_profile_id', $profile->id), $actor)
                ->with('giver:id,name')->latest('id')->limit(30)->get()->map(fn (PerformanceFeedback $f) => [
                    'id' => $f->id, 'kind' => $f->kind, 'body' => $f->body, 'giver' => $this->feedback->giverVisibleTo($f, $actor) ? $f->giver?->name : null, 'at' => $f->created_at?->toIso8601String(),
                ])->all(),
            'requests' => PerformanceFeedbackRequest::query()->where('requested_from_user_id', $actor->getKey())->where('status', PerformanceFeedbackRequest::PENDING)
                ->with('employee:id,full_name')->get()->map(fn ($r) => ['id' => $r->id, 'employee' => $r->employee?->full_name, 'due_date' => $r->due_date?->toDateString()])->all(),
            'plans' => PerformanceDevelopmentPlan::query()->where('employee_profile_id', $profile->id)->with('items')->latest('id')->get()->map(fn ($p) => [
                'id' => $p->id, 'title' => $p->title, 'status' => $p->status, 'items' => $p->items->map(fn ($i) => ['id' => $i->id, 'area' => $i->area, 'action' => $i->action, 'status' => $i->status, 'target_date' => $i->target_date?->toDateString()])->all(),
            ])->all(),
            'recommendations' => PerformanceTrainingRecommendation::query()->where('employee_profile_id', $profile->id)->latest('id')->get()->map(fn ($r) => [
                'id' => $r->id, 'title' => $r->title, 'provider' => $r->provider, 'priority' => $r->priority, 'status' => $r->status, 'rationale' => $r->rationale,
            ])->all(),
            'actions' => [
                'self_assessment_due' => $reviews->where('status', PerformanceReview::SELF_ASSESSMENT)->count(),
                'goals_to_agree' => $goals->where('status', PerformanceGoal::PROPOSED)->filter(fn ($g) => (int) $g->proposed_by !== (int) $actor->getKey())->count(),
                'feedback_requests' => PerformanceFeedbackRequest::query()->where('requested_from_user_id', $actor->getKey())->where('status', PerformanceFeedbackRequest::PENDING)->count(),
            ],
        ]);
    }
}
