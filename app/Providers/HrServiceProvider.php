<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the attendance and leave permissions. Like every module, it only
 * needs one registration call; `php artisan permissions:sync` copies them to
 * the database.
 */
class HrServiceProvider extends ServiceProvider
{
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
            'manage' => 'Add or correct other people\'s attendance records, with a reason',
        ]);
    }
}
