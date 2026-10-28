<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'entity_type', 'entity_id', 'status_key', 'status_transition_id',
    'due_at', 'notified_at', 'resolved_at',
])]
class WorkflowEscalation extends Model
{
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'notified_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function transition(): BelongsTo
    {
        return $this->belongsTo(StatusTransition::class, 'status_transition_id');
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }
}
