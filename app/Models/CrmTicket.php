<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Enums\TicketStatus;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCrmAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmTicket extends Model implements AccessControlled
{
    use Audited;
    use HasCrmAccess;

    public static function crmOwnerColumn(): string
    {
        return 'created_by';
    }

    public static function crmAssigneeScopeType(): ?string
    {
        return 'crm_ticket_assignee';
    }

    use SoftDeletes;

    protected $table = 'crm_tickets';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'customer_id',
        'subject',
        'body',
        'status',
        'priority',
        'created_by',
        'assigned_to_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * @return HasMany<CrmTicketComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(CrmTicketComment::class, 'crm_ticket_id')->latest('id');
    }
}
