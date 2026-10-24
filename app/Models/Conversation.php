<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'type', 'name', 'organizational_unit_id', 'project_id', 'direct_key',
    'created_by', 'last_message_at', 'archived_at',
])]
class Conversation extends Model
{
    public const TYPE_DIRECT = 'direct';

    public const TYPE_CHANNEL = 'channel';

    /** A named chat with an explicit member list, owned by the person who created it. */
    public const TYPE_GROUP = 'group';

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    public static function directKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }

    public function isGroup(): bool
    {
        return $this->type === self::TYPE_GROUP;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }
}
