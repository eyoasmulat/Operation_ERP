<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['business_document_id', 'version_number', 'path', 'original_name', 'mime_type', 'size', 'checksum', 'change_note', 'uploaded_by'])]
#[Hidden(['path'])]
class BusinessDocumentVersion extends Model
{
    public function document(): BelongsTo
    {
        return $this->belongsTo(BusinessDocument::class, 'business_document_id')->withTrashed();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
