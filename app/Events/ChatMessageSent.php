<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "Something new in this conversation." Only ids travel over the socket, never the message text.
 * Browsers react by fetching through the normal access-checked endpoint, so per-viewer rules
 * (group join floor, record-link access) still apply to every message.
 *
 * Sent immediately (not queued) so no queue worker is needed for chat.
 */
class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** @param  list<int>  $userIds members of a direct chat or group to ping on their personal channel (unread badges) */
    public function __construct(
        public int $conversationId,
        public int $messageId,
        public array $userIds = [],
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('chat.conversation.'.$this->conversationId),
            ...array_map(fn (int $id) => new PrivateChannel('chat.user.'.$id), $this->userIds),
        ];
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    /** @return array{conversation_id: int, message_id: int} */
    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId, 'message_id' => $this->messageId];
    }
}
