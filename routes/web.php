<?php

use App\Http\Controllers\Access\CrossUnitAccessController;
use App\Http\Controllers\Access\RoleController;
use App\Http\Controllers\Access\RoleExportController;
use App\Http\Controllers\Access\UnitRoleController;
use App\Http\Controllers\Access\UserAccessController;
use App\Http\Controllers\Access\UserAccessExportController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Accounts\AccountExportController;
use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\AttendanceCorrectionController;
use App\Http\Controllers\Attendance\AttendanceCorrectionTableController;
use App\Http\Controllers\Attendance\AttendanceExportController;
use App\Http\Controllers\Attendance\AttendanceTableController;
use App\Http\Controllers\Attendance\WorkScheduleController;
use App\Http\Controllers\Attendance\WorkScheduleTableController;
use App\Http\Controllers\Audit\AccessReviewController;
use App\Http\Controllers\Audit\AuditLogController;
use App\Http\Controllers\Audit\AuditLogExportController;
use App\Http\Controllers\Audit\AuditLogTableController;
use App\Http\Controllers\Audit\AuditSummaryController;
use App\Http\Controllers\Audit\MyActivityController;
use App\Http\Controllers\BusinessDocumentController;
use App\Http\Controllers\Calendar\CalendarController;
use App\Http\Controllers\Dashboard\DashboardActionController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Documents\DocumentExportController;
use App\Http\Controllers\DocumentTaxonomyController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\Employees\EmployeeDocumentController;
use App\Http\Controllers\Employees\EmployeeExportController;
use App\Http\Controllers\Employees\EmployeeHrTableController;
use App\Http\Controllers\Employees\EmployeeLifecycleController;
use App\Http\Controllers\Employees\EmployeeLifecycleTemplateController;
use App\Http\Controllers\Employees\EmployeeTrainingController;
use App\Http\Controllers\Employees\LifecycleTemplateExportController;
use App\Http\Controllers\EmployeeShareController;
use App\Http\Controllers\EmployeeTableController;
use App\Http\Controllers\ExecutiveDigestSettingsController;
use App\Http\Controllers\Hr\JobTitleController;
use App\Http\Controllers\Leave\HolidayController;
use App\Http\Controllers\Leave\HolidayTableController;
use App\Http\Controllers\Leave\LeaveExportController;
use App\Http\Controllers\Leave\LeaveRequestController;
use App\Http\Controllers\Leave\LeaveTableController;
use App\Http\Controllers\Leave\LeaveTypeController;
use App\Http\Controllers\Leave\LeaveTypeTableController;
use App\Http\Controllers\Meetings\MeetingActionItemController;
use App\Http\Controllers\Meetings\MeetingAttachmentController;
use App\Http\Controllers\Meetings\MeetingController;
use App\Http\Controllers\Meetings\MeetingExportController;
use App\Http\Controllers\Meetings\MeetingNoteController;
use App\Http\Controllers\Meetings\MeetingNoteTableController;
use App\Http\Controllers\Meetings\MeetingTableController;
use App\Http\Controllers\MonthlyPlans\MonthlyCommitmentController;
use App\Http\Controllers\MonthlyPlans\MonthlyCommitmentDependencyController;
use App\Http\Controllers\MonthlyPlans\MonthlyCommitmentEvidenceController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanExportController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanMyMonthController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanReportController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanReportExportController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanReportTableController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanReviewController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanRollupController;
use App\Http\Controllers\MonthlyPlans\MonthlyPlanTableController;
use App\Http\Controllers\MyEmployeeProfileController;
use App\Http\Controllers\Notifications\MessagingChannelController;
use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Notifications\NotificationPreferenceController;
use App\Http\Controllers\Notifications\NotificationSettingsController;
use App\Http\Controllers\Operations\OperationsCommandController;
use App\Http\Controllers\Organization\OrgUnitExportController;
use App\Http\Controllers\OrganizationalUnitController;
use App\Http\Controllers\OrganizationalUnitTypeController;
use App\Http\Controllers\Payroll\ComponentNameController;
use App\Http\Controllers\Payroll\EmployeeSalaryComponentController;
use App\Http\Controllers\Payroll\EmployeeSalaryController;
use App\Http\Controllers\Payroll\MonthlyPayrollController;
use App\Http\Controllers\Payroll\PayrollApprovalController;
use App\Http\Controllers\Payroll\PayrollCalculationBaseController;
use App\Http\Controllers\Payroll\PayrollHistoryController;
use App\Http\Controllers\Payroll\PayrollPreviewController;
use App\Http\Controllers\Payroll\PayrollStatutoryConfigurationController;
use App\Http\Controllers\Payroll\SalaryComponentController;
use App\Http\Controllers\Performance\EmployeePerformanceController;
use App\Http\Controllers\Performance\MyPerformanceController;
use App\Http\Controllers\Performance\PerformanceCriteriaController;
use App\Http\Controllers\Performance\PerformanceCycleController;
use App\Http\Controllers\Performance\PerformanceDevelopmentController;
use App\Http\Controllers\Performance\PerformanceEvidenceController;
use App\Http\Controllers\Performance\PerformanceFeedbackController;
use App\Http\Controllers\Performance\PerformanceGoalController;
use App\Http\Controllers\Performance\PerformanceReportController;
use App\Http\Controllers\Performance\PerformanceReviewController;
use App\Http\Controllers\Performance\PerformanceWorkflowController;
use App\Http\Controllers\Performance\TeamPerformanceController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\ProjectDeliverableController;
use App\Http\Controllers\Projects\ProjectDependencyController;
use App\Http\Controllers\Projects\ProjectDocumentController;
use App\Http\Controllers\Projects\ProjectExportController;
use App\Http\Controllers\Projects\ProjectMemberController;
use App\Http\Controllers\Projects\ProjectMilestoneController;
use App\Http\Controllers\Projects\ProjectRiskController;
use App\Http\Controllers\Projects\ProjectScopeChangeController;
use App\Http\Controllers\Projects\ProjectTableController;
use App\Http\Controllers\Projects\ProjectTaskEscalationController;
use App\Http\Controllers\Projects\ProjectTaskEscalationTableController;
use App\Http\Controllers\Search\GlobalSearchController;
use App\Http\Controllers\Settings\LookupController;
use App\Http\Controllers\Settings\LookupExportController;
use App\Http\Controllers\Settings\LookupTableController;
use App\Http\Controllers\Settings\SystemSettingsController;
use App\Http\Controllers\Tasks\TaskAttachmentController;
use App\Http\Controllers\Tasks\TaskCategoryController;
use App\Http\Controllers\Tasks\TaskChecklistController;
use App\Http\Controllers\Tasks\TaskCommentController;
use App\Http\Controllers\Tasks\TaskController;
use App\Http\Controllers\Tasks\TaskDeadlineController;
use App\Http\Controllers\Tasks\TaskDependencyController;
use App\Http\Controllers\Tasks\TaskExportController;
use App\Http\Controllers\Tasks\TaskTableController;
use App\Http\Controllers\Tickets\TicketAnalyticsController;
use App\Http\Controllers\Tickets\TicketController;
use App\Http\Controllers\Tickets\TicketExportController;
use App\Http\Controllers\Tickets\TicketSettingsController;
use App\Http\Controllers\Tickets\TicketTableController;
use App\Http\Controllers\Tickets\TicketTypeController;
use App\Http\Controllers\Timesheets\TimesheetController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use App\Http\Controllers\WeeklyPlans\WeeklyCommitmentController;
use App\Http\Controllers\WeeklyPlans\WeeklyCommitmentDependencyController;
use App\Http\Controllers\WeeklyPlans\WeeklyCommitmentEvidenceController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanExportController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanMyWeekController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanReportController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanReportExportController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanReportTableController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanReviewController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanRollupController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanTableController;
use App\Http\Controllers\Workflow\WorkflowController;
use App\Http\Controllers\Workflow\WorkflowTransitionExportController;
use App\Http\Controllers\Workflow\WorkflowTransitionTableController;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Models\MonthlyPlan;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceCycle;
use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceFeedback;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

require __DIR__.'/auth.php';

