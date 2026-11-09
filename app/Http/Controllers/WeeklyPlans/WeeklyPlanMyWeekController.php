<?php

namespace App\Http\Controllers\WeeklyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\WeeklyCommitment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WeeklyPlanMyWeekController extends AccessController
{
    public function __invoke(Request $request): Response
    {
        $actor = $request->user();

        abort_unless($actor->can('weekly_plans.view'), 403);

        $items = WeeklyCommitment::query()
            ->where('assignee_user_id', $actor->id)
            ->whereHas('plan', fn ($q) => $q->visibleTo($actor)->where('status', 'active'))
            ->with([
                'plan:id,plan_number,title,period_start,period_end,status,project_id,organizational_unit_id,plan_scope',
                'plan.project:id,project_number,name',
                'plan.organizationalUnit:id,name',
                'task:id,task_number,title,status',
            ])
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (WeeklyCommitment $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'status' => $c->status,
                'priority' => $c->priority,
                'due_date' => $c->due_date?->toDateString(),
                'expected_output' => $c->expected_output,
                'actual_output' => $c->actual_output,
                'overdue' => $c->isOverdue(),
                'progress_percent' => $c->progress_percent,
                'estimated_hours' => $c->estimated_hours,
                'requires_evidence' => $c->requires_evidence,
                'terminal' => $c->isTerminal(),
                'task_closed' => $c->linkedTaskIsClosed(),
                'plan' => [
                    'id' => $c->weekly_plan_id,
                    'plan_number' => $c->plan?->plan_number,
                    'title' => $c->plan?->title,
                    'period_start' => $c->plan?->period_start?->toDateString(),
                    'period_end' => $c->plan?->period_end?->toDateString(),
                    'scope' => $c->plan?->project
                        ? "{$c->plan->project->project_number} · {$c->plan->project->name}"
                        : ($c->plan?->isEmployeePlan() ? 'My Weekly Plan' : $c->plan?->organizationalUnit?->name),
                ],
                'can_submit' => $c->plan !== null && Gate::allows('submitCommitment', $c->plan) && ! $c->isTerminal(),
            ])
            ->values();

        return Inertia::render('weekly-plans/my-week', [
            'commitments' => $items,
        ]);
    }
}
