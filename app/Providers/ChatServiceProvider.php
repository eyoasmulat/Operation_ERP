<?php

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use Illuminate\Support\ServiceProvider;

/** Registers chat permissions, chat notification events and the group/search routes. Run `php artisan permissions:sync` after deploy. */
class ChatServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry): void
    {
        $registry->module('chat', [
            'view' => 'Open chat: direct messages and the channels of your projects and units',
            'send' => 'Send and reply to messages',
            'manage' => 'Archive and restore channels',
        ]);

        // Declared here so the notification module (settings screen, preferences, dispatcher) knows the events.
        // Email is off by default; people can turn it on in their notification preferences.
        $events = (array) config('notifications.events', []);

        $events['chat.mention'] ??= [
            'label' => 'Someone mentions you in chat',
            'channels' => ['database'],
            'critical' => false,
            'default_recipients' => ['mentioned'],
            'available_recipients' => ['mentioned'],
        ];

        // Only when a direct chat or group goes from read to unread, never on every message.
        $events['chat.message'] ??= [
            'label' => 'New message in a direct chat or group',
            'channels' => ['database'],
            'critical' => false,
            'default_recipients' => ['chat_members'],
            'available_recipients' => ['chat_members'],
        ];

        $events['chat.group_added'] ??= [
            'label' => 'You are added to a chat group',
            'channels' => ['database'],
            'critical' => false,
            'default_recipients' => ['added'],
            'available_recipients' => ['added'],
        ];

        config(['notifications.events' => $events]);

        // Existing labels win (the "+" keeps keys that are already set).
        config(['notifications.recipient_labels' => (array) config('notifications.recipient_labels', []) + [
            'mentioned' => 'The person who is mentioned',
            'chat_members' => 'Other people in the chat',
            'added' => 'The person who is added',
        ]]);

        $this->loadRoutesFrom(base_path('routes/chat_extra.php'));
    }
}
