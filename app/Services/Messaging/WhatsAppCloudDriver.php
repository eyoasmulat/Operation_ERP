<?php

namespace App\Services\Messaging;

use App\Models\UserMessagingChannel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Meta WhatsApp Business Cloud API template driver.
 * Disabled by default via WHATSAPP_ENABLED=false until Meta template approval is finalized.
 */
final class WhatsAppCloudDriver implements MessagingChannelDriver
{
    public function channel(): string
    {
        return UserMessagingChannel::CHANNEL_WHATSAPP;
    }

    public function isEnabled(): bool
    {
        return (bool) config('messaging.whatsapp.enabled', false)
            && filled(config('messaging.whatsapp.phone_number_id'))
            && filled(config('messaging.whatsapp.access_token'));
    }

    public function sendMessage(string $externalId, string $htmlBody, ?array $actionButton = null): MessagingDeliveryResult
    {
        $plain = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody)));
        $template = (string) config('messaging.whatsapp.alert_template', 'erp_operational_alert');

        return $this->sendTemplate(
            externalId: $externalId,
            templateName: $template,
            bodyParameters: [mb_substr($plain, 0, 900)],
        );
    }

    public function sendTemplate(
        string $externalId,
        string $templateName,
        array $bodyParameters,
        ?string $fallbackHtml = null,
        ?array $actionButton = null,
    ): MessagingDeliveryResult {
        if (! $this->isEnabled()) {
            return MessagingDeliveryResult::skipped('WhatsApp Cloud API is disabled (WHATSAPP_ENABLED=false or credentials missing).');
        }

        $phone = preg_replace('/[^\d]/', '', $externalId) ?? '';
        if ($phone === '') {
            return MessagingDeliveryResult::failed('Invalid WhatsApp recipient phone number.');
        }

        $components = [];
        if ($bodyParameters !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    static fn (string $param): array => [
                        'type' => 'text',
                        'text' => mb_substr(trim(preg_replace('/\s+/', ' ', $param) ?? $param), 0, 1000),
                    ],
                    $bodyParameters,
                ),
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => [
                    'code' => (string) config('messaging.whatsapp.language_code', 'en_US'),
                ],
                ...($components !== [] ? ['components' => $components] : []),
            ],
        ];

        $base = rtrim((string) config('messaging.whatsapp.api_base', 'https://graph.facebook.com'), '/');
        $version = (string) config('messaging.whatsapp.api_version', 'v21.0');
        $phoneNumberId = (string) config('messaging.whatsapp.phone_number_id');
        $token = (string) config('messaging.whatsapp.access_token');

        try {
            $response = Http::timeout((int) config('messaging.whatsapp.timeout_seconds', 10))
                ->withToken($token)
                ->acceptJson()
                ->post("{$base}/{$version}/{$phoneNumberId}/messages", $payload);
        } catch (ConnectionException) {
            Log::warning('WhatsApp Cloud API request timed out.');

            return MessagingDeliveryResult::failed('Could not reach WhatsApp Cloud API (connection timed out).');
        }

        if ($response->successful()) {
            $msgId = $response->json('messages.0.id');

            return MessagingDeliveryResult::ok($msgId !== null ? (string) $msgId : null);
        }

        $errorMessage = (string) ($response->json('error.message') ?? $response->body());

        return MessagingDeliveryResult::failed("WhatsApp Cloud API error ({$response->status()}): {$errorMessage}");
    }
}
