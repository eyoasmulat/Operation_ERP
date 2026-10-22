<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmTicketComment extends Model
{
    protected $fillable = ['crm_ticket_id', 'user_id', 'body'];

    /**
     * @return BelongsTo<CrmTicket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(CrmTicket::class, 'crm_ticket_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}