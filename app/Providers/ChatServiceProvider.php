<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use Illuminate\Support\ServiceProvider;

/** Registers chat permissions and chat notification events. Run `php artisan permissions:sync` after deploy. */
class ChatServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('chat', [
            'view' => 'Open chat: direct messages and the channels of your projects and units',
            'send' => 'Send and reply to messages',
            'manage' => 'Create and archive channels',
        ]);

        // Declared here so the notification module (settings screen, preferences, dispatcher) knows the event.
        // Email is off by default; people can turn it on in their notification preferences.
        $events = (array) config('notifications.events', []);

        $events['chat.mention'] ??= [
            'label' => 'Someone mentions you in chat',
            'channels' => ['database'],
            'critical' => false,
            'default_recipients' => ['mentioned'],
            'available_recipients' => ['mentioned'],
        ];

        config(['notifications.events' => $events]);
    }
}
