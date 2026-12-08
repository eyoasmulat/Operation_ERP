<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Zero-data invalidation nudge telling authorized dashboard viewers to reload
 * their scoped `dashboard` Inertia prop from the server.
 */
final class DashboardInvalidated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  list<string>  $channels
     */
    public function __construct(
        public readonly string $domain,
        public readonly array $channels,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(
            fn (string $channel) => new PrivateChannel($channel),
            $this->channels,
        );
    }

    public function broadcastAs(): string
    {
        return 'dashboard.invalidated';
    }

    /** @return array{domain: string} */
    public function broadcastWith(): array
    {
        return ['domain' => $this->domain];
    }
}
