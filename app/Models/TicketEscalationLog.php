<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ticket_id', 'ticket_escalation_rule_id', 'triggered_at', 'notified_user_ids'])]
class TicketEscalationLog extends Model
{
    protected function casts(): array
    {
        return [
            'triggered_at' => 'datetime',
            'notified_user_ids' => 'array',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(TicketEscalationRule::class, 'ticket_escalation_rule_id');
    }
}
