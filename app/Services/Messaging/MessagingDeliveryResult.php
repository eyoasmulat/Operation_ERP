<?php

namespace App\Services\Messaging;

final readonly class MessagingDeliveryResult
{
    public function __construct(
        public bool $sent,
        public ?string $providerMessageId = null,
        public ?string $error = null,
        public bool $blockedByUser = false,
        public bool $skipped = false,
    ) {}

    public static function ok(?string $providerMessageId = null): self
    {
        return new self(sent: true, providerMessageId: $providerMessageId);
    }

    public static function skipped(string $reason): self
    {
        return new self(sent: false, error: $reason, skipped: true);
    }

    public static function failed(string $error, bool $blockedByUser = false): self
    {
        return new self(sent: false, error: $error, blockedByUser: $blockedByUser);
    }
}
