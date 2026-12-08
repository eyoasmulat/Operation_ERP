<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['monthly_commitment_id', 'depends_on_commitment_id', 'created_by'])]
class MonthlyCommitmentDependency extends Model
{
    public function commitment(): BelongsTo
    {
        return $this->belongsTo(MonthlyCommitment::class, 'monthly_commitment_id');
    }

    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(MonthlyCommitment::class, 'depends_on_commitment_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
