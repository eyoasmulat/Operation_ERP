<?php
namespace App\Reports\Definitions;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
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

    public function run(ReportContext $ctx): ReportResult
    {
        $cap = (int) config('reports.aggregate_limit', 50000);

        /*
         * Get meetings directly from the meetings table.
         * ReportQueries applies the same access restrictions
         * used by the Meetings module.
         */
        $meetings = $ctx->applyPeriod(
            $this->queries($ctx)->meetings(),
            'meetings.starts_at',
            true
        );

        /*
         * Get meeting details and related information.
         */
        $rows = $meetings
            ->leftJoin(
                'organizational_units',
                'organizational_units.id',
                '=',
                'meetings.organizational_unit_id'
            )
            ->leftJoin(
                'projects',
                'projects.id',
                '=',
                'meetings.project_id'
            )
            ->select([
                'meetings.id',
                'meetings.meeting_number',
                'meetings.title',
                'meetings.starts_at',
                'meetings.ends_at',
                'meetings.location',
                'meetings.organizer_user_id',
                'meetings.status',

                'organizational_units.name as unit_name',

                'projects.project_number',
                'projects.name as project_name',
            ])

            // Count meeting participants.
            ->selectSub(
                DB::table('meeting_participants')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn(
                        'meeting_participants.meeting_id',
                        'meetings.id'
                    ),
                'participants_count'
            )

            // Count action items without requiring them to exist.
            ->selectSub(
                DB::table('meeting_action_items')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn(
                        'meeting_action_items.meeting_id',
                        'meetings.id'
                    ),
                'action_items_count'
            )

            // Same ordering as the Meetings page.
            ->orderByDesc('meetings.starts_at')
            ->orderByDesc('meetings.id')

            ->limit($ctx->limit + 1)
            ->get();

        /*
         * Check whether the results exceed the report limit.
         */
        $truncated = $rows->count() > $ctx->limit;

        $rows = $rows->take($ctx->limit);

        /*
         * Get organizer names.
         */
        $organizerIds = $rows
            ->pluck('organizer_user_id')
            ->filter()
            ->unique()
            ->values();

        $organizers = Support::userNames($organizerIds);

        /*
         * Summary information.
         */
        $totalMeetings = $rows->count();

        $withProject = $rows->filter(
            fn ($meeting) => $meeting->project_id ?? false
        )->count();

        $withParticipants = $rows->filter(
            fn ($meeting) => (int) $meeting->participants_count > 0
        )->count();

        /*
         * Format report rows.
         */
        $reportRows = $rows->map(function ($meeting) use ($organizers) {

            $project = $meeting->project_number
                ? $meeting->project_number . ' · ' . $meeting->project_name
                : '—';

            return [
                'number' => Support::link(
                    (string) $meeting->meeting_number,
                    '/meetings/' . $meeting->id
                ),

                'title' => $meeting->title,

                'start_date' => Support::date(
                    $meeting->starts_at
                ),

                'start_time' => Support::time(
                    $meeting->starts_at
                ),

                'end_date' => Support::date(
                    $meeting->ends_at
                ),

                'end_time' => Support::time(
                    $meeting->ends_at
                ),

                'location' => $meeting->location ?: '—',

                'department' => $meeting->unit_name ?: '—',

                'project' => $project,

                'organizer' => $meeting->organizer_user_id
                    ? ($organizers[(int) $meeting->organizer_user_id] ?? '—')
                    : '—',

                'status' => Support::statusLabel(
                    'meeting',
                    $meeting->status
                ),

                'participants' => (int) $meeting->participants_count,

                'action_items' => (int) $meeting->action_items_count,
            ];
        })->all();

        /*
         * Build report.
         */
        $report = ReportResult::make()
            ->skipSectionCharts()

            ->card(
                'Total Meetings',
                $totalMeetings
            )

            ->card(
                'With Projects',
                $withProject
            )

            ->card(
                'With Participants',
                $withParticipants
            );

        /*
         * Display all meeting records.
         */
        $report->section(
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
            ],
            $reportRows,
            'All accessible meetings, including meetings without participants or action items.',
            $truncated
        );

        return $report;
    }
}