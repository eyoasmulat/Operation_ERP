<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;

final class DailyOperationsReport extends Report
{
    public function key(): string
    {
        return 'daily-operations';
    }

    public function title(): string
    {
        return 'Daily operations report';
    }

    public function description(): string
    {
        return 'One day at a glance: tasks due, done and late, tickets, meetings, weekly commitments, leave and attendance.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function filters(): array
    {
        return ['date', 'unit', 'project'];
    }

    public function defaultPreset(): string
    {
        return 'today';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $user = $ctx->user;
        $day = (string) $ctx->fromDate();
        $r = ReportResult::make()->skipSectionCharts();

        if ($user->can('tasks.view')) {
            $closed = Support::taskClosed();
            $open = fn () => $q->tasks()->whereNotIn('tasks.status', $closed);

            $dueToday = $open()->where('tasks.due_date', $day)->count();
            $overdue = $open()->where('tasks.due_date', '<', $day)->count();
            $blocked = $open()->where('tasks.status', 'blocked')->count();
            $done = $ctx->applyPeriod($q->tasks(), 'tasks.completed_at', true)->count();

            $r->chart('Tasks', [
                ['key' => 'active', 'label' => 'Due', 'value' => $dueToday],
                ['key' => 'completed', 'label' => 'Completed', 'value' => $done],
                ['key' => 'overdue', 'label' => 'Overdue', 'value' => $overdue],
                ['key' => 'blocked', 'label' => 'Blocked', 'value' => $blocked],
            ]);

            $this->taskSection($r, 'Tasks due on this day', $open()->where('tasks.due_date', $day), $ctx);
            $this->taskSection($r, 'Tasks completed on this day', $ctx->applyPeriod($q->tasks(), 'tasks.completed_at', true), $ctx);
            $this->taskSection($r, 'Overdue tasks', $open()->where('tasks.due_date', '<', $day), $ctx, 'Open tasks due before this day, oldest first.');
        }

        if ($user->can('tickets.view')) {
            $opened = $q->tickets()->where('tickets.reported_on', $day)->count();
            $resolved = $ctx->applyPeriod($q->tickets(), 'tickets.resolved_at', true)->count();
            $critical = $q->tickets()
                ->whereNotIn('tickets.status', Support::ticketClosed())
                ->whereIn('tickets.severity', Support::highSeverity())
                ->count();

            $r->chart('Tickets', [
                ['key' => 'active', 'label' => 'Reported', 'value' => $opened],
                ['key' => 'resolved', 'label' => 'Resolved', 'value' => $resolved],
                ['key' => 'critical', 'label' => 'Open high severity', 'value' => $critical],
            ]);

            $this->ticketSection($r, 'Tickets reported on this day', $q->tickets()->where('tickets.reported_on', $day), $ctx);
            $this->ticketSection(
                $r,
                'Open high-severity tickets',
                $q->tickets()->whereNotIn('tickets.status', Support::ticketClosed())->whereIn('tickets.severity', Support::highSeverity()),
                $ctx,
            );
        }

        if ($user->can('meetings.view')) {
            $rows = $ctx->applyPeriod($q->meetings(), 'meetings.starts_at', true)
                ->select('meetings.id', 'meetings.meeting_number', 'meetings.title', 'meetings.starts_at', 'meetings.ends_at', 'meetings.location', 'meetings.status', 'meetings.organizer_user_id')
                ->orderBy('meetings.starts_at')
                ->limit($ctx->limit)
                ->get();
            $names = Support::userNames($rows->pluck('organizer_user_id'));

            $r->card('Meetings', $rows->count());
            $r->section('Meetings on this day', [
                'time' => 'Time', 'number' => 'Meeting', 'title' => 'Title', 'location' => 'Location', 'organizer' => 'Organizer', 'status' => 'Status',
            ], $rows->map(fn ($m) => [
                'time' => Support::time($m->starts_at).($m->ends_at ? ' – '.Support::time($m->ends_at) : ''),
                'number' => Support::link((string) $m->meeting_number, '/meetings/'.$m->id),
                'title' => $m->title,
                'location' => $m->location ?: '—',
                'organizer' => $names[(int) $m->organizer_user_id] ?? '—',
                'status' => Support::statusLabel('meeting', $m->status),
            ])->all());
        }

        if ($user->can('weekly_plans.view')) {
            $rows = $q->commitments()
                ->where('weekly_commitments.due_date', $day)
                ->select('weekly_commitments.id', 'weekly_commitments.title', 'weekly_commitments.status', 'weekly_commitments.assignee_user_id', 'weekly_plans.id as plan_id', 'weekly_plans.plan_number')
                ->orderBy('weekly_commitments.id')
                ->limit($ctx->limit)
                ->get();
            $names = Support::userNames($rows->pluck('assignee_user_id'));
            $notDone = $rows->filter(fn ($c) => ! in_array($c->status, Support::commitmentClosed(), true))->count();

            $r->card('Weekly commitments due', $rows->count(), $notDone.' not yet closed', $notDone > 0 ? 'warn' : 'neutral');
            $r->section('Weekly commitments due on this day', [
                'plan' => 'Plan', 'title' => 'Commitment', 'assignee' => 'Assignee', 'status' => 'Status',
            ], $rows->map(fn ($c) => [
                'plan' => Support::link((string) $c->plan_number, '/weekly-plans/'.$c->plan_id),
                'title' => $c->title,
                'assignee' => $c->assignee_user_id ? ($names[(int) $c->assignee_user_id] ?? '—') : 'Unassigned',
                'status' => Support::humanize($c->status),
            ])->all());
        }

        if ($user->can('leave.view')) {
            $rows = $q->leave()
                ->join('employee_profiles as e', 'e.id', '=', 'leave_requests.employee_profile_id')
                ->join('leave_types as lt', 'lt.id', '=', 'leave_requests.leave_type_id')
                ->where('leave_requests.status', 'approved')
                ->where('leave_requests.start_date', '<=', $day)
                ->whereRaw('coalesce(leave_requests.actual_return_date, leave_requests.end_date) >= ?', [$day])
                ->select('e.id as employee_id', 'e.full_name', 'lt.name as leave_type', 'leave_requests.start_date', 'leave_requests.end_date', 'leave_requests.is_half_day')
                ->orderBy('e.full_name')
                ->limit($ctx->limit)
                ->get();

            $r->card('People on leave', $rows->count());
            $r->section('People on approved leave', [
                'employee' => 'Employee', 'type' => 'Leave type', 'from' => 'From', 'to' => 'To', 'half' => 'Half day',
            ], $rows->map(fn ($l) => [
                'employee' => Support::link((string) $l->full_name, '/employees/'.$l->employee_id),
                'type' => $l->leave_type,
                'from' => Support::date($l->start_date),
                'to' => Support::date($l->end_date),
                'half' => $l->is_half_day ? 'Yes' : 'No',
            ])->all());
        }

        if ($user->can('attendance.view')) {
            $rows = $q->attendance()
                ->where('attendance_records.work_date', $day)
                ->selectRaw('attendance_records.status as status, count(*) as total, sum(case when attendance_records.late_minutes > 0 then 1 else 0 end) as late')
                ->groupBy('attendance_records.status')
                ->orderBy('attendance_records.status')
                ->get();

            if ($rows->isEmpty()) {
                $r->card('Attendance records', 0);
            } else {
                $r->chart('Attendance', $rows->map(fn ($a) => [
                    'key' => (string) $a->status,
                    'label' => Support::humanize($a->status),
                    'value' => (int) $a->total,
                ])->all());
            }
            $r->section('Attendance on this day', [
                'status' => 'Status', 'total' => 'Employees', 'late' => 'Late arrivals',
            ], $rows->map(fn ($a) => [
                'status' => Support::humanize($a->status),
                'total' => (int) $a->total,
                'late' => (int) $a->late,
            ])->all());
        }

        if (! $r->hasContent()) {
            $r->note('Your role does not include access to any module covered by this report.');
        }

        return $r;
    }
}
