<?php

use App\Http\Controllers\DocumentTaxonomyController;
use App\Http\Controllers\Access\CrossUnitAccessController;
use App\Http\Controllers\Access\RoleController;
use App\Http\Controllers\Access\UnitRoleController;
use App\Http\Controllers\Access\UserAccessController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\AttendanceCorrectionController;
use App\Http\Controllers\Attendance\AttendanceTableController;
use App\Http\Controllers\Attendance\WorkScheduleController;
use App\Http\Controllers\BusinessDocumentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\Employees\EmployeeDocumentController;
use App\Http\Controllers\Employees\EmployeeLifecycleController;
use App\Http\Controllers\Employees\EmployeeLifecycleTemplateController;
use App\Http\Controllers\Employees\EmployeeTrainingController;
use App\Http\Controllers\EmployeeShareController;
use App\Http\Controllers\EmployeeTableController;
use App\Http\Controllers\Leave\HolidayController;
use App\Http\Controllers\Leave\LeaveRequestController;
use App\Http\Controllers\Leave\LeaveTableController;
use App\Http\Controllers\Leave\LeaveTypeController;
use App\Http\Controllers\Meetings\MeetingActionItemController;
use App\Http\Controllers\Meetings\MeetingAttachmentController;
use App\Http\Controllers\Meetings\MeetingController;
use App\Http\Controllers\Meetings\MeetingTableController;
use App\Http\Controllers\MyEmployeeProfileController;
use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Notifications\NotificationPreferenceController;
use App\Http\Controllers\Notifications\NotificationSettingsController;
use App\Http\Controllers\OrganizationalUnitController;
use App\Http\Controllers\OrganizationalUnitTypeController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\ProjectDeliverableController;
use App\Http\Controllers\Projects\ProjectDependencyController;
use App\Http\Controllers\Projects\ProjectDocumentController;
use App\Http\Controllers\Projects\ProjectMemberController;
use App\Http\Controllers\Projects\ProjectMilestoneController;
use App\Http\Controllers\Projects\ProjectRiskController;
use App\Http\Controllers\Projects\ProjectScopeChangeController;
use App\Http\Controllers\Projects\ProjectTableController;
use App\Http\Controllers\Tasks\TaskAttachmentController;
use App\Http\Controllers\Tasks\TaskChecklistController;
use App\Http\Controllers\Tasks\TaskCommentController;
use App\Http\Controllers\Tasks\TaskController;
use App\Http\Controllers\Tasks\TaskDeadlineController;
use App\Http\Controllers\Tasks\TaskDependencyController;
use App\Http\Controllers\Tasks\TaskTableController;
use App\Http\Controllers\Tickets\TicketController;
use App\Http\Controllers\Tickets\TicketTableController;
use App\Http\Controllers\Tickets\TicketTypeController;
use App\Http\Controllers\WeeklyPlans\WeeklyCommitmentController;
use App\Http\Controllers\WeeklyPlans\WeeklyCommitmentEvidenceController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanMyWeekController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanReviewController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanRollupController;
use App\Http\Controllers\WeeklyPlans\WeeklyPlanTableController;
use App\Http\Controllers\Workflow\WorkflowController;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\Meeting;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

require __DIR__.'/auth.php';

