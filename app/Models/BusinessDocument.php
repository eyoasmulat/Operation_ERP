<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Authorization\ScopedByAccess;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use Database\Factories\BusinessDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A controlled business document: either a file on private storage or an external link (url).
 * The row holds the current version's details for fast lists, and every version is kept in
 * business_document_versions. Link documents have no file and no versions.
 */
#[Fillable([
    'document_number', 'title', 'description', 'document_type', 'category', 'tags', 'document_date', 'status', 'confidentiality',
    'owner_id', 'organizational_unit_id', 'reviewer_user_id', 'submitted_at', 'decided_by', 'decided_at', 'decision_note',
    'expires_on', 'review_due_on', 'current_version', 'path', 'url', 'original_name', 'mime_type', 'size', 'checksum', 'uploaded_by',
])]
#[Hidden(['path'])]
class BusinessDocument extends Model implements AccessControlled
{
    use Audited;

    /** @use HasFactory<BusinessDocumentFactory> */
    use HasFactory, HasPlainDates, ScopedByAccess, SoftDeletes;

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'size' => 'integer',
            'current_version' => 'integer',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    protected function documentDate(): Attribute
    {
        return $this->plainDate();
    }

    protected function expiresOn(): Attribute
    {
        return $this->plainDate();
    }

    protected function reviewDueOn(): Attribute
    {
        return $this->plainDate();
    }

    /** The stored path and checksum never go into the audit history. */
    protected function auditExcept(): array
    {
        return ['path', 'checksum', 'size', 'mime_type', 'original_name'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(BusinessDocumentVersion::class)->orderByDesc('version_number');
    }

    public function links(): HasMany
    {
        return $this->hasMany(BusinessDocumentLink::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, (array) config('documents.statuses.editable', []), true);
    }

    public function isConfidential(): bool
    {
        return $this->confidentiality === 'confidential';
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->toDateString() < now()->toDateString();
    }

    public function accessOwnerUserId(): ?int
    {
        return $this->owner_id === null ? null : (int) $this->owner_id;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        return $this->organizational_unit_id === null ? null : (int) $this->organizational_unit_id;
    }

    public function accessScopes(): array
    {
        return [];
    }

    public static function accessColumns(): array
    {
        return ['owner' => 'owner_id', 'unit' => 'organizational_unit_id', 'scopes' => []];
    }
}