// Everything below needs a signed-in, active, email-verified account.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::put('/dashboard/layout', [DashboardController::class, 'saveLayout'])->name('dashboard.layout.save');
    Route::delete('/dashboard/layout', [DashboardController::class, 'resetLayout'])->name('dashboard.layout.reset');
    Route::put('/dashboard/defaults', [DashboardController::class, 'saveDefault'])->name('dashboard.defaults.save');
    Route::post('/dashboard/actions/weekly-plans/{weeklyPlan}/approve', [DashboardActionController::class, 'approveWeeklyPlan'])
        ->whereNumber('weeklyPlan')->name('dashboard.actions.weekly-plans.approve');
    Route::post('/dashboard/actions/commitments/{commitment}/approve', [DashboardActionController::class, 'approveCommitment'])
        ->whereNumber('commitment')->name('dashboard.actions.commitments.approve');
    Route::post('/dashboard/actions/leave/{leaveRequest}/approve', [DashboardActionController::class, 'approveLeave'])
        ->whereNumber('leaveRequest')->name('dashboard.actions.leave.approve');
    Route::post('/dashboard/actions/requisitions/{requisition}/approve', [DashboardActionController::class, 'approveRequisition'])
        ->whereNumber('requisition')->name('dashboard.actions.requisitions.approve');

    // Global ⌘K palette. Every source applies its own list visibility rule, so this
    // route deliberately carries no module-level permission of its own.
    Route::get('/search', GlobalSearchController::class)->name('search');

    // The single audit log for every module, CRM included. Read-only; scope is applied in AuditLogQuery.
    Route::middleware('can:audit_logs.view')->prefix('audit-logs')->name('audit.')->group(function (): void {
        Route::get('/', [AuditLogController::class, 'index'])->name('index');
        // Static paths first: they must never be read as /{type}/{id}.
        Route::get('/data', AuditLogTableController::class)->name('data');
        Route::get('/export', AuditLogExportController::class)->middleware('can:audit_logs.export')->name('export');
        Route::get('/summary', AuditSummaryController::class)->middleware('can:audit_logs.view_sensitive')->name('summary');
        Route::get('/access-review', [AccessReviewController::class, 'index'])->middleware('can:audit_logs.view_sensitive')->name('access-review');
        Route::get('/access-review/data', [AccessReviewController::class, 'data'])->middleware('can:audit_logs.view_sensitive')->name('access-review.data');
        Route::get('/entries/{id}', [AuditLogController::class, 'entry'])->whereNumber('id')->name('entry');
        Route::get('/{type}/{id}', [AuditLogController::class, 'record'])->where('id', '[0-9]+')->name('record');
        Route::get('/{type}/{id}/timeline', [AuditLogController::class, 'timeline'])->where('id', '[0-9]+')->name('timeline');
    });

    // Every signed-in person can see their own sign-ins and last actions, whatever their audit permissions.
    Route::get('/my/activity', MyActivityController::class)->name('my.activity');

    // Personal calendar aggregating user activities, events, meetings, and deadlines.
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::get('/calendar/events', [CalendarController::class, 'events'])->name('calendar.events');

    // Central business document library.
    // Download authorization must be enforced inside the controller too.
    Route::prefix('documents')->name('documents.')->group(function (): void {
        Route::get('/', [BusinessDocumentController::class, 'index'])
            ->name('index');

        Route::get('/data', [BusinessDocumentController::class, 'data'])
            ->name('data');

        Route::get('/export', DocumentExportController::class)
            ->name('export');
        Route::get('/export/download/{filename}', [DocumentExportController::class, 'download'])
            ->name('export.download');

        // Dynamic document types and categories.
        Route::prefix('taxonomy')->name('taxonomy.')->group(function (): void {
            Route::get('/', [DocumentTaxonomyController::class, 'index'])
                ->name('index');

            Route::post('/types', [DocumentTaxonomyController::class, 'storeType'])
                ->name('types.store');

            Route::put('/types/{type}', [DocumentTaxonomyController::class, 'updateType'])
                ->whereNumber('type')
                ->name('types.update');

            Route::post('/categories', [DocumentTaxonomyController::class, 'storeCategory'])
                ->name('categories.store');

            Route::put('/categories/{category}', [DocumentTaxonomyController::class, 'updateCategory'])
                ->whereNumber('category')
                ->name('categories.update');
        });

        // Static paths first: they must never be read as /{document}.
        Route::get('/create', [BusinessDocumentController::class, 'create'])->name('create');

        Route::get('/number-preview', [BusinessDocumentController::class, 'numberPreview'])->name('number-preview');

        Route::get('/linked/{type}/{id}', [BusinessDocumentController::class, 'linked'])
            ->where('type', '[a-z_]+')
            ->whereNumber('id')
            ->name('linked');

        Route::get('/linkable-search', [BusinessDocumentController::class, 'searchLinkable'])
            ->name('linkable-search');

        Route::get('/quick-search', [BusinessDocumentController::class, 'quickSearch'])
            ->name('quick-search');

        Route::post('/', [BusinessDocumentController::class, 'store'])->name('store');

        Route::get('/{document}', [BusinessDocumentController::class, 'show'])
            ->whereNumber('document')->withTrashed()->name('show');

        Route::put('/{document}', [BusinessDocumentController::class, 'update'])
            ->whereNumber('document')->name('update');

        Route::post('/{document}/versions', [BusinessDocumentController::class, 'storeVersion'])
            ->whereNumber('document')->name('versions.store');

        Route::get('/{document}/download', [BusinessDocumentController::class, 'download'])
            ->whereNumber('document')->withTrashed()->name('download');

        Route::post('/{document}/status', [BusinessDocumentController::class, 'transition'])
            ->whereNumber('document')->name('status');

        Route::post('/{document}/links', [BusinessDocumentController::class, 'storeLink'])
            ->whereNumber('document')->name('links.store');

        Route::delete('/{document}/links/{link}', [BusinessDocumentController::class, 'destroyLink'])
            ->whereNumber(['document', 'link'])->name('links.destroy');

        Route::post('/{document}/shares', [BusinessDocumentController::class, 'storeShare'])
            ->whereNumber('document')->name('shares.store');

        Route::post('/{document}/shares/{share}/revoke', [BusinessDocumentController::class, 'revokeShare'])
            ->whereNumber(['document', 'share'])->name('shares.revoke');

        Route::delete('/{document}', [BusinessDocumentController::class, 'destroy'])
            ->whereNumber('document')->name('destroy');

        Route::post('/{document}/restore', [BusinessDocumentController::class, 'restore'])
            ->whereNumber('document')->withTrashed()->name('restore');
    });

    Route::prefix('notifications')->name('notifications.')->group(function (): void {
        Route::get('/', [NotificationController::class, 'index'])
            ->name('index');

        Route::get('/pulse', [NotificationController::class, 'pulse'])
            ->name('pulse');

        Route::post('/read-all', [NotificationController::class, 'markAllRead'])
            ->name('read-all');

        Route::get('/preferences', [NotificationPreferenceController::class, 'edit'])
            ->name('preferences.edit');

        Route::put('/preferences', [NotificationPreferenceController::class, 'update'])
            ->name('preferences.update');

        Route::prefix('messaging')->name('messaging.')->group(function (): void {
            Route::post('/telegram/start', [MessagingChannelController::class, 'startTelegram'])
                ->name('telegram.start');
            Route::post('/telegram/verify', [MessagingChannelController::class, 'verifyTelegram'])
                ->name('telegram.verify');
            Route::post('/whatsapp', [MessagingChannelController::class, 'saveWhatsApp'])
                ->name('whatsapp.save');
            Route::post('/{channel}/toggle-briefing', [MessagingChannelController::class, 'toggleBriefing'])
                ->name('toggle-briefing');
            Route::post('/{channel}/test', [MessagingChannelController::class, 'sendTestBriefing'])
                ->middleware('throttle:5,1')
                ->name('test');
            Route::delete('/{channel}', [MessagingChannelController::class, 'disconnect'])
                ->name('disconnect');
        });

        Route::get('/settings', [NotificationSettingsController::class, 'edit'])
            ->middleware('can:notifications.manage')
            ->name('settings.edit');

        Route::put('/settings', [NotificationSettingsController::class, 'update'])
            ->middleware('can:notifications.manage')
            ->name('settings.update');

        Route::post('/{id}/read', [NotificationController::class, 'markRead'])
            ->name('read');
    });

    Route::prefix('settings/system')->name('settings.system.')->group(function (): void {
        Route::get('/executive-digest', [ExecutiveDigestSettingsController::class, 'index'])
            ->middleware('can:system_settings.view')
            ->name('executive-digest.index');
        Route::put('/executive-digest', [ExecutiveDigestSettingsController::class, 'update'])
            ->middleware('can:system_settings.update')
            ->name('executive-digest.update');
        Route::post('/executive-digest/test', [ExecutiveDigestSettingsController::class, 'sendTest'])
            ->middleware(['can:system_settings.update', 'throttle:5,1'])
            ->name('executive-digest.test');

        Route::middleware('can:system_settings.view')->group(function (): void {
            Route::get('/', [SystemSettingsController::class, 'show'])->name('index');
            Route::get('/{group}', [SystemSettingsController::class, 'show'])->where('group', '[a-z_]+')->name('show');
        });

        Route::middleware('can:system_settings.update')->group(function (): void {
            Route::put('/{group}', [SystemSettingsController::class, 'update'])->where('group', '[a-z_]+')->name('update');
            Route::post('/{group}/reset', [SystemSettingsController::class, 'reset'])->where('group', '[a-z_]+')->name('reset');
        });
    });

    Route::prefix('settings/lookups')->name('settings.lookups.')->group(function (): void {
        Route::get('/{type}/data', LookupTableController::class)->name('data');
        Route::get('/{type}/export', [LookupExportController::class, 'export'])->name('export');
        Route::get('/{type}/export/download/{filename}', [LookupExportController::class, 'download'])->name('export.download');
        Route::get('/{type?}', [LookupController::class, 'index'])->name('index');
        Route::post('/{type}', [LookupController::class, 'store'])->name('store');
        Route::patch('/{type}/reorder', [LookupController::class, 'reorder'])->name('reorder');
        Route::patch('/{type}/{id}/toggle', [LookupController::class, 'toggle'])->name('toggle');
        Route::patch('/{type}/{id}', [LookupController::class, 'update'])->name('update');
        Route::delete('/{type}/{id}', [LookupController::class, 'destroy'])->name('destroy');
    });

    // Login accounts. Every route is authorized on the server through UserPolicy.
    Route::prefix('accounts')->name('accounts.')->group(function (): void {
        Route::get('/', [AccountController::class, 'index'])
            ->can('viewAny', User::class)
            ->name('index');

        Route::post('/', [AccountController::class, 'store'])
            ->name('store');

        Route::post('/{user}/resend-invitation', [AccountController::class, 'resend'])
            ->can('resendInvitation', 'user')
            ->name('resend');

        Route::post('/{user}/deactivate', [AccountController::class, 'deactivate'])
            ->can('deactivate', 'user')
            ->name('deactivate');

        Route::post('/{user}/reactivate', [AccountController::class, 'reactivate'])
            ->can('reactivate', 'user')
            ->name('reactivate');

        Route::get('/data', [AccountController::class, 'data'])
            ->can('viewAny', User::class)
            ->name('data');

        Route::get('/export', AccountExportController::class)
            ->can('viewAny', User::class)
            ->name('export');
        Route::get('/export/download/{filename}', [AccountExportController::class, 'download'])
            ->can('viewAny', User::class)
            ->name('export.download');
    });

    // Organizational structure.
    Route::prefix('organization/units')->name('organization.units.')->group(function (): void {
        Route::get('/', [OrganizationalUnitController::class, 'index'])
            ->can('viewAny', OrganizationalUnit::class)
            ->name('index');

        Route::get('/data', [OrganizationalUnitController::class, 'data'])
            ->can('viewAny', OrganizationalUnit::class)
            ->name('data');

        Route::get('/export', OrgUnitExportController::class)
            ->can('viewAny', OrganizationalUnit::class)
            ->name('export');

        Route::get('/create', [OrganizationalUnitController::class, 'create'])
            ->can('create', OrganizationalUnit::class)
            ->name('create');

        Route::post('/', [OrganizationalUnitController::class, 'store'])
            ->can('create', OrganizationalUnit::class)
            ->name('store');

        Route::get('/{unit}/members/data', [OrganizationalUnitController::class, 'membersData'])
            ->can('view', 'unit')
            ->name('members.data');

        // Same rule as the Roles tab: viewing or assigning roles (checked inside the controller).
        Route::get('/{unit}/roles/data', [UnitRoleController::class, 'data'])
            ->can('view', 'unit')
            ->name('roles.data');

        Route::get('/{unit}/edit', [OrganizationalUnitController::class, 'edit'])
            ->can('view', 'unit')
            ->name('edit');

        Route::put('/{unit}', [OrganizationalUnitController::class, 'update'])
            ->can('update', 'unit')
            ->name('update');

        Route::post('/{unit}/deactivate', [OrganizationalUnitController::class, 'deactivate'])
            ->can('deactivate', 'unit')
            ->name('deactivate');

        Route::post('/{unit}/activate', [OrganizationalUnitController::class, 'activate'])
            ->can('deactivate', 'unit')
            ->name('activate');

        Route::post('/{unit}/members', [OrganizationalUnitController::class, 'addMember'])
            ->can('update', 'unit')
            ->name('members.store');

        Route::post('/{unit}/members/{membership}/transfer', [OrganizationalUnitController::class, 'transferMember'])
            ->whereNumber('membership')
            ->can('update', 'unit')
            ->name('members.transfer');

        Route::post('/{unit}/members/{membership}/end', [OrganizationalUnitController::class, 'endMember'])
            ->scopeBindings()
            ->can('update', 'unit')
            ->name('members.end');

        Route::put('/{unit}/members/{membership}/roles', [OrganizationalUnitController::class, 'updateMemberRoles'])
            ->scopeBindings()
            ->can('assignRoles', 'unit')
            ->name('members.roles.update');
    });

    // Roles assigned to everyone in a unit.
    Route::prefix('organization/units')
        ->name('organization.units.')
        ->group(function (): void {
            Route::post('/{unit}/roles', [UnitRoleController::class, 'store'])
                ->can('assignRoles', 'unit')
                ->name('roles.store');

            Route::post('/{unit}/roles/{grant}/revoke', [UnitRoleController::class, 'revoke'])
                ->whereNumber('grant')
                ->can('assignRoles', 'unit')
                ->name('roles.revoke');
        });

    // Organizational unit types.
    Route::prefix('organization/types')->name('organization.types.')->group(function (): void {
        Route::get('/', [OrganizationalUnitTypeController::class, 'index'])
            ->can('viewAny', OrganizationalUnit::class)
            ->name('index');

        Route::get('/data', [OrganizationalUnitTypeController::class, 'data'])
            ->can('viewAny', OrganizationalUnit::class)
            ->name('data');

        Route::middleware('can:organizational_units.update')->group(function (): void {
            Route::post('/', [OrganizationalUnitTypeController::class, 'store'])
                ->name('store');

            Route::put('/{type}', [OrganizationalUnitTypeController::class, 'update'])
                ->whereNumber('type')
                ->name('update');

            Route::post('/{type}/activate', [OrganizationalUnitTypeController::class, 'activate'])
                ->whereNumber('type')
                ->name('activate');

            Route::post('/{type}/deactivate', [OrganizationalUnitTypeController::class, 'deactivate'])
                ->whereNumber('type')
                ->name('deactivate');
        });
    });
    // HR Job Titles.
    Route::prefix('hr/job-titles')
        ->name('hr.job-titles.')
        ->group(function (): void {
            Route::get('/', [JobTitleController::class, 'index'])
                ->middleware('can:employees.view')
                ->name('index');

            Route::get('/data', [JobTitleController::class, 'data'])
                ->middleware('can:employees.view')
                ->name('data');

            Route::post('/', [JobTitleController::class, 'store'])
                ->middleware('can:employees.manage_settings')
                ->name('store');

            Route::put('/{jobTitle}', [JobTitleController::class, 'update'])
                ->whereNumber('jobTitle')
                ->middleware('can:employees.manage_settings')
                ->name('update');

            Route::patch('/{jobTitle}/status', [JobTitleController::class, 'toggleStatus'])
                ->whereNumber('jobTitle')
                ->middleware('can:employees.manage_settings')
                ->name('status');
        });

    // My profile.
    Route::get('/me/employee', MyEmployeeProfileController::class)
        ->name('employees.mine');

    Route::prefix('hr/payroll/employee-salaries')
        ->name('hr.payroll.employee-salaries.')
        ->group(function (): void {
            Route::get('/', [EmployeeSalaryController::class, 'index'])
                ->middleware('can:payroll.view')
                ->name('index');

            Route::get('/data', [EmployeeSalaryController::class, 'data'])
                ->middleware('can:payroll.view')
                ->name('data');

            Route::post('/', [EmployeeSalaryController::class, 'store'])
                ->middleware('can:payroll.manage_salaries')
                ->name('store');

            Route::put('/{salary}', [EmployeeSalaryController::class, 'update'])
                ->whereNumber('salary')
                ->middleware('can:payroll.manage_salaries')
                ->name('update');
        });
    // Salary component configuration.
    Route::prefix('hr/payroll/salary-components')
        ->name('hr.payroll.salary-components.')
        ->group(function (): void {
            Route::get('/', [SalaryComponentController::class, 'index'])
                ->middleware('can:payroll.view')
                ->name('index');

            Route::get('/data', [SalaryComponentController::class, 'data'])
                ->middleware('can:payroll.view')
                ->name('data');

            Route::post('/', [SalaryComponentController::class, 'store'])
                ->middleware('can:payroll.manage_components')
                ->name('store');

            Route::put('/{component}', [SalaryComponentController::class, 'update'])
                ->whereNumber('component')
                ->middleware('can:payroll.manage_components')
                ->name('update');

            Route::patch('/{component}/toggle', [SalaryComponentController::class, 'toggle'])
                ->whereNumber('component')
                ->middleware('can:payroll.manage_components')
                ->name('toggle');
        });
    // Employee salary component assignments.
    Route::prefix('hr/payroll/employee-salary-components')
        ->name('hr.payroll.employee-salary-components.')
        ->group(function (): void {
            Route::get('/', [EmployeeSalaryComponentController::class, 'index'])
                ->middleware('can:payroll.view')
                ->name('index');

            Route::get('/data', [EmployeeSalaryComponentController::class, 'data'])
                ->middleware('can:payroll.view')
                ->name('data');

            Route::post('/', [EmployeeSalaryComponentController::class, 'store'])
                ->middleware('can:payroll.manage_components')
                ->name('store');

            Route::put('/{assignment}', [EmployeeSalaryComponentController::class, 'update'])
                ->middleware('can:payroll.manage_components')
                ->name('update');

            Route::patch('/{assignment}/toggle', [EmployeeSalaryComponentController::class, 'toggle'])
                ->middleware('can:payroll.manage_components')
                ->name('toggle');
        });
    Route::prefix('hr/payroll')->name('hr.payroll.')->group(function () {
        Route::get('/component-names', [ComponentNameController::class, 'index'])
            ->middleware('can:payroll.view')
            ->name('component-names.index');
        Route::get(
            '/component-names/data',
            [ComponentNameController::class, 'data']
        )->name('component-names.data')
            ->middleware('can:payroll.view');
        Route::post('/component-names', [ComponentNameController::class, 'store'])
            ->middleware('can:payroll.manage_components')
            ->name('component-names.store');

        Route::put('/component-names/{componentName}', [ComponentNameController::class, 'update'])
            ->middleware('can:payroll.manage_components')
            ->name('component-names.update');

        Route::patch('/component-names/{componentName}/toggle', [ComponentNameController::class, 'toggle'])
            ->middleware('can:payroll.manage_components')
            ->name('component-names.toggle');

    });

    // Payroll calculation base configuration.
    Route::prefix('hr/payroll/calculation-bases')
        ->name('hr.payroll.calculation-bases.')
        ->group(function (): void {
            Route::get('/', [PayrollCalculationBaseController::class, 'index'])
                ->middleware('can:payroll.view')
                ->name('index');

            Route::get('/data', [PayrollCalculationBaseController::class, 'data'])
                ->middleware('can:payroll.view')
                ->name('data');

            Route::post('/', [PayrollCalculationBaseController::class, 'store'])
                ->middleware('can:payroll.manage_components')
                ->name('store');

            Route::put('/{calculationBase}', [
                PayrollCalculationBaseController::class,
                'update',
            ])
                ->whereNumber('calculationBase')
                ->middleware('can:payroll.manage_components')
                ->name('update');

            Route::patch('/{calculationBase}/toggle', [
                PayrollCalculationBaseController::class,
                'toggle',
            ])
                ->whereNumber('calculationBase')
                ->middleware('can:payroll.manage_components')
                ->name('toggle');
        });
    // Payroll statutory income tax and pension configuration.
    Route::prefix('hr/payroll/statutory-configuration')
        ->name('hr.payroll.statutory-configuration.')
        ->group(function (): void {

            Route::get(
                '/',
                [PayrollStatutoryConfigurationController::class, 'index']
            )
                ->middleware('can:payroll.view')
                ->name('index');

            // Income tax schedules.
            Route::post(
                '/tax-schedules',
                [PayrollStatutoryConfigurationController::class, 'storeTaxSchedule']
            )
                ->middleware('can:payroll.manage_tax')
                ->name('tax-schedules.store');

            Route::put(
                '/tax-schedules/{taxSchedule}',
                [PayrollStatutoryConfigurationController::class, 'updateTaxSchedule']
            )
                ->whereNumber('taxSchedule')
                ->middleware('can:payroll.manage_tax')
                ->name('tax-schedules.update');

            Route::patch(
                '/tax-schedules/{taxSchedule}/toggle',
                [PayrollStatutoryConfigurationController::class, 'toggleTaxSchedule']
            )
                ->whereNumber('taxSchedule')
                ->middleware('can:payroll.manage_tax')
                ->name('tax-schedules.toggle');

            // Income tax brackets.
            Route::post(
                '/tax-schedules/{taxSchedule}/brackets',
                [PayrollStatutoryConfigurationController::class, 'storeTaxBracket']
            )
                ->whereNumber('taxSchedule')
                ->middleware('can:payroll.manage_tax')
                ->name('brackets.store');

            Route::put(
                '/tax-brackets/{taxBracket}',
                [PayrollStatutoryConfigurationController::class, 'updateTaxBracket']
            )
                ->whereNumber('taxBracket')
                ->middleware('can:payroll.manage_tax')
                ->name('brackets.update');

            Route::delete(
                '/tax-brackets/{taxBracket}',
                [PayrollStatutoryConfigurationController::class, 'deleteTaxBracket']
            )
                ->whereNumber('taxBracket')
                ->middleware('can:payroll.manage_tax')
                ->name('brackets.destroy');

            // Pension settings.
            Route::post(
                '/pension-settings',
                [PayrollStatutoryConfigurationController::class, 'storePensionSetting']
            )
                ->middleware('can:payroll.manage_pension')
                ->name('pension-settings.store');

            Route::put(
                '/pension-settings/{pensionSetting}',
                [PayrollStatutoryConfigurationController::class, 'updatePensionSetting']
            )
                ->whereNumber('pensionSetting')
                ->middleware('can:payroll.manage_pension')
                ->name('pension-settings.update');

            Route::patch(
                '/pension-settings/{pensionSetting}/toggle',
                [PayrollStatutoryConfigurationController::class, 'togglePensionSetting']
            )
                ->whereNumber('pensionSetting')
                ->middleware('can:payroll.manage_pension')
                ->name('pension-settings.toggle');
        });
    // Payroll calculation preview.
    Route::prefix('hr/payroll/preview')
        ->name('hr.payroll.preview.')
        ->group(function (): void {

            Route::get(
                '/',
                [PayrollPreviewController::class, 'index']
            )
                ->middleware('can:payroll.view')
                ->name('index');

            Route::post(
                '/calculate',
                [PayrollPreviewController::class, 'calculate']
            )
                ->middleware('can:payroll.view')
                ->name('calculate');
            Route::post(
                '/save',
                [PayrollPreviewController::class, 'store']
            )
                ->middleware('can:payroll.save')
                ->name('store');
        });
    // Monthly payroll batch processing.
    Route::prefix('hr/payroll/monthly')
        ->name('hr.payroll.monthly.')
        ->group(function (): void {

            Route::get(
                '/',
                [MonthlyPayrollController::class, 'index']
            )
                ->middleware('can:payroll.view')
                ->name('index');

            Route::post(
                '/calculate',
                [MonthlyPayrollController::class, 'calculate']
            )
                ->middleware('can:payroll.view')
                ->name('calculate');

            Route::post(
                '/save',
                [MonthlyPayrollController::class, 'save']
            )
                ->middleware('can:payroll.save')
                ->name('save');
        });

    // Payroll history.
    Route::prefix('hr/payroll/history')
        ->name('hr.payroll.history.')
        ->group(function (): void {
            Route::get(
                '/',
                [PayrollHistoryController::class, 'index']
            )
                ->middleware('can:payroll.view')
                ->name('index');

            Route::get(
                '/data',
                [PayrollHistoryController::class, 'data']
            )
                ->middleware('can:payroll.view')
                ->name('data');

            Route::get(
                '/{record}',
                [PayrollHistoryController::class, 'show']
            )
                ->whereNumber('record')
                ->middleware('can:payroll.view')
                ->name('show');
        });

    // Payroll approval workflow.
    Route::prefix('hr/payroll/approvals')
        ->name('hr.payroll.approvals.')
        ->group(function (): void {

            Route::get(
                '/',
                [PayrollApprovalController::class, 'index']
            )
                ->middleware('can:payroll.view')
                ->name('index');

            Route::get(
                '/data',
                [PayrollApprovalController::class, 'data']
            )
                ->middleware('can:payroll.view')
                ->name('data');

            Route::post(
                '/{record}/submit',
                [PayrollApprovalController::class, 'submit']
            )
                ->whereNumber('record')
                ->middleware('can:payroll.submit')
                ->name('submit');

            Route::post(
                '/{record}/approve',
                [PayrollApprovalController::class, 'approve']
            )
                ->whereNumber('record')
                ->middleware('can:payroll.approve')
                ->name('approve');

            Route::post(
                '/{record}/reject',
                [PayrollApprovalController::class, 'reject']
            )
                ->whereNumber('record')
                ->middleware('can:payroll.approve')
                ->name('reject');

            Route::post(
                '/{record}/finalize',
                [PayrollApprovalController::class, 'finalize']
            )
                ->whereNumber('record')
                ->middleware('can:payroll.finalize')
                ->name('finalize');
        });

    // Employee records.
    Route::prefix('employees')->name('employees.')->group(function (): void {
        Route::get('/', [EmployeeController::class, 'index'])
            ->can('viewAny', EmployeeProfile::class)
            ->name('index');

        Route::get('/data', EmployeeTableController::class)
            ->can('viewAny', EmployeeProfile::class)
            ->name('data');

        Route::get('/export', EmployeeExportController::class)
            ->can('viewAny', EmployeeProfile::class)
            ->name('export');

        Route::get('/export/download/{exportId}', [EmployeeExportController::class, 'download'])
            ->can('viewAny', EmployeeProfile::class)
            ->name('export.download');

        Route::get('/create', [EmployeeController::class, 'create'])
            ->can('create', EmployeeProfile::class)
            ->name('create');

        Route::post('/', [EmployeeController::class, 'store'])
            ->can('create', EmployeeProfile::class)
            ->name('store');

        // Static route before /{employee}.
        Route::prefix('lifecycle-templates')
            ->name('lifecycle-templates.')
            ->middleware('can:employees.manage_lifecycle_templates')
            ->group(function (): void {
                Route::get('/', [EmployeeLifecycleTemplateController::class, 'index'])
                    ->name('index');

                Route::get('/data', [EmployeeLifecycleTemplateController::class, 'data'])
                    ->name('data');

                Route::get('/export', LifecycleTemplateExportController::class)
                    ->name('export');

                Route::get('/export/download/{filename}', [LifecycleTemplateExportController::class, 'download'])
                    ->name('export.download');

                Route::post('/', [EmployeeLifecycleTemplateController::class, 'store'])
                    ->name('store');

                Route::put('/{lifecycleTemplate}', [EmployeeLifecycleTemplateController::class, 'update'])
                    ->whereNumber('lifecycleTemplate')
                    ->name('update');

                Route::post('/{lifecycleTemplate}/activate', [EmployeeLifecycleTemplateController::class, 'activate'])
                    ->whereNumber('lifecycleTemplate')
                    ->name('activate');

                Route::post('/{lifecycleTemplate}/deactivate', [EmployeeLifecycleTemplateController::class, 'deactivate'])
                    ->whereNumber('lifecycleTemplate')
                    ->name('deactivate');
            });

        Route::get('/{employee}/shares/data', [EmployeeShareController::class, 'data'])
            ->withTrashed()
            ->can('access_sharing.manage')
            ->can('view', 'employee')
            ->name('shares.data');

        Route::get('/{employee}/training/data', [EmployeeHrTableController::class, 'training'])
            ->withTrashed()
            ->can('view', 'employee')
            ->name('training.data');

        Route::get('/{employee}/documents/data', [EmployeeHrTableController::class, 'documents'])
            ->withTrashed()
            ->can('viewDocuments', 'employee')
            ->name('documents.data');

        Route::get('/{employee}', [EmployeeController::class, 'show'])
            ->withTrashed()
            ->can('view', 'employee')
            ->name('show');

        Route::get('/{employee}/edit', [EmployeeController::class, 'edit'])
            ->can('update', 'employee')
            ->name('edit');

        Route::put('/{employee}', [EmployeeController::class, 'update'])
            ->can('update', 'employee')
            ->name('update');

        Route::delete('/{employee}', [EmployeeController::class, 'destroy'])
            ->can('delete', 'employee')
            ->name('destroy');

        Route::post('/{employee}/restore', [EmployeeController::class, 'restore'])
            ->withTrashed()
            ->can('restore', 'employee')
            ->name('restore');

        Route::post('/{employee}/shares', [EmployeeShareController::class, 'store'])
            ->can('access_sharing.manage')
            ->can('view', 'employee')
            ->name('shares.store');

        Route::post('/{employee}/shares/{share}/revoke', [EmployeeShareController::class, 'revoke'])
            ->can('access_sharing.manage')
            ->can('view', 'employee')
            ->name('shares.revoke');

        Route::post('/{employee}/onboarding/start', [EmployeeLifecycleController::class, 'startOnboarding'])
            ->can('onboard', 'employee')
            ->name('onboarding.start');

        Route::post('/{employee}/offboarding/start', [EmployeeLifecycleController::class, 'startOffboarding'])
            ->can('offboard', 'employee')
            ->name('offboarding.start');

        Route::post('/{employee}/lifecycle/{lifecycleCase}/steps', [EmployeeLifecycleController::class, 'addStep'])
            ->whereNumber('lifecycleCase')
            ->name('lifecycle.steps.store');

        Route::post('/{employee}/lifecycle/{lifecycleCase}/steps/{step}/toggle', [EmployeeLifecycleController::class, 'toggleStep'])
            ->whereNumber('lifecycleCase')
            ->whereNumber('step')
            ->name('lifecycle.steps.toggle');

        Route::delete('/{employee}/lifecycle/{lifecycleCase}/steps/{step}', [EmployeeLifecycleController::class, 'removeStep'])
            ->whereNumber('lifecycleCase')
            ->whereNumber('step')
            ->name('lifecycle.steps.destroy');

        Route::post('/{employee}/lifecycle/{lifecycleCase}/complete', [EmployeeLifecycleController::class, 'complete'])
            ->whereNumber('lifecycleCase')
            ->name('lifecycle.complete');

        Route::post('/{employee}/lifecycle/{lifecycleCase}/cancel', [EmployeeLifecycleController::class, 'cancel'])
            ->whereNumber('lifecycleCase')
            ->name('lifecycle.cancel');

        Route::post('/{employee}/training', [EmployeeTrainingController::class, 'store'])
            ->can('manageTraining', 'employee')
            ->name('training.store');

        Route::delete('/{employee}/training/{trainingRecord}', [EmployeeTrainingController::class, 'destroy'])
            ->whereNumber('trainingRecord')
            ->can('manageTraining', 'employee')
            ->name('training.destroy');

        Route::post('/{employee}/documents', [EmployeeDocumentController::class, 'store'])
            ->can('manageDocuments', 'employee')
            ->name('documents.store');

        Route::get('/{employee}/documents/{document}/download', [EmployeeDocumentController::class, 'download'])
            ->whereNumber('document')
            ->can('viewDocuments', 'employee')
            ->name('documents.download');

        Route::delete('/{employee}/documents/{document}', [EmployeeDocumentController::class, 'destroy'])
            ->whereNumber('document')
            ->can('manageDocuments', 'employee')
            ->name('documents.destroy');
    });

    // Leave management.
    Route::prefix('leave')->name('leave.')->group(function (): void {
        Route::prefix('types')->name('types.')
            ->middleware('can:leave.manage_types')
            ->group(function (): void {
                Route::get('/', [LeaveTypeController::class, 'index'])->name('index');
                Route::get('/data', LeaveTypeTableController::class)->name('data');
                Route::post('/', [LeaveTypeController::class, 'store'])->name('store');
                Route::put('/{leaveType}', [LeaveTypeController::class, 'update'])
                    ->whereNumber('leaveType')->name('update');
                Route::post('/{leaveType}/activate', [LeaveTypeController::class, 'activate'])
                    ->whereNumber('leaveType')->name('activate');
                Route::post('/{leaveType}/deactivate', [LeaveTypeController::class, 'deactivate'])
                    ->whereNumber('leaveType')->name('deactivate');
            });

        Route::prefix('holidays')->name('holidays.')
            ->middleware('can:leave.manage_types')
            ->group(function (): void {
                Route::get('/', [HolidayController::class, 'index'])->name('index');
                Route::get('/data', HolidayTableController::class)->name('data');
                Route::post('/', [HolidayController::class, 'store'])->name('store');
                Route::delete('/{holiday}', [HolidayController::class, 'destroy'])
                    ->whereNumber('holiday')->name('destroy');
            });

        Route::get('/', [LeaveRequestController::class, 'index'])
            ->can('leave.view')->name('index');
        Route::get('/data', LeaveTableController::class)
            ->can('leave.view')->name('data');
        Route::get('/export', LeaveExportController::class)
            ->can('leave.view')->name('export');
        Route::get('/export/download/{filename}', [LeaveExportController::class, 'download'])
            ->can('leave.view')->name('export.download');
        Route::get('/create', [LeaveRequestController::class, 'create'])
            ->can('leave.request')->name('create');
        Route::post('/', [LeaveRequestController::class, 'store'])
            ->can('leave.request')->name('store');
        Route::get('/{leaveRequest}', [LeaveRequestController::class, 'show'])
            ->whereNumber('leaveRequest')->can('view', 'leaveRequest')->name('show');
        Route::get('/{leaveRequest}/attachment', [LeaveRequestController::class, 'attachment'])
            ->whereNumber('leaveRequest')->can('view', 'leaveRequest')->name('attachment');
        Route::post('/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])
            ->whereNumber('leaveRequest')->can('approve', 'leaveRequest')->name('approve');
        Route::post('/{leaveRequest}/reject', [LeaveRequestController::class, 'reject'])
            ->whereNumber('leaveRequest')->can('approve', 'leaveRequest')->name('reject');
        Route::post('/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel'])
            ->whereNumber('leaveRequest')->can('cancel', 'leaveRequest')->name('cancel');
        Route::post('/{leaveRequest}/return', [LeaveRequestController::class, 'recordReturn'])
            ->whereNumber('leaveRequest')->can('recordReturn', 'leaveRequest')->name('return');
    });

    // Attendance management.
    Route::prefix('attendance')->name('attendance.')->group(function (): void {
        Route::get('/statuses', fn (Request $request) => app(LookupController::class)->index($request, 'attendance_statuses'))->name('statuses');
        Route::get('/', [AttendanceController::class, 'index'])
            ->can('attendance.view')->name('index');
        Route::get('/data', AttendanceTableController::class)
            ->can('attendance.view')->name('data');
        Route::get('/export', AttendanceExportController::class)
            ->can('attendance.view')->name('export');
        Route::get('/export/download/{exportId}', [AttendanceExportController::class, 'download'])
            ->can('attendance.view')->name('export.download');
        Route::post('/clock-in', [AttendanceController::class, 'clockIn'])
            ->can('attendance.record')->name('clock-in');
        Route::post('/clock-out', [AttendanceController::class, 'clockOut'])
            ->can('attendance.record')->name('clock-out');
        Route::get('/records/create', [AttendanceController::class, 'create'])
            ->can('create', AttendanceRecord::class)->name('records.create');
        Route::post('/records', [AttendanceController::class, 'store'])
            ->can('create', AttendanceRecord::class)->name('records.store');
        Route::get('/records/{record}/edit', [AttendanceController::class, 'edit'])
            ->whereNumber('record')->can('update', 'record')->name('records.edit');
        Route::put('/records/{record}', [AttendanceController::class, 'update'])
            ->whereNumber('record')->can('update', 'record')->name('records.update');

        Route::post('/break/start', [AttendanceController::class, 'startBreak'])
            ->can('attendance.record')->name('break.start');
        Route::post('/break/end', [AttendanceController::class, 'endBreak'])
            ->can('attendance.record')->name('break.end');

        Route::get('/corrections', [AttendanceCorrectionController::class, 'index'])
            ->can('attendance.view')->name('corrections.index');
        Route::get('/corrections/data', [AttendanceCorrectionTableController::class, 'table'])
            ->can('attendance.view')->name('corrections.data');
        Route::get('/corrections/cards', [AttendanceCorrectionTableController::class, 'cards'])
            ->can('attendance.view')->name('corrections.cards');
        Route::get('/records/{record}/corrections/create', [AttendanceCorrectionController::class, 'create'])
            ->whereNumber('record')->can('requestCorrection', 'record')->name('corrections.create');
        Route::post('/records/{record}/corrections', [AttendanceCorrectionController::class, 'store'])
            ->whereNumber('record')->can('requestCorrection', 'record')->name('corrections.store');
        Route::post('/corrections/{correction}/approve', [AttendanceCorrectionController::class, 'approve'])
            ->whereNumber('correction')->can('review', 'correction')->name('corrections.approve');
        Route::post('/corrections/{correction}/reject', [AttendanceCorrectionController::class, 'reject'])
            ->whereNumber('correction')->can('review', 'correction')->name('corrections.reject');
        Route::post('/corrections/{correction}/cancel', [AttendanceCorrectionController::class, 'cancel'])
            ->whereNumber('correction')->can('cancel', 'correction')->name('corrections.cancel');

        Route::prefix('schedules')->name('schedules.')
            ->middleware('can:attendance.manage_schedules')
            ->group(function (): void {
                Route::get('/', [WorkScheduleController::class, 'index'])->name('index');
                Route::get('/data', [WorkScheduleTableController::class, 'schedules'])->name('data');
                Route::get('/assignments/data', [WorkScheduleTableController::class, 'assignments'])->name('assignments.data');
                Route::post('/initialize', [WorkScheduleController::class, 'initialize'])->name('initialize');
                Route::post('/', [WorkScheduleController::class, 'store'])->name('store');
                Route::put('/{schedule}', [WorkScheduleController::class, 'update'])
                    ->whereNumber('schedule')->name('update');
                Route::post('/{schedule}/activate', [WorkScheduleController::class, 'activate'])
                    ->whereNumber('schedule')->name('activate');
                Route::post('/{schedule}/deactivate', [WorkScheduleController::class, 'deactivate'])
                    ->whereNumber('schedule')->name('deactivate');
                Route::post('/{schedule}/assignments', [WorkScheduleController::class, 'assign'])
                    ->whereNumber('schedule')->name('assign');
                Route::post('/assignments/{assignment}/end', [WorkScheduleController::class, 'endAssignment'])
                    ->whereNumber('assignment')->name('assignments.end');
            });
    });

    // Project management.
    // Operations Command Exception Radar (scoped to projects.review_escalations)
    Route::get('/operations/command', OperationsCommandController::class)
        ->middleware('can:projects.review_escalations')
        ->name('operations.command');

    Route::prefix('projects')->name('projects.')->group(function (): void {
        Route::get('/risk-categories', fn (Request $request) => app(LookupController::class)->index($request, 'risk_categories'))->name('risk-categories');
        Route::get('/escalations', [ProjectTaskEscalationController::class, 'index'])
            ->name('escalations.index');
        Route::get('/escalations/data', ProjectTaskEscalationTableController::class)
            ->name('escalations.data');
        Route::get('/escalations/export', [ProjectTaskEscalationController::class, 'export'])
            ->name('escalations.export');
        Route::get('/escalations/{escalation}', [ProjectTaskEscalationController::class, 'show'])
            ->whereNumber('escalation')
            ->name('escalations.show');
        Route::post('/escalations/{escalation}/pin', [ProjectTaskEscalationController::class, 'togglePin'])
            ->whereNumber('escalation')
            ->middleware('can:projects.review_escalations')
            ->name('escalations.pin');
        Route::post('/escalations/{escalation}/review', [ProjectTaskEscalationController::class, 'review'])
            ->whereNumber('escalation')
            ->middleware('can:projects.review_escalations')
            ->name('escalations.review');
        Route::post('/escalations/{escalation}/questions', [ProjectTaskEscalationController::class, 'askQuestion'])
            ->whereNumber('escalation')
            ->middleware('can:projects.review_escalations')
            ->name('escalations.questions.store');
        Route::post('/escalations/{escalation}/questions/{question}/answer', [ProjectTaskEscalationController::class, 'answerQuestion'])
            ->whereNumber('escalation')->whereNumber('question')
            ->name('escalations.questions.answer');
        Route::get('/', [ProjectController::class, 'index'])
            ->can('viewAny', Project::class)->name('index');
        Route::get('/data', ProjectTableController::class)
            ->can('viewAny', Project::class)->name('data');
        Route::get('/export', ProjectExportController::class)
            ->can('viewAny', Project::class)->name('export');
        Route::get('/export/download/{filename}', [ProjectExportController::class, 'download'])
            ->can('viewAny', Project::class)->name('export.download');
        Route::get('/create', [ProjectController::class, 'create'])
            ->can('create', Project::class)->name('create');
        Route::post('/', [ProjectController::class, 'store'])
            ->can('create', Project::class)->name('store');
        Route::get('/{project}', [ProjectController::class, 'show'])
            ->whereNumber('project')->can('view', 'project')->name('show');
        Route::get('/{project}/{section}', [ProjectController::class, 'show'])
            ->whereNumber('project')
            ->where('section', 'overview|tasks|plan|tickets|weekly-plans|meetings|risks|escalations|files|activity')
            ->can('view', 'project')->name('show.section');
        Route::get('/{project}/edit', [ProjectController::class, 'edit'])
            ->whereNumber('project')->can('update', 'project')->name('edit');
        Route::put('/{project}', [ProjectController::class, 'update'])
            ->whereNumber('project')->can('update', 'project')->name('update');
        Route::post('/{project}/status', [ProjectController::class, 'changeStatus'])
            ->whereNumber('project')->can('changeStatus', 'project')->name('status');
        Route::post('/{project}/archive', [ProjectController::class, 'archive'])
            ->whereNumber('project')->can('archive', 'project')->name('archive');
        Route::post('/{project}/restore', [ProjectController::class, 'restore'])
            ->whereNumber('project')->can('archive', 'project')->name('restore');

        Route::post('/{project}/members', [ProjectMemberController::class, 'store'])
            ->whereNumber('project')->can('manageMembers', 'project')->name('members.store');
        Route::delete('/{project}/members/{member}', [ProjectMemberController::class, 'destroy'])
            ->whereNumber('project')->whereNumber('member')->scopeBindings()
            ->can('manageMembers', 'project')->name('members.destroy');

        Route::post('/{project}/milestones', [ProjectMilestoneController::class, 'store'])
            ->whereNumber('project')->can('update', 'project')->name('milestones.store');
        Route::put('/{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'update'])
            ->whereNumber('project')->whereNumber('milestone')->scopeBindings()
            ->can('update', 'project')->name('milestones.update');
        Route::delete('/{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'destroy'])
            ->whereNumber('project')->whereNumber('milestone')->scopeBindings()
            ->can('update', 'project')->name('milestones.destroy');

        Route::post('/{project}/deliverables', [ProjectDeliverableController::class, 'store'])
            ->whereNumber('project')->can('update', 'project')->name('deliverables.store');
        Route::put('/{project}/deliverables/{deliverable}', [ProjectDeliverableController::class, 'update'])
            ->whereNumber('project')->whereNumber('deliverable')->scopeBindings()
            ->can('update', 'project')->name('deliverables.update');
        Route::delete('/{project}/deliverables/{deliverable}', [ProjectDeliverableController::class, 'destroy'])
            ->whereNumber('project')->whereNumber('deliverable')->scopeBindings()
            ->can('update', 'project')->name('deliverables.destroy');

        Route::post('/{project}/dependencies', [ProjectDependencyController::class, 'store'])
            ->whereNumber('project')->can('update', 'project')->name('dependencies.store');
        Route::delete('/{project}/dependencies/{dependency}', [ProjectDependencyController::class, 'destroy'])
            ->whereNumber('project')->whereNumber('dependency')->scopeBindings()
            ->can('update', 'project')->name('dependencies.destroy');

        Route::post('/{project}/documents', [ProjectDocumentController::class, 'store'])
            ->whereNumber('project')->can('manageDocuments', 'project')->name('documents.store');
        Route::get('/{project}/documents/{document}/download', [ProjectDocumentController::class, 'download'])
            ->whereNumber('project')->whereNumber('document')->scopeBindings()
            ->can('viewDocuments', 'project')->name('documents.download');
        Route::delete('/{project}/documents/{document}', [ProjectDocumentController::class, 'destroy'])
            ->whereNumber('project')->whereNumber('document')->scopeBindings()
            ->can('manageDocuments', 'project')->name('documents.destroy');

        Route::post('/{project}/risks', [ProjectRiskController::class, 'store'])
            ->whereNumber('project')->can('manageRisks', 'project')->name('risks.store');
        Route::post('/{project}/escalations', [ProjectTaskEscalationController::class, 'store'])
            ->whereNumber('project')->can('escalateTasks', 'project')->name('escalations.store');
        Route::post('/{project}/escalations/bulk', [ProjectTaskEscalationController::class, 'bulkStore'])
            ->whereNumber('project')->can('escalateTasks', 'project')->name('escalations.bulk');
        Route::get('/{project}/weekly-snapshot', [ProjectTaskEscalationController::class, 'weeklySnapshot'])
            ->whereNumber('project')->can('view', 'project')->name('weekly-snapshot');
        Route::put('/{project}/escalations/{escalation}', [ProjectTaskEscalationController::class, 'update'])
            ->whereNumber('project')->whereNumber('escalation')
            ->can('escalateTasks', 'project')->name('escalations.update');
        Route::post('/{project}/escalations/{escalation}/withdraw', [ProjectTaskEscalationController::class, 'withdraw'])
            ->whereNumber('project')->whereNumber('escalation')
            ->can('escalateTasks', 'project')->name('escalations.withdraw');
        Route::put('/{project}/risks/{risk}', [ProjectRiskController::class, 'update'])
            ->whereNumber('project')->whereNumber('risk')->scopeBindings()
            ->can('manageRisks', 'project')->name('risks.update');
        Route::delete('/{project}/risks/{risk}', [ProjectRiskController::class, 'destroy'])
            ->whereNumber('project')->whereNumber('risk')->scopeBindings()
            ->can('manageRisks', 'project')->name('risks.destroy');

        Route::post('/{project}/scope-changes', [ProjectScopeChangeController::class, 'store'])
            ->whereNumber('project')->can('manageScope', 'project')->name('scope-changes.store');
        Route::post('/{project}/scope-changes/{scopeChange}/decision', [ProjectScopeChangeController::class, 'decide'])
            ->whereNumber('project')->whereNumber('scopeChange')->scopeBindings()
            ->can('approveScope', 'project')->name('scope-changes.decision');
        Route::post('/{project}/scope-changes/{scopeChange}/withdraw', [ProjectScopeChangeController::class, 'withdraw'])
            ->whereNumber('project')->whereNumber('scopeChange')->scopeBindings()
            ->name('scope-changes.withdraw');
    });

    // Task and deadline management.
    Route::get('/settings/task-categories', fn () => redirect()->route('tasks.categories.index'))
        ->middleware('can:tasks.manage_settings')->name('settings.task-categories');

    Route::prefix('tasks')->name('tasks.')->group(function (): void {
        Route::get('/priorities', fn (Request $request) => app(LookupController::class)->index($request, 'priorities'))->name('priorities');
        Route::middleware('can:tasks.manage_settings')->prefix('categories')->name('categories.')->group(function (): void {
            Route::get('/', [TaskCategoryController::class, 'index'])->name('index');
            Route::post('/', [TaskCategoryController::class, 'store'])->name('store');
            Route::put('/{category}', [TaskCategoryController::class, 'update'])->whereNumber('category')->name('update');
            Route::delete('/{category}', [TaskCategoryController::class, 'destroy'])->whereNumber('category')->name('destroy');
        });
        Route::get('/', [TaskController::class, 'index'])
            ->can('viewAny', Task::class)->name('index');
        Route::get('/data', TaskTableController::class)
            ->can('viewAny', Task::class)->name('data');
        Route::get('/export', TaskExportController::class)
            ->can('viewAny', Task::class)->name('export');
        Route::get('/export/download/{filename}', [TaskExportController::class, 'download'])
            ->can('viewAny', Task::class)->name('export.download');
        Route::get('/create', [TaskController::class, 'create'])
            ->can('create', Task::class)->name('create');
        Route::post('/', [TaskController::class, 'store'])
            ->can('create', Task::class)->name('store');
        Route::get('/{task}', [TaskController::class, 'show'])
            ->whereNumber('task')->can('view', 'task')->name('show');
        Route::get('/{task}/edit', [TaskController::class, 'edit'])
            ->whereNumber('task')->can('update', 'task')->name('edit');
        Route::put('/{task}', [TaskController::class, 'update'])
            ->whereNumber('task')->can('update', 'task')->name('update');
        Route::post('/{task}/status', [TaskController::class, 'changeStatus'])
            ->whereNumber('task')->can('changeStatus', 'task')->name('status');
        Route::post('/{task}/estimate', [TaskController::class, 'estimate'])
            ->whereNumber('task')->can('estimate', 'task')->name('estimate');

        Route::post('/{task}/checklist', [TaskChecklistController::class, 'store'])
            ->whereNumber('task')->can('update', 'task')->name('checklist.store');
        Route::post('/{task}/checklist/{checklistItem}/toggle', [TaskChecklistController::class, 'toggle'])
            ->whereNumber('task')->whereNumber('checklistItem')->scopeBindings()
            ->can('changeStatus', 'task')->name('checklist.toggle');
        Route::delete('/{task}/checklist/{checklistItem}', [TaskChecklistController::class, 'destroy'])
            ->whereNumber('task')->whereNumber('checklistItem')->scopeBindings()
            ->can('update', 'task')->name('checklist.destroy');

        Route::post('/{task}/dependencies', [TaskDependencyController::class, 'store'])
            ->whereNumber('task')->can('update', 'task')->name('dependencies.store');
        Route::delete('/{task}/dependencies/{dependency}', [TaskDependencyController::class, 'destroy'])
            ->whereNumber('task')->whereNumber('dependency')->scopeBindings()
            ->can('update', 'task')->name('dependencies.destroy');

        Route::post('/{task}/comments', [TaskCommentController::class, 'store'])
            ->whereNumber('task')->can('view', 'task')->name('comments.store');

        Route::post('/{task}/deadline-changes', [TaskDeadlineController::class, 'store'])
            ->whereNumber('task')->can('changeStatus', 'task')->name('deadline-changes.store');
        Route::post('/{task}/deadline-changes/{deadlineChange}/decision', [TaskDeadlineController::class, 'decide'])
            ->whereNumber('task')->whereNumber('deadlineChange')->scopeBindings()
            ->can('update', 'task')->name('deadline-changes.decide');

        Route::post('/{task}/attachments', [TaskAttachmentController::class, 'store'])
            ->whereNumber('task')->can('update', 'task')->name('attachments.store');
        Route::get('/{task}/attachments/{attachment}/download', [TaskAttachmentController::class, 'download'])
            ->whereNumber('task')->whereNumber('attachment')->scopeBindings()
            ->can('view', 'task')->name('attachments.download');
        Route::delete('/{task}/attachments/{attachment}', [TaskAttachmentController::class, 'destroy'])
            ->whereNumber('task')->whereNumber('attachment')->scopeBindings()
            ->can('update', 'task')->name('attachments.destroy');
    });

    // Timesheets and weekly time tracking.
    Route::prefix('timesheets')->name('timesheets.')->group(function (): void {
        Route::get('/', [TimesheetController::class, 'index'])->name('index');
        Route::get('/current', [TimesheetController::class, 'current'])->name('current');
        Route::get('/{timesheet}', [TimesheetController::class, 'show'])
            ->whereNumber('timesheet')->name('show');
        Route::post('/{timesheet}/entries', [TimesheetController::class, 'storeEntry'])
            ->whereNumber('timesheet')->name('entries.store');
        Route::delete('/entries/{entry}', [TimesheetController::class, 'destroyEntry'])
            ->whereNumber('entry')->name('entries.destroy');
        Route::post('/{timesheet}/submit', [TimesheetController::class, 'submit'])
            ->whereNumber('timesheet')->name('submit');
        Route::post('/{timesheet}/approve', [TimesheetController::class, 'approve'])
            ->whereNumber('timesheet')->name('approve');
        Route::post('/{timesheet}/reject', [TimesheetController::class, 'reject'])
            ->whereNumber('timesheet')->name('reject');
    });

    // Workflow configuration.
    Route::prefix('workflow')->name('workflow.')->group(function (): void {
        $types = 'project|task|document|ticket|bpo_ticket|meeting|weekly_plan|lead';
        Route::get('/{type}/transitions/data', WorkflowTransitionTableController::class)
            ->where('type', $types)->name('transitions.data');
        Route::get('/{type}/transitions/export', [WorkflowTransitionExportController::class, 'export'])
            ->where('type', $types)->name('transitions.export');
        Route::get('/{type}/transitions/export/download/{filename}', [WorkflowTransitionExportController::class, 'download'])
            ->where('type', $types)->name('transitions.export.download');
        Route::get('/{type}', [WorkflowController::class, 'index'])
            ->where('type', $types)->name('index');
        Route::put('/{type}/definition', [WorkflowController::class, 'saveDefinition'])
            ->where('type', $types)->name('definition.save');
        Route::post('/{type}/transitions', [WorkflowController::class, 'saveTransition'])
            ->where('type', $types)->name('transitions.save');
        Route::delete('/{type}/transitions/{transition}', [WorkflowController::class, 'destroyTransition'])
            ->where('type', $types)->whereNumber('transition')->name('transitions.destroy');
        Route::post('/{type}/statuses', [WorkflowController::class, 'storeStatus'])
            ->where('type', $types)->name('statuses.store');
        Route::patch('/{type}/statuses/reorder', [WorkflowController::class, 'reorderStatuses'])
            ->where('type', $types)->name('statuses.reorder');
        Route::patch('/{type}/statuses/{key}/toggle', [WorkflowController::class, 'toggleStatus'])
            ->where('type', $types)->name('statuses.toggle');
        Route::patch('/{type}/statuses/{key}', [WorkflowController::class, 'updateStatus'])
            ->where('type', $types)->name('statuses.update');
        Route::put('/{type}/statuses/{key}', [WorkflowController::class, 'renameStatus'])
            ->where('type', $types)->name('statuses.rename');
    });

    // Ticket management.
    Route::prefix('tickets')->name('tickets.')->group(function (): void {
        Route::prefix('types')->name('types.')
            ->middleware('can:tickets.manage_types')
            ->group(function (): void {
                Route::get('/', [TicketTypeController::class, 'index'])->name('index');
                Route::post('/', [TicketTypeController::class, 'store'])->name('store');
                Route::put('/{ticketType}', [TicketTypeController::class, 'update'])
                    ->whereNumber('ticketType')->name('update');
                Route::post('/{ticketType}/activate', [TicketTypeController::class, 'activate'])
                    ->whereNumber('ticketType')->name('activate');
                Route::post('/{ticketType}/deactivate', [TicketTypeController::class, 'deactivate'])
                    ->whereNumber('ticketType')->name('deactivate');
            });

        Route::prefix('settings')->name('settings.')
            ->middleware('can:tickets.manage_types')
            ->group(function (): void {
                Route::get('/', [TicketSettingsController::class, 'index'])->name('index');
                Route::post('/categories', [TicketSettingsController::class, 'storeCategory'])->name('categories.store');
                Route::put('/categories/{category}', [TicketSettingsController::class, 'updateCategory'])->whereNumber('category')->name('categories.update');
                Route::post('/fields', [TicketSettingsController::class, 'storeField'])->name('fields.store');
                Route::put('/fields/{field}', [TicketSettingsController::class, 'updateField'])->whereNumber('field')->name('fields.update');
                Route::post('/sla-policies', [TicketSettingsController::class, 'storeSlaPolicy'])->name('sla.store');
                Route::put('/sla-policies/{policy}', [TicketSettingsController::class, 'updateSlaPolicy'])->whereNumber('policy')->name('sla.update');
                Route::post('/escalation-rules', [TicketSettingsController::class, 'storeEscalationRule'])->name('escalations.store');
                Route::put('/escalation-rules/{rule}', [TicketSettingsController::class, 'updateEscalationRule'])->whereNumber('rule')->name('escalations.update');
            });

        Route::get('/categories', [TicketSettingsController::class, 'categories'])
            ->middleware('can:tickets.manage_types')->name('categories.index');
        Route::get('/priorities', fn (Request $request) => app(LookupController::class)->index($request, 'ticket_priorities'))->name('priorities');
        Route::get('/severities', fn (Request $request) => app(LookupController::class)->index($request, 'ticket_severities'))->name('severities');
        Route::get('/statuses', fn () => redirect('/workflow/ticket'))->name('statuses');
        Route::get('/analytics', TicketAnalyticsController::class)
            ->can('viewAny', Ticket::class)->name('analytics');
        Route::get('/', [TicketController::class, 'index'])
            ->can('viewAny', Ticket::class)->name('index');
        Route::get('/data', TicketTableController::class)
            ->can('viewAny', Ticket::class)->name('data');
        Route::get('/export', TicketExportController::class)
            ->can('viewAny', Ticket::class)->name('export');
        Route::get('/export/download/{filename}', [TicketExportController::class, 'download'])
            ->can('viewAny', Ticket::class)->name('export.download');
        Route::get('/create', [TicketController::class, 'create'])
            ->can('create', Ticket::class)->name('create');
        Route::post('/', [TicketController::class, 'store'])
            ->can('create', Ticket::class)->name('store');
        Route::get('/{ticket}', [TicketController::class, 'show'])
            ->whereNumber('ticket')->can('view', 'ticket')->name('show');
        Route::get('/{ticket}/quick', [TicketController::class, 'quick'])
            ->whereNumber('ticket')->can('view', 'ticket')->name('quick');
        Route::get('/{ticket}/edit', [TicketController::class, 'edit'])
            ->whereNumber('ticket')->can('update', 'ticket')->name('edit');
        Route::put('/{ticket}', [TicketController::class, 'update'])
            ->whereNumber('ticket')->can('update', 'ticket')->name('update');
        Route::delete('/{ticket}', [TicketController::class, 'destroy'])
            ->whereNumber('ticket')->can('delete', 'ticket')->name('destroy');
        Route::post('/{ticket}/status', [TicketController::class, 'changeStatus'])
            ->whereNumber('ticket')->can('changeStatus', 'ticket')->name('status');
        Route::post('/{ticket}/comments', [TicketController::class, 'storeComment'])
            ->whereNumber('ticket')->can('view', 'ticket')->name('comments.store');
        Route::post('/{ticket}/attachments', [TicketController::class, 'storeAttachment'])
            ->whereNumber('ticket')->can('update', 'ticket')->name('attachments.store');
        Route::get('/{ticket}/attachments/{attachment}', [TicketController::class, 'downloadAttachment'])
            ->whereNumber(['ticket', 'attachment'])->can('view', 'ticket')->name('attachments.download');
        Route::delete('/{ticket}/attachments/{attachment}', [TicketController::class, 'destroyAttachment'])
            ->whereNumber(['ticket', 'attachment'])->can('update', 'ticket')->name('attachments.destroy');
    });

    // Weekly planning and deliverables.
    Route::prefix('weekly-plans')->name('weekly-plans.')->group(function (): void {
        Route::get('/commitment-statuses', fn (Request $request) => app(LookupController::class)->index($request, 'commitment_statuses'))->name('commitment-statuses');
        Route::get('/', [WeeklyPlanController::class, 'index'])
            ->can('viewAny', WeeklyPlan::class)->name('index');
        Route::get('/data', WeeklyPlanTableController::class)
            ->can('viewAny', WeeklyPlan::class)->name('data');
        Route::get('/export', WeeklyPlanExportController::class)
            ->can('viewAny', WeeklyPlan::class)->name('export');
        Route::get('/export/download/{filename}', [WeeklyPlanExportController::class, 'download'])
            ->can('viewAny', WeeklyPlan::class)->name('export.download');
        Route::get('/review', WeeklyPlanReviewController::class)
            ->can('viewAny', WeeklyPlan::class)->name('review');
        Route::get('/my-week', WeeklyPlanMyWeekController::class)
            ->can('viewAny', WeeklyPlan::class)->name('my-week');
        Route::get('/rollup', WeeklyPlanRollupController::class)
            ->can('viewAny', WeeklyPlan::class)->name('rollup');
        Route::get('/create', [WeeklyPlanController::class, 'create'])
            ->can('create', WeeklyPlan::class)->name('create');
        Route::post('/', [WeeklyPlanController::class, 'store'])
            ->can('create', WeeklyPlan::class)->name('store');
        Route::get('/{weeklyPlan}', [WeeklyPlanController::class, 'show'])
            ->whereNumber('weeklyPlan')->can('view', 'weeklyPlan')->name('show');
        Route::get('/{weeklyPlan}/edit', [WeeklyPlanController::class, 'edit'])
            ->whereNumber('weeklyPlan')->can('update', 'weeklyPlan')->name('edit');
        Route::put('/{weeklyPlan}', [WeeklyPlanController::class, 'update'])
            ->whereNumber('weeklyPlan')->can('update', 'weeklyPlan')->name('update');
        Route::post('/{weeklyPlan}/submit', [WeeklyPlanController::class, 'submit'])
            ->whereNumber('weeklyPlan')->name('submit');
        Route::post('/{weeklyPlan}/approve', [WeeklyPlanController::class, 'approve'])
            ->whereNumber('weeklyPlan')->name('approve');
        Route::post('/{weeklyPlan}/return', [WeeklyPlanController::class, 'returnPlan'])
            ->whereNumber('weeklyPlan')->name('return');
        Route::post('/{weeklyPlan}/cancel', [WeeklyPlanController::class, 'cancel'])
            ->whereNumber('weeklyPlan')->name('cancel');
        Route::post('/{weeklyPlan}/close', [WeeklyPlanController::class, 'close'])
            ->whereNumber('weeklyPlan')->name('close');

        Route::post('/{weeklyPlan}/commitments', [WeeklyCommitmentController::class, 'store'])
            ->whereNumber('weeklyPlan')->name('commitments.store');
        Route::put('/{weeklyPlan}/commitments/{commitment}', [WeeklyCommitmentController::class, 'update'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.update');
        Route::delete('/{weeklyPlan}/commitments/{commitment}', [WeeklyCommitmentController::class, 'destroy'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.destroy');
        Route::post('/{weeklyPlan}/commitments/{commitment}/start', [WeeklyCommitmentController::class, 'start'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.start');
        Route::post('/{weeklyPlan}/commitments/{commitment}/submit', [WeeklyCommitmentController::class, 'submit'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.submit');
        Route::post('/{weeklyPlan}/commitments/{commitment}/approve', [WeeklyCommitmentController::class, 'approve'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.approve');
        Route::post('/{weeklyPlan}/commitments/{commitment}/return', [WeeklyCommitmentController::class, 'returnCommitment'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.return');
        Route::post('/{weeklyPlan}/commitments/{commitment}/miss', [WeeklyCommitmentController::class, 'miss'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.miss');
        Route::post('/{weeklyPlan}/commitments/{commitment}/check-in', [WeeklyCommitmentController::class, 'checkIn'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.check-in');
        Route::post('/{weeklyPlan}/commitments/{commitment}/actual', [WeeklyCommitmentController::class, 'actual'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.actual');
        Route::post('/{weeklyPlan}/commitments/{commitment}/dependencies', [WeeklyCommitmentDependencyController::class, 'store'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.dependencies.store');
        Route::delete('/{weeklyPlan}/commitments/{commitment}/dependencies/{dependency}', [WeeklyCommitmentDependencyController::class, 'destroy'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->whereNumber('dependency')->scopeBindings()
            ->name('commitments.dependencies.destroy');

        Route::post('/{weeklyPlan}/pull', [WeeklyPlanController::class, 'pull'])
            ->whereNumber('weeklyPlan')->name('pull');
        Route::post('/{weeklyPlan}/pull-tasks', [WeeklyPlanController::class, 'pullTasks'])
            ->whereNumber('weeklyPlan')->name('pull-tasks');

        Route::post('/{weeklyPlan}/commitments/{commitment}/evidence', [WeeklyCommitmentEvidenceController::class, 'store'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('evidence.store');
        Route::get('/{weeklyPlan}/commitments/{commitment}/evidence/{evidence}/download', [WeeklyCommitmentEvidenceController::class, 'download'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->whereNumber('evidence')->scopeBindings()
            ->name('evidence.download');
        Route::delete('/{weeklyPlan}/commitments/{commitment}/evidence/{evidence}', [WeeklyCommitmentEvidenceController::class, 'destroy'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->whereNumber('evidence')->scopeBindings()
            ->name('evidence.destroy');

        Route::prefix('reports')->name('reports.')->group(function (): void {
            Route::get('/', [WeeklyPlanReportController::class, 'index'])->name('index');
            Route::get('/data', WeeklyPlanReportTableController::class)->name('data');
            Route::get('/export', [WeeklyPlanReportExportController::class, 'export'])->name('export');
            Route::get('/export/download/{filename}', [WeeklyPlanReportExportController::class, 'download'])->name('export.download');
            Route::get('/create', [WeeklyPlanReportController::class, 'create'])->name('create');
            Route::post('/', [WeeklyPlanReportController::class, 'store'])->name('store');
            Route::get('/{report}', [WeeklyPlanReportController::class, 'show'])->whereNumber('report')->name('show');
            Route::post('/{report}/submit', [WeeklyPlanReportController::class, 'submit'])->whereNumber('report')->name('submit');
            Route::post('/{report}/review', [WeeklyPlanReportController::class, 'review'])->whereNumber('report')->name('review');
        });
    });

    // Monthly planning (no day-level slots).
    Route::prefix('monthly-plans')->name('monthly-plans.')->group(function (): void {
        Route::get('/commitment-statuses', fn (Request $request) => app(LookupController::class)->index($request, 'commitment_statuses'))->name('commitment-statuses');
        Route::get('/', [MonthlyPlanController::class, 'index'])
            ->can('viewAny', MonthlyPlan::class)->name('index');
        Route::get('/data', MonthlyPlanTableController::class)
            ->can('viewAny', MonthlyPlan::class)->name('data');
        Route::get('/export', MonthlyPlanExportController::class)
            ->can('viewAny', MonthlyPlan::class)->name('export');
        Route::get('/export/download/{filename}', [MonthlyPlanExportController::class, 'download'])
            ->can('viewAny', MonthlyPlan::class)->name('export.download');
        Route::get('/review', MonthlyPlanReviewController::class)
            ->can('viewAny', MonthlyPlan::class)->name('review');
        Route::get('/my-month', MonthlyPlanMyMonthController::class)
            ->can('viewAny', MonthlyPlan::class)->name('my-month');
        Route::get('/rollup', MonthlyPlanRollupController::class)
            ->can('viewAny', MonthlyPlan::class)->name('rollup');
        Route::get('/create', [MonthlyPlanController::class, 'create'])
            ->can('create', MonthlyPlan::class)->name('create');
        Route::post('/', [MonthlyPlanController::class, 'store'])
            ->can('create', MonthlyPlan::class)->name('store');
        Route::get('/{monthlyPlan}', [MonthlyPlanController::class, 'show'])
            ->whereNumber('monthlyPlan')->can('view', 'monthlyPlan')->name('show');
        Route::get('/{monthlyPlan}/edit', [MonthlyPlanController::class, 'edit'])
            ->whereNumber('monthlyPlan')->can('update', 'monthlyPlan')->name('edit');
        Route::put('/{monthlyPlan}', [MonthlyPlanController::class, 'update'])
            ->whereNumber('monthlyPlan')->can('update', 'monthlyPlan')->name('update');
        Route::post('/{monthlyPlan}/submit', [MonthlyPlanController::class, 'submit'])
            ->whereNumber('monthlyPlan')->name('submit');
        Route::post('/{monthlyPlan}/approve', [MonthlyPlanController::class, 'approve'])
            ->whereNumber('monthlyPlan')->name('approve');
        Route::post('/{monthlyPlan}/return', [MonthlyPlanController::class, 'returnPlan'])
            ->whereNumber('monthlyPlan')->name('return');
        Route::post('/{monthlyPlan}/cancel', [MonthlyPlanController::class, 'cancel'])
            ->whereNumber('monthlyPlan')->name('cancel');
        Route::post('/{monthlyPlan}/close', [MonthlyPlanController::class, 'close'])
            ->whereNumber('monthlyPlan')->name('close');

        Route::post('/{monthlyPlan}/commitments', [MonthlyCommitmentController::class, 'store'])
            ->whereNumber('monthlyPlan')->name('commitments.store');
        Route::put('/{monthlyPlan}/commitments/{commitment}', [MonthlyCommitmentController::class, 'update'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.update');
        Route::delete('/{monthlyPlan}/commitments/{commitment}', [MonthlyCommitmentController::class, 'destroy'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.destroy');
        Route::post('/{monthlyPlan}/commitments/{commitment}/start', [MonthlyCommitmentController::class, 'start'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.start');
        Route::post('/{monthlyPlan}/commitments/{commitment}/submit', [MonthlyCommitmentController::class, 'submit'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.submit');
        Route::post('/{monthlyPlan}/commitments/{commitment}/approve', [MonthlyCommitmentController::class, 'approve'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.approve');
        Route::post('/{monthlyPlan}/commitments/{commitment}/return', [MonthlyCommitmentController::class, 'returnCommitment'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.return');
        Route::post('/{monthlyPlan}/commitments/{commitment}/miss', [MonthlyCommitmentController::class, 'miss'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.miss');
        Route::post('/{monthlyPlan}/commitments/{commitment}/check-in', [MonthlyCommitmentController::class, 'checkIn'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.check-in');
        Route::post('/{monthlyPlan}/commitments/{commitment}/actual', [MonthlyCommitmentController::class, 'actual'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.actual');
        Route::post('/{monthlyPlan}/commitments/{commitment}/dependencies', [MonthlyCommitmentDependencyController::class, 'store'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('commitments.dependencies.store');
        Route::delete('/{monthlyPlan}/commitments/{commitment}/dependencies/{dependency}', [MonthlyCommitmentDependencyController::class, 'destroy'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->whereNumber('dependency')->scopeBindings()
            ->name('commitments.dependencies.destroy');

        Route::post('/{monthlyPlan}/pull', [MonthlyPlanController::class, 'pull'])
            ->whereNumber('monthlyPlan')->name('pull');
        Route::post('/{monthlyPlan}/pull-tasks', [MonthlyPlanController::class, 'pullTasks'])
            ->whereNumber('monthlyPlan')->name('pull-tasks');

        Route::post('/{monthlyPlan}/commitments/{commitment}/evidence', [MonthlyCommitmentEvidenceController::class, 'store'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('evidence.store');
        Route::get('/{monthlyPlan}/commitments/{commitment}/evidence/{evidence}/download', [MonthlyCommitmentEvidenceController::class, 'download'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->whereNumber('evidence')->scopeBindings()
            ->name('evidence.download');
        Route::delete('/{monthlyPlan}/commitments/{commitment}/evidence/{evidence}', [MonthlyCommitmentEvidenceController::class, 'destroy'])
            ->whereNumber('monthlyPlan')->whereNumber('commitment')->whereNumber('evidence')->scopeBindings()
            ->name('evidence.destroy');

        Route::prefix('reports')->name('reports.')->group(function (): void {
            Route::get('/', [MonthlyPlanReportController::class, 'index'])->name('index');
            Route::get('/data', MonthlyPlanReportTableController::class)->name('data');
            Route::get('/export', [MonthlyPlanReportExportController::class, 'export'])->name('export');
            Route::get('/export/download/{filename}', [MonthlyPlanReportExportController::class, 'download'])->name('export.download');
            Route::get('/create', [MonthlyPlanReportController::class, 'create'])->name('create');
            Route::post('/', [MonthlyPlanReportController::class, 'store'])->name('store');
            Route::get('/{report}', [MonthlyPlanReportController::class, 'show'])->whereNumber('report')->name('show');
            Route::post('/{report}/submit', [MonthlyPlanReportController::class, 'submit'])->whereNumber('report')->name('submit');
            Route::post('/{report}/review', [MonthlyPlanReportController::class, 'review'])->whereNumber('report')->name('review');
        });
    });

    // Meeting management and notes.
    Route::prefix('meetings')->name('meetings.')->group(function (): void {
        Route::get('/', [MeetingController::class, 'index'])
            ->can('viewAny', Meeting::class)->name('index');
        Route::get('/data', MeetingTableController::class)
            ->can('viewAny', Meeting::class)->name('data');
        Route::get('/export', MeetingExportController::class)
            ->can('viewAny', Meeting::class)->name('export');
        Route::get('/export/download/{filename}', [MeetingExportController::class, 'download'])
            ->can('viewAny', Meeting::class)->name('export.download');
        Route::get('/availability', [MeetingController::class, 'availability'])
            ->can('viewAny', Meeting::class)->name('availability');
        Route::get('/create', [MeetingController::class, 'create'])
            ->can('create', Meeting::class)->name('create');
        Route::post('/', [MeetingController::class, 'store'])
            ->can('create', Meeting::class)->name('store');
        Route::get('/{meeting}', [MeetingController::class, 'show'])
            ->whereNumber('meeting')->can('view', 'meeting')->name('show');
        Route::get('/{meeting}/edit', [MeetingController::class, 'edit'])
            ->whereNumber('meeting')->can('update', 'meeting')->name('edit');
        Route::put('/{meeting}', [MeetingController::class, 'update'])
            ->whereNumber('meeting')->can('update', 'meeting')->name('update');
        Route::post('/{meeting}/notes', [MeetingController::class, 'updateNotes'])
            ->whereNumber('meeting')->name('notes');
        Route::get('/{meeting}/meeting-notes/data', MeetingNoteTableController::class)
            ->whereNumber('meeting')->can('viewAny', MeetingNote::class)->name('meeting-notes.data');
        Route::post('/{meeting}/meeting-notes', [MeetingNoteController::class, 'store'])
            ->whereNumber('meeting')->name('meeting-notes.store');
        Route::put('/{meeting}/meeting-notes/{meetingNote}', [MeetingNoteController::class, 'update'])
            ->whereNumber('meeting')->whereNumber('meetingNote')->name('meeting-notes.update');
        Route::delete('/{meeting}/meeting-notes/{meetingNote}', [MeetingNoteController::class, 'destroy'])
            ->whereNumber('meeting')->whereNumber('meetingNote')->name('meeting-notes.destroy');
        Route::post('/{meeting}/status', [MeetingController::class, 'changeStatus'])
            ->whereNumber('meeting')->name('status');

        Route::post('/{meeting}/action-items', [MeetingActionItemController::class, 'store'])
            ->whereNumber('meeting')->name('action-items.store');
        Route::put('/{meeting}/action-items/{actionItem}', [MeetingActionItemController::class, 'update'])
            ->whereNumber('meeting')->whereNumber('actionItem')->scopeBindings()
            ->name('action-items.update');
        Route::delete('/{meeting}/action-items/{actionItem}', [MeetingActionItemController::class, 'destroy'])
            ->whereNumber('meeting')->whereNumber('actionItem')->scopeBindings()
            ->name('action-items.destroy');
        Route::post('/{meeting}/action-items/{actionItem}/promote', [MeetingActionItemController::class, 'promote'])
            ->whereNumber('meeting')->whereNumber('actionItem')->scopeBindings()
            ->name('action-items.promote');

        Route::post('/{meeting}/attachments', [MeetingAttachmentController::class, 'store'])
            ->whereNumber('meeting')->name('attachments.store');
        Route::get('/{meeting}/attachments/{attachment}/download', [MeetingAttachmentController::class, 'download'])
            ->whereNumber('meeting')->whereNumber('attachment')->scopeBindings()
            ->name('attachments.download');
        Route::delete('/{meeting}/attachments/{attachment}', [MeetingAttachmentController::class, 'destroy'])
            ->whereNumber('meeting')->whereNumber('attachment')->scopeBindings()
            ->name('attachments.destroy');
    });

    // HR > Performance management (SRS 15). Policies + performance.* permissions; every route is also checked in the services.
    Route::prefix('performance')->name('performance.')->group(function (): void {
        Route::get('/', [PerformanceReviewController::class, 'index'])->can('viewAny', PerformanceReview::class)->name('index');
        Route::get('/data', [PerformanceReviewController::class, 'data'])->can('viewAny', PerformanceReview::class)->name('data');
        Route::get('/export', [PerformanceReviewController::class, 'export'])->can('viewAny', PerformanceReview::class)->name('export');
        Route::get('/create', [PerformanceReviewController::class, 'create'])->can('create', PerformanceReview::class)->name('create');
        Route::post('/', [PerformanceReviewController::class, 'store'])->can('create', PerformanceReview::class)->name('store');
        Route::get('/me', MyPerformanceController::class)->name('me');
        Route::get('/team', TeamPerformanceController::class)->name('team');
        Route::get('/team/data', [TeamPerformanceController::class, 'data'])->name('team.data');
        Route::get('/employees/{employee}', EmployeePerformanceController::class)->whereNumber('employee')->withTrashed()->name('employee');
        Route::get('/employees/{employee}/data', [EmployeePerformanceController::class, 'data'])->whereNumber('employee')->withTrashed()->name('employee.data');

        // Cycles and criteria (performance.configure).
        Route::get('/cycles', [PerformanceCycleController::class, 'index'])->can('viewAny', PerformanceCycle::class)->name('cycles.index');
        Route::get('/cycles/data', [PerformanceCycleController::class, 'data'])->can('viewAny', PerformanceCycle::class)->name('cycles.data');
        Route::get('/cycles/export', [PerformanceCycleController::class, 'export'])->can('viewAny', PerformanceCycle::class)->name('cycles.export');
        Route::get('/cycles/create', [PerformanceCycleController::class, 'create'])->can('manage', PerformanceCycle::class)->name('cycles.create');
        Route::post('/cycles', [PerformanceCycleController::class, 'store'])->can('manage', PerformanceCycle::class)->name('cycles.store');
        Route::get('/cycles/{cycle}', [PerformanceCycleController::class, 'show'])->whereNumber('cycle')->can('view', 'cycle')->name('cycles.show');
        Route::put('/cycles/{cycle}', [PerformanceCycleController::class, 'update'])->whereNumber('cycle')->can('manage', PerformanceCycle::class)->name('cycles.update');
        Route::post('/cycles/{cycle}/open', [PerformanceCycleController::class, 'open'])->whereNumber('cycle')->can('manage', PerformanceCycle::class)->name('cycles.open');
        Route::post('/cycles/{cycle}/close', [PerformanceCycleController::class, 'close'])->whereNumber('cycle')->can('manage', PerformanceCycle::class)->name('cycles.close');
        Route::get('/criteria', [PerformanceCriteriaController::class, 'index'])->can('manage', PerformanceCycle::class)->name('criteria.index');
        Route::get('/criteria/data', [PerformanceCriteriaController::class, 'data'])->can('manage', PerformanceCycle::class)->name('criteria.data');
        Route::post('/criteria', [PerformanceCriteriaController::class, 'store'])->can('manage', PerformanceCycle::class)->name('criteria.store');
        Route::put('/criteria/{criterion}', [PerformanceCriteriaController::class, 'update'])->whereNumber('criterion')->can('manage', PerformanceCycle::class)->name('criteria.update');

        // Goals and targets: employee and team objectives.
        Route::get('/goals', [PerformanceGoalController::class, 'index'])->can('viewAny', PerformanceGoal::class)->name('goals.index');
        Route::get('/goals/data', [PerformanceGoalController::class, 'data'])->can('viewAny', PerformanceGoal::class)->name('goals.data');
        Route::get('/goals/export', [PerformanceGoalController::class, 'export'])->can('viewAny', PerformanceGoal::class)->name('goals.export');
        Route::get('/goals/{goal}', [PerformanceGoalController::class, 'show'])->whereNumber('goal')->can('view', 'goal')->name('goals.show');
        Route::post('/goals', [PerformanceGoalController::class, 'store'])->name('goals.store');
        Route::put('/goals/{goal}', [PerformanceGoalController::class, 'update'])->whereNumber('goal')->can('update', 'goal')->name('goals.update');
        Route::delete('/goals/{goal}', [PerformanceGoalController::class, 'destroy'])->whereNumber('goal')->can('delete', 'goal')->name('goals.destroy');
        Route::post('/goals/{goal}/propose', [PerformanceGoalController::class, 'propose'])->whereNumber('goal')->can('propose', 'goal')->name('goals.propose');
        Route::post('/goals/{goal}/agree', [PerformanceGoalController::class, 'agree'])->whereNumber('goal')->can('agree', 'goal')->name('goals.agree');
        Route::post('/goals/{goal}/progress', [PerformanceGoalController::class, 'progress'])->whereNumber('goal')->can('recordProgress', 'goal')->name('goals.progress');
        Route::post('/goals/{goal}/finish', [PerformanceGoalController::class, 'finish'])->whereNumber('goal')->can('finish', 'goal')->name('goals.finish');

        // Feedback.
        Route::get('/feedback', [PerformanceFeedbackController::class, 'index'])->can('viewAny', PerformanceFeedback::class)->name('feedback.index');
        Route::get('/feedback/data', [PerformanceFeedbackController::class, 'data'])->can('viewAny', PerformanceFeedback::class)->name('feedback.data');
        Route::post('/feedback', [PerformanceFeedbackController::class, 'store'])->name('feedback.store');
        Route::post('/feedback-requests/{feedbackRequest}/respond', [PerformanceFeedbackController::class, 'respond'])->whereNumber('feedbackRequest')->name('feedback.respond');
        Route::post('/feedback-requests/{feedbackRequest}/decline', [PerformanceFeedbackController::class, 'decline'])->whereNumber('feedbackRequest')->name('feedback.decline');

        // Development plans and training recommendations.
        Route::get('/development', [PerformanceDevelopmentController::class, 'index'])->can('viewAny', PerformanceDevelopmentPlan::class)->name('development.index');
        Route::get('/development/plans/data', [PerformanceDevelopmentController::class, 'plansData'])->can('viewAny', PerformanceDevelopmentPlan::class)->name('development.plans.data');
        Route::get('/development/recommendations/data', [PerformanceDevelopmentController::class, 'recommendationsData'])->can('viewAny', PerformanceDevelopmentPlan::class)->name('development.recommendations.data');
        Route::get('/development/plans/{plan}/items/data', [PerformanceDevelopmentController::class, 'itemsData'])->whereNumber('plan')->can('view', 'plan')->name('development.items.data');
        Route::post('/development/plans', [PerformanceDevelopmentController::class, 'storePlan'])->name('development.plans.store');
        Route::put('/development/plans/{plan}', [PerformanceDevelopmentController::class, 'updatePlan'])->whereNumber('plan')->can('update', 'plan')->name('development.plans.update');
        Route::post('/development/plans/{plan}/agree', [PerformanceDevelopmentController::class, 'agreePlan'])->whereNumber('plan')->can('agree', 'plan')->name('development.plans.agree');
        Route::post('/development/plans/{plan}/items', [PerformanceDevelopmentController::class, 'storeItem'])->whereNumber('plan')->can('update', 'plan')->name('development.items.store');
        Route::put('/development/plans/{plan}/items/{item}', [PerformanceDevelopmentController::class, 'updateItem'])->whereNumber('plan')->whereNumber('item')->scopeBindings()->can('update', 'plan')->name('development.items.update');
        Route::delete('/development/plans/{plan}/items/{item}', [PerformanceDevelopmentController::class, 'destroyItem'])->whereNumber('plan')->whereNumber('item')->scopeBindings()->can('update', 'plan')->name('development.items.destroy');
        Route::post('/development/recommendations', [PerformanceDevelopmentController::class, 'recommend'])->name('development.recommendations.store');
        Route::post('/development/recommendations/{recommendation}/respond', [PerformanceDevelopmentController::class, 'respondRecommendation'])->whereNumber('recommendation')->name('development.recommendations.respond');
        Route::post('/development/recommendations/{recommendation}/complete', [PerformanceDevelopmentController::class, 'completeRecommendation'])->whereNumber('recommendation')->name('development.recommendations.complete');

        // Reports (confidential: view-logged, exports are always logged).
        Route::get('/reports', [PerformanceReportController::class, 'index'])->can('viewAny', PerformanceReview::class)->name('reports.index');
        Route::get('/reports/units', [PerformanceReportController::class, 'units'])->can('viewAny', PerformanceReview::class)->name('reports.units');
        Route::get('/reports/export', [PerformanceReportController::class, 'export'])->can('viewAny', PerformanceReview::class)->name('reports.export');

        // One review.
        Route::get('/{review}', [PerformanceReviewController::class, 'show'])->whereNumber('review')->can('view', 'review')->name('show');
        Route::put('/{review}', [PerformanceReviewController::class, 'update'])->whereNumber('review')->can('update', 'review')->name('update');
        Route::post('/{review}/start', [PerformanceWorkflowController::class, 'start'])->whereNumber('review')->can('start', 'review')->name('start');
        Route::put('/{review}/self-assessment', [PerformanceWorkflowController::class, 'saveSelf'])->whereNumber('review')->can('assessSelf', 'review')->name('self-assessment.save');
        Route::post('/{review}/self-assessment/submit', [PerformanceWorkflowController::class, 'submitSelf'])->whereNumber('review')->can('assessSelf', 'review')->name('self-assessment.submit');
        Route::post('/{review}/submit', [PerformanceWorkflowController::class, 'submitManager'])->whereNumber('review')->can('submitManager', 'review')->name('submit');
        Route::post('/{review}/approve', [PerformanceWorkflowController::class, 'approve'])->whereNumber('review')->can('approve', 'review')->name('approve');
        Route::post('/{review}/return', [PerformanceWorkflowController::class, 'returnToManager'])->whereNumber('review')->can('approve', 'review')->name('return');
        Route::post('/{review}/release', [PerformanceWorkflowController::class, 'release'])->whereNumber('review')->can('release', 'review')->name('release');
        Route::post('/{review}/amend', [PerformanceWorkflowController::class, 'amend'])->whereNumber('review')->can('amend', 'review')->name('amend');
        Route::post('/{review}/acknowledge', [PerformanceWorkflowController::class, 'acknowledge'])->whereNumber('review')->can('acknowledge', 'review')->name('acknowledge');
        Route::post('/{review}/cancel', [PerformanceWorkflowController::class, 'cancel'])->whereNumber('review')->can('cancel', 'review')->name('cancel');
        Route::put('/{review}/reviewers', [PerformanceWorkflowController::class, 'reassign'])->whereNumber('review')->can('reassign', 'review')->name('reassign');

        Route::get('/{review}/evidence/candidates', [PerformanceEvidenceController::class, 'candidates'])->whereNumber('review')->can('manageEvidence', 'review')->name('evidence.candidates');
        Route::post('/{review}/evidence', [PerformanceEvidenceController::class, 'store'])->whereNumber('review')->can('manageEvidence', 'review')->name('evidence.store');
        Route::delete('/{review}/evidence/{evidence}', [PerformanceEvidenceController::class, 'destroy'])->whereNumber('review')->whereNumber('evidence')->scopeBindings()->can('manageEvidence', 'review')->name('evidence.destroy');
        Route::post('/{review}/feedback-requests', [PerformanceFeedbackController::class, 'request'])->whereNumber('review')->can('manageGoals', 'review')->name('feedback.request');
    });

    // Access management. Every route is authorized on the server (policies / permission middleware).
    Route::prefix('access')->name('access.')->group(function (): void {
        Route::prefix('roles')->name('roles.')->group(function (): void {
            Route::get('/', [RoleController::class, 'index'])
                ->can('viewAny', Role::class)->name('index');
            Route::get('/data', [RoleController::class, 'data'])
                ->can('viewAny', Role::class)->name('data');
            Route::get('/export', RoleExportController::class)
                ->can('viewAny', Role::class)->name('export');
            Route::get('/create', [RoleController::class, 'create'])
                ->can('create', Role::class)->name('create');
            Route::post('/', [RoleController::class, 'store'])
                ->can('create', Role::class)->name('store');
            Route::get('/{role}/edit', [RoleController::class, 'edit'])
                ->can('view', 'role')->name('edit');
            Route::put('/{role}', [RoleController::class, 'update'])
                ->can('update', 'role')->name('update');
            Route::put('/{role}/permissions', [RoleController::class, 'permissions'])
                ->can('managePermissions', 'role')->name('permissions');
            Route::post('/{role}/duplicate', [RoleController::class, 'duplicate'])
                ->can('create', Role::class)->name('duplicate');
            Route::post('/{role}/activate', [RoleController::class, 'activate'])
                ->can('update', 'role')->name('activate');
            Route::post('/{role}/deactivate', [RoleController::class, 'deactivate'])
                ->can('update', 'role')->name('deactivate');
        });

        Route::prefix('users')->name('users.')->group(function (): void {
            Route::get('/', [UserAccessController::class, 'index'])
                ->can('viewAccessAny', User::class)->name('index');
            Route::get('/data', [UserAccessController::class, 'data'])
                ->can('viewAccessAny', User::class)->name('data');
            Route::get('/export', UserAccessExportController::class)
                ->can('viewAccessAny', User::class)->name('export');
            Route::get('/{user}', [UserAccessController::class, 'show'])
                ->can('viewAccess', 'user')->name('show');
            Route::put('/{user}/roles', [UserAccessController::class, 'updateRoles'])
                ->can('assignRoles', 'user')->name('roles');
            Route::post('/{user}/grants', [UserAccessController::class, 'storeGrant'])
                ->can('manageGrants', 'user')->name('grants.store');
        });

        Route::post('/grants/{grant}/revoke', [UserAccessController::class, 'revokeGrant'])
            ->can('access_grants.manage')->name('grants.revoke');

        Route::prefix('cross-unit')->name('cross-unit.')
            ->middleware('can:access_sharing.manage')
            ->group(function (): void {
                Route::get('/', [CrossUnitAccessController::class, 'index'])
                    ->name('index');
                Route::post('/', [CrossUnitAccessController::class, 'store'])
                    ->name('store');
                Route::post('/{grant}/revoke', [CrossUnitAccessController::class, 'revoke'])
                    ->name('revoke');
            });
    });
});

// Public webhook for Telegram Bot API deep-link verification (verified via X-Telegram-Bot-Api-Secret-Token)
Route::post('/webhooks/telegram', TelegramWebhookController::class)
    ->name('webhooks.telegram');

// CRM module. It declares its own auth + verified middleware and is loaded here so it shares the web stack.
require __DIR__.'/crm.php';
require __DIR__.'/chat.php';
require __DIR__.'/finance.php';
require __DIR__.'/procurement.php';
require __DIR__.'/inventory.php';
require __DIR__.'/reports.php';
