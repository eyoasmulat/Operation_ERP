<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use Illuminate\Support\ServiceProvider;

class ExecutiveDigestServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('executive_digest', [
            'receive' => [
                'description' => 'Receive the confidential Executive Awareness Digest.',
                'sensitive' => true,
            ],
        ]);
    }
}
