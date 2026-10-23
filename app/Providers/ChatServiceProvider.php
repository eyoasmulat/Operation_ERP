<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use Illuminate\Support\ServiceProvider;

/** Registers chat permissions. Run `php artisan permissions:sync` after deploy. */
class ChatServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('chat', [
            'view' => 'Open chat: direct messages and the channels of your projects and units',
            'send' => 'Send and reply to messages',
            'manage' => 'Create and archive channels',
        ]);
    }
}
