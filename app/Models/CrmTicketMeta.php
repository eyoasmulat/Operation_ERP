<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class CrmTicketMeta extends Model
{
    use HasFactory;

    protected $table = 'crm_ticket_meta';

    protected $fillable = [
        'ticket_id',
        'organization_id',
        'contact_id',
        'lead_id',
        'opportunity_id',
        'channel',
    ];

    protected $appends = [
        'first_response_at',
        'sla_response_due_at',
        'is_sla_breached',
        'sla_status',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class, 'opportunity_id');
    }

    public function getFirstResponseAtAttribute(): ?Carbon
    {
        $ticket = $this->relationLoaded('ticket') ? $this->ticket : $this->ticket()->first();

        return $ticket?->first_responded_at;
    }

    public function getSlaResponseDueAtAttribute(): ?Carbon
    {
        $ticket = $this->relationLoaded('ticket') ? $this->ticket : $this->ticket()->first();

        return $ticket?->first_response_due_at;
    }

    public function isSlaBreached(): bool
    {
        $firstResponseAt = $this->first_response_at;
        $slaDueAt = $this->sla_response_due_at;

        if ($firstResponseAt !== null) {
            return $slaDueAt !== null
                && $firstResponseAt->greaterThan($slaDueAt);
        }

        $ticket = $this->relationLoaded('ticket') ? $this->ticket : $this->ticket()->first();
        $clock = $ticket ? $ticket->effectiveSlaClock() : now();

        return $slaDueAt !== null
            && $clock->greaterThan($slaDueAt);
    }

    public function slaStatus(): string
    {
        if ($this->sla_response_due_at === null) {
            return 'no_sla';
        }

        if ($this->first_response_at !== null) {
            return $this->isSlaBreached() ? 'breached_responded' : 'responded';
        }

        $ticket = $this->relationLoaded('ticket') ? $this->ticket : $this->ticket()->first();
        if ($ticket?->isSlaPaused()) {
            return 'paused';
        }

        return $this->isSlaBreached() ? 'breached' : 'pending';
    }

    public function getIsSlaBreachedAttribute(): bool
    {
        return $this->isSlaBreached();
    }

    public function getSlaStatusAttribute(): string
    {
        return $this->slaStatus();
    }
}
