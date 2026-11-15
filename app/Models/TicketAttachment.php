<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ticket_id', 'uploaded_by', 'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'kind'])]
class TicketAttachment extends Model
{
    use Audited;

    public const KIND_ATTACHMENT = 'attachment';

    public const KIND_EVIDENCE = 'evidence';

    public const KIND_CLOSURE_PROOF = 'closure_proof';

    public const MAX_SIZE_BYTES = 5 * 1024 * 1024;

    public const KINDS = [self::KIND_ATTACHMENT, self::KIND_EVIDENCE, self::KIND_CLOSURE_PROOF];

    public const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'csv', 'txt',
    ];

    /**
     * Validation rule fragment: allowed extensions are checked against the file's detected content type.
     */
    public static function mimesRule(): string
    {
        return 'mimes:'.implode(',', self::ALLOWED_EXTENSIONS);
    }

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
