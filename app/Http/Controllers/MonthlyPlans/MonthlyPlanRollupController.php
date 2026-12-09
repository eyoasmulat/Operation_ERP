<?php

namespace App\Http\Controllers\MonthlyPlans;

use App\Http\Controllers\Access\AccessController;
use App\Models\MonthlyPlan;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use App\Services\MonthlyPlans\MonthlyPlanMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class MonthlyPlanRollupController extends AccessController
{
    public function __construct(private readonly MonthlyPlanMetrics $metrics) {}

    public function __invoke(Request $request): Response
    {
        $actor = $request->user();

        abort_unless($actor->can('monthly_plans.view'), 403);

        $monthStart = $request->filled('month')
            ? Carbon::parse((string) $request->query('month'))->startOfMonth()
            : now()->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $unitId = $request->integer('unit') ?: null;
        $projectId = $request->integer('project') ?: null;

        $plans = MonthlyPlan::query()
            ->visibleTo($actor)
            ->where('period_start', $monthStart->toDateString())
            ->when($unitId !== null, fn ($q) => $q->where('organizational_unit_id', $unitId))
            ->when($projectId !== null, fn ($q) => $q->where('project_id', $projectId))
            ->with([
                'organizationalUnit:id,name',
                'project:id,project_number,name',
                'owner:id,name',
                'commitments.assignee:id,name',
            ])
            ->orderBy('plan_number')
            ->get();

        $rows = $plans->map(function (MonthlyPlan $plan) {
            $m = $this->metrics->for($plan);
            $names = User::query()
                ->whereIn('id', collect($m['assignee_load'])->pluck('assignee_user_id')->filter()->all())
                ->pluck('name', 'id');

            return [
                'id' => $plan->id,
                'plan_number' => $plan->plan_number,
                'title' => $plan->title,
                'status' => $plan->status,
                'scope' => $plan->project
                    ? "{$plan->project->project_number} · {$plan->project->name}"
                    : $plan->organizationalUnit?->name,
                'owner' => $plan->owner?->name,
                'past_due' => $plan->isPastDueForClose(),
                'metrics' => $m,
                'assignee_load' => collect($m['assignee_load'])->map(fn (array $row) => [
                    ...$row,
                    'name' => $row['assignee_user_id'] === null
                        ? 'Unassigned'
                        : ($names[$row['assignee_user_id']] ?? 'User #'.$row['assignee_user_id']),
                ])->values()->all(),
            ];
        })->values();

        $totals = [
            'plans' => $rows->count(),
            'commitments' => $rows->sum(fn ($r) => $r['metrics']['total']),
            'submitted' => $rows->sum(fn ($r) => $r['metrics']['submitted']),
            'approved' => $rows->sum(fn ($r) => $r['metrics']['approved']),
            'returned' => $rows->sum(fn ($r) => $r['metrics']['returned']),
            'overdue' => $rows->sum(fn ($r) => $r['metrics']['overdue']),
            'missed' => $rows->sum(fn ($r) => $r['metrics']['missed']),
            'carried' => $rows->sum(fn ($r) => $r['metrics']['carried']),
            'variance_reasons' => $rows->sum(fn ($r) => count($r['metrics']['variance_reasons'])),
            'over_capacity_plans' => $rows->where('metrics.over_capacity', true)->count(),
            'past_due_plans' => $rows->where('past_due', true)->count(),
        ];

        return Inertia::render('monthly-plans/rollup', [
            'month_start' => $monthStart->toDateString(),
            'month_end' => $monthEnd->toDateString(),
            'filters' => [
                'month' => $monthStart->toDateString(),
                'unit' => $unitId,
                'project' => $projectId,
            ],
            'totals' => $totals,
            'plans' => $rows,
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'projects' => Project::query()->visibleTo($actor)->orderBy('name')->limit(300)->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => "{$p->project_number} · {$p->name}"])->all(),
        ]);
    }
}
