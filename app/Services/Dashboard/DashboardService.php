<?php

namespace App\Services\Dashboard;

use App\Authorization\AccessResolver;
use App\Models\OrganizationalUnit;
use App\Models\Task;
use App\Models\TaskStatusHistory;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;


final class DashboardService
{
    /** Panel widgets: key => [label, permissions of which at least one is needed (empty = anyone)]. */
    private const PANELS = [
        'panel.my_work' => ['My work', ['tasks.view']],
        'panel.deadlines' => ['Upcoming deadlines', ['tasks.view']],
        'panel.attention' => ['Needs attention', ['tasks.view', 'tickets.view']],
        'panel.activity' => ['Recent activity', ['tasks.view', 'tickets.view']],
        'panel.notifications' => ['Notifications and reminders', []],
        'panel.team_performance' => ['Team and department performance', ['tasks.view']],
        'panel.chart_tasks' => ['Tasks by status', ['tasks.view']],
        'panel.chart_tickets' => ['Open tickets by severity', ['tickets.view']],
        'panel.chart_weekly' => ['This week: deliverables by status', ['weekly_plans.view']],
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

        foreach ($widgetKeys as $key) {
            if (isset(self::PANELS[$key])) {
                $panels[$key] = $this->panel($key, $c);

                continue;
            }

            $metric = $this->metrics->get($key);

            if ($metric !== null) {
                $metrics[] = [
                    'key' => $metric->key,
                    'label' => $metric->label,
                    'group' => $metric->group,
                    'tone' => $metric->tone,
                    'hint' => $metric->hint,
                    'value' => $metric->count($c),
                    'href' => $metric->href($c),
                ];
            }
        }

        return ['metrics' => $metrics, 'panels' => $panels, 'generated_at' => now()->toIso8601String()];
    }

    private function panel(string $key, DashboardContext $c): mixed
    {
        return match ($key) {
            'panel.my_work' => $this->myWork($c),
            'panel.deadlines' => $this->deadlines($c),
            'panel.attention' => $this->attention($c),
            'panel.activity' => $this->activity($c),
            'panel.notifications' => $this->notifications($c),
            'panel.team_performance' => $this->teamPerformance($c),
            'panel.chart_tasks' => $this->taskStatusChart($c),
            'panel.chart_tickets' => $this->ticketSeverityChart($c),
            'panel.chart_weekly' => $this->weeklyChart($c),
        };
    }

    private function limit(): int
    {
        return max(1, (int) config('dashboard.list_limit', 6));
    }

