<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Services\Audit\AuditTrail;
use App\Services\Audit\NullAuditTrail;
use Illuminate\Support\ServiceProvider;

class HrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(AuditTrail::class, NullAuditTrail::class);
    }

    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('leave', [
            'view' => 'View leave requests and balances (within the role\'s data scope)',
            'request' => 'Request, and cancel, your own leave',
            'approve' => 'Approve or reject leave requests (never your own)',
            'manage_types' => 'Create, edit and deactivate leave types',
            'manage_settings' => 'Manage leave types, holidays and leave configuration',
        ]);

        $registry->module('performance', [
            'view' => 'View performance reviews, goals, feedback and development plans (within the role\'s data scope; employees always see their own goals and, once released, their own reviews)',
            'create' => 'Create performance reviews for employees (never your own)',
            'update' => 'Act as reviewer: edit goals, evidence and the manager assessment, start and submit reviews, recommend training (never your own)',
            'approve' => ['description' => 'Approve or return submitted reviews, release them to employees and amend released reviews (never your own, never one you reviewed)', 'sensitive' => true],
            'configure' => ['description' => 'Create and run review cycles and configure the rating criteria', 'sensitive' => true],
            'manage_settings' => ['description' => 'Manage review cycles, criteria, feedback rules and performance configuration', 'sensitive' => true],
            'feedback' => ['description' => 'Give feedback about employees', 'sensitive' => true],
        ]);

        $registry->module('attendance', [
            'view' => 'View attendance records (within the role\'s data scope)',
            'record' => 'Clock in and out for yourself',
            'manage' => 'Add or correct other people\'s attendance records, review correction requests, with a reason',
            'manage_schedules' => 'Configure work schedules and assign them to people or units',
            'manage_settings' => 'Manage attendance schedules, statuses and attendance configuration',
        ]);
    }
}
