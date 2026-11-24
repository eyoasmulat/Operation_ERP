<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Reports\Support;
use Illuminate\Support\Facades\DB;

final class TimesheetComplianceReport extends Report
{
    public function key(): string
    {
        return 'timesheet-compliance';
    }

    public function title(): string
    {
        return 'Timesheet Compliance & Hours Utilization';
    }

    public function description(): string
    {
        return 'Unified timesheet tracking: weekly submission compliance, manager approval turnaround, logged hours vs. planned capacity, and department utilization.';
    }

    public function group(): string
    {
        return 'Operations';
    }

    public function requires(): array
    {
        return ['timesheets.view'];
    }

    public function defaultPreset(): string
    {
        return 'this_month';
    }

    public function filters(): array
    {
        return [
            'period',
            'unit',
            'project',
            'user',
            'timesheet_status',
        ];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        $cap = (int) config('reports.aggregate_limit', 50000);

        $projectRecord = $ctx->projectId ? DB::table('projects')->where('id', $ctx->projectId)->first(['project_number', 'name']) : null;
        $projectLabel = $projectRecord ? "{$projectRecord->project_number} · {$projectRecord->name}" : ($ctx->projectId ? "Project #{$ctx->projectId}" : null);

        $submissionColumns = [
            'employee' => 'Employee',
            'unit' => 'Department',
            'week' => 'Week Period',
            'hours' => $ctx->projectId !== null ? 'Project Hours' : 'Hours',
            'status' => 'Status',
            'submitted_at' => 'Submitted Date',
            'manager' => 'Approver',
            'decided_at' => 'Decision Date',
            'reason' => 'Notes / Reason',
        ];

        if ($ctx->projectId !== null) {
            $submissionColumns = [
                'employee' => 'Employee',
                'unit' => 'Department',
                'project' => 'Project',
                'week' => 'Week Period',
                'hours' => 'Project Hours',
                'status' => 'Status',
                'submitted_at' => 'Submitted Date',
                'manager' => 'Approver',
                'decided_at' => 'Decision Date',
                'reason' => 'Notes / Reason',
            ];
        }

        $query = $this->queries($ctx)->timesheets()
            ->leftJoin('organizational_units', 'organizational_units.id', '=', 'timesheets.organizational_unit_id')
            ->select([
                'timesheets.id',
                'timesheets.user_id',
                'timesheets.organizational_unit_id',
                'timesheets.week_start_date',
                'timesheets.week_end_date',
                'timesheets.total_hours',
                'timesheets.status',
                'timesheets.submitted_at',
                'timesheets.decided_by',
                'timesheets.decided_at',
                'timesheets.rejection_reason',
                'timesheets.created_at',
                'organizational_units.name as unit_name',
            ]);

        if ($ctx->hasPeriod()) {
            $query->where('timesheets.week_start_date', '>=', $ctx->fromDate())
                ->where('timesheets.week_start_date', '<=', $ctx->toDate());
        }

        if ($ctx->timesheetStatus !== null) {
            $query->where('timesheets.status', $ctx->timesheetStatus);
        }

        if ($ctx->projectId !== null) {
            $query->selectSub(function ($sub) use ($ctx) {
                $sub->from('time_entries')
                    ->whereColumn('time_entries.timesheet_id', 'timesheets.id')
                    ->where('time_entries.project_id', $ctx->projectId)
                    ->selectRaw('COALESCE(SUM(hours), 0.00)');
            }, 'total_hours');
        }

        $timesheets = $query->orderByDesc('timesheets.week_start_date')->limit($cap + 1)->get();
        $all = $timesheets->take($cap);
        $truncated = $timesheets->count() > $ctx->limit;

        $r = ReportResult::make()->skipSectionCharts();

        if ($all->isEmpty()) {
            // Top 5 Primary KPI cards
            $r->card('Total Timesheets', 0, 'No timesheets recorded in period', 'neutral');
            $r->card('Submission Compliance', '0%', 'Staff weekly submission rate', 'neutral');
            $r->card($ctx->projectId !== null ? 'Total Project Logged Hours' : 'Total Logged Hours', '0h', 'Recorded working effort', 'neutral');
            $r->card('Capacity Utilization', '0%', 'Logged vs. planned 40h capacity', 'neutral');
            $r->card('Pending Approval', 0, 'Awaiting manager review', 'neutral');

            // Secondary metrics
            $r->card('Planned Capacity', '0h', 'Expected scheduled hours', 'neutral');
            $r->card('Approved Timesheets', 0, 'Successfully approved', 'neutral');
            $r->card('Rejected Timesheets', 0, 'Returned for corrections', 'neutral');
            $r->card('Over-Capacity Staff (>100%)', 0, 'Employees working overtime', 'neutral');
            $r->card('Balanced Staff (80-100%)', 0, 'Healthy working capacity', 'neutral');
            $r->card('Under-Capacity Staff (<80%)', 0, 'Employees with surplus capacity', 'neutral');

            // Section 1
            $r->section('Timesheet Submission & Approval Records', $submissionColumns, [], 'No timesheet submission records match the selected criteria.');

            // Section 2
            $r->section('Employee Capacity & Hours Utilization', [
                'employee' => 'Employee',
                'unit' => 'Department',
                'weeks' => 'Weeks Evaluated',
                'logged' => $ctx->projectId !== null ? 'Project Hours' : 'Logged Hours',
                'capacity' => 'Planned Capacity',
                'utilization' => 'Utilization %',
                'variance' => 'Variance',
                'status' => 'Capacity Status',
            ], [], 'No employee timesheet utilization data available.');

            return $r;
        }

        $userIds = $all->pluck('user_id')->concat($all->pluck('decided_by'))->filter()->unique();
        $users = Support::userNames($userIds);

        $totalCount = $all->count();
        $approvedCount = 0;
        $submittedCount = 0;
        $rejectedCount = 0;
        $draftCount = 0;
        $totalHours = 0.0;
        $unitBreakdown = [];

        foreach ($all as $ts) {
            $h = (float) $ts->total_hours;
            $totalHours += $h;

            $st = strtolower((string) $ts->status);
            if ($st === 'approved') {
                $approvedCount++;
            } elseif ($st === 'submitted') {
                $submittedCount++;
            } elseif ($st === 'rejected') {
                $rejectedCount++;
            } else {
                $draftCount++;
            }

            $uName = (string) ($ts->unit_name ?: 'General Operations');
            $unitBreakdown[$uName] = ($unitBreakdown[$uName] ?? 0.0) + $h;
        }

        $submissionRate = $totalCount > 0 ? (int) round((($approvedCount + $submittedCount) / $totalCount) * 100) : 0;

        // Group by user for capacity and utilization calculations
        $byUser = $all->groupBy('user_id');
        $totalCapacityHours = 0.0;
        $overUtilizedCount = 0;
        $balancedCount = 0;
        $underUtilizedCount = 0;
        $userRows = [];

        foreach ($byUser as $userId => $userTs) {
            $uId = (int) $userId;
            $empName = $uId > 0 ? ($users[$uId] ?? 'Employee #' . $uId) : 'Unassigned';
            $unitName = (string) ($userTs->first()->unit_name ?: 'General Operations');

            $weeksCount = $userTs->count();
            $loggedH = (float) $userTs->sum('total_hours');
            $capacityH = $weeksCount * 40.0; // standard 40 hours per week base
            $utilizationPct = $capacityH > 0 ? (int) round(($loggedH / $capacityH) * 100) : 0;
            $varianceH = round($loggedH - $capacityH, 1);

            $totalCapacityHours += $capacityH;

            if ($utilizationPct > 100) {
                $status = 'Over Capacity (Overtime)';
                $overUtilizedCount++;
            } elseif ($utilizationPct >= 80) {
                $status = 'Balanced Capacity';
                $balancedCount++;
            } else {
                $status = 'Under Capacity';
                $underUtilizedCount++;
            }

            $userRows[] = [
                'employee' => $empName,
                'unit' => $unitName,
                'weeks' => $weeksCount,
                'logged' => number_format($loggedH, 1) . 'h',
                'capacity' => number_format($capacityH, 1) . 'h',
                'utilization' => $utilizationPct . '%',
                'variance' => ($varianceH >= 0 ? '+' . $varianceH : (string) $varianceH) . 'h',
                'status' => $status,
                'raw_util' => $utilizationPct,
            ];
        }

        $overallUtilization = $totalCapacityHours > 0 ? (int) round(($totalHours / $totalCapacityHours) * 100) : 0;

        // ---------------------------------------------------------------
        // TOP 5 PRIMARY KPI CARDS (Strictly <= 5 on the hero dashboard)
        // ---------------------------------------------------------------
        $r->card('Total Timesheets', $totalCount, 'Submitted & active weekly timesheets in period', 'neutral');
        $r->card(
            'Submission Compliance',
            $submissionRate . '%',
            'Percentage of weekly timesheets submitted or approved',
            $submissionRate >= 85 ? 'good' : ($submissionRate >= 65 ? 'warn' : 'bad')
        );
        $r->card(
            $ctx->projectId !== null ? 'Total Project Logged Hours' : 'Total Logged Hours',
            number_format($totalHours, 1) . 'h',
            $ctx->projectId !== null && $projectLabel ? "Actual employee effort recorded for {$projectLabel}" : 'Actual employee effort recorded across all work',
            'neutral'
        );
        $r->card(
            'Capacity Utilization',
            $overallUtilization . '%',
            'Combined staff utilization rate against 40h/week capacity',
            $overallUtilization >= 80 && $overallUtilization <= 105 ? 'good' : ($overallUtilization > 105 ? 'warn' : 'bad')
        );
        $r->card(
            'Pending Approval',
            $submittedCount,
            'Weekly timesheets awaiting manager review and sign-off',
            $submittedCount > 5 ? 'warn' : 'neutral'
        );

        // ---------------------------------------------------------------
        // SECONDARY INDICATORS (In the clean expandable metrics drawer)
        // ---------------------------------------------------------------
        $r->card('Planned Capacity', number_format($totalCapacityHours, 1) . 'h', 'Expected total capacity (40h/week base)', 'neutral');
        $r->card('Approved Timesheets', $approvedCount, 'Timesheets validated and signed off by managers', 'good');
        $r->card('Rejected Timesheets', $rejectedCount, 'Timesheets returned to employees for revision', $rejectedCount > 0 ? 'bad' : 'good');
        $r->card('Over-Capacity Staff (>100%)', $overUtilizedCount, 'Staff operating in overtime', $overUtilizedCount > 0 ? 'warn' : 'good');
        $r->card('Balanced Staff (80-100%)', $balancedCount, 'Operating within healthy capacity guidelines', 'good');
        $r->card('Under-Capacity Staff (<80%)', $underUtilizedCount, 'Staff with surplus bandwidth available', $underUtilizedCount > 0 ? 'neutral' : 'good');

        // ---------------------------------------------------------------
        // VISUAL CHARTS & METERS
        // ---------------------------------------------------------------
        $r->chart('Timesheet status & approval distribution', [
            ['key' => 'approved', 'label' => 'Approved', 'value' => $approvedCount],
            ['key' => 'pending', 'label' => 'Pending Review', 'value' => $submittedCount],
            ['key' => 'rejected', 'label' => 'Rejected', 'value' => $rejectedCount],
            ['key' => 'draft', 'label' => 'Draft / Unsubmitted', 'value' => $draftCount],
        ], 'donut', 'Timesheets');

        $chartUnitPoints = [];
        foreach ($unitBreakdown as $uName => $h) {
            $chartUnitPoints[] = [
                'key' => strtolower(str_replace(' ', '_', $uName)),
                'label' => $uName,
                'value' => round($h, 1),
            ];
        }
        $r->chart('Logged working hours by department', $chartUnitPoints, 'bar', 'Logged hours');

        $r->chart('Staff capacity utilization distribution', [
            ['key' => 'balanced', 'label' => 'Balanced (80-100%)', 'value' => $balancedCount],
            ['key' => 'over', 'label' => 'Over Capacity (>100%)', 'value' => $overUtilizedCount],
            ['key' => 'under', 'label' => 'Under Capacity (<80%)', 'value' => $underUtilizedCount],
        ], 'donut', 'Staff');

        // ---------------------------------------------------------------
        // SECTION 1: Detailed Timesheet Submission Records
        // ---------------------------------------------------------------
        $submissionRows = $all->take($ctx->limit)->map(function ($ts) use ($users, $ctx, $projectLabel) {
            $weekStr = Support::date($ts->week_start_date) . ' - ' . Support::date($ts->week_end_date);
            $empName = $ts->user_id ? ($users[(int) $ts->user_id] ?? 'Employee #' . $ts->user_id) : 'Unassigned';
            $mgrName = $ts->decided_by ? ($users[(int) $ts->decided_by] ?? 'User #' . $ts->decided_by) : '—';

            $row = [
                'employee' => $empName,
                'unit' => (string) ($ts->unit_name ?: '—'),
                'week' => $weekStr,
                'hours' => number_format((float) $ts->total_hours, 1) . 'h',
                'status' => ucfirst((string) $ts->status),
                'submitted_at' => Support::date($ts->submitted_at),
                'manager' => $mgrName,
                'decided_at' => Support::date($ts->decided_at),
                'reason' => (string) ($ts->rejection_reason ?: '—'),
            ];

            if ($ctx->projectId !== null) {
                $row['project'] = $projectLabel;
            }

            return $row;
        })->all();

        $r->section(
            'Timesheet Submission & Approval Records',
            $submissionColumns,
            $submissionRows,
            $ctx->projectId !== null && $projectLabel
            ? "Weekly employee timesheet submissions, approval workflows, and supervisor turnaround tracking for {$projectLabel}."
            : 'Weekly employee timesheet submissions, approval workflows, and supervisor turnaround tracking.',
            $truncated
        );

        // ---------------------------------------------------------------
        // SECTION 2: Employee Capacity & Hours Utilization
        // ---------------------------------------------------------------
        $sortedUtilizationRows = collect($userRows)->sortByDesc('raw_util')->take($ctx->limit)->map(function ($row) {
            unset($row['raw_util']);

            return $row;
        })->values()->all();

        $r->section(
            'Employee Capacity & Hours Utilization',
            [
                'employee' => 'Employee',
                'unit' => 'Department',
                'weeks' => 'Weeks Evaluated',
                'logged' => $ctx->projectId !== null ? 'Project Hours' : 'Logged Hours',
                'capacity' => 'Planned Capacity',
                'utilization' => 'Utilization %',
                'variance' => 'Variance',
                'status' => 'Capacity Status',
            ],
            $sortedUtilizationRows,
            'Individual employee working hour utilization benchmarked against standard 40h weekly capacity.',
            $truncated
        );

        return $r;
    }
}
