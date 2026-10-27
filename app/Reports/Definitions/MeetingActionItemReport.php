<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;

final class MeetingActionItemReport extends Report
{
    public function key(): string
    {
        return 'meeting-actions';
    }

    public function title(): string
    {
        return 'Meeting action-item report';
    }

    public function description(): string
    {
        return 'Action items agreed in meetings: who owns them, what is overdue, and which were promoted to tasks and finished.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['meetings.view'];
    }

    public function defaultPreset(): string
    {
        return 'last_30_days';
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $closed = Support::actionClosed();
        $taskClosed = Support::taskClosed();
        $cap = (int) config('reports.aggregate_limit', 50000);

        // Items of meetings held (or scheduled) in the period.
        $items = $ctx->applyPeriod($q->actionItems(), 'meetings.starts_at', true)
            ->leftJoin('tasks', 'tasks.id', '=', 'meeting_action_items.task_id')
            ->select(
                'meeting_action_items.id', 'meeting_action_items.title', 'meeting_action_items.status', 'meeting_action_items.due_date',
                'meeting_action_items.owner_user_id', 'meeting_action_items.task_id',
                'meetings.id as meeting_id', 'meetings.meeting_number', 'meetings.title as meeting_title', 'meetings.starts_at',
                'tasks.status as task_status'
            )
            ->limit($cap + 1)
            ->get();

        $capped = $items->count() > $cap;
        $items = $items->take($cap);

        $blank = fn (): array => ['total' => 0, 'closed' => 0, 'open' => 0, 'overdue' => 0, 'promoted' => 0];
        $all = $blank();
        $noOwner = 0;
        $noDate = 0;
        $byOwner = [];
        $byMeeting = [];
        $list = [];

        foreach ($items as $i) {
            // Done when its own status says so, or when the task it was promoted to is finished.
            $isClosed = in_array($i->status, $closed, true) || ($i->task_id !== null && in_array($i->task_status, $taskClosed, true));
            $overdue = ! $isClosed && $i->due_date !== null && $i->due_date < $today;
            $promoted = $i->task_id !== null;
            $ownerKey = (int) ($i->owner_user_id ?? 0);
            $meetingKey = (int) $i->meeting_id;

            $apply = function (array &$b) use ($isClosed, $overdue, $promoted): void {
                $b['total']++;
                $b['closed'] += $isClosed ? 1 : 0;
                $b['open'] += $isClosed ? 0 : 1;
                $b['overdue'] += $overdue ? 1 : 0;
                $b['promoted'] += $promoted ? 1 : 0;
            };

            $byOwner[$ownerKey] ??= $blank();
            $byMeeting[$meetingKey] ??= $blank() + ['number' => $i->meeting_number, 'title' => $i->meeting_title, 'date' => Support::date($i->starts_at)];
            $apply($all);
            $apply($byOwner[$ownerKey]);
            $apply($byMeeting[$meetingKey]);

            $noOwner += $i->owner_user_id === null && ! $isClosed ? 1 : 0;
            $noDate += $i->due_date === null && ! $isClosed ? 1 : 0;

            if (! $isClosed) {
                $list[] = [
                    '_rank' => $overdue ? 0 : 1,
                    '_due' => (string) ($i->due_date ?? '9999-12-31'),
                    'meeting' => Support::link((string) $i->meeting_number, '/meetings/'.$i->meeting_id),
                    'title' => $i->title,
                    'owner_id' => $ownerKey,
                    'due' => Support::date($i->due_date),
                    'late' => $overdue ? (int) Support::days($i->due_date, $today) : '—',
                    'status' => Support::humanize($i->status),
                    'task' => $promoted ? Support::link('Task', '/tasks/'.$i->task_id) : '—',
                ];
            }
        }

        $names = Support::userNames(array_keys($byOwner));

        $r = ReportResult::make()
            ->card('Action items', $all['total'])
            ->card('Completed', Support::pct($all['closed'], $all['total']), $all['closed'].' of '.$all['total'], 'good')
            ->card('Open', $all['open'])
            ->card('Overdue', $all['overdue'], null, $all['overdue'] > 0 ? 'bad' : 'good')
            ->card('Promoted to tasks', $all['promoted'], Support::pct($all['promoted'], $all['total']).' of all items')
            ->card('Open without owner or date', $noOwner + $noDate, $noOwner.' no owner, '.$noDate.' no due date', $noOwner + $noDate > 0 ? 'warn' : 'good');

        $ownerRows = [];

        foreach ($byOwner as $id => $b) {
            $ownerRows[] = [
                'owner' => $id === 0 ? 'No owner' : ($names[$id] ?? 'User #'.$id),
                'total' => $b['total'], 'closed' => $b['closed'], 'open' => $b['open'], 'overdue' => $b['overdue'],
                'rate' => Support::pct($b['closed'], $b['total']),
            ];
        }

        usort($ownerRows, fn (array $a, array $b) => strcasecmp($a['owner'], $b['owner']));
        $r->section('By owner', ['owner' => 'Owner', 'total' => 'Items', 'closed' => 'Completed', 'open' => 'Open', 'overdue' => 'Overdue', 'rate' => 'Completion'], $ownerRows);

        $meetingRows = [];

        foreach ($byMeeting as $id => $b) {
            $meetingRows[] = [
                'date' => $b['date'],
                'meeting' => Support::link($b['number'].' · '.$b['title'], '/meetings/'.$id),
                'total' => $b['total'], 'closed' => $b['closed'], 'open' => $b['open'], 'overdue' => $b['overdue'], 'promoted' => $b['promoted'],
            ];
        }

        usort($meetingRows, fn (array $a, array $b) => strcmp($b['date'], $a['date']));
        $truncatedMeetings = count($meetingRows) > $ctx->limit;
        $r->section('By meeting', [
            'date' => 'Date', 'meeting' => 'Meeting', 'total' => 'Items', 'closed' => 'Completed', 'open' => 'Open', 'overdue' => 'Overdue', 'promoted' => 'Promoted to tasks',
        ], array_slice($meetingRows, 0, $ctx->limit), null, $truncatedMeetings);

        usort($list, fn (array $a, array $b) => [$a['_rank'], $a['_due']] <=> [$b['_rank'], $b['_due']]);
        $truncated = count($list) > $ctx->limit;
        $list = array_map(function (array $row) use ($names): array {
            $row['owner'] = $row['owner_id'] === 0 ? 'No owner' : ($names[$row['owner_id']] ?? '—');
            unset($row['_rank'], $row['_due'], $row['owner_id']);

            return $row;
        }, array_slice($list, 0, $ctx->limit));

        $r->section('Open action items', [
            'meeting' => 'Meeting', 'title' => 'Action', 'owner' => 'Owner', 'due' => 'Due', 'late' => 'Days late', 'status' => 'Status', 'task' => 'Linked task',
        ], $list, 'Overdue first. An item counts as completed when its status is closed, or when the task it was promoted to is finished.', $truncated);

        if ($capped) {
            $r->note('More than '.number_format($cap).' action items matched; the figures cover the first '.number_format($cap).'.');
        }

        return $r;
    }
}
