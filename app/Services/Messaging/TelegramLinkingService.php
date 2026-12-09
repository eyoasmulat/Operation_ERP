<?php

namespace App\Services\Messaging;

use App\Models\User;
use App\Models\UserMessagingChannel;
use Illuminate\Support\Str;

final class TelegramLinkingService
{
    public function __construct(
        private readonly TelegramBotDriver $telegram,
    ) {}

    /**
     * Generate a single-use, time-bounded deep link for 1-click "Connect Telegram".
     *
     * @return array{deep_link: ?string, expires_at: string, bot_username: ?string}
     */
    public function createLinkToken(User $user): array
    {
        $plainToken = Str::random(32);
        $ttl = (int) config('messaging.telegram.link_token_ttl_minutes', 15);
        $expiresAt = now()->addMinutes($ttl);

        UserMessagingChannel::query()->updateOrCreate(
            [
                'user_id' => $user->getKey(),
                'channel' => UserMessagingChannel::CHANNEL_TELEGRAM,
            ],
            [
                'link_token_hash' => hash('sha256', $plainToken),
                'link_token_expires_at' => $expiresAt,
            ],
        );

        $botUsername = ltrim((string) config('messaging.telegram.bot_username', ''), '@');
        $deepLink = $botUsername !== '' ? "https://t.me/{$botUsername}?start={$plainToken}" : null;

        return [
            'deep_link' => $deepLink,
            'expires_at' => $expiresAt->toIso8601String(),
            'bot_username' => $botUsername !== '' ? $botUsername : null,
        ];
    }

    /**
     * Process an incoming Telegram webhook update (e.g. "/start <token>").
     */
    public function handleWebhookUpdate(array $update): bool
    {
        $message = $update['message'] ?? null;
        if (! is_array($message)) {
            return false;
        }

        $text = trim((string) ($message['text'] ?? ''));
        $chatId = isset($message['chat']['id']) ? (string) $message['chat']['id'] : '';
        if ($chatId === '' || ! str_starts_with($text, '/start')) {
            return false;
        }

        $parts = preg_split('/\s+/', $text, 2);
        $token = isset($parts[1]) ? trim((string) $parts[1]) : '';
        if ($token === '') {
            return false;
        }

        $channel = UserMessagingChannel::query()
            ->with('user:id,name,deactivated_at')
            ->where('channel', UserMessagingChannel::CHANNEL_TELEGRAM)
            ->where('link_token_hash', hash('sha256', $token))
            ->where('link_token_expires_at', '>', now())
            ->first();

        if ($channel === null || $channel->user === null || $channel->user->isDeactivated()) {
            return false;
        }

        $from = (array) ($message['from'] ?? []);
        $username = isset($from['username']) && $from['username'] !== ''
            ? '@'.$from['username']
            : trim(((string) ($from['first_name'] ?? '')).' '.((string) ($from['last_name'] ?? '')));

        $channel->update([
            'external_id' => $chatId,
            'display_handle' => $username !== '' ? $username : "Chat {$chatId}",
            'verified_at' => now(),
            'daily_briefing_enabled' => true,
            'link_token_hash' => null,
            'link_token_expires_at' => null,
        ]);

        if ($this->telegram->isEnabled()) {
            $firstName = explode(' ', trim($channel->user->name))[0] ?: $channel->user->name;
            $this->telegram->sendMessage(
                $chatId,
                '✅ <b>Connected to Operation ERP!</b>'."\n\n"
                .'Good to see you, <b>'.e($firstName).'</b>. You will now receive your personalized morning briefing and opted-in alerts right here.',
            );
        }

        return true;
    }

    public function lastConnectionError(): ?string
    {
        return $this->telegram->lastConnectionError();
    }

    /**
     * Localhost / zero-ngrok fallback: poll recent Telegram updates once to finish linking for this user.
     */
    public function verifyPendingLinkViaPolling(User $user): bool
    {
        $channel = UserMessagingChannel::query()
            ->where('user_id', $user->getKey())
            ->where('channel', UserMessagingChannel::CHANNEL_TELEGRAM)
            ->first();

        if ($channel === null || $channel->link_token_hash === null) {
            return $channel?->isConnected() ?? false;
        }

        if ($channel->link_token_expires_at === null || $channel->link_token_expires_at->isPast()) {
            return false;
        }

        foreach ($this->telegram->fetchRecentUpdates(50) as $update) {
            if ($this->handleWebhookUpdate($update)) {
                if ($channel->fresh()?->isConnected()) {
                    return true;
                }
            }
        }

        return false;
    }
}
