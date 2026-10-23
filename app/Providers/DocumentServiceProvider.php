<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use Illuminate\Support\ServiceProvider;

class DocumentServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('documents', [
            'view' => 'View documents permitted by ownership and role access',
            'view_all' => 'View all business documents regardless of ownership',
            'upload' => 'Upload business documents',
            'download' => 'Download business documents',
            'update' => 'Edit document metadata and ownership',
            'delete' => 'Archive business documents',
        ]);
    }
}
