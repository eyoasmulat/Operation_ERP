<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file sent in a chat message. The storage path and disk are never serialized:
 * the only way to the bytes is the download controller, which checks access first.
 */
#[Fillable(['message_id', 'uploaded_by', 'disk', 'path', 'original_name', 'mime_type', 'size'])]
#[Hidden(['path', 'disk'])]
class MessageAttachment extends Model
{
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