// Everything below needs a signed-in, active, email-verified account.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/dashboard', fn () => Inertia::render('dashboard/index'))
        ->name('dashboard');

    // Central business document library.
    // Download authorization must be enforced inside the controller too.
    Route::prefix('documents')->name('documents.')->group(function (): void {
        Route::get('/', [BusinessDocumentController::class, 'index'])
            ->name('index');

        Route::get('/data', [BusinessDocumentController::class, 'data'])
            ->name('data');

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

        Route::post('/', [BusinessDocumentController::class, 'store'])
            ->name('store');

        Route::put('/{document}', [BusinessDocumentController::class, 'update'])
            ->whereNumber('document')
            ->name('update');

        Route::get('/{document}/download', [BusinessDocumentController::class, 'download'])
            ->whereNumber('document')
            ->name('download');

        Route::delete('/{document}', [BusinessDocumentController::class, 'destroy'])
            ->whereNumber('document')
            ->name('destroy');
    });

    Route::prefix('notifications')->name('notifications.')->group(function (): void {
        Route::get('/', [NotificationController::class, 'index'])
            ->name('index');

        Route::post('/read-all', [NotificationController::class, 'markAllRead'])
            ->name('read-all');

        Route::get('/preferences', [NotificationPreferenceController::class, 'edit'])
            ->name('preferences.edit');

        Route::put('/preferences', [NotificationPreferenceController::class, 'update'])
            ->name('preferences.update');

        Route::get('/settings', [NotificationSettingsController::class, 'edit'])
            ->middleware('can:notifications.manage')
            ->name('settings.edit');

        Route::put('/settings', [NotificationSettingsController::class, 'update'])
            ->middleware('can:notifications.manage')
            ->name('settings.update');

        Route::post('/{id}/read', [NotificationController::class, 'markRead'])
            ->name('read');
    });

    // Login accounts. Every route is authorized through UserPolicy.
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
    });

    // Organizational structure.
    Route::prefix('organization/units')->name('organization.units.')->group(function (): void {
        Route::get('/', [OrganizationalUnitController::class, 'index'])
            ->can('viewAny', OrganizationalUnit::class)
            ->name('index');

        Route::get('/data', [OrganizationalUnitController::class, 'data'])
            ->can('viewAny', OrganizationalUnit::class)
            ->name('data');

        Route::get('/create', [OrganizationalUnitController::class, 'create'])
            ->can('create', OrganizationalUnit::class)
            ->name('create');

        Route::post('/', [OrganizationalUnitController::class, 'store'])
            ->can('create', OrganizationalUnit::class)
            ->name('store');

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

        Route::post('/{unit}/members/{membership}/end', [OrganizationalUnitController::class, 'endMember'])
            ->scopeBindings()
            ->can('update', 'unit')
            ->name('members.end');
    });

    // Roles assigned to everyone in a unit.
    Route::prefix('organization/units')
        ->name('organization.units.')
        ->middleware('can:roles.assign')
        ->group(function (): void {
            Route::post('/{unit}/roles', [UnitRoleController::class, 'store'])
                ->name('roles.store');

            Route::post('/{unit}/roles/{grant}/revoke', [UnitRoleController::class, 'revoke'])
                ->whereNumber('grant')
                ->name('roles.revoke');
        });

    // Organizational unit types.
    Route::prefix('organization/types')->name('organization.types.')->group(function (): void {
        Route::get('/', [OrganizationalUnitTypeController::class, 'index'])
            ->can('viewAny', OrganizationalUnit::class)
            ->name('index');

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

    // My profile.
    Route::get('/me/employee', MyEmployeeProfileController::class)
        ->name('employees.mine');

    // Employee records.
    Route::prefix('employees')->name('employees.')->group(function (): void {
        Route::get('/', [EmployeeController::class, 'index'])
            ->can('viewAny', EmployeeProfile::class)
            ->name('index');

        Route::get('/data', EmployeeTableController::class)
            ->can('viewAny', EmployeeProfile::class)
            ->name('data');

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
                Route::post('/', [HolidayController::class, 'store'])->name('store');
                Route::delete('/{holiday}', [HolidayController::class, 'destroy'])
                    ->whereNumber('holiday')->name('destroy');
            });

        Route::get('/', [LeaveRequestController::class, 'index'])
            ->can('leave.view')->name('index');
        Route::get('/data', LeaveTableController::class)
            ->can('leave.view')->name('data');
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
        Route::get('/', [AttendanceController::class, 'index'])
            ->can('attendance.view')->name('index');
        Route::get('/data', AttendanceTableController::class)
            ->can('attendance.view')->name('data');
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
    Route::prefix('projects')->name('projects.')->group(function (): void {
        Route::get('/', [ProjectController::class, 'index'])
            ->can('viewAny', Project::class)->name('index');
        Route::get('/data', ProjectTableController::class)
            ->can('viewAny', Project::class)->name('data');
        Route::get('/create', [ProjectController::class, 'create'])
            ->can('create', Project::class)->name('create');
        Route::post('/', [ProjectController::class, 'store'])
            ->can('create', Project::class)->name('store');
        Route::get('/{project}', [ProjectController::class, 'show'])
            ->whereNumber('project')->can('view', 'project')->name('show');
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
    Route::prefix('tasks')->name('tasks.')->group(function (): void {
        Route::get('/', [TaskController::class, 'index'])
            ->can('viewAny', Task::class)->name('index');
        Route::get('/data', TaskTableController::class)
            ->can('viewAny', Task::class)->name('data');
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

    // Workflow configuration.
    Route::prefix('workflow')->name('workflow.')->group(function (): void {
        Route::get('/{type}', [WorkflowController::class, 'index'])
            ->where('type', 'project|task')->name('index');
        Route::post('/{type}/transitions', [WorkflowController::class, 'saveTransition'])
            ->where('type', 'project|task')->name('transitions.save');
        Route::delete('/{type}/transitions/{transition}', [WorkflowController::class, 'destroyTransition'])
            ->where('type', 'project|task')->whereNumber('transition')->name('transitions.destroy');
        Route::put('/{type}/statuses/{key}', [WorkflowController::class, 'renameStatus'])
            ->where('type', 'project|task')->name('statuses.rename');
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

        Route::get('/', [TicketController::class, 'index'])
            ->can('viewAny', Ticket::class)->name('index');
        Route::get('/data', TicketTableController::class)
            ->can('viewAny', Ticket::class)->name('data');
        Route::get('/create', [TicketController::class, 'create'])
            ->can('create', Ticket::class)->name('create');
        Route::post('/', [TicketController::class, 'store'])
            ->can('create', Ticket::class)->name('store');
        Route::get('/{ticket}', [TicketController::class, 'show'])
            ->whereNumber('ticket')->can('view', 'ticket')->name('show');
        Route::get('/{ticket}/edit', [TicketController::class, 'edit'])
            ->whereNumber('ticket')->can('update', 'ticket')->name('edit');
        Route::put('/{ticket}', [TicketController::class, 'update'])
            ->whereNumber('ticket')->can('update', 'ticket')->name('update');
        Route::post('/{ticket}/status', [TicketController::class, 'changeStatus'])
            ->whereNumber('ticket')->can('changeStatus', 'ticket')->name('status');
        Route::post('/{ticket}/comments', [TicketController::class, 'storeComment'])
            ->whereNumber('ticket')->can('view', 'ticket')->name('comments.store');
    });

    // Weekly planning and deliverables.
    Route::prefix('weekly-plans')->name('weekly-plans.')->group(function (): void {
        Route::get('/', [WeeklyPlanController::class, 'index'])
            ->can('viewAny', WeeklyPlan::class)->name('index');
        Route::get('/data', WeeklyPlanTableController::class)
            ->can('viewAny', WeeklyPlan::class)->name('data');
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

        Route::post('/{weeklyPlan}/pull', [WeeklyPlanController::class, 'pull'])
            ->whereNumber('weeklyPlan')->name('pull');

        Route::post('/{weeklyPlan}/commitments/{commitment}/evidence', [WeeklyCommitmentEvidenceController::class, 'store'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->scopeBindings()
            ->name('evidence.store');
        Route::get('/{weeklyPlan}/commitments/{commitment}/evidence/{evidence}/download', [WeeklyCommitmentEvidenceController::class, 'download'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->whereNumber('evidence')->scopeBindings()
            ->name('evidence.download');
        Route::delete('/{weeklyPlan}/commitments/{commitment}/evidence/{evidence}', [WeeklyCommitmentEvidenceController::class, 'destroy'])
            ->whereNumber('weeklyPlan')->whereNumber('commitment')->whereNumber('evidence')->scopeBindings()
            ->name('evidence.destroy');
    });
        // Meeting management and notes.
    Route::prefix('meetings')->name('meetings.')->group(function (): void {
        Route::get('/', [MeetingController::class, 'index'])
            ->can('viewAny', Meeting::class)->name('index');
        Route::get('/data', MeetingTableController::class)
            ->can('viewAny', Meeting::class)->name('data');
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

    // Access management.
    Route::prefix('access')->name('access.')->group(function (): void {
        Route::prefix('roles')->name('roles.')->group(function (): void {
            Route::get('/', [RoleController::class, 'index'])
                ->can('viewAny', Role::class)->name('index');
            Route::get('/data', [RoleController::class, 'data'])
                ->can('viewAny', Role::class)->name('data');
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

require __DIR__.'/crm.php';