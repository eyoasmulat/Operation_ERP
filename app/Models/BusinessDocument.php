<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'description', 'document_type', 'category', 'tags', 'path', 'original_name', 'mime_type', 'size', 'owner_id', 'uploaded_by'])]
#[Hidden(['path'])]
class BusinessDocument extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['tags' => 'array', 'size' => 'integer'];
    }

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
}
