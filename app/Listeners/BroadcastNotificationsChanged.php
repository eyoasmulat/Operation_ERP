<?php

namespace App\Listeners;

use App\Events\NotificationsChanged;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Fires for every notification stored for a person, whichever module created it.
 * A socket outage is reported but never stops the notification itself.
 */
class BroadcastNotificationsChanged
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
            return;
        }

        rescue(fn () => event(new NotificationsChanged((int) $event->notifiable->getKey())), null, true);
    }
}
