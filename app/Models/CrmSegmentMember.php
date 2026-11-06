<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmSegmentMember extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'segment_id',
        'entity_type',
        'entity_id',
        'added_by_user_id',
    ];

    /**
     * @return BelongsTo<CrmSegment, $this>
     */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(CrmSegment::class, 'segment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function addedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by_user_id');
    }
}

