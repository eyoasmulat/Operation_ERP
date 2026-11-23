<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Console\Commands\ReportsCheck;
use App\Console\Commands\ReportsSyncPermissions;
use App\Reports\Definitions\BpoServiceDeskReport;
use App\Reports\Definitions\CrmCampaignRoiReport;
use App\Reports\Definitions\CrmCustomerHealthReport;
use App\Reports\Definitions\CrmPipelineReport;
use App\Reports\Definitions\CrmServiceRenewalsReport;
use App\Reports\Definitions\DailyOperationsReport;
use App\Reports\Definitions\DocumentComplianceReport;
use App\Reports\Definitions\EmployeeWorkloadReport;
use App\Reports\Definitions\HrSummaryReport;
use App\Reports\Definitions\MeetingActionItemReport;
use App\Reports\Definitions\MonthlyManagementReport;
use App\Reports\Definitions\OverdueWorkReport;
use App\Reports\Definitions\PerformanceReviewReport;
use App\Reports\Definitions\PlannedVsActualReport;
use App\Reports\Definitions\ProjectMilestoneReport;
use App\Reports\Definitions\SchoolReport;
use App\Reports\Definitions\TaskCompletionReport;
use App\Reports\Definitions\TicketIssueReport;
use App\Reports\Definitions\TimesheetComplianceReport;
use App\Reports\Definitions\WeeklyDepartmentReport;
use App\Reports\Definitions\WeeklyProjectReport;
use App\Reports\ReportRegistry;
use Illuminate\Support\ServiceProvider;

final class ReportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReportRegistry::class, fn () => new ReportRegistry([
            MonthlyManagementReport::class,
            DailyOperationsReport::class,
            WeeklyDepartmentReport::class,
            WeeklyProjectReport::class,
            TaskCompletionReport::class,
            OverdueWorkReport::class,
            TicketIssueReport::class,
            BpoServiceDeskReport::class,
            TimesheetComplianceReport::class,
            DocumentComplianceReport::class,
            EmployeeWorkloadReport::class,
            MeetingActionItemReport::class,
            PlannedVsActualReport::class,
            ProjectMilestoneReport::class,
            CrmPipelineReport::class,
            CrmCampaignRoiReport::class,
            CrmCustomerHealthReport::class,
            CrmServiceRenewalsReport::class,
            SchoolReport::class,
            HrSummaryReport::class,
            PerformanceReviewReport::class,
        ]));
    }

    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('reports', [
            'view' => 'Open the Reports area and run reports (every report only contains data the person may already see)',
            'export' => 'Export report results to CSV (every export is logged)',
            'view_hr' => ['description' => 'Run HR reports (headcount, leave, attendance, training); counts only', 'sensitive' => true],
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([ReportsCheck::class, ReportsSyncPermissions::class]);
        }
    }
}
