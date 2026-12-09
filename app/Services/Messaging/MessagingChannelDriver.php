<?php

namespace App\Services\Messaging;

interface MessagingChannelDriver
{
    public function channel(): string;

    public function isEnabled(): bool;

    /**
     * Send a formatted message (HTML for Telegram; template fallback for WhatsApp).
     *
     * @param  array{label: string, url: string}|null  $actionButton
     */
    public function sendMessage(string $externalId, string $htmlBody, ?array $actionButton = null): MessagingDeliveryResult;

    /**
     * Send a structured template message (primarily WhatsApp Business Cloud API;
     * Telegram renders the fallback HTML body if provided).
     *
     * @param  list<string>  $bodyParameters
     */
    public function sendTemplate(
        string $externalId,
        string $templateName,
        array $bodyParameters,
        ?string $fallbackHtml = null,
        ?array $actionButton = null,
    ): MessagingDeliveryResult;
}
