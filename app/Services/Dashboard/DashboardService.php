<?php

namespace App\Services\Dashboard;

use App\Authorization\AccessResolver;
use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\Procurement\RequisitionStatus;
use App\Models\Activity;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\OrganizationalUnit;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Models\Task;
use App\Models\TaskStatusHistory;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use App\Services\StatusTransitions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class DashboardService
{
    /** Panel widgets: key => [label, permissions of which at least one is needed (empty = anyone)]. */
    private const PANELS = [
        'panel.approvals' => ['Waiting on your approval', ['weekly_plans.approve_plan', 'weekly_plans.review_commitment', 'leave.approve', 'procurement_requisitions.approve']],
        'panel.my_work' => ['My work', ['tasks.view']],
        'panel.deadlines' => ['Upcoming deadlines', ['tasks.view']],
        'panel.attention' => ['Needs attention', ['tasks.view', 'tickets.view']],
        'panel.activity' => ['Recent activity', ['tasks.view', 'tickets.view', 'weekly_plans.view', 'procurement_orders.view', 'crm_leads.view']],
        'panel.notifications' => ['Notifications and reminders', []],
        'panel.team_performance' => ['Team and department performance', ['tasks.view']],
        'panel.chart_tasks' => ['Tasks by status', ['tasks.view']],
        'panel.chart_tickets' => ['Open tickets by severity', ['tickets.view']],
        'panel.chart_weekly' => ['This week: deliverables by status', ['weekly_plans.view']],
        'panel.crm_recent_leads' => ['Recent CRM leads', ['crm_leads.view']],
        'panel.crm_followups' => ['Upcoming CRM follow-ups', ['crm_activities.view']],
        'panel.hr_pending_leaves' => ['Pending leave requests', ['leave.view']],
        'panel.inventory_by_category' => ['Inventory: Stock by category', ['inventory.items_view']],
        'panel.inventory_by_warehouse' => ['Inventory: Items by warehouse', ['inventory.items_view']],
        'panel.inventory_by_status' => ['Inventory: Items by status', ['inventory.items_view']],
        'panel.procurement_by_status' => ['Procurement: Requisitions by status', ['procurement_requisitions.view']],
        'panel.procurement_orders_by_status' => ['Procurement: Orders by status', ['procurement_orders.view']],
        'panel.stock_health' => ['Stock health', ['inventory.items_view']],
        'panel.stock_movement' => ['Stock movement', ['inventory.items_view']],
        'panel.procurement_pipeline' => ['Procurement pipeline', ['procurement_requisitions.view', 'procurement_orders.view']],
        'panel.procurement_this_month' => ['This month procurement', ['procurement_orders.view']],
    ];

    public function __construct(
        private readonly MetricRegistry $metrics,
        private readonly DashboardQueries $q,
        private readonly StatusSemantics $s,
        private readonly StatusTransitions $statuses,
        private readonly AccessResolver $access,
    ) {}

    /**
     * Every widget this user may add or see, in default order.
     *
     * @return array<string, array{key: string, label: string, kind: string, group: string}>
     */
    public function catalogue(User $user): array
    {
        $out = [];

        foreach ($this->metrics->availableTo($user) as $metric) {
            $out[$metric->key] = ['key' => $metric->key, 'label' => $metric->label, 'kind' => 'metric', 'group' => $metric->group];
        }

        foreach (self::PANELS as $key => [$label, $needs]) {
            if ($needs === [] || $this->anyCapable($user, $needs)) {
                $out[$key] = ['key' => $key, 'label' => $label, 'kind' => 'panel', 'group' => 'Panels'];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $widgetKeys  already filtered to the viewer's catalogue
     * @return array{metrics: list<array<string, mixed>>, panels: array<string, mixed>, generated_at: string}
     */
    public function build(DashboardContext $c, array $widgetKeys): array
    {
        $compute = fn () => $this->compute($c, $widgetKeys);
        $ttl = (int) config('dashboard.cache_seconds', 0);

        return $ttl > 0
            ? Cache::remember('dashboard:'.$c->cacheKey().':'.md5(implode(',', $widgetKeys)), $ttl, $compute)
            : $compute();
    }

    /** @return list<array{id: int, name: string}> units that appear on records the viewer can see */
    public function unitOptions(User $user): array
    {
        $ctx = new DashboardContext($user);
        $taskUnits = $this->q->tasks($ctx)->select('tasks.organizational_unit_id');
        $projectUnits = $this->q->projects($ctx)->select('projects.organizational_unit_id');

        return OrganizationalUnit::query()
            ->where(fn (Builder $w) => $w->whereIn('id', $taskUnits)->orWhereIn('id', $projectUnits))
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name'])
            ->map(fn (OrganizationalUnit $u) => ['id' => (int) $u->id, 'name' => (string) $u->name])
            ->all();
    }

    private function compute(DashboardContext $c, array $widgetKeys): array
    {
        $metrics = [];
        $panels = [];
        $featuredCount = max(0, (int) config('dashboard.featured_metric_count', 5));

        foreach ($widgetKeys as $key) {
            if (isset(self::PANELS[$key])) {
                $panels[$key] = $this->panel($key, $c);

                continue;
            }

            $metric = $this->metrics->get($key);

            if ($metric !== null) {
                $payload = [
                    'key' => $metric->key,
                    'label' => $metric->label,
                    'group' => $metric->group,
                    'tone' => $metric->tone,
                    'hint' => $metric->hint,
                    'value' => $metric->count($c),
                    'href' => $metric->href($c),
                ];

                if (count($metrics) < $featuredCount) {
                    $payload['trend'] = $this->metricTrend($metric, $c);
                }

                $metrics[] = $payload;
            }
        }

        return ['metrics' => $metrics, 'panels' => $panels, 'generated_at' => now()->toIso8601String()];
    }

    /**
     * Records created per week for the recent window, scoped by the same
     * permission, mine/unit, and date filters as the metric itself.
     *
     * @return array{points: list<int>, labels: list<string>, change: float|null, window: int, period: string}
     */
    private function metricTrend(Metric $metric, DashboardContext $c): array
    {
        $weeks = max(2, (int) config('dashboard.trend_weeks', 8));
        $endDay = $c->createdTo !== null ? CarbonImmutable::parse($c->createdTo) : $c->today;
        $windowEnd = $endDay->endOfDay();
        $windowStart = $endDay->startOfDay()->subDays(($weeks * 7) - 1);

        $queryLower = $windowStart;
        $queryUpper = $windowEnd;

        if ($c->createdFrom !== null) {
            $from = CarbonImmutable::parse($c->createdFrom)->startOfDay();

            if ($from->greaterThan($queryLower)) {
                $queryLower = $from;
            }
        }

        $query = $metric->scopedBuilder($c);
        $createdAt = $query->getModel()->qualifyColumn('created_at');
        $wrapped = $query->getGrammar()->wrap($createdAt);

        $rows = $query
            ->reorder()
            ->where($createdAt, '>=', $queryLower)
            ->where($createdAt, '<=', $queryUpper)
            ->selectRaw("DATE({$wrapped}) as bucket_day, COUNT(*) as aggregate")
            ->groupByRaw("DATE({$wrapped})")
            ->pluck('aggregate', 'bucket_day');

        $points = [];
        $labels = [];

        for ($i = 0; $i < $weeks; $i++) {
            $bucketStart = $windowStart->addDays($i * 7);
            $bucketEnd = $bucketStart->addDays(6)->endOfDay();
            $total = 0;

            for ($day = $bucketStart; $day->lessThanOrEqualTo($bucketEnd); $day = $day->addDay()) {
                $total += (int) ($rows[$day->toDateString()] ?? 0);
            }

            $points[] = $total;
            $labels[] = $bucketStart->format('M j');
        }

        $previous = $points[$weeks - 2] ?? 0;
        $current = $points[$weeks - 1] ?? 0;
        $change = $previous > 0
            ? round((($current - $previous) / $previous) * 100, 1)
            : null;

        return [
            'points' => $points,
            'labels' => $labels,
            'change' => $change,
            'window' => $weeks,
            'period' => 'week',
        ];
    }

    private function panel(string $key, DashboardContext $c): mixed
    {
        return match ($key) {
            'panel.approvals' => $this->approvals($c),
            'panel.my_work' => $this->myWork($c),
            'panel.deadlines' => $this->deadlines($c),
            'panel.attention' => $this->attention($c),
            'panel.activity' => $this->activity($c),
            'panel.notifications' => $this->notifications($c),
            'panel.team_performance' => $this->teamPerformance($c),
            'panel.chart_tasks' => $this->taskStatusChart($c),
            'panel.chart_tickets' => $this->ticketSeverityChart($c),
            'panel.chart_weekly' => $this->weeklyChart($c),
            'panel.crm_recent_leads' => $this->crmRecentLeads($c),
            'panel.crm_followups' => $this->crmFollowups($c),
            'panel.hr_pending_leaves' => $this->hrPendingLeaves($c),
            'panel.inventory_by_category' => $this->inventoryByCategory($c),
            'panel.inventory_by_warehouse' => $this->inventoryByWarehouse($c),
            'panel.inventory_by_status' => $this->inventoryByStatus($c),
            'panel.procurement_by_status' => $this->procurementRequisitionsByStatus($c),
            'panel.procurement_orders_by_status' => $this->procurementOrdersByStatus($c),
            'panel.stock_health' => $this->stockHealth($c),
            'panel.stock_movement' => $this->stockMovement($c),
            'panel.procurement_pipeline' => $this->procurementPipeline($c),
            'panel.procurement_this_month' => $this->procurementThisMonth($c),
        };
    }

    private function limit(): int
    {
        return max(1, (int) config('dashboard.list_limit', 6));
    }

    /**
     * Actionable items waiting on the viewer's review/approval, strictly filtered by module scope and record Policy/Gate.
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function approvals(DashboardContext $c): array
    {
        $limit = $this->limit();
        $items = [];
        $total = 0;

        if ($this->access->capable($c->user, 'weekly_plans.approve_plan', includeImplied: false)) {
            $planQuery = WeeklyPlan::query()
                ->visibleTo($c->user)
                ->where('weekly_plans.status', 'pending_approval')
                ->when($c->unitId !== null, fn (Builder $q) => $q->where('weekly_plans.organizational_unit_id', $c->unitId))
                ->with(['owner:id,name', 'organizationalUnit:id,name', 'project:id,name'])
                ->latest('weekly_plans.id');

            foreach ($planQuery->limit($limit * 3)->get() as $plan) {
                if ((int) $plan->owner_user_id === (int) $c->user->getKey()) {
                    continue;
                }
                if (! Gate::forUser($c->user)->allows('approvePlan', $plan)) {
                    continue;
                }

                $total++;
                $items[] = [
                    'id' => 'weekly_plan:'.$plan->id,
                    'kind' => 'Weekly Plan',
                    'tone' => 'warning',
                    'title' => "{$plan->plan_number} · {$plan->title}",
                    'meta' => trim(($plan->owner?->name ?? 'Team').' · '.($plan->organizationalUnit?->name ?? $plan->project?->name ?? '')),
                    'at' => $plan->updated_at?->toIso8601String(),
                    'href' => '/weekly-plans/'.$plan->id,
                    'approve_url' => "/dashboard/actions/weekly-plans/{$plan->id}/approve",
                    'action_hint' => null,
                ];
            }
        }

        if ($this->access->capable($c->user, 'weekly_plans.review_commitment', includeImplied: false)) {
            $activePlans = WeeklyPlan::query()
                ->visibleTo($c->user)
                ->where('weekly_plans.status', 'active')
                ->when($c->unitId !== null, fn (Builder $q) => $q->where('weekly_plans.organizational_unit_id', $c->unitId))
                ->select('weekly_plans.id');

            $commitments = WeeklyCommitment::query()
                ->whereIn('weekly_plan_id', $activePlans)
                ->where('status', 'submitted')
                ->where(fn (Builder $q) => $q->whereNull('assignee_user_id')->orWhere('assignee_user_id', '!=', $c->user->getKey()))
                ->with(['plan', 'assignee:id,name', 'task:id,status', 'evidence:id,weekly_commitment_id'])
                ->latest('id')
                ->limit($limit * 3)
                ->get();

            $requireEvidenceAck = (bool) config('weekly_plans.evidence.require_evidence_acknowledged_on_approve', true);

            foreach ($commitments as $cm) {
                if ($cm->plan === null || ! Gate::forUser($c->user)->allows('reviewCommitment', $cm->plan)) {
                    continue;
                }

                $taskBlocks = $cm->linkedTaskBlocksApprove();
                $needsEvidenceAck = $requireEvidenceAck
                    && ($cm->requires_evidence || $cm->evidence->isNotEmpty())
                    && $cm->evidence_acknowledged_at === null;

                $total++;
                $items[] = [
                    'id' => 'commitment:'.$cm->id,
                    'kind' => 'Deliverable',
                    'tone' => 'primary',
                    'title' => $cm->title,
                    'meta' => trim(($cm->assignee?->name ?? 'Unassigned').' · '.($cm->plan->plan_number ?? '')),
                    'at' => $cm->updated_at?->toIso8601String(),
                    'href' => '/weekly-plans/'.$cm->weekly_plan_id,
                    'approve_url' => (! $taskBlocks && ! $needsEvidenceAck) ? "/dashboard/actions/commitments/{$cm->id}/approve" : null,
                    'action_hint' => $taskBlocks ? 'Linked task open' : ($needsEvidenceAck ? 'Review evidence' : null),
                ];
            }
        }

        if ($this->access->capable($c->user, 'leave.approve', includeImplied: false)) {
            $leaves = LeaveRequest::query()
                ->where('status', LeaveRequest::PENDING)
                ->whereHas(
                    'employee',
                    fn (Builder $e) => $e->withTrashed()
                        ->accessibleBy($c->user, 'leave.approve')
                        ->when($c->unitId !== null, fn (Builder $u) => $u->where('organizational_unit_id', $c->unitId)),
                )
                ->with(['employee:id,full_name,user_id,organizational_unit_id,deleted_at', 'type:id,name'])
                ->latest('id')
                ->limit($limit * 3)
                ->get();

            foreach ($leaves as $lr) {
                if (! Gate::forUser($c->user)->allows('approve', $lr)) {
                    continue;
                }

                $dates = ($lr->start_date?->toDateString() ?? '').' – '.($lr->end_date?->toDateString() ?? '');
                $total++;
                $items[] = [
                    'id' => 'leave:'.$lr->id,
                    'kind' => 'Leave Request',
                    'tone' => 'primary',
                    'title' => (string) ($lr->employee?->full_name ?? ('Employee #'.$lr->employee_profile_id)),
                    'meta' => trim(($lr->type?->name ?? 'Leave').' · '.$dates),
                    'at' => $lr->created_at?->toIso8601String(),
                    'href' => '/leave/'.$lr->id,
                    'approve_url' => "/dashboard/actions/leave/{$lr->id}/approve",
                    'action_hint' => null,
                ];
            }
        }

        if ($this->access->capable($c->user, 'procurement_requisitions.approve', includeImplied: false)) {
            $reach = $this->access->reach($c->user, 'procurement_requisitions.approve');
            $reqQuery = ProcurementRequisition::query()
                ->where('status', RequisitionStatus::Submitted)
                ->where('requested_by_user_id', '!=', $c->user->getKey())
                ->when($c->unitId !== null, fn (Builder $q) => $q->where('organizational_unit_id', $c->unitId));

            if (! $reach->unrestricted) {
                $allowedUnits = array_values(array_diff($reach->unitIds, $reach->excludedUnitIds));
                $reqQuery->whereIn('organizational_unit_id', $allowedUnits === [] ? [-1] : $allowedUnits);
            }

            foreach ($reqQuery->with(['requester:id,name', 'organizationalUnit:id,name'])->latest('id')->limit($limit * 3)->get() as $req) {
                if (! Gate::forUser($c->user)->allows('approve', $req)) {
                    continue;
                }

                $total++;
                $items[] = [
                    'id' => 'requisition:'.$req->id,
                    'kind' => 'Requisition',
                    'tone' => 'warning',
                    'title' => "{$req->requisition_number} · {$req->title}",
                    'meta' => trim(($req->requester?->name ?? 'Requester').' · '.number_format((float) $req->estimated_total, 2).' '.$req->currency),
                    'at' => ($req->submitted_at ?? $req->updated_at)?->toIso8601String(),
                    'href' => '/procurement/requisitions/'.$req->id,
                    'approve_url' => "/dashboard/actions/requisitions/{$req->id}/approve",
                    'action_hint' => null,
                ];
            }
        }

        usort($items, fn (array $a, array $b) => strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? '')));

        return [
            'total' => $total,
            'items' => array_slice($items, 0, $limit * 2),
        ];
    }

    /** @return array{href: string, rows: list<array<string, mixed>>} */
    private function myWork(DashboardContext $c): array
    {
        $rows = $this->q->openTasks(new DashboardContext($c->user, true, $c->unitId, $c->createdFrom, $c->createdTo))
            ->with('project:id,project_number,name')
            ->orderBy('tasks.due_date')->orderBy('tasks.id')
            ->limit($this->limit())
            ->get();

        return ['href' => $c->withDateParams('/tasks?mine=1&open=1'), 'rows' => $this->taskRows($rows, $c)];
    }

    /** @return array{href: string, rows: list<array<string, mixed>>} */
    private function deadlines(DashboardContext $c): array
    {
        $metric = $this->metrics->get('tasks.due_soon');
        $rows = $metric->builder($c)->with('project:id,project_number,name')
            ->orderBy('tasks.due_date')->orderBy('tasks.id')->limit($this->limit())->get();

        return ['href' => $metric->href($c), 'rows' => $this->taskRows($rows, $c)];
    }

    /**
     * @param  iterable<Task>  $tasks
     * @return list<array<string, mixed>>
     */
    private function taskRows(iterable $tasks, DashboardContext $c): array
    {
        $labels = $this->statuses->labels('task');
        $rows = [];

        foreach ($tasks as $t) {
            $rows[] = [
                'id' => (int) $t->id,
                'number' => (string) $t->task_number,
                'title' => (string) $t->title,
                'due_date' => $t->due_date?->toDateString(),
                'overdue' => $t->due_date !== null && $t->due_date->toDateString() < $c->today->toDateString() && ! in_array($t->status, $this->s->closed('tasks'), true),
                'priority' => (string) $t->priority,
                'status' => $labels[$t->status] ?? (string) $t->status,
                'project' => $t->project?->name,
                'href' => $c->withDateParams('/tasks/'.$t->id),
                'href' => '/tasks/'.$t->id,
            ];
        }

        return $rows;
    }

    /** @return array{items: list<array<string, mixed>>} */
    private function attention(DashboardContext $c): array
    {
        $items = [];
        $limit = $this->limit();

        if ($this->access->capable($c->user, 'tasks.view', includeImplied: false)) {
            $overdue = $this->metrics->get('tasks.overdue');
            $blocked = $this->metrics->get('tasks.blocked');

            foreach ($overdue->builder($c)->orderBy('tasks.due_date')->limit($limit)->get(['tasks.id', 'tasks.task_number', 'tasks.title', 'tasks.due_date']) as $t) {
                $items[] = ['type' => 'Overdue task', 'tone' => 'danger', 'title' => "{$t->task_number} · {$t->title}", 'meta' => 'Due '.$t->due_date?->toDateString(), 'href' => '/tasks/'.$t->id];
            }

            foreach ($blocked->builder($c)->orderBy('tasks.due_date')->limit($limit)->get(['tasks.id', 'tasks.task_number', 'tasks.title', 'tasks.due_date']) as $t) {
                $items[] = ['type' => 'Blocked task', 'tone' => 'warning', 'title' => "{$t->task_number} · {$t->title}", 'meta' => 'Due '.$t->due_date?->toDateString(), 'href' => '/tasks/'.$t->id];
            }
        }

        if ($this->access->capable($c->user, 'tickets.view', includeImplied: false)) {
            foreach ($this->metrics->get('tickets.critical')->builder($c)->orderByDesc('tickets.id')->limit($limit)->get(['tickets.id', 'tickets.ticket_number', 'tickets.title']) as $t) {
                $items[] = ['type' => 'Critical ticket', 'tone' => 'danger', 'title' => "{$t->ticket_number} · {$t->title}", 'meta' => 'Critical severity', 'href' => '/tickets/'.$t->id];
            }
        }

        return ['items' => array_slice($items, 0, $limit * 2)];
    }

    /** Status changes on records the viewer can see. @return array{items: list<array<string, mixed>>} */
    private function activity(DashboardContext $c): array
    {
        $limit = $this->limit();
        $events = [];

        if ($this->access->capable($c->user, 'tasks.view', includeImplied: false)) {
            $taskLabels = $this->statuses->labels('task');
            $visible = $this->q->tasks(new DashboardContext($c->user, false, $c->unitId))->select('tasks.id');

            $c->constrainCreated(
                TaskStatusHistory::query()->whereIn('task_id', $visible)
            )->with(['task:id,task_number,title', 'changedBy:id,name'])
                ->latest('id')->limit($limit)->get()
                ->each(function (TaskStatusHistory $h) use (&$events, $taskLabels): void {
                    $events[] = [
                        'at' => $h->created_at?->toIso8601String(),
                        'text' => ($h->changedBy?->name ?? 'System').' moved '.($h->task?->task_number ?? 'a task').' to '.($taskLabels[$h->to_status] ?? $h->to_status),
                        'href' => $h->task_id ? '/tasks/'.$h->task_id : null,
                    ];
                });
        }

        if ($this->access->capable($c->user, 'tickets.view', includeImplied: false)) {
            $ticketLabels = $this->statuses->labels('ticket');
            $visible = $this->q->tickets(new DashboardContext($c->user, false, $c->unitId))->select('tickets.id');

            $c->constrainCreated(
                TicketStatusHistory::query()->whereIn('ticket_id', $visible)
            )->with(['ticket:id,ticket_number,title', 'changedBy:id,name'])
                ->latest('id')->limit($limit)->get()
                ->each(function (TicketStatusHistory $h) use (&$events, $ticketLabels): void {
                    $events[] = [
                        'at' => $h->created_at?->toIso8601String(),
                        'text' => ($h->changedBy?->name ?? 'System').' moved '.($h->ticket?->ticket_number ?? 'a ticket').' to '.($ticketLabels[$h->to_status] ?? $h->to_status),
                        'href' => $h->ticket_id ? '/tickets/'.$h->ticket_id : null,
                    ];
                });
        }

        if ($this->access->capable($c->user, 'weekly_plans.view', includeImplied: false)) {
            $c->constrainCreated(
                WeeklyPlan::query()
                    ->visibleTo($c->user)
                    ->whereIn('weekly_plans.status', ['pending_approval', 'active', 'closed'])
                    ->when($c->unitId !== null, fn (Builder $q) => $q->where('weekly_plans.organizational_unit_id', $c->unitId))
            )->with('owner:id,name')
                ->latest('weekly_plans.updated_at')->limit($limit)->get()
                ->each(function (WeeklyPlan $p) use (&$events): void {
                    $verb = match ($p->status) {
                        'pending_approval' => 'submitted weekly plan',
                        'active' => 'activated weekly plan',
                        default => 'closed weekly plan',
                    };
                    $events[] = [
                        'at' => $p->updated_at?->toIso8601String(),
                        'text' => ($p->owner?->name ?? 'Team')." {$verb} {$p->plan_number}",
                        'href' => '/weekly-plans/'.$p->id,
                    ];
                });
        }

        if ($this->access->capable($c->user, 'procurement_orders.view', includeImplied: false)) {
            $reach = $this->access->reach($c->user, 'procurement_orders.view');
            $poQuery = $c->constrainCreated(
                ProcurementOrder::query()
                    ->when(
                        $c->unitId !== null,
                        fn (Builder $q) => $q->whereHas('requisition', fn (Builder $r) => $r->where('organizational_unit_id', $c->unitId)),
                    )
            );

            if (! $reach->unrestricted) {
                $allowedUnits = array_values(array_diff($reach->unitIds, $reach->excludedUnitIds));
                $poQuery->where(function (Builder $q) use ($c, $allowedUnits): void {
                    $q->where('created_by', $c->user->getKey())
                        ->orWhereHas('requisition', fn (Builder $r) => $r->whereIn('organizational_unit_id', $allowedUnits === [] ? [-1] : $allowedUnits));
                });
            }

            $poQuery->with('creator:id,name')
                ->latest('id')->limit($limit)->get()
                ->each(function (ProcurementOrder $po) use (&$events): void {
                    $statusLabel = $po->status?->value ?? (string) $po->status;
                    $events[] = [
                        'at' => $po->updated_at?->toIso8601String(),
                        'text' => ($po->creator?->name ?? 'Procurement')." updated order {$po->po_number} ({$statusLabel})",
                        'href' => '/procurement/orders/'.$po->id,
                    ];
                });
        }

        if ($this->access->capable($c->user, 'crm_leads.view', includeImplied: false)) {
            $c->constrainCreated(
                Lead::query()
                    ->accessibleBy($c->user, 'crm_leads.view')
                    ->when($c->unitId !== null, fn (Builder $q) => $q->where('organizational_unit_id', $c->unitId))
            )->latest('id')->limit($limit)->get()
                ->each(function (Lead $lead) use (&$events): void {
                    $events[] = [
                        'at' => $lead->created_at?->toIso8601String(),
                        'text' => 'New CRM lead captured: '.$lead->fullName(),
                        'href' => '/crm/leads/'.$lead->id,
                    ];
                });
        }

        usort($events, fn (array $a, array $b) => strcmp((string) $b['at'], (string) $a['at']));

        return ['items' => array_slice($events, 0, $limit)];
    }

    /** @return array{unread: int, items: list<array<string, mixed>>} */
    private function notifications(DashboardContext $c): array
    {
        $unread = $c->user->unreadNotifications();
        $c->constrainCreated($unread->getQuery());
        $items = $c->user->unreadNotifications();
        $c->constrainCreated($items->getQuery());

        return [
            'unread' => (int) $unread->count(),
            'items' => $items->latest()->limit($this->limit())->get()
                ->map(fn ($n) => [
                    'id' => (string) $n->id,
                    'title' => (string) ($n->data['title'] ?? 'Notification'),
                    'body' => isset($n->data['body']) ? (string) $n->data['body'] : null,
                    'href' => isset($n->data['url']) && is_string($n->data['url']) && str_starts_with($n->data['url'], '/') ? $c->withDateParams($n->data['url']) : null,
                    'at' => $n->created_at?->toIso8601String(),
                ])->all(),
        ];
    }

    /**
     * Per organizational unit, over tasks the viewer can see. The on-time rate excludes completed tasks without a deadline.
     *
     * @return array{rows: list<array<string, mixed>>, window_days: int}
     */
    private function teamPerformance(DashboardContext $c): array
    {
        $days = max(1, (int) config('dashboard.performance_days', 30));
        $since = $c->today->subDays($days)->startOfDay();
        $closed = $this->s->safe($this->s->closed('tasks'));
        $done = $this->s->safe($this->s->keys('tasks', 'completed'));
        $in = fn (array $keys) => implode(',', array_fill(0, count($keys), '?'));

        $rows = $this->q->tasks($c, false)
            ->join('organizational_units as ou', 'ou.id', '=', 'tasks.organizational_unit_id')
            ->reorder()
            ->select('ou.id as unit_id', 'ou.name as unit_name')
            ->selectRaw("SUM(CASE WHEN tasks.status NOT IN ({$in($closed)}) THEN 1 ELSE 0 END) as open_count", $closed)
            ->selectRaw("SUM(CASE WHEN tasks.status NOT IN ({$in($closed)}) AND tasks.due_date < ? THEN 1 ELSE 0 END) as overdue_count", [...$closed, $c->today->toDateString()])
            ->selectRaw("SUM(CASE WHEN tasks.status IN ({$in($done)}) AND tasks.completed_at >= ? THEN 1 ELSE 0 END) as completed_count", [...$done, $since])
            ->selectRaw("SUM(CASE WHEN tasks.status IN ({$in($done)}) AND tasks.completed_at >= ? AND tasks.due_date IS NOT NULL THEN 1 ELSE 0 END) as completed_with_deadline_count", [...$done, $since])
            ->selectRaw("SUM(CASE WHEN tasks.status IN ({$in($done)}) AND tasks.completed_at >= ? AND tasks.due_date IS NOT NULL AND DATE(tasks.completed_at) <= tasks.due_date THEN 1 ELSE 0 END) as on_time_count", [...$done, $since])
            ->groupBy('ou.id', 'ou.name')
            ->orderByDesc('open_count')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'unit_id' => (int) $r->unit_id,
                'unit' => (string) $r->unit_name,
                'open' => (int) $r->open_count,
                'overdue' => (int) $r->overdue_count,
                'completed' => (int) $r->completed_count,
                'on_time_rate' => (int) $r->completed_with_deadline_count > 0 ? (int) round(100 * (int) $r->on_time_count / (int) $r->completed_with_deadline_count) : null,
                'href' => '/tasks?'.http_build_query(['unit' => (int) $r->unit_id, 'open' => 1] + $c->dateParams()),
                'href' => '/tasks?'.http_build_query(['unit' => (int) $r->unit_id, 'open' => 1]),
            ])->all();

        return ['rows' => $rows, 'window_days' => $days];
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function taskStatusChart(DashboardContext $c): array
    {
        $labels = $this->statuses->labels('task');
        $counts = $this->q->tasks($c)->reorder()->select('tasks.status')->selectRaw('COUNT(*) as total')->groupBy('tasks.status')->pluck('total', 'status');

        if ($counts->isEmpty() || $counts->sum() === 0) {
            $counts = $this->q->tasks($c, false)->reorder()->select('tasks.status')->selectRaw('COUNT(*) as total')->groupBy('tasks.status')->pluck('total', 'status');
        }

        $out = [];

        foreach ($labels as $key => $label) {
            $out[] = [
                'key' => (string) $key,
                'label' => (string) $label,
                'value' => (int) ($counts[$key] ?? 0),
                'href' => '/tasks?'.http_build_query(['status' => $key] + $c->drillParams()),
            ];
        }

        return $out;
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function ticketSeverityChart(DashboardContext $c): array
    {
        $counts = $this->q->openTickets($c)->reorder()->select('tickets.severity')->selectRaw('COUNT(*) as total')->groupBy('tickets.severity')->pluck('total', 'severity');
        $out = [];

        foreach ((array) config('tickets.severities', []) as $severity) {
            $out[] = ['key' => (string) $severity, 'label' => ucfirst((string) $severity), 'value' => (int) ($counts[$severity] ?? 0), 'href' => '/tickets?'.http_build_query(['open' => 1, 'severity' => $severity] + $c->drillParams())];
        }

        return $out;
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function weeklyChart(DashboardContext $c): array
    {
        $counts = $this->q->commitments($c)->reorder()->select('weekly_commitments.status')->selectRaw('COUNT(*) as total')->groupBy('weekly_commitments.status')->pluck('total', 'status');
        $out = [];

        foreach ((array) config('weekly_plans.commitment_statuses', []) as $status) {
            if (in_array($status, $this->s->keys('weekly_commitments', 'cancelled'), true)) {
                continue;
            }

            $out[] = ['key' => (string) $status, 'label' => ucfirst(str_replace('_', ' ', (string) $status)), 'value' => (int) ($counts[$status] ?? 0), 'href' => $c->withDateParams('/weekly-plans?week=current')];
        }

        return $out;
    }

    /** @return array{href: string, items: list<array<string, mixed>>} */
    private function crmRecentLeads(DashboardContext $c): array
    {
        $limit = $this->limit();
        $leads = $c->constrainCreated(Lead::query()
            ->accessibleBy($c->user, 'crm_leads.view')
        )
            ->latest('id')
            ->limit($limit)
            ->get();

        $items = [];
        foreach ($leads as $l) {
            $items[] = [
                'id' => (int) $l->id,
                'name' => $l->fullName(),
                'company' => (string) ($l->company_name ?: ($l->email ?: $l->number)),
                'status' => $l->status?->value ?? (string) $l->status,
                'tone' => match ($l->status?->value ?? $l->status) {
                    'qualified' => 'primary',
                    'converted' => 'primary',
                    'unqualified' => 'danger',
                    default => 'neutral',
                },
                'href' => $c->withDateParams('/crm/leads/'.$l->id),
                'href' => '/crm/leads/'.$l->id,
            ];
        }

        return ['href' => $c->withDateParams('/crm/leads'), 'items' => $items];
    }

    /** @return array{href: string, items: list<array<string, mixed>>} */
    private function crmFollowups(DashboardContext $c): array
    {
        $limit = $this->limit();
        $activities = $c->constrainCreated(Activity::query()
            ->accessibleBy($c->user, 'crm_activities.view')
        )
            ->where('type', ActivityType::FollowUp->value)
            ->where('status', ActivityStatus::Open->value)
            ->orderBy('due_at')
            ->limit($limit)
            ->get();

        $items = [];
        foreach ($activities as $a) {
            $isOverdue = $a->due_at !== null && $a->due_at->isPast();
            $items[] = [
                'id' => (int) $a->id,
                'title' => (string) ($a->subject ?: 'Follow-up'),
                'due_at' => $a->due_at?->toIso8601String(),
                'overdue' => $isOverdue,
                'tone' => $isOverdue ? 'danger' : 'warning',
                'href' => $c->withDateParams('/crm/activities/'.$a->id),
                'href' => '/crm/activities/'.$a->id,
            ];
        }

        return ['href' => $c->withDateParams('/crm/activities'), 'items' => $items];
    }

    /** @return array{href: string, items: list<array<string, mixed>>} */
    private function hrPendingLeaves(DashboardContext $c): array
    {
        $limit = $this->limit();
        $leaves = $c->constrainCreated(LeaveRequest::query()
            ->whereHas('employee', fn (Builder $e) => $e->withTrashed()->accessibleBy($c->user, 'leave.view'))
        )
            ->where('status', LeaveRequest::PENDING)
            ->with(['employee:id,full_name,employee_number', 'type:id,name'])
            ->latest('id')
            ->limit($limit)
            ->get();

        $items = [];
        foreach ($leaves as $lr) {
            $dates = ($lr->start_date ?? '').' – '.($lr->end_date ?? '');
            $items[] = [
                'id' => (int) $lr->id,
                'employee' => (string) ($lr->employee?->full_name ?? ('Employee #'.$lr->employee_profile_id)),
                'type' => (string) ($lr->type?->name ?? 'Leave'),
                'dates' => $dates,
                'tone' => 'primary',
                'href' => $c->withDateParams('/leave'),
            ];
        }

        return ['href' => $c->withDateParams('/leave'), 'items' => $items];
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function inventoryByCategory(DashboardContext $c): array
    {
        $data = $c->constrainCreated(InventoryItem::query())
            ->select('category_id', DB::raw('SUM(CAST(quantity AS DECIMAL(15,4))) as total_quantity'))
            ->groupBy('category_id')
            ->with('category:id,name')
            ->get();

        return $data->map(fn ($item) => [
            'key' => 'category_'.$item->category_id,
            'label' => $item->category?->name ?? 'Uncategorized',
            'value' => (int) round((float) $item->total_quantity),
            'href' => '/inventory/items',
        ])->toArray();
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function inventoryByWarehouse(DashboardContext $c): array
    {
        $data = $c->constrainCreated(InventoryItem::query())
            ->select('warehouse_id', DB::raw('COUNT(*) as item_count'))
            ->groupBy('warehouse_id')
            ->with('warehouse:id,name')
            ->get();

        return $data->map(fn ($item) => [
            'key' => 'warehouse_'.$item->warehouse_id,
            'label' => $item->warehouse?->name ?? 'Unknown',
            'value' => (int) $item->item_count,
            'href' => '/inventory/warehouses/'.$item->warehouse_id,
        ])->toArray();
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function inventoryByStatus(DashboardContext $c): array
    {
        $data = $c->constrainCreated(InventoryItem::query())
            ->select('item_status', DB::raw('COUNT(*) as status_count'))
            ->groupBy('item_status')
            ->get();

        return $data->map(function ($item) {
            $status = $item->item_status;

            return [
                'key' => $status->value,
                'label' => $status->label(),
                'value' => (int) $item->status_count,
                'href' => '/inventory/items',
            ];
        })->toArray();
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function procurementRequisitionsByStatus(DashboardContext $c): array
    {
        $data = $c->constrainCreated(ProcurementRequisition::query())
            ->select('status', DB::raw('COUNT(*) as status_count'))
            ->groupBy('status')
            ->get();

        return $data->map(function ($item) {
            $status = $item->status;

            return [
                'key' => $status->value,
                'label' => $status->label(),
                'value' => (int) $item->status_count,
                'href' => '/procurement/requisitions',
            ];
        })->toArray();
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function procurementOrdersByStatus(DashboardContext $c): array
    {
        $data = $c->constrainCreated(ProcurementOrder::query())
            ->select('status', DB::raw('COUNT(*) as status_count'))
            ->groupBy('status')
            ->get();

        return $data->map(function ($item) {
            $status = $item->status;

            return [
                'key' => $status->value,
                'label' => $status->label(),
                'value' => (int) $item->status_count,
                'href' => '/procurement/orders',
            ];
        })->toArray();
    }

    /**
     * Stock health: items grouped into Out of Stock / Low Stock / In Stock.
     *
     * @return array{points: list<array{key: string, label: string, value: int, color: string}>, total: int}
     */
    private function stockHealth(DashboardContext $c): array
    {
        $items = $c->constrainCreated(InventoryItem::query())
            ->select('id', 'quantity', 'reserved_quantity', 'reorder_level', 'max_stock_level')
            ->get();

        $counts = [
            'out_of_stock' => 0,
            'low_stock' => 0,
            'in_stock' => 0,
        ];

        foreach ($items as $item) {
            $status = $item->stockStatus();
            $counts[$status->value]++;
        }

        return [
            'total' => $items->count(),
            'points' => [
                ['key' => 'in_stock', 'label' => 'In Stock', 'value' => $counts['in_stock'], 'color' => '#06b9fa'],
                ['key' => 'low_stock', 'label' => 'Low Stock', 'value' => $counts['low_stock'], 'color' => '#f59e0b'],
                ['key' => 'out_of_stock', 'label' => 'Out of Stock', 'value' => $counts['out_of_stock'], 'color' => '#ef4444'],
            ],
        ];
    }

    /**
     * Daily stock movements over the selected created-date window (defaults to the last 30 days).
     *
     * @return array{days: list<array{date: string, in: float, out: float}>}
     */
    private function stockMovement(DashboardContext $c): array
    {
        [$from, $to] = $this->selectedDayWindow(
            $c,
            fn (CarbonImmutable $end) => $end->subDays(29)->startOfDay(),
            $c->today->endOfDay(),
        );

        $rows = DB::table('inventory_stock_movements')
            ->select(
                DB::raw('DATE(moved_at) as day'),
                DB::raw('SUM(CASE WHEN CAST(quantity AS DECIMAL(15,4)) > 0 THEN CAST(quantity AS DECIMAL(15,4)) ELSE 0 END) as stock_in'),
                DB::raw('SUM(CASE WHEN CAST(quantity AS DECIMAL(15,4)) < 0 THEN ABS(CAST(quantity AS DECIMAL(15,4))) ELSE 0 END) as stock_out')
            )
            ->whereBetween('moved_at', [$from, $to])
            ->groupBy(DB::raw('DATE(moved_at)'))
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        // Build a zero-filled daily series for the requested window
        $days = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $row = $rows->get($date);
            $days[] = [
                'date' => $day->format('M d'),
                'in' => $row ? round((float) $row->stock_in, 2) : 0,
                'out' => $row ? round((float) $row->stock_out, 2) : 0,
            ];
        }

        return ['days' => $days];
    }

    /**
     * Resolve the dashboard's created-date filter into an inclusive day window.
     *
     * An open-ended range keeps the panel's natural span: the start defaults to
     * a span ending at the selected "to" date, or the panel default when no
     * dates are selected at all.
     *
     * @param  callable(CarbonImmutable): CarbonImmutable  $defaultStart
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function selectedDayWindow(DashboardContext $c, callable $defaultStart, CarbonImmutable $defaultEnd): array
    {
        if ($c->createdTo !== null) {
            $end = CarbonImmutable::parse($c->createdTo)->endOfDay();
        } elseif ($c->createdFrom !== null) {
            $end = $c->today->endOfDay();
        } else {
            $end = $defaultEnd;
        }

        $start = $c->createdFrom !== null
            ? CarbonImmutable::parse($c->createdFrom)->startOfDay()
            : $defaultStart($end);

        if ($end->lessThan($start)) {
            $end = $start->endOfDay();
        }

        // Keep the zero-filled series bounded if someone selects a very wide range.
        if ($start->diffInDays($end) >= 366) {
            $start = $end->subDays(365)->startOfDay();
        }

        return [$start, $end];
    }

    /**
     * Procurement pipeline: requisitions counted by status for pipeline bar.
     *
     * @return array{stages: list<array{key: string, label: string, count: int, color: string}>, requisition_cost: string}
     */
    private function procurementPipeline(DashboardContext $c): array
    {
        $byCounts = $c->constrainCreated(ProcurementRequisition::query())
            ->select('status', DB::raw('COUNT(*) as cnt'))
            ->groupBy('status')
            ->get()
            ->keyBy(fn ($r) => $r->status->value);

        $stageColors = [
            RequisitionStatus::Draft->value => '#94a3b8',
            RequisitionStatus::Submitted->value => '#f59e0b',
            RequisitionStatus::Approved->value => '#06b6d4',
            RequisitionStatus::Rejected->value => '#ef4444',
            RequisitionStatus::Converted->value => '#8b5cf6',
            RequisitionStatus::Cancelled->value => '#64748b',
        ];

        $stages = [];
        foreach (RequisitionStatus::cases() as $status) {
            $count = (int) ($byCounts->get($status->value)?->cnt ?? 0);
            if ($count > 0) {
                $stages[] = [
                    'key' => $status->value,
                    'label' => $status->label(),
                    'count' => $count,
                    'color' => $stageColors[$status->value] ?? '#6366f1',
                ];
            }
        }

        $requisitionCost = (float) $c->constrainCreated(ProcurementRequisition::query())
            ->whereNotIn('status', [RequisitionStatus::Cancelled, RequisitionStatus::Rejected])
            ->sum('estimated_total');

        return [
            'stages' => $stages,
            'requisition_cost' => number_format($requisitionCost, 2),
        ];
    }

    /**
     * Daily procurement orders and value for the selected date window, defaulting to the current month.
     *
     * @return array{days: list<array{date: string, orders: int, value: float}>, month_total: string, month_orders: int, title: string, period_label: string}
     */
    private function procurementThisMonth(DashboardContext $c): array
    {
        [$start, $end] = $this->selectedDayWindow(
            $c,
            fn (CarbonImmutable $end) => $end->startOfMonth()->startOfDay(),
            $c->today->endOfMonth(),
        );

        $rows = DB::table('procurement_orders')
            ->select(
                DB::raw('DATE(created_at) as day'),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(COALESCE(CAST(total AS DECIMAL(15,2)), 0)) as value')
            )
            ->whereBetween('created_at', [$start, $end])
            ->whereNull('deleted_at')
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $days = [];

        // A single month reads best as day numbers; a cross-month range needs the month name.
        $labelFormat = $start->format('Y-m') === $end->format('Y-m') ? 'd' : 'M d';

        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $days[] = [
                'date' => $day->format($labelFormat),
                'orders' => $row ? (int) $row->orders : 0,
                'value' => $row ? round((float) $row->value, 2) : 0,
            ];
        }

        $monthTotal = $rows->sum('value');
        $monthOrders = $rows->sum('orders');
        $filtered = $c->createdFrom !== null || $c->createdTo !== null;

        return [
            'days' => $days,
            'month_total' => number_format((float) $monthTotal, 2),
            'month_orders' => (int) $monthOrders,
            'title' => $filtered ? 'Procurement orders by day' : 'This month procurement',
            'period_label' => $filtered ? 'Selected period' : 'This month',
        ];
    }

    /** @param  list<string>  $permissions */
    private function anyCapable(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->access->capable($user, $permission, includeImplied: false)) {
                return true;
            }
        }

        return false;
    }
}
