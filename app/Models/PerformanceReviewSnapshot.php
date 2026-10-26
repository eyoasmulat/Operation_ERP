<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** The whole review at one moment. Append-only (database trigger). */
#[Fillable(['performance_review_id', 'version', 'event', 'payload', 'created_by'])]
class PerformanceReviewSnapshot extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array'];
    }
}
