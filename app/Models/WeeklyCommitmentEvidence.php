<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Interim evidence file until Document Management exists. */
#[Fillable(['weekly_commitment_id', 'title', 'path', 'original_name', 'mime', 'size', 'uploaded_by'])]
#[Hidden(['path'])]
class WeeklyCommitmentEvidence extends Model
{
    use SoftDeletes;

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(WeeklyCommitment::class, 'weekly_commitment_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
