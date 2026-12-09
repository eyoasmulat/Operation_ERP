<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserMessagingChannel extends Model
{
    public const CHANNEL_TELEGRAM = 'telegram';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNELS = [
        self::CHANNEL_TELEGRAM,
        self::CHANNEL_WHATSAPP,
    ];

    protected $fillable = [
        'user_id',
        'channel',
        'external_id',
        'display_handle',
        'verified_at',
        'daily_briefing_enabled',
        'link_token_hash',
        'link_token_expires_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'daily_briefing_enabled' => 'boolean',
            'link_token_expires_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isConnected(): bool
    {
        return $this->verified_at !== null && filled($this->external_id);
    }
}
