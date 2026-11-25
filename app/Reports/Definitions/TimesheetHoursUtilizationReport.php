<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;

/**
 * Unified into TimesheetComplianceReport.
 * Maintained as an alias for backwards compatibility.
 */
final class TimesheetHoursUtilizationReport extends Report
{
    public function key(): string
    {
        return 'timesheet-hours-utilization';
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
        return ['period', 'unit', 'project', 'user', 'timesheet_status'];
        return ['period', 'unit', 'user', 'timesheet_status'];
    }

    public function run(ReportContext $ctx): ReportResult
    {
        return app(TimesheetComplianceReport::class)->run($ctx);
    }
}
