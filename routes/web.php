<?php

use App\Http\Controllers\Access\CrossUnitAccessController;
use App\Http\Controllers\Access\RoleController;
use App\Http\Controllers\Access\UnitRoleController;
use App\Http\Controllers\Access\UserAccessController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\AttendanceCorrectionController;
use App\Http\Controllers\Attendance\WorkScheduleController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeShareController;
use App\Http\Controllers\Leave\HolidayController;
use App\Http\Controllers\Leave\LeaveRequestController;
use App\Http\Controllers\Leave\LeaveTypeController;
use App\Http\Controllers\MyEmployeeProfileController;
use App\Http\Controllers\OrganizationalUnitController;
use App\Http\Controllers\OrganizationalUnitTypeController;
use App\Models\AttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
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

    // Login accounts. Every route is authorized on the server through UserPolicy.
    Route::prefix('accounts')->name('accounts.')->group(function (): void {
        Route::get('/', [AccountController::class, 'index'])->can('viewAny', User::class)->name('index');
        Route::post('/', [AccountController::class, 'store'])->name('store'); // authorized in StoreAccountRequest
        Route::post('/{user}/resend-invitation', [AccountController::class, 'resend'])->can('resendInvitation', 'user')->name('resend');
        Route::post('/{user}/deactivate', [AccountController::class, 'deactivate'])->can('deactivate', 'user')->name('deactivate');
        Route::post('/{user}/reactivate', [AccountController::class, 'reactivate'])->can('reactivate', 'user')->name('reactivate');
    });

    // Organizational structure. Authorized through OrganizationalUnitPolicy.
    Route::prefix('organization/units')->name('organization.units.')->group(function (): void {
        Route::get('/', [OrganizationalUnitController::class, 'index'])->can('viewAny', OrganizationalUnit::class)->name('index');
        Route::get('/create', [OrganizationalUnitController::class, 'create'])->can('create', OrganizationalUnit::class)->name('create');
        Route::post('/', [OrganizationalUnitController::class, 'store'])->can('create', OrganizationalUnit::class)->name('store');
        Route::get('/{unit}/edit', [OrganizationalUnitController::class, 'edit'])->can('view', 'unit')->name('edit');
        Route::put('/{unit}', [OrganizationalUnitController::class, 'update'])->can('update', 'unit')->name('update');
        Route::post('/{unit}/deactivate', [OrganizationalUnitController::class, 'deactivate'])->can('deactivate', 'unit')->name('deactivate');
        Route::post('/{unit}/activate', [OrganizationalUnitController::class, 'activate'])->can('deactivate', 'unit')->name('activate');
        Route::post('/{unit}/members', [OrganizationalUnitController::class, 'addMember'])->can('update', 'unit')->name('members.store');
        Route::post('/{unit}/members/{membership}/end', [OrganizationalUnitController::class, 'endMember'])
            ->scopeBindings()->can('update', 'unit')->name('members.end');
    });

    // Roles given to everyone in a unit. Needs the same critical permission as assigning roles to a person.
    Route::prefix('organization/units')->name('organization.units.')->middleware('can:roles.assign')->group(function (): void {
        Route::post('/{unit}/roles', [UnitRoleController::class, 'store'])->name('roles.store');
        Route::post('/{unit}/roles/{grant}/revoke', [UnitRoleController::class, 'revoke'])->whereNumber('grant')->name('roles.revoke');
    });

    // Unit types (department, branch, project...). Anyone who may see the structure can read the list;
    // changing it needs organizational_units.update.
    Route::prefix('organization/types')->name('organization.types.')->group(function (): void {
        Route::get('/', [OrganizationalUnitTypeController::class, 'index'])->can('viewAny', OrganizationalUnit::class)->name('index');

        Route::middleware('can:organizational_units.update')->group(function (): void {
            Route::post('/', [OrganizationalUnitTypeController::class, 'store'])->name('store');
            Route::put('/{type}', [OrganizationalUnitTypeController::class, 'update'])->whereNumber('type')->name('update');
            Route::post('/{type}/activate', [OrganizationalUnitTypeController::class, 'activate'])->whereNumber('type')->name('activate');
            Route::post('/{type}/deactivate', [OrganizationalUnitTypeController::class, 'deactivate'])->whereNumber('type')->name('deactivate');
        });
    });

    // "My profile": opens the signed-in person's own employee record (baseline right, no role needed).
    Route::get('/me/employee', MyEmployeeProfileController::class)->name('employees.mine');

    // Employee records. Record-level access is enforced by EmployeeProfilePolicy (-> AccessResolver);
    // lists are filtered with accessibleBy().
    Route::prefix('employees')->name('employees.')->group(function (): void {
        Route::get('/', [EmployeeController::class, 'index'])->can('viewAny', EmployeeProfile::class)->name('index');
        Route::get('/create', [EmployeeController::class, 'create'])->can('create', EmployeeProfile::class)->name('create');
        Route::post('/', [EmployeeController::class, 'store'])->can('create', EmployeeProfile::class)->name('store');
        Route::get('/{employee}', [EmployeeController::class, 'show'])->withTrashed()->can('view', 'employee')->name('show');
        Route::get('/{employee}/edit', [EmployeeController::class, 'edit'])->can('update', 'employee')->name('edit');
        Route::put('/{employee}', [EmployeeController::class, 'update'])->can('update', 'employee')->name('update');
        Route::delete('/{employee}', [EmployeeController::class, 'destroy'])->can('delete', 'employee')->name('destroy');
        Route::post('/{employee}/restore', [EmployeeController::class, 'restore'])->withTrashed()->can('restore', 'employee')->name('restore');
        Route::post('/{employee}/shares', [EmployeeShareController::class, 'store'])
            ->can('access_sharing.manage')->can('view', 'employee')->name('shares.store');
        Route::post('/{employee}/shares/{share}/revoke', [EmployeeShareController::class, 'revoke'])
            ->can('access_sharing.manage')->can('view', 'employee')->name('shares.revoke');
    });

    // Leave. Which requests someone sees or decides follows the EMPLOYEE record they belong to
    // (leave.view / leave.approve through the permission resolver); LeaveRequestPolicy on the routes.
    Route::prefix('leave')->name('leave.')->group(function (): void {
        Route::prefix('types')->name('types.')->middleware('can:leave.manage_types')->group(function (): void {
            Route::get('/', [LeaveTypeController::class, 'index'])->name('index');
            Route::post('/', [LeaveTypeController::class, 'store'])->name('store');
            Route::put('/{leaveType}', [LeaveTypeController::class, 'update'])->whereNumber('leaveType')->name('update');
            Route::post('/{leaveType}/activate', [LeaveTypeController::class, 'activate'])->whereNumber('leaveType')->name('activate');
            Route::post('/{leaveType}/deactivate', [LeaveTypeController::class, 'deactivate'])->whereNumber('leaveType')->name('deactivate');
        });

        Route::prefix('holidays')->name('holidays.')->middleware('can:leave.manage_types')->group(function (): void {
            Route::get('/', [HolidayController::class, 'index'])->name('index');
            Route::post('/', [HolidayController::class, 'store'])->name('store');
            Route::delete('/{holiday}', [HolidayController::class, 'destroy'])->whereNumber('holiday')->name('destroy');
        });

        Route::get('/', [LeaveRequestController::class, 'index'])->can('leave.view')->name('index');
        Route::get('/create', [LeaveRequestController::class, 'create'])->can('leave.request')->name('create');
        Route::post('/', [LeaveRequestController::class, 'store'])->can('leave.request')->name('store');
        Route::get('/{leaveRequest}', [LeaveRequestController::class, 'show'])->whereNumber('leaveRequest')->can('view', 'leaveRequest')->name('show');
        Route::get('/{leaveRequest}/attachment', [LeaveRequestController::class, 'attachment'])->whereNumber('leaveRequest')->can('view', 'leaveRequest')->name('attachment');
        Route::post('/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])->whereNumber('leaveRequest')->can('approve', 'leaveRequest')->name('approve');
        Route::post('/{leaveRequest}/reject', [LeaveRequestController::class, 'reject'])->whereNumber('leaveRequest')->can('approve', 'leaveRequest')->name('reject');
        Route::post('/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel'])->whereNumber('leaveRequest')->can('cancel', 'leaveRequest')->name('cancel');
        Route::post('/{leaveRequest}/return', [LeaveRequestController::class, 'recordReturn'])->whereNumber('leaveRequest')->can('recordReturn', 'leaveRequest')->name('return');
    });

    // Attendance. People clock themselves in and out; viewing and correcting follow the EMPLOYEE
    // record (attendance.view / attendance.manage); AttendanceRecordPolicy on the routes.
    Route::prefix('attendance')->name('attendance.')->group(function (): void {
        Route::get('/', [AttendanceController::class, 'index'])->can('attendance.view')->name('index');
        Route::post('/clock-in', [AttendanceController::class, 'clockIn'])->can('attendance.record')->name('clock-in');
        Route::post('/clock-out', [AttendanceController::class, 'clockOut'])->can('attendance.record')->name('clock-out');
        Route::get('/records/create', [AttendanceController::class, 'create'])->can('create', AttendanceRecord::class)->name('records.create');
        Route::post('/records', [AttendanceController::class, 'store'])->can('create', AttendanceRecord::class)->name('records.store');
        Route::get('/records/{record}/edit', [AttendanceController::class, 'edit'])->whereNumber('record')->can('update', 'record')->name('records.edit');
        Route::put('/records/{record}', [AttendanceController::class, 'update'])->whereNumber('record')->can('update', 'record')->name('records.update');

        // Breaks belong to the person's own day, like clocking in and out.
        Route::post('/break/start', [AttendanceController::class, 'startBreak'])->can('attendance.record')->name('break.start');
        Route::post('/break/end', [AttendanceController::class, 'endBreak'])->can('attendance.record')->name('break.end');

        // Correction requests: asked by the employee, decided by someone with attendance.manage over them.
        Route::get('/corrections', [AttendanceCorrectionController::class, 'index'])->can('attendance.view')->name('corrections.index');
        Route::get('/records/{record}/corrections/create', [AttendanceCorrectionController::class, 'create'])->whereNumber('record')->can('requestCorrection', 'record')->name('corrections.create');
        Route::post('/records/{record}/corrections', [AttendanceCorrectionController::class, 'store'])->whereNumber('record')->can('requestCorrection', 'record')->name('corrections.store');
        Route::post('/corrections/{correction}/approve', [AttendanceCorrectionController::class, 'approve'])->whereNumber('correction')->can('review', 'correction')->name('corrections.approve');
        Route::post('/corrections/{correction}/reject', [AttendanceCorrectionController::class, 'reject'])->whereNumber('correction')->can('review', 'correction')->name('corrections.reject');
        Route::post('/corrections/{correction}/cancel', [AttendanceCorrectionController::class, 'cancel'])->whereNumber('correction')->can('cancel', 'correction')->name('corrections.cancel');

        // Work schedules are configuration.
        Route::prefix('schedules')->name('schedules.')->middleware('can:attendance.manage_schedules')->group(function (): void {
            Route::get('/', [WorkScheduleController::class, 'index'])->name('index');
            Route::post('/initialize', [WorkScheduleController::class, 'initialize'])->name('initialize');
            Route::post('/', [WorkScheduleController::class, 'store'])->name('store');
            Route::put('/{schedule}', [WorkScheduleController::class, 'update'])->whereNumber('schedule')->name('update');
            Route::post('/{schedule}/activate', [WorkScheduleController::class, 'activate'])->whereNumber('schedule')->name('activate');
            Route::post('/{schedule}/deactivate', [WorkScheduleController::class, 'deactivate'])->whereNumber('schedule')->name('deactivate');
            Route::post('/{schedule}/assignments', [WorkScheduleController::class, 'assign'])->whereNumber('schedule')->name('assign');
            Route::post('/assignments/{assignment}/end', [WorkScheduleController::class, 'endAssignment'])->whereNumber('assignment')->name('assignments.end');
        });
    });

    // Access management. Every route is authorized on the server (policies / permission middleware).
    Route::prefix('access')->name('access.')->group(function (): void {
        Route::prefix('roles')->name('roles.')->group(function (): void {
            Route::get('/', [RoleController::class, 'index'])->can('viewAny', Role::class)->name('index');
            Route::get('/create', [RoleController::class, 'create'])->can('create', Role::class)->name('create');
            Route::post('/', [RoleController::class, 'store'])->can('create', Role::class)->name('store');
            Route::get('/{role}/edit', [RoleController::class, 'edit'])->can('view', 'role')->name('edit');
            Route::put('/{role}', [RoleController::class, 'update'])->can('update', 'role')->name('update');
            Route::put('/{role}/permissions', [RoleController::class, 'permissions'])->can('managePermissions', 'role')->name('permissions');
            Route::post('/{role}/duplicate', [RoleController::class, 'duplicate'])->can('create', Role::class)->name('duplicate');
            Route::post('/{role}/activate', [RoleController::class, 'activate'])->can('update', 'role')->name('activate');
            Route::post('/{role}/deactivate', [RoleController::class, 'deactivate'])->can('update', 'role')->name('deactivate');
        });

        Route::prefix('users')->name('users.')->group(function (): void {
            Route::get('/', [UserAccessController::class, 'index'])->can('viewAccessAny', User::class)->name('index');
            Route::get('/{user}', [UserAccessController::class, 'show'])->can('viewAccess', 'user')->name('show');
            Route::put('/{user}/roles', [UserAccessController::class, 'updateRoles'])->can('assignRoles', 'user')->name('roles');
            Route::post('/{user}/grants', [UserAccessController::class, 'storeGrant'])->can('manageGrants', 'user')->name('grants.store');
        });

        Route::post('/grants/{grant}/revoke', [UserAccessController::class, 'revokeGrant'])->can('access_grants.manage')->name('grants.revoke');

        Route::prefix('cross-unit')->name('cross-unit.')->middleware('can:access_sharing.manage')->group(function (): void {
            Route::get('/', [CrossUnitAccessController::class, 'index'])->name('index');
            Route::post('/', [CrossUnitAccessController::class, 'store'])->name('store');
            Route::post('/{grant}/revoke', [CrossUnitAccessController::class, 'revoke'])->name('revoke');
        });
    });
});
