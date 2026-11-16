<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ticket_id', 'ticket_field_definition_id', 'value_text', 'value_long'])]
class TicketFieldValue extends Model
{
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(TicketFieldDefinition::class, 'ticket_field_definition_id');
    }

    public function displayValue(): ?string
    {
        return $this->value_long ?? $this->value_text;
    }
}
