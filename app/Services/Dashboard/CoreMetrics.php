<?php

namespace App\Services\Dashboard;

/** The operational KPIs from SRS 5.1. */
final class CoreMetrics
{
    public function __construct(
        private readonly DashboardQueries $q,
        private readonly StatusSemantics $s,
    ) {}

    public function register(MetricRegistry $r): void
    {
        $first = fn (string $module, string $semantic): string => $this->s->keys($module, $semantic)[0] ?? $semantic;

        // Projects
        $r->register(new Metric('projects.active', 'Active projects', 'Projects', 'projects.view', '/projects',
            fn (DashboardContext $c) => $this->q->openProjects($c),
            ['open' => 1], tone: 'primary'));

        $r->register(new Metric('projects.at_risk', 'Projects at risk', 'Projects', 'projects.view', '/projects',
            fn (DashboardContext $c) => $this->q->constrainProjectsAtRisk($this->q->projects($c)),
            ['risk' => 1], tone: 'warning', hint: 'Marked at risk, or open past the planned end date'));

        // Tasks
        $r->register(new Metric('tasks.active', 'Active tasks', 'Tasks', 'tasks.view', '/tasks',
            fn (DashboardContext $c) => $this->q->openTasks($c),
            ['open' => 1], tone: 'primary'));

        $r->register(new Metric('tasks.in_progress', 'In progress', 'Tasks', 'tasks.view', '/tasks',
            fn (DashboardContext $c) => $this->q->tasks($c)->whereIn('tasks.status', $this->s->safe($this->s->keys('tasks', 'in_progress'))),
            ['status' => $first('tasks', 'in_progress')]));

        $r->register(new Metric('tasks.completed', 'Completed', 'Tasks', 'tasks.view', '/tasks',
            fn (DashboardContext $c) => $this->q->tasks($c)->whereIn('tasks.status', $this->s->safe($this->s->keys('tasks', 'completed'))),
            ['status' => $first('tasks', 'completed')], tone: 'success'));

        $r->register(new Metric('tasks.overdue', 'Overdue tasks', 'Tasks', 'tasks.view', '/tasks',
            fn (DashboardContext $c) => $this->q->openTasks($c)->where('tasks.due_date', '<', $c->today->toDateString()),
            ['deadline' => 'overdue'], tone: 'danger'));

        $r->register(new Metric('tasks.blocked', 'Blocked tasks', 'Tasks', 'tasks.view', '/tasks',
            fn (DashboardContext $c) => $this->q->tasks($c)->whereIn('tasks.status', $this->s->safe($this->s->keys('tasks', 'blocked'))),
            ['status' => $first('tasks', 'blocked')], tone: 'warning'));

        $r->register(new Metric('tasks.due_soon', 'Upcoming deadlines', 'Tasks', 'tasks.view', '/tasks',
            fn (DashboardContext $c) => $this->q->openTasks($c)->whereBetween('tasks.due_date', [
                $c->today->toDateString(),
                $c->today->addDays((int) config('tasks.due_soon_days', 3))->toDateString(),
            ]),
            ['deadline' => 'soon'], hint: 'Due within '.(int) config('tasks.due_soon_days', 3).' days'));

        // Always about the viewer: tasks they are the named reviewer on.
        $r->register(new Metric('tasks.awaiting_review', 'Tasks awaiting my review', 'Approvals', 'tasks.view', '/tasks',
            fn (DashboardContext $c) => $this->q->tasks($c, false)
                ->whereIn('tasks.status', $this->s->safe($this->s->keys('tasks', 'review')))
                ->where('tasks.reviewer_user_id', $c->user->id),
            ['awaiting' => 1], carriesMine: false, tone: 'primary'));

        // Tickets
        $r->register(new Metric('tickets.open', 'Open tickets', 'Tickets', 'tickets.view', '/tickets',
            fn (DashboardContext $c) => $this->q->openTickets($c),
            ['open' => 1], tone: 'primary'));

        $r->register(new Metric('tickets.critical', 'Critical tickets', 'Tickets', 'tickets.view', '/tickets',
            fn (DashboardContext $c) => $this->q->openTickets($c)->where('tickets.severity', 'critical'),
            ['open' => 1, 'severity' => 'critical'], tone: 'danger'));

        $r->register(new Metric('tickets.overdue', 'Tickets past target date', 'Tickets', 'tickets.view', '/tickets',
            fn (DashboardContext $c) => $this->q->openTickets($c)->where('tickets.target_resolution_on', '<', $c->today->toDateString()),
            ['deadline' => 'overdue'], tone: 'warning'));

        // Weekly deliverables (this week's plans). Counts are commitments; the list opens the plans that hold them.
        $weekHint = 'Deliverables in plans running this week';

        $r->register(new Metric('weekly.planned', 'Weekly planned deliverables', 'Weekly plan', 'weekly_plans.view', '/weekly-plans',
            fn (DashboardContext $c) => $this->q->commitments($c),
            ['week' => 'current'], carriesMine: false, hint: $weekHint));

        $r->register(new Metric('weekly.approved', 'Weekly approved deliverables', 'Weekly plan', 'weekly_plans.view', '/weekly-plans',
            fn (DashboardContext $c) => $this->q->commitments($c)->whereIn('weekly_commitments.status', $this->s->safe($this->s->keys('weekly_commitments', 'approved'))),
            ['week' => 'current'], carriesMine: false, tone: 'success', hint: $weekHint));

        $r->register(new Metric('weekly.awaiting_review', 'Deliverables awaiting review', 'Weekly plan', 'weekly_plans.view', '/weekly-plans',
            fn (DashboardContext $c) => $this->q->commitments($c)->whereIn('weekly_commitments.status', $this->s->safe($this->s->keys('weekly_commitments', 'submitted'))),
            ['week' => 'current'], carriesMine: false, tone: 'warning', hint: $weekHint));

        $r->register(new Metric('weekly.plans_pending', 'Plans pending approval', 'Approvals', 'weekly_plans.view', '/weekly-plans',
            fn (DashboardContext $c) => $this->q->plans($c)->whereIn('weekly_plans.status', $this->s->safe($this->s->keys('weekly_plans', 'pending'))),
            ['status' => $first('weekly_plans', 'pending')], carriesMine: false, tone: 'primary'));
    }
}
