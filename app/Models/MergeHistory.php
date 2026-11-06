<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MergeHistory extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'entity_type',
        'master_id',
        'merged_id',
        'merged_snapshot_json',
        'reassigned_counts_json',
        'merged_by_user_id',
        'reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'master_id' => 'integer',
            'merged_id' => 'integer',
            'merged_snapshot_json' => 'array',
            'reassigned_counts_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function mergedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by_user_id');
    }
}
