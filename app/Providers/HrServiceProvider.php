<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Services\Audit\AuditTrail;
use App\Services\Audit\NullAuditTrail;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the attendance and leave permissions. Like every module, it only
 * needs one registration call; `php artisan permissions:sync` copies them to
 * the database.
 */
class HrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Until the central Audit Logs module exists, audit events go nowhere. That module only has to
        // bind its own AuditTrail implementation; nothing in attendance changes.
        $this->app->bindIf(AuditTrail::class, NullAuditTrail::class);
    }

    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('leave', [
            'view' => 'View leave requests and balances (within the role\'s data scope)',
            'request' => 'Request, and cancel, your own leave',
            'approve' => 'Approve or reject leave requests (never your own)',
            'manage_types' => 'Create, edit and deactivate leave types',
        ]);

        $registry->module('attendance', [
            'view' => 'View attendance records (within the role\'s data scope)',
            'record' => 'Clock in and out for yourself',
            'manage' => 'Add or correct other people\'s attendance records, review correction requests, with a reason',
            'manage_schedules' => 'Configure work schedules and assign them to people or units',
        ]);
    }
}
