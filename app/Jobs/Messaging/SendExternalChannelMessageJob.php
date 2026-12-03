<?php

namespace App\Jobs\Messaging;

use App\Models\UserMessagingChannel;
use App\Services\Messaging\MessagingManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Queued delivery job for real-time ERP alerts routed to Telegram or WhatsApp
 * by NotificationDispatcher (keeps OperationalAlert fast and synchronous).
 */
class SendExternalChannelMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public int $timeout = 30;

    public function __construct(
        public readonly int $userId,
        public readonly string $channel,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
    ) {}

    public function handle(MessagingManager $messaging): void
    {
        $link = UserMessagingChannel::query()
            ->with('user:id,deactivated_at')
            ->where('user_id', $this->userId)
            ->where('channel', $this->channel)
            ->first();

        if ($link === null || ! $link->isConnected() || $link->user === null || $link->user->isDeactivated()) {
            return;
        }

        $driver = $messaging->driver($this->channel);
        if (! $driver->isEnabled()) {
            return;
        }

        $html = '<b>'.e($this->title).'</b>'."\n".e($this->body);
        $button = filled($this->url) ? ['label' => 'Open in Operation ERP', 'url' => url($this->url)] : null;

        $result = $driver->sendMessage((string) $link->external_id, $html, $button);

        if ($result->sent || $result->skipped) {
            return;
        }

        if ($result->blockedByUser) {
            $link->update(['verified_at' => null, 'daily_briefing_enabled' => false]);
            Log::warning('Messaging channel paused because user blocked the bot.', [
                'user_id' => $this->userId,
                'channel' => $this->channel,
            ]);

            return;
        }

        throw new RuntimeException($result->error ?? 'External channel delivery failed.');
    }
}
