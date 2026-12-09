<?php

namespace App\Services\Messaging;

use App\Models\UserMessagingChannel;
use InvalidArgumentException;

final class MessagingManager
{
    public function __construct(
        private readonly TelegramBotDriver $telegram,
        private readonly WhatsAppCloudDriver $whatsapp,
    ) {}

    public function driver(string $channel): MessagingChannelDriver
    {
        return match ($channel) {
            UserMessagingChannel::CHANNEL_TELEGRAM => $this->telegram,
            UserMessagingChannel::CHANNEL_WHATSAPP => $this->whatsapp,
            default => throw new InvalidArgumentException("Unsupported messaging channel [{$channel}]."),
        };
    }

    public function isChannelEnabled(string $channel): bool
    {
        return match ($channel) {
            UserMessagingChannel::CHANNEL_TELEGRAM => $this->telegram->isEnabled(),
            UserMessagingChannel::CHANNEL_WHATSAPP => $this->whatsapp->isEnabled(),
            default => false,
        };
    }
}
