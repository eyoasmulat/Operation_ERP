<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadAssignmentHistory extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'lead_id',
        'previous_owner_id',
        'new_owner_id',
        'previous_assigned_to_id',
        'new_assigned_to_id',
        'assigned_by_user_id',
        'assignment_strategy',
        'reason',
        'assigned_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function previousOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function newOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'new_owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function previousAssignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_assigned_to_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function newAssignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'new_assigned_to_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}
