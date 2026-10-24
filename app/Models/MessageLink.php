<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pointer from a message to a record (task, ticket, project). Only the pointer is stored:
 * never the title or status, so nothing about the record can leak through the message itself.
 * linkable_type holds a short key from RecordLinkService::TYPES, not a class name.
 */
#[Fillable(['message_id', 'linkable_type', 'linkable_id'])]
class MessageLink extends Model
{
    public const UPDATED_AT = null;

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
