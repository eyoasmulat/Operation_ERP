<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry of a risk's history: raised, updated (score changes), status changed, archived. */
#[Fillable(['project_risk_id', 'event', 'from_status', 'to_status', 'score', 'note', 'changed_by'])]
class ProjectRiskHistory extends Model
{
    public function risk(): BelongsTo
    {
        return $this->belongsTo(ProjectRisk::class, 'project_risk_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