    /** @return array{href: string, rows: list<array<string, mixed>>} */
    private function myWork(DashboardContext $c): array
    {
        $rows = $this->q->openTasks(new DashboardContext($c->user, true, $c->unitId))
            ->with('project:id,project_number,name')
            ->orderBy('tasks.due_date')->orderBy('tasks.id')
            ->limit($this->limit())
            ->get();

        return ['href' => '/tasks?mine=1&open=1', 'rows' => $this->taskRows($rows, $c)];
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

        if ($this->access->capable($c->user, 'tasks.view')) {
            $overdue = $this->metrics->get('tasks.overdue');
            $blocked = $this->metrics->get('tasks.blocked');

            foreach ($overdue->builder($c)->orderBy('tasks.due_date')->limit($limit)->get(['tasks.id', 'tasks.task_number', 'tasks.title', 'tasks.due_date']) as $t) {
                $items[] = ['type' => 'Overdue task', 'tone' => 'danger', 'title' => "{$t->task_number} · {$t->title}", 'meta' => 'Due '.$t->due_date?->toDateString(), 'href' => '/tasks/'.$t->id];
            }

            foreach ($blocked->builder($c)->orderBy('tasks.due_date')->limit($limit)->get(['tasks.id', 'tasks.task_number', 'tasks.title', 'tasks.due_date']) as $t) {
                $items[] = ['type' => 'Blocked task', 'tone' => 'warning', 'title' => "{$t->task_number} · {$t->title}", 'meta' => 'Due '.$t->due_date?->toDateString(), 'href' => '/tasks/'.$t->id];
            }
        }

        if ($this->access->capable($c->user, 'tickets.view')) {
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

        if ($this->access->capable($c->user, 'tasks.view')) {
            $taskLabels = $this->statuses->labels('task');
            $visible = $this->q->tasks(new DashboardContext($c->user, false, $c->unitId))->select('tasks.id');

            TaskStatusHistory::query()->whereIn('task_id', $visible)->with(['task:id,task_number,title', 'changedBy:id,name'])
                ->latest('id')->limit($limit)->get()
                ->each(function (TaskStatusHistory $h) use (&$events, $taskLabels): void {
                    $events[] = [
                        'at' => $h->created_at?->toIso8601String(),
                        'text' => ($h->changedBy?->name ?? 'System').' moved '.($h->task?->task_number ?? 'a task').' to '.($taskLabels[$h->to_status] ?? $h->to_status),
                        'href' => $h->task_id ? '/tasks/'.$h->task_id : null,
                    ];
                });
        }

        if ($this->access->capable($c->user, 'tickets.view')) {
            $ticketLabels = $this->statuses->labels('ticket');
            $visible = $this->q->tickets(new DashboardContext($c->user, false, $c->unitId))->select('tickets.id');

            TicketStatusHistory::query()->whereIn('ticket_id', $visible)->with(['ticket:id,ticket_number,title', 'changedBy:id,name'])
                ->latest('id')->limit($limit)->get()
                ->each(function (TicketStatusHistory $h) use (&$events, $ticketLabels): void {
                    $events[] = [
                        'at' => $h->created_at?->toIso8601String(),
                        'text' => ($h->changedBy?->name ?? 'System').' moved '.($h->ticket?->ticket_number ?? 'a ticket').' to '.($ticketLabels[$h->to_status] ?? $h->to_status),
                        'href' => $h->ticket_id ? '/tickets/'.$h->ticket_id : null,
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

        return [
            'unread' => (int) $unread->count(),
            'items' => $c->user->unreadNotifications()->latest()->limit($this->limit())->get()
                ->map(fn ($n) => [
                    'id' => (string) $n->id,
                    'title' => (string) ($n->data['title'] ?? 'Notification'),
                    'body' => isset($n->data['body']) ? (string) $n->data['body'] : null,
                    'href' => isset($n->data['url']) && is_string($n->data['url']) && str_starts_with($n->data['url'], '/') ? $n->data['url'] : null,
                    'at' => $n->created_at?->toIso8601String(),
                ])->all(),
        ];
    }

    /**
     * Per organizational unit, over tasks the viewer can see. On-time rate = tasks completed in the window that
     * finished on or before their deadline, divided by tasks completed in the window.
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
            ->selectRaw("SUM(CASE WHEN tasks.status IN ({$in($done)}) AND tasks.completed_at >= ? AND DATE(tasks.completed_at) <= tasks.due_date THEN 1 ELSE 0 END) as on_time_count", [...$done, $since])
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
                'on_time_rate' => (int) $r->completed_count > 0 ? (int) round(100 * (int) $r->on_time_count / (int) $r->completed_count) : null,
                'href' => '/tasks?'.http_build_query(['unit' => (int) $r->unit_id, 'open' => 1]),
            ])->all();

        return ['rows' => $rows, 'window_days' => $days];
    }

    /** @return list<array{key: string, label: string, value: int, href: string}> */
    private function taskStatusChart(DashboardContext $c): array
    {
        $labels = $this->statuses->labels('task');
        $counts = $this->q->tasks($c)->reorder()->select('tasks.status')->selectRaw('COUNT(*) as total')->groupBy('tasks.status')->pluck('total', 'status');
        $out = [];

        foreach ($labels as $key => $label) {
            $out[] = ['key' => (string) $key, 'label' => (string) $label, 'value' => (int) ($counts[$key] ?? 0), 'href' => '/tasks?'.http_build_query(['status' => $key] + $c->drillParams())];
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

            $out[] = ['key' => (string) $status, 'label' => ucfirst(str_replace('_', ' ', (string) $status)), 'value' => (int) ($counts[$status] ?? 0), 'href' => '/weekly-plans?week=current'];
        }

        return $out;
    }

    /** @param  list<string>  $permissions */
    private function anyCapable(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->access->capable($user, $permission)) {
                return true;
            }
        }

        return false;
    }
}
