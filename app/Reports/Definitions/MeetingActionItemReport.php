<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class MeetingActionItemReport extends Report
{
    public function key(): string
    {
        return 'meeting-actions';
    }

    public function title(): string
    {
        return 'Meeting Report';
    }

    public function description(): string
    {
        return 'A complete list of meetings, including meeting details, organizers, participants, and action items.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['meetings.view'];
    }

    /**
     * Display all meetings by default.
     */
    public function defaultPreset(): string
    {
        return 'all';
    }

    /**
     * Supported report filters.
     *
     * @return list<string>
     */
    public function filters(): array
    {
        return [
            'period',
            'unit',
            'project',
            'user',
            'meeting_status',
            'meeting_type',
            'action_item_status',
        ];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $q = $this->queries($ctx);
        $today = $ctx->todayDate();
        $todayTs = $today . ' 23:59:59';
        $nowTs = now()->toDateTimeString();
        $cap = (int) config('reports.aggregate_limit', 50000);

        $hasPeriod = $ctx->hasPeriod();
        $from = $ctx->fromDate() ?? $today;
        $to = $ctx->toDate() ?? $today;

        /*
         * Query meetings within period (if filtered) applying access rules.
         */
        $meetingsQuery = $this->queries($ctx)->meetings();
        if ($hasPeriod) {
            $meetingsQuery->where('meetings.starts_at', '>=', $ctx->fromTs())
                ->where('meetings.starts_at', '<=', $ctx->toTs());
        }

        $meetings = $meetingsQuery
            ->leftJoin('organizational_units', 'organizational_units.id', '=', 'meetings.organizational_unit_id')
            ->leftJoin('projects', 'projects.id', '=', 'meetings.project_id')
            ->select([
                'meetings.id',
                'meetings.meeting_number',
                'meetings.title',
                'meetings.description',
                'meetings.starts_at',
                'meetings.ends_at',
                'meetings.location',
                'meetings.organizational_unit_id',
                'meetings.project_id',
                'meetings.crm_context_type',
                'meetings.lead_id',
                'meetings.organization_id',
                'meetings.customer_id',
                'meetings.organizer_user_id',
                'meetings.status',
                'meetings.created_at',
                'organizational_units.name as unit_name',
                'projects.project_number',
                'projects.name as project_name',
            ])
            ->selectSub(
                DB::table('meeting_participants')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('meeting_participants.meeting_id', 'meetings.id'),
                'participants_count'
            )
            ->selectSub(
                DB::table('meeting_action_items')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('meeting_action_items.meeting_id', 'meetings.id'),
                'action_items_count'
            )
            ->orderByDesc('meetings.starts_at')
            ->orderByDesc('meetings.id')
            ->limit($cap + 1)
            ->get();

        $truncated = $meetings->count() > $ctx->limit;
        $allMeetings = $meetings->take($cap);
        $meetingIds = $allMeetings->pluck('id')->map(fn($id) => (int) $id)->all();

        $r = ReportResult::make()->skipSectionCharts();

        // If no meetings found
        if ($allMeetings->isEmpty()) {
            $this->buildEmptyStateCards($r);
            $this->buildEmptyStateSections($r, $ctx->limit);
            $r->note('Reporting period: ' . ($hasPeriod ? $ctx->periodLabel() : 'All Dates') . '. No accessible meetings found matching the selected filters.');

            return $r;
        }

        /*
         * Query participants and action items for the retrieved meetings.
         */
        $participants = DB::table('meeting_participants')
            ->whereIn('meeting_id', $meetingIds)
            ->select(['id', 'meeting_id', 'user_id', 'role'])
            ->get();

        $participantsByMeeting = [];
        $meetingsAttendedByUser = [];
        foreach ($participants as $p) {
            $mid = (int) $p->meeting_id;
            $uid = (int) $p->user_id;
            $participantsByMeeting[$mid][] = $uid;
            $meetingsAttendedByUser[$uid] = ($meetingsAttendedByUser[$uid] ?? 0) + 1;
        }

        $actionItemsQuery = DB::table('meeting_action_items')
            ->leftJoin('tasks', 'tasks.id', '=', 'meeting_action_items.task_id')
            ->whereIn('meeting_action_items.meeting_id', $meetingIds)
            ->select([
                'meeting_action_items.id',
                'meeting_action_items.meeting_id',
                'meeting_action_items.title',
                'meeting_action_items.notes',
                'meeting_action_items.owner_user_id',
                'meeting_action_items.due_date',
                'meeting_action_items.status',
                'meeting_action_items.task_id',
                'meeting_action_items.sort_order',
                'meeting_action_items.created_at',
                'meeting_action_items.updated_at',
                'tasks.task_number',
                'tasks.completed_at as task_completed_at',
                'tasks.status as task_status',
            ]);

        if ($ctx->actionItemStatus !== null) {
            $closedStatusList = Support::actionClosed();
            if ($ctx->actionItemStatus === 'open') {
                $actionItemsQuery->where('meeting_action_items.status', 'open');
            } elseif ($ctx->actionItemStatus === 'in_progress') {
                $actionItemsQuery->where('meeting_action_items.status', 'in_progress');
            } elseif ($ctx->actionItemStatus === 'done') {
                $actionItemsQuery->whereIn('meeting_action_items.status', ['done', 'completed']);
            } elseif ($ctx->actionItemStatus === 'overdue') {
                $actionItemsQuery->whereNotIn('meeting_action_items.status', $closedStatusList)
                    ->whereNotNull('meeting_action_items.due_date')
                    ->where('meeting_action_items.due_date', '<', $today);
            }
        }

        $actionItems = $actionItemsQuery->get();

        $actionItemsByMeeting = [];
        $actionItemsCompletedByMeeting = [];
        $actionItemsPendingByMeeting = [];
        $actionItemsOverdueByMeeting = [];

        $totalActionItems = $actionItems->count();
        $completedActionItems = 0;
        $pendingActionItems = 0;
        $overdueActionItems = 0;

        $closedActionStatuses = Support::actionClosed();

        foreach ($actionItems as $ai) {
            $mid = (int) $ai->meeting_id;
            $actionItemsByMeeting[$mid][] = $ai;

            $isDone = in_array($ai->status, $closedActionStatuses, true) || ($ai->task_completed_at !== null);
            $isOverdue = !$isDone && !in_array($ai->status, $closedActionStatuses, true) && $ai->due_date !== null && $ai->due_date < $today;

            if ($isDone) {
                $completedActionItems++;
                $actionItemsCompletedByMeeting[$mid] = ($actionItemsCompletedByMeeting[$mid] ?? 0) + 1;
            } else {
                $pendingActionItems++;
                $actionItemsPendingByMeeting[$mid] = ($actionItemsPendingByMeeting[$mid] ?? 0) + 1;
                if ($isOverdue) {
                    $overdueActionItems++;
                    $actionItemsOverdueByMeeting[$mid] = ($actionItemsOverdueByMeeting[$mid] ?? 0) + 1;
                }
            }
        }

        /*
         * Lookup users and organizational units.
         */
        $organizerIds = $allMeetings->pluck('organizer_user_id')->filter()->unique()->map(fn($id) => (int) $id)->all();
        $participantUserIds = $participants->pluck('user_id')->filter()->unique()->map(fn($id) => (int) $id)->all();
        $actionItemOwnerIds = $actionItems->pluck('owner_user_id')->filter()->unique()->map(fn($id) => (int) $id)->all();

        $allUserIds = array_values(array_unique([...$organizerIds, ...$participantUserIds, ...$actionItemOwnerIds]));
        $users = Support::userNames($allUserIds);

        $unitIds = $allMeetings->pluck('organizational_unit_id')->filter()->unique()->map(fn($id) => (int) $id)->all();
        $units = Support::unitNames($unitIds);

        /*
         * Compute Metrics across the meetings.
         */
        $totalMeetings = $allMeetings->count();
        $withProjects = 0;
        $withParticipants = 0;
        $completedMeetings = 0;
        $scheduledMeetings = 0;
        $draftMeetings = 0;
        $cancelledMeetings = 0;
        $totalParticipants = 0;
        $meetingsWithActionItems = 0;

        $totalDurationMinutes = 0;
        $meetingsWithDurationCount = 0;

        $statusCounts = ['draft' => 0, 'scheduled' => 0, 'completed' => 0, 'cancelled' => 0];
        $deptMeetingCounts = [];
        $projectMeetingCounts = [];
        $monthlyTrend = [];

        // For Department Productivity table
        $deptProductivity = [];

        // For Employee Participation table
        $employeeStats = [];

        foreach ($allMeetings as $m) {
            $mid = (int) $m->id;
            $pCount = (int) $m->participants_count;
            $aiCount = (int) $m->action_items_count;

            $status = (string) ($m->status ?: 'scheduled');
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;

            if ($m->project_id) {
                $withProjects++;
                $projLabel = $m->project_number ? $m->project_number . ' · ' . $m->project_name : 'Project #' . $m->project_id;
                $projectMeetingCounts[$projLabel] = ($projectMeetingCounts[$projLabel] ?? 0) + 1;
            }

            if ($pCount > 0) {
                $withParticipants++;
                $totalParticipants += $pCount;
            }

            if ($status === 'completed') {
                $completedMeetings++;
            } elseif ($status === 'scheduled') {
                $scheduledMeetings++;
            } elseif ($status === 'draft') {
                $draftMeetings++;
            } elseif ($status === 'cancelled') {
                $cancelledMeetings++;
            }

            if ($aiCount > 0) {
                $meetingsWithActionItems++;
            }

            // Duration calculation
            $durationMinutes = 0;
            if ($m->starts_at && $m->ends_at) {
                $start = Carbon::parse($m->starts_at);
                $end = Carbon::parse($m->ends_at);
                if ($end->greaterThanOrEqualTo($start)) {
                    $durationMinutes = $start->diffInMinutes($end);
                    $totalDurationMinutes += $durationMinutes;
                    $meetingsWithDurationCount++;
                }
            }

            // Department grouping
            $deptName = $m->unit_name ?: ($m->project_id ? 'Project Delivery' : 'General / Other');
            $deptMeetingCounts[$deptName] = ($deptMeetingCounts[$deptName] ?? 0) + 1;

            $deptProductivity[$deptName] ??= [
                'total_meetings' => 0,
                'total_minutes' => 0,
                'without_participants' => 0,
                'without_action_items' => 0,
                'completed' => 0,
            ];
            $deptProductivity[$deptName]['total_meetings']++;
            $deptProductivity[$deptName]['total_minutes'] += $durationMinutes;
            if ($pCount === 0) {
                $deptProductivity[$deptName]['without_participants']++;
            }
            if ($aiCount === 0) {
                $deptProductivity[$deptName]['without_action_items']++;
            }
            if ($status === 'completed') {
                $deptProductivity[$deptName]['completed']++;
            }

            // Monthly Trend
            if ($m->starts_at) {
                $monthKey = Carbon::parse($m->starts_at)->format('Y-m');
                $monthlyTrend[$monthKey] = ($monthlyTrend[$monthKey] ?? 0) + 1;
            }

            // Organizer tracking
            if ($m->organizer_user_id) {
                $oid = (int) $m->organizer_user_id;
                $employeeStats[$oid] ??= [
                    'name' => $users[$oid] ?? 'User #' . $oid,
                    'dept' => $deptName,
                    'organized' => 0,
                    'attended' => 0,
                    'missed' => 0,
                    'ai_assigned' => 0,
                    'ai_completed' => 0,
                    'ai_pending' => 0,
                ];
                $employeeStats[$oid]['organized']++;
            }

            // Participant tracking
            $meetingParticipants = $participantsByMeeting[$mid] ?? [];
            foreach ($meetingParticipants as $pUserId) {
                $employeeStats[$pUserId] ??= [
                    'name' => $users[$pUserId] ?? 'User #' . $pUserId,
                    'dept' => $deptName,
                    'organized' => 0,
                    'attended' => 0,
                    'missed' => 0,
                    'ai_assigned' => 0,
                    'ai_completed' => 0,
                    'ai_pending' => 0,
                ];
                if ($status === 'completed') {
                    $employeeStats[$pUserId]['attended']++;
                }
            }
        }

        // Action Item employee tracking
        foreach ($actionItems as $ai) {
            if ($ai->owner_user_id) {
                $ownerId = (int) $ai->owner_user_id;
                $employeeStats[$ownerId] ??= [
                    'name' => $users[$ownerId] ?? 'User #' . $ownerId,
                    'dept' => 'Operations',
                    'organized' => 0,
                    'attended' => 0,
                    'missed' => 0,
                    'ai_assigned' => 0,
                    'ai_completed' => 0,
                    'ai_pending' => 0,
                ];
                $employeeStats[$ownerId]['ai_assigned']++;
                $isDone = in_array($ai->status, $closedActionStatuses, true) || ($ai->task_completed_at !== null);
                if ($isDone) {
                    $employeeStats[$ownerId]['ai_completed']++;
                } else {
                    $employeeStats[$ownerId]['ai_pending']++;
                }
            }
        }

        $avgDurationMinutes = $meetingsWithDurationCount > 0 ? (int) round($totalDurationMinutes / $meetingsWithDurationCount) : 0;
        $completionRate = $totalActionItems > 0 ? (int) round(($completedActionItems / $totalActionItems) * 100) : null;

        /*
         * Query previous period for comparisons if period active.
         */
        $prevData = null;
        $prevPeriod = $hasPeriod ? $ctx->previousPeriod() : null;
        if ($prevPeriod !== null) {
            $prevFromTs = $prevPeriod[0]->format('Y-m-d') . ' 00:00:00';
            $prevToTs = $prevPeriod[1]->format('Y-m-d') . ' 23:59:59';

            $prevMeetings = $this->queries($ctx)->meetings()
                ->where('meetings.starts_at', '>=', $prevFromTs)
                ->where('meetings.starts_at', '<=', $prevToTs)
                ->select([
                    'meetings.id',
                    'meetings.status',
                    'meetings.project_id',
                    'meetings.starts_at',
                    'meetings.ends_at',
                ])
                ->selectSub(
                    DB::table('meeting_participants')->selectRaw('COUNT(*)')->whereColumn('meeting_participants.meeting_id', 'meetings.id'),
                    'participants_count'
                )
                ->selectSub(
                    DB::table('meeting_action_items')->selectRaw('COUNT(*)')->whereColumn('meeting_action_items.meeting_id', 'meetings.id'),
                    'action_items_count'
                )
                ->get();

            $prevTotal = $prevMeetings->count();
            $prevWithProj = $prevMeetings->whereNotNull('project_id')->count();
            $prevWithParts = $prevMeetings->where('participants_count', '>', 0)->count();
            $prevCompleted = $prevMeetings->where('status', 'completed')->count();
            $prevScheduled = $prevMeetings->where('status', 'scheduled')->count();
            $prevDraft = $prevMeetings->where('status', 'draft')->count();
            $prevCancelled = $prevMeetings->where('status', 'cancelled')->count();
            $prevTotalParts = (int) $prevMeetings->sum('participants_count');
            $prevWithAI = $prevMeetings->where('action_items_count', '>', 0)->count();

            $prevTotalDur = 0;
            $prevDurCount = 0;
            foreach ($prevMeetings as $pm) {
                if ($pm->starts_at && $pm->ends_at) {
                    $pstart = Carbon::parse($pm->starts_at);
                    $pend = Carbon::parse($pm->ends_at);
                    if ($pend->greaterThanOrEqualTo($pstart)) {
                        $prevTotalDur += $pstart->diffInMinutes($pend);
                        $prevDurCount++;
                    }
                }
            }
            $prevAvgDur = $prevDurCount > 0 ? (int) round($prevTotalDur / $prevDurCount) : 0;

            $prevAIs = DB::table('meeting_action_items')
                ->whereIn('meeting_id', $prevMeetings->pluck('id')->all())
                ->select(['id', 'status', 'due_date'])
                ->get();

            $prevTotalAI = $prevAIs->count();
            $prevCompletedAI = $prevAIs->whereIn('status', $closedActionStatuses)->count();
            $prevPendingAI = $prevTotalAI - $prevCompletedAI;
            $prevOverdueAI = $prevAIs->filter(fn($ai) => !in_array($ai->status, $closedActionStatuses, true) && $ai->due_date && $ai->due_date < $today)->count();
            $prevAIRate = $prevTotalAI > 0 ? (int) round(($prevCompletedAI / $prevTotalAI) * 100) : null;

            $prevData = [
                'total' => $prevTotal,
                'with_project' => $prevWithProj,
                'with_participants' => $prevWithParts,
                'completed' => $prevCompleted,
                'scheduled' => $prevScheduled,
                'draft' => $prevDraft,
                'cancelled' => $prevCancelled,
                'participants' => $prevTotalParts,
                'avg_duration' => $prevAvgDur,
                'with_ai' => $prevWithAI,
                'pending_ai' => $prevPendingAI,
                'overdue_ai' => $prevOverdueAI,
                'ai_rate' => $prevAIRate,
            ];
        }

        /*
         * BUILD THE 13 KPI CARDS (3 existing + 10 additional)
         */
        $cmp = fn($key, $curr, $rev = false) => $prevData !== null ? $this->comparison($curr, $prevData[$key] ?? null, $rev) : null;

        // Group 1: Existing 3 Cards
        $r->card('Total Meetings', $totalMeetings, 'All meetings matching filter criteria', 'neutral', $cmp('total', $totalMeetings), 'Meeting Summary');
        $r->card('With Projects', $withProjects, 'Meetings associated with active projects', 'neutral', $cmp('with_project', $withProjects), 'Meeting Summary');
        $r->card('With Participants', $withParticipants, 'Meetings with recorded participants', 'neutral', $cmp('with_participants', $withParticipants), 'Meeting Summary');

        // Group 2: Status & Attendance KPIs
        $r->card('Completed Meetings', $completedMeetings, 'Successfully concluded meetings', 'good', $cmp('completed', $completedMeetings), 'Execution & Status');
        $r->card('Scheduled Meetings', $scheduledMeetings, 'Upcoming or active scheduled meetings', 'neutral', $cmp('scheduled', $scheduledMeetings), 'Execution & Status');
        $r->card('Draft Meetings', $draftMeetings, 'Draft meetings pending finalization', $draftMeetings > 0 ? 'warn' : 'neutral', $cmp('draft', $draftMeetings, true), 'Execution & Status');
        $r->card('Cancelled Meetings', $cancelledMeetings, 'Cancelled meetings in the period', $cancelledMeetings > 0 ? 'bad' : 'neutral', $cmp('cancelled', $cancelledMeetings, true), 'Execution & Status');
        $r->card('Total Participants', $totalParticipants, 'Combined participant attendance count', 'neutral', $cmp('participants', $totalParticipants), 'Execution & Status');

        // Group 3: Productivity & Action Items KPIs
        $r->card('Average Meeting Duration', $avgDurationMinutes > 0 ? $avgDurationMinutes . 'm' : '—', 'Average duration of meetings in minutes', 'neutral', null, 'Productivity & Action Items');
        $r->card('Meetings With Action Items', $meetingsWithActionItems, 'Meetings resulting in assigned action items', 'neutral', $cmp('with_ai', $meetingsWithActionItems), 'Productivity & Action Items');
        $r->card('Pending Action Items', $pendingActionItems, 'Action items in open or in-progress status', $pendingActionItems > 0 ? 'warn' : 'good', $cmp('pending_ai', $pendingActionItems, true), 'Productivity & Action Items');
        $r->card('Overdue Action Items', $overdueActionItems, 'Action items past due without completion', $overdueActionItems > 0 ? 'bad' : 'good', $cmp('overdue_ai', $overdueActionItems, true), 'Productivity & Action Items');
        $r->card(
            'Action Item Completion Rate',
            $completionRate !== null ? $completionRate . '%' : '—',
            'Percentage of assigned action items completed',
            $completionRate !== null ? ($completionRate >= 80 ? 'good' : ($completionRate >= 60 ? 'warn' : 'bad')) : 'neutral',
            $prevData !== null && $prevData['ai_rate'] !== null && $completionRate !== null ? $this->comparison($completionRate, $prevData['ai_rate'], false, true) : null,
            'Productivity & Action Items'
        );

        /*
         * BUILD THE 6 ANALYTICS CHARTS
         */
        // 1. Existing Summary Chart
        $r->chart('Meeting summary overview', [
            ['key' => 'total', 'label' => 'Total Meetings', 'value' => $totalMeetings],
            ['key' => 'projects', 'label' => 'With Projects', 'value' => $withProjects],
            ['key' => 'participants', 'label' => 'With Participants', 'value' => $withParticipants],
        ], 'bar', 'Meetings count');

        // 2. Status Distribution (donut)
        $r->chart('Meeting status distribution', [
            ['key' => 'completed', 'label' => 'Completed', 'value' => $completedMeetings],
            ['key' => 'scheduled', 'label' => 'Scheduled', 'value' => $scheduledMeetings],
            ['key' => 'draft', 'label' => 'Draft', 'value' => $draftMeetings],
            ['key' => 'cancelled', 'label' => 'Cancelled', 'value' => $cancelledMeetings],
        ], 'donut', 'Meetings by status');

        // 3. Meetings by Department (bar)
        arsort($deptMeetingCounts);
        $topDepts = array_slice($deptMeetingCounts, 0, 8, true);
        $deptPoints = [];
        foreach ($topDepts as $dName => $count) {
            $deptPoints[] = ['key' => $dName, 'label' => $dName, 'value' => $count];
        }
        $r->chart('Meetings by department', $deptPoints ?: [['key' => 'none', 'label' => 'No department data', 'value' => 0]], 'bar', 'Meetings organized');

        // 4. Meetings by Project (bar)
        arsort($projectMeetingCounts);
        $topProjects = array_slice($projectMeetingCounts, 0, 8, true);
        $projPoints = [];
        foreach ($topProjects as $pName => $count) {
            $projPoints[] = ['key' => $pName, 'label' => $pName, 'value' => $count];
        }
        $r->chart('Meetings by project', $projPoints ?: [['key' => 'none', 'label' => 'No project meetings', 'value' => 0]], 'bar', 'Meetings per project');

        // 5. Monthly Meeting Trend (column)
        ksort($monthlyTrend);
        $trendPoints = [];
        foreach (array_slice($monthlyTrend, -6, 6, true) as $month => $count) {
            $trendPoints[] = ['key' => $month, 'label' => $month, 'value' => $count];
        }
        $r->chart('Monthly meeting trend', $trendPoints ?: [['key' => 'none', 'label' => 'No monthly trend', 'value' => 0]], 'column', 'Meetings conducted');

        // 6. Action Item Performance (column)
        $r->chart('Meeting action item performance', [
            ['key' => 'total_ai', 'label' => 'Total Action Items', 'value' => $totalActionItems],
            ['key' => 'completed_ai', 'label' => 'Completed', 'value' => $completedActionItems],
            ['key' => 'pending_ai', 'label' => 'Pending', 'value' => $pendingActionItems],
            ['key' => 'overdue_ai', 'label' => 'Overdue', 'value' => $overdueActionItems],
        ], 'column', 'Action item count');

        /*
         * BUILD SECTION 1: MEETING RECORDS TABLE (All 13 existing columns + 6 new columns)
         */
        $meetingRows = $allMeetings->map(function ($meeting) use ($users, $actionItemsCompletedByMeeting, $actionItemsPendingByMeeting, $actionItemsOverdueByMeeting) {
            $mid = (int) $meeting->id;
            $project = $meeting->project_number ? $meeting->project_number . ' · ' . $meeting->project_name : '—';

            // Duration
            $durationFormatted = '—';
            if ($meeting->starts_at && $meeting->ends_at) {
                $start = Carbon::parse($meeting->starts_at);
                $end = Carbon::parse($meeting->ends_at);
                if ($end->greaterThanOrEqualTo($start)) {
                    $mins = $start->diffInMinutes($end);
                    $durationFormatted = $mins . 'm';
                }
            }

            // Type
            $type = 'General Meeting';
            if ($meeting->project_id) {
                $type = 'Project Meeting';
            } elseif ($meeting->organizational_unit_id) {
                $type = 'Department Meeting';
            } elseif ($meeting->crm_context_type || $meeting->lead_id || $meeting->customer_id || $meeting->organization_id) {
                $type = 'CRM Meeting';
            }

            return [
                'number' => Support::link((string) $meeting->meeting_number, '/meetings/' . $meeting->id),
                'title' => $meeting->title,
                'start_date' => Support::date($meeting->starts_at),
                'start_time' => Support::time($meeting->starts_at),
                'end_date' => Support::date($meeting->ends_at),
                'end_time' => Support::time($meeting->ends_at),
                'location' => $meeting->location ?: '—',
                'department' => $meeting->unit_name ?: '—',
                'project' => $project,
                'organizer' => $meeting->organizer_user_id ? ($users[(int) $meeting->organizer_user_id] ?? '—') : '—',
                'status' => Support::statusLabel('meeting', $meeting->status),
                'participants' => (int) $meeting->participants_count,
                'action_items' => (int) $meeting->action_items_count,
                'type' => $type,
                'duration' => $durationFormatted,
                'action_items_completed' => (int) ($actionItemsCompletedByMeeting[$mid] ?? 0),
                'action_items_pending' => (int) ($actionItemsPendingByMeeting[$mid] ?? 0),
                'action_items_overdue' => (int) ($actionItemsOverdueByMeeting[$mid] ?? 0),
                'action' => Support::link('View Details', '/meetings/' . $meeting->id),
            ];
        })->all();

        $r->section(
            'Meeting Records',
            [
                'number' => 'Meeting Number',
                'title' => 'Meeting Title',
                'start_date' => 'Start Date',
                'start_time' => 'Start Time',
                'end_date' => 'End Date',
                'end_time' => 'End Time',
                'location' => 'Location',
                'department' => 'Department',
                'project' => 'Project',
                'organizer' => 'Organizer',
                'status' => 'Status',
                'participants' => 'Participants',
                'action_items' => 'Action Items',
                'type' => 'Meeting Type',
                'duration' => 'Duration',
                'action_items_completed' => 'Completed Actions',
                'action_items_pending' => 'Pending Actions',
                'action_items_overdue' => 'Overdue Actions',
                'action' => 'Action',
            ],
            $meetingRows,
            'All accessible meetings, including meetings without participants or action items.',
            $truncated
        );

        /*
         * BUILD SECTION 2: MEETING ACTION ITEM ACCOUNTABILITY TABLE (12 columns)
         */
        $meetingLookup = $allMeetings->keyBy('id');
        $actionRows = [];

        foreach ($actionItems as $ai) {
            $m = $meetingLookup[(int) $ai->meeting_id] ?? null;
            $isDone = in_array($ai->status, $closedActionStatuses, true) || ($ai->task_completed_at !== null);
            $isOverdue = !$isDone && !in_array($ai->status, $closedActionStatuses, true) && $ai->due_date !== null && $ai->due_date < $today;

            $statusLabel = 'Pending';
            if ($isDone) {
                $statusLabel = 'Completed';
            } elseif ($isOverdue) {
                $statusLabel = 'Overdue';
            } elseif ($ai->status === 'in_progress') {
                $statusLabel = 'In Progress';
            } elseif ($ai->status === 'cancelled') {
                $statusLabel = 'Cancelled';
            }

            $daysOverdue = '0';
            if ($isOverdue && $ai->due_date) {
                $days = Carbon::parse($today)->diffInDays(Carbon::parse($ai->due_date));
                $daysOverdue = $days . 'd overdue';
            } elseif ($isDone && $ai->due_date && $ai->updated_at) {
                $comp = Carbon::parse($ai->task_completed_at ?: $ai->updated_at);
                $due = Carbon::parse($ai->due_date);
                if ($comp->greaterThan($due)) {
                    $daysOverdue = $due->diffInDays($comp) . 'd late';
                }
            }

            $completionDate = '—';
            if ($isDone) {
                $completionDate = Support::date($ai->task_completed_at ?: $ai->updated_at);
            }

            $proj = $m && $m->project_number ? $m->project_number . ' · ' . $m->project_name : '—';
            $dept = $m && $m->unit_name ? $m->unit_name : '—';

            $actionRows[] = [
                'meeting_number' => $m ? Support::link((string) $m->meeting_number, '/meetings/' . $m->id) : '—',
                'meeting_title' => $m ? $m->title : '—',
                'title' => $ai->title,
                'notes' => $ai->notes ?: '—',
                'owner' => $ai->owner_user_id ? ($users[(int) $ai->owner_user_id] ?? '—') : 'Unassigned',
                'department' => $dept,
                'project' => $proj,
                'assigned_date' => Support::date($ai->created_at),
                'due_date' => $ai->due_date ? Support::date($ai->due_date) : '—',
                'completion_date' => $completionDate,
                'status' => $statusLabel,
                'days_overdue' => $daysOverdue,
            ];
        }

        $r->section(
            'Meeting action item accountability',
            [
                'meeting_number' => 'Meeting #',
                'meeting_title' => 'Meeting Title',
                'title' => 'Action Item',
                'notes' => 'Description / Notes',
                'owner' => 'Assigned Employee',
                'department' => 'Department',
                'project' => 'Project',
                'assigned_date' => 'Assigned Date',
                'due_date' => 'Due Date',
                'completion_date' => 'Completion Date',
                'status' => 'Status',
                'days_overdue' => 'Days Overdue',
            ],
            $actionRows,
            'Execution tracking and overdue commitment monitoring for meeting action items.',
            count($actionRows) > $ctx->limit
        );

        /*
         * BUILD SECTION 3: EMPLOYEE MEETING PARTICIPATION ANALYSIS (9 columns)
         */
        $employeeRows = [];
        foreach ($employeeStats as $uid => $st) {
            $assigned = $st['ai_assigned'];
            $comp = $st['ai_completed'];
            $rateStr = $assigned > 0 ? (int) round(($comp / $assigned) * 100) . '%' : '—';

            $employeeRows[] = [
                'employee' => $st['name'],
                'department' => $st['dept'],
                'organized' => $st['organized'],
                'attended' => $st['attended'],
                'missed' => $st['missed'],
                'action_items_assigned' => $assigned,
                'action_items_completed' => $comp,
                'action_items_pending' => $st['ai_pending'],
                'completion_rate' => $rateStr,
            ];
        }

        // Sort by meetings attended or organized descending
        usort($employeeRows, fn($a, $b) => ($b['organized'] + $b['attended']) <=> ($a['organized'] + $a['attended']));

        $r->section(
            'Employee meeting participation analysis',
            [
                'employee' => 'Employee Name',
                'department' => 'Department',
                'organized' => 'Meetings Organized',
                'attended' => 'Meetings Attended',
                'missed' => 'Meetings Missed',
                'action_items_assigned' => 'Action Items Assigned',
                'action_items_completed' => 'Completed Actions',
                'action_items_pending' => 'Pending Actions',
                'completion_rate' => 'Completion Rate',
            ],
            $employeeRows,
            'Staff involvement in meetings, attendance records, and assigned action item fulfillment.',
            count($employeeRows) > $ctx->limit
        );

        /*
         * BUILD SECTION 4: DEPARTMENT MEETING PRODUCTIVITY & DISCIPLINE (8 columns)
         */
        $deptRows = [];
        foreach ($deptProductivity as $deptName => $data) {
            $tot = $data['total_meetings'];
            $mins = $data['total_minutes'];
            $hours = round($mins / 60, 1) . 'h';
            $avgMins = $tot > 0 ? (int) round($mins / $tot) . 'm' : '—';
            $rate = $tot > 0 ? (int) round(($data['completed'] / $tot) * 100) . '%' : '—';

            $deptRows[] = [
                'department' => $deptName,
                'total_meetings' => $tot,
                'total_hours' => $hours,
                'avg_duration' => $avgMins,
                'without_participants' => $data['without_participants'],
                'without_action_items' => $data['without_action_items'],
                'completed_meetings' => $data['completed'],
                'completion_rate' => $rate,
            ];
        }

        usort($deptRows, fn($a, $b) => $b['total_meetings'] <=> $a['total_meetings']);

        $r->section(
            'Department meeting productivity & discipline',
            [
                'department' => 'Department',
                'total_meetings' => 'Total Meetings',
                'total_hours' => 'Total Meeting Hours',
                'avg_duration' => 'Avg Duration',
                'without_participants' => 'Without Participants',
                'without_action_items' => 'Without Action Items',
                'completed_meetings' => 'Completed Meetings',
                'completion_rate' => 'Meeting Completion %',
            ],
            $deptRows,
            'Operational efficiency, meeting duration averages, and participation discipline by department.',
            count($deptRows) > $ctx->limit
        );

        /*
         * PRODUCTIVITY INSIGHTS & NOTES
         */
        $meetingsWithoutParticipants = $allMeetings->where('participants_count', 0)->count();
        $meetingsWithoutActionItems = $allMeetings->where('action_items_count', 0)->count();
        $totalHoursOverall = round($totalDurationMinutes / 60, 1);

        $r->note("Productivity Overview: Total of {$totalMeetings} meetings conducted totaling {$totalHoursOverall} meeting hours (average {$avgDurationMinutes} minutes per meeting).");
        if ($meetingsWithoutActionItems > 0) {
            $r->note("Accountability Alert: {$meetingsWithoutActionItems} meetings had zero assigned action items. Ensure clear commitments are documented.");
        }
        if ($overdueActionItems > 0) {
            $r->note("Overdue Action Items: {$overdueActionItems} action items are past due without completion.");
        }

        return $r;
    }

    private function buildEmptyStateCards(ReportResult $r): void
    {
        $r->card('Total Meetings', 0, 'No meetings found matching criteria', 'neutral', null, 'Meeting Summary')
            ->card('With Projects', 0, 'No project-linked meetings', 'neutral', null, 'Meeting Summary')
            ->card('With Participants', 0, 'No meetings with participants', 'neutral', null, 'Meeting Summary')
            ->card('Completed Meetings', 0, 'No completed meetings', 'neutral', null, 'Execution & Status')
            ->card('Scheduled Meetings', 0, 'No scheduled meetings', 'neutral', null, 'Execution & Status')
            ->card('Draft Meetings', 0, 'No draft meetings', 'neutral', null, 'Execution & Status')
            ->card('Cancelled Meetings', 0, 'No cancelled meetings', 'neutral', null, 'Execution & Status')
            ->card('Total Participants', 0, 'No participant attendees recorded', 'neutral', null, 'Execution & Status')
            ->card('Average Meeting Duration', '—', 'No meeting duration records', 'neutral', null, 'Productivity & Action Items')
            ->card('Meetings With Action Items', 0, 'No meetings with action items', 'neutral', null, 'Productivity & Action Items')
            ->card('Pending Action Items', 0, 'No pending action items', 'good', null, 'Productivity & Action Items')
            ->card('Overdue Action Items', 0, 'No overdue action items', 'good', null, 'Productivity & Action Items')
            ->card('Action Item Completion Rate', '—', 'No action items to evaluate', 'neutral', null, 'Productivity & Action Items');
    }

    private function buildEmptyStateSections(ReportResult $r, int $limit): void
    {
        $r->section('Meeting Records', [
            'number' => 'Meeting Number',
            'title' => 'Meeting Title',
            'start_date' => 'Start Date',
            'start_time' => 'Start Time',
            'end_date' => 'End Date',
            'end_time' => 'End Time',
            'location' => 'Location',
            'department' => 'Department',
            'project' => 'Project',
            'organizer' => 'Organizer',
            'status' => 'Status',
            'participants' => 'Participants',
            'action_items' => 'Action Items',
            'type' => 'Meeting Type',
            'duration' => 'Duration',
            'action_items_completed' => 'Completed Actions',
            'action_items_pending' => 'Pending Actions',
            'action_items_overdue' => 'Overdue Actions',
            'action' => 'Action',
        ], [], 'No meetings found matching the selected filters.', false);

        $r->section('Meeting action item accountability', [
            'meeting_number' => 'Meeting #',
            'meeting_title' => 'Meeting Title',
            'title' => 'Action Item',
            'notes' => 'Description / Notes',
            'owner' => 'Assigned Employee',
            'department' => 'Department',
            'project' => 'Project',
            'assigned_date' => 'Assigned Date',
            'due_date' => 'Due Date',
            'completion_date' => 'Completion Date',
            'status' => 'Status',
            'days_overdue' => 'Days Overdue',
        ], [], 'No action items found matching the selected filters.', false);

        $r->section('Employee meeting participation analysis', [
            'employee' => 'Employee Name',
            'department' => 'Department',
            'organized' => 'Meetings Organized',
            'attended' => 'Meetings Attended',
            'missed' => 'Meetings Missed',
            'action_items_assigned' => 'Action Items Assigned',
            'action_items_completed' => 'Completed Actions',
            'action_items_pending' => 'Pending Actions',
            'completion_rate' => 'Completion Rate',
        ], [], 'No employee meeting participation records found.', false);

        $r->section('Department meeting productivity & discipline', [
            'department' => 'Department',
            'total_meetings' => 'Total Meetings',
            'total_hours' => 'Total Meeting Hours',
            'avg_duration' => 'Avg Duration',
            'without_participants' => 'Without Participants',
            'without_action_items' => 'Without Action Items',
            'completed_meetings' => 'Completed Meetings',
            'completion_rate' => 'Meeting Completion %',
        ], [], 'No department meeting records found.', false);
    }

    private function comparison(
        int|float $current,
        int|float|null $previous,
        bool $lowerIsBetter = false,
        bool $percentagePoints = false,
    ): ?array {
        if ($previous === null) {
            return null;
        }

        $difference = round($current - $previous, 1);
        $direction = $difference > 0 ? 'up' : ($difference < 0 ? 'down' : 'flat');
        $tone = $direction === 'flat'
            ? 'neutral'
            : (($direction === 'up') !== $lowerIsBetter ? 'good' : 'bad');
        $differenceLabel = ($difference > 0 ? '+' : '') . $difference . ($percentagePoints ? ' pp' : '');
        $percentChange = $previous == 0
            ? null
            : (($difference > 0 ? '+' : '') . round($difference / abs($previous) * 100, 1) . '%');
        $previousLabel = $percentagePoints ? round($previous) . '%' : $previous;

        return [
            'previous' => $previousLabel,
            'difference' => $differenceLabel,
            'percentChange' => $percentChange,
            'direction' => $direction,
            'tone' => $tone,
        ];
    }
}
