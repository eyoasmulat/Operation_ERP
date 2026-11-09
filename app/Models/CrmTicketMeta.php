<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmTicketMeta extends Model
{
    use HasFactory;

    protected $table = 'crm_ticket_meta';

    protected $fillable = [
        'ticket_id',
        'contact_id',
        'lead_id',
        'opportunity_id',
        'first_response_at',
        'sla_response_due_at',
        'channel',
    ];

    protected $appends = [
        'is_sla_breached',
        'sla_status',
    ];

    protected function casts(): array
    {
        return [
            'first_response_at' => 'datetime',
            'sla_response_due_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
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

    public function isSlaBreached(): bool
    {
        if ($this->first_response_at !== null) {
            return $this->sla_response_due_at !== null
                && $this->first_response_at->greaterThan($this->sla_response_due_at);
        }

        return $this->sla_response_due_at !== null
            && now()->greaterThan($this->sla_response_due_at);
    }

    public function slaStatus(): string
    {
        if ($this->sla_response_due_at === null) {
            return 'no_sla';
        }

        if ($this->first_response_at !== null) {
            return $this->isSlaBreached() ? 'breached_responded' : 'responded';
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
