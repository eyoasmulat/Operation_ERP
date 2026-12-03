<?php

namespace App\Services\Messaging;

use App\Models\UserMessagingChannel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class TelegramBotDriver implements MessagingChannelDriver
{
    private ?string $lastConnectionError = null;

    public function lastConnectionError(): ?string
    {
        return $this->lastConnectionError;
    }

    public function channel(): string
    {
        return UserMessagingChannel::CHANNEL_TELEGRAM;
    }

    public function isEnabled(): bool
    {
        return (bool) config('messaging.telegram.enabled', false)
            && filled(config('messaging.telegram.bot_token'));
    }

    public function sendMessage(string $externalId, string $htmlBody, ?array $actionButton = null): MessagingDeliveryResult
    {
        if (! $this->isEnabled()) {
            return MessagingDeliveryResult::skipped('Telegram channel is disabled or missing TELEGRAM_BOT_TOKEN.');
        }

        $payload = [
            'chat_id' => $externalId,
            'text' => $htmlBody,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        if ($actionButton !== null && filled($actionButton['url'] ?? null) && $this->isTelegramButtonUrl((string) $actionButton['url'])) {
            $payload['reply_markup'] = [
                'inline_keyboard' => [
                    [
                        [
                            'text' => $actionButton['label'],
                            'url' => $actionButton['url'],
                        ],
                    ],
                ],
            ];
        }

        $this->lastConnectionError = null;

        try {
            $response = $this->client()->post($this->endpoint('sendMessage'), $payload);
        } catch (ConnectionException) {
            $this->lastConnectionError = 'Could not reach Telegram API (connection timed out). Check network/VPN or set TELEGRAM_PROXY in .env.';
            Log::warning('Telegram API sendMessage connection timed out.');

            return MessagingDeliveryResult::failed($this->lastConnectionError);
        }

        if ($response->successful() && $response->json('ok') === true) {
            $msgId = $response->json('result.message_id');

            return MessagingDeliveryResult::ok($msgId !== null ? (string) $msgId : null);
        }

        $status = $response->status();
        $description = (string) ($response->json('description') ?? $response->body());
        $blocked = $status === 403
            || str_contains(strtolower($description), 'bot was blocked by the user')
            || str_contains(strtolower($description), 'chat not found');

        return MessagingDeliveryResult::failed(
            error: "Telegram API error ({$status}): {$description}",
            blockedByUser: $blocked,
        );
    }

    public function sendTemplate(
        string $externalId,
        string $templateName,
        array $bodyParameters,
        ?string $fallbackHtml = null,
        ?array $actionButton = null,
    ): MessagingDeliveryResult {
        $text = $fallbackHtml ?? implode("\n", array_map(static fn (string $p): string => e($p), $bodyParameters));

        return $this->sendMessage($externalId, $text, $actionButton);
    }

    /**
     * Fetch recent bot updates (used as a zero-ngrok local fallback when verifying /start <token>).
     *
     * @return list<array<string, mixed>>
     */
    public function fetchRecentUpdates(int $limit = 30): array
    {
        $this->lastConnectionError = null;

        if (! $this->isEnabled()) {
            return [];
        }

        try {
            $response = $this->client()->get($this->endpoint('getUpdates'), ['limit' => $limit]);
        } catch (ConnectionException) {
            $this->lastConnectionError = 'Could not reach Telegram API (connection timed out). Check network/VPN or set TELEGRAM_PROXY in .env.';
            Log::warning('Telegram API getUpdates connection timed out.');

            return [];
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            return [];
        }

        /** @var list<array<string, mixed>> */
        return (array) $response->json('result', []);
    }

    private function client(): PendingRequest
    {
        $request = Http::timeout((int) config('messaging.telegram.timeout_seconds', 10))
            ->acceptJson();

        $options = [];

        $proxy = config('messaging.telegram.proxy');
        if (is_string($proxy) && trim($proxy) !== '') {
            $options['proxy'] = trim($proxy);
        }

        if ((bool) config('messaging.telegram.force_ipv4', true) && defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            $options['curl'] = [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4];
        }

        if ($options !== []) {
            $request = $request->withOptions($options);
        }

        return $request;
    }

    private function isTelegramButtonUrl(string $url): bool
    {
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host !== ''
            && ! in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '::1'], true)
            && str_contains($host, '.');
    }

    private function endpoint(string $method): string
    {
        $base = rtrim((string) config('messaging.telegram.api_base', 'https://api.telegram.org'), '/');
        $token = (string) config('messaging.telegram.bot_token');

        return "{$base}/bot{$token}/{$method}";
    }
}
