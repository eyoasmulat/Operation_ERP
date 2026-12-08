<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MonthlyPlanReviewController extends AccessController
{
    public function __invoke(Request $request): Response
    {
        $actor = $request->user();

        abort_unless($actor->can('monthly_plans.view'), 403);

        $plansPending = MonthlyPlan::query()
            ->visibleTo($actor)
            ->where('status', 'pending_approval')
            ->where(function ($q) use ($actor): void {
                $q->where('reviewer_user_id', $actor->id)
                    ->orWhere(fn ($w) => $w->whereNull('reviewer_user_id')->where('owner_user_id', $actor->id));
            })
            ->with(['organizationalUnit:id,name', 'project:id,project_number,name'])
            ->withCount('commitments')
            ->orderBy('period_start')
            ->get()
            ->filter(fn (MonthlyPlan $p) => Gate::allows('approvePlan', $p))
            ->map(fn (MonthlyPlan $p) => [
                'id' => $p->id,
                'plan_number' => $p->plan_number,
                'title' => $p->title,
                'period_start' => $p->period_start?->toDateString(),
                'period_end' => $p->period_end?->toDateString(),
                'scope' => $p->project
                    ? "{$p->project->project_number} · {$p->project->name}"
                    : $p->organizationalUnit?->name,
                'commitments_count' => $p->commitments_count,
            ])
            ->values();

        $commitments = MonthlyCommitment::query()
            ->where('status', 'submitted')
            ->whereHas('plan', fn ($q) => $q->visibleTo($actor)->where('status', 'active'))
            ->with([
                'plan:id,plan_number,title,reviewer_user_id,owner_user_id,status',
                'assignee:id,name',
                'task:id,task_number,title,status',
            ])
            ->orderBy('submitted_at')
            ->limit(100)
            ->get()
            ->filter(fn (MonthlyCommitment $c) => $c->plan !== null && Gate::allows('reviewCommitment', $c->plan))
            ->map(fn (MonthlyCommitment $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'plan_id' => $c->monthly_plan_id,
                'plan_number' => $c->plan?->plan_number,
                'assignee' => $c->assignee?->name,
                'submitted_at' => $c->submitted_at?->toDateTimeString(),
                'task' => $c->task === null ? null : [
                    'id' => $c->task->id,
                    'label' => "{$c->task->task_number} · {$c->task->title}",
                    'closed' => $c->task->isClosed(),
                ],
                'requires_evidence' => $c->requires_evidence,
            ])
            ->values();

        return Inertia::render('monthly-plans/review', [
            'plans_pending' => $plansPending,
            'commitments_pending' => $commitments,
        ]);
    }
}
