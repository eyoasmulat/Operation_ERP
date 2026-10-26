<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who moved a review from which status to which, and why. Append-only (database trigger). */
#[Fillable(['performance_review_id', 'from_status', 'to_status', 'reason', 'changed_by'])]
class PerformanceReviewStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'performance_review_status_history';

    protected function casts(): array
    {
        return ['reason' => 'encrypted'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
