<?php

namespace App\Models;

use App\Models\Concerns\HasPlainDates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'project_id', 'title', 'description', 'category', 'probability', 'impact', 'status',
    'owner_user_id', 'mitigation_plan', 'contingency_plan', 'target_resolution_date',
    'created_by', 'updated_by',
])]
class ProjectRisk extends Model
{
    use HasPlainDates, SoftDeletes;

    public const STATUSES = ['open', 'monitoring', 'mitigated', 'accepted', 'closed'];

    protected function targetResolutionDate(): Attribute
    {
        return $this->plainDate();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function score(): int
    {
        return (int) $this->probability * (int) $this->impact;
    }

    public function severity(): string
    {
        return match (true) {
            $this->score() >= 16 => 'critical',
            $this->score() >= 10 => 'high',
            $this->score() >= 5 => 'medium',
            default => 'low',
        };
    }
}
