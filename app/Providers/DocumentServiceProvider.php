<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use Illuminate\Support\ServiceProvider;

/** Registers document permissions. Run `php artisan permissions:sync` after deploy. */
class DocumentServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('documents', [
            'view' => 'View documents within your data scope (own, department, shared with you)',
            'view_all' => 'View every document that is not confidential, whatever the data scope',
            'view_confidential' => ['description' => 'View and download documents marked confidential', 'sensitive' => true],
            'upload' => 'Upload new documents',
            'download' => 'Download documents you can view',
            'update' => 'Edit document details, upload new versions and link records',
            'approve' => 'Approve or reject documents sent for review',
            'share' => 'Share a single document with a person or department',
            'delete' => 'Archive and restore documents',
        ]);
    }
}
