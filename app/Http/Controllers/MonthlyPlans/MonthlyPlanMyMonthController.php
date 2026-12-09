<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MonthlyPlanMyMonthController extends AccessController
{
    public function __invoke(Request $request): Response
    {
        $actor = $request->user();

        abort_unless($actor->can('monthly_plans.view'), 403);

        $actorActivePlan = MonthlyPlan::query()
            ->where('owner_user_id', $actor->id)
            ->where('status', 'active')
            ->latest('period_start')
            ->first()
            ?? MonthlyPlan::query()
                ->where('owner_user_id', $actor->id)
                ->where('status', 'draft')
                ->latest('period_start')
                ->first();

        $eligibleTasks = Task::query()
            ->visibleTo($actor)
            ->whereNotIn('status', (array) config('tasks.statuses.closed', []))
            ->where(function ($q) use ($actor): void {
                $q->where('assignee_user_id', $actor->id)
                    ->orWhere('owner_user_id', $actor->id)
                    ->orWhere('reviewer_user_id', $actor->id);
            })
            ->orderBy('due_date')
            ->get(['id', 'task_number', 'title', 'status', 'priority', 'start_date', 'due_date', 'estimated_hours', 'expected_output', 'parent_task_id', 'assignee_user_id', 'owner_user_id', 'reviewer_user_id']);

        $buildTree = function ($tasks): array {
            $tasksById = [];
            foreach ($tasks as $t) {
                $tasksById[$t->id] = [
                    'id' => $t->id,
                    'task_number' => $t->task_number,
                    'title' => $t->title,
                    'label' => "{$t->task_number} · {$t->title}",
                    'status' => $t->status,
                    'priority' => $t->priority,
                    'start_date' => $t->start_date?->toDateString(),
                    'due_date' => $t->due_date?->toDateString(),
                    'estimated_hours' => $t->estimated_hours,
                    'expected_output' => $t->expected_output,
                    'parent_task_id' => $t->parent_task_id,
                    'subtasks' => [],
                ];
            }
            $tree = [];
            foreach ($tasksById as $id => &$node) {
                if ($node['parent_task_id'] && isset($tasksById[$node['parent_task_id']])) {
                    $tasksById[$node['parent_task_id']]['subtasks'][] = &$node;
                } else {
                    $tree[] = &$node;
                }
            }

            return $tree;
        };

        $assignedTasks = $eligibleTasks->filter(fn ($t) => (int) $t->assignee_user_id === (int) $actor->id);
        $ownedTasks = $eligibleTasks->filter(fn ($t) => (int) $t->owner_user_id === (int) $actor->id && (int) $t->assignee_user_id !== (int) $actor->id);
        $reviewingTasks = $eligibleTasks->filter(fn ($t) => (int) $t->reviewer_user_id === (int) $actor->id && (int) $t->assignee_user_id !== (int) $actor->id && (int) $t->owner_user_id !== (int) $actor->id);

        $items = MonthlyCommitment::query()
            ->where('assignee_user_id', $actor->id)
            ->whereHas('plan', fn ($q) => $q->visibleTo($actor)->where('status', 'active'))
            ->with([
                'plan:id,plan_number,title,period_start,period_end,status,project_id,organizational_unit_id,plan_scope',
                'plan.project:id,project_number,name',
                'plan.organizationalUnit:id,name',
                'task:id,task_number,title,status',
                'reviewer:id,name',
            ])
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (MonthlyCommitment $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'status' => $c->status,
                'priority' => $c->priority,
                'source' => $c->source ?? 'manual',
                'planned_start_date' => $c->planned_start_date?->toDateString(),
                'planned_end_date' => $c->planned_end_date?->toDateString(),
                'part_number' => $c->part_number,
                'part_label' => $c->part_label,
                'due_date' => $c->due_date?->toDateString(),
                'expected_output' => $c->expected_output,
                'actual_output' => $c->actual_output,
                'overdue' => $c->isOverdue(),
                'progress_percent' => $c->progress_percent,
                'check_in_notes' => $c->check_in_notes,
                'checked_in_at' => $c->checked_in_at?->toDateTimeString(),
                'reviewed_by' => $c->reviewer?->name,
                'reviewed_at' => $c->reviewed_at?->toDateTimeString(),
                'review_notes' => $c->review_notes,
                'estimated_hours' => $c->estimated_hours,
                'requires_evidence' => $c->requires_evidence,
                'terminal' => $c->isTerminal(),
                'task_closed' => $c->linkedTaskIsClosed(),
                'task' => $c->task === null ? null : [
                    'id' => $c->task->id,
                    'task_number' => $c->task->task_number,
                    'title' => $c->task->title,
                    'status' => $c->task->status,
                ],
                'plan' => [
                    'id' => $c->monthly_plan_id,
                    'plan_number' => $c->plan?->plan_number,
                    'title' => $c->plan?->title,
                    'period_start' => $c->plan?->period_start?->toDateString(),
                    'period_end' => $c->plan?->period_end?->toDateString(),
                    'scope' => $c->plan?->project
                        ? "{$c->plan->project->project_number} · {$c->plan->project->name}"
                        : ($c->plan?->isEmployeePlan() ? 'My Monthly Plan' : $c->plan?->organizationalUnit?->name),
                ],
                'can_submit' => $c->plan !== null && Gate::allows('submitCommitment', $c->plan) && ! $c->isTerminal(),
            ])
            ->values();

        return Inertia::render('monthly-plans/my-month', [
            'commitments' => $items,
            'active_plan' => $actorActivePlan ? [
                'id' => $actorActivePlan->id,
                'plan_number' => $actorActivePlan->plan_number,
                'period_start' => $actorActivePlan->period_start?->toDateString(),
                'period_end' => $actorActivePlan->period_end?->toDateString(),
            ] : null,
            'pull_options' => [
                'tasks_tree' => [
                    'assigned' => $buildTree($assignedTasks),
                    'owned' => $buildTree($ownedTasks),
                    'reviewing' => $buildTree($reviewingTasks),
                ],
            ],
        ]);
    }
}
