<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCrmAccess;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Activity extends Model implements AccessControlled
{
    use Audited;
    use HasCrmAccess;

    public static function crmAssigneeScopeType(): ?string
    {
        return 'crm_activity_assignee';
    }

    /** @use HasFactory<ActivityFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'type',
        'subject',
        'body',
        'status',
        'outcome',
        'due_at',
        'duration_minutes',
        'location',
        'completed_at',
        'cancellation_reason',
        'cancelled_at',
        'related_type',
        'related_id',
        'owner_id',
        'assigned_to_id',
        'organizational_unit_id',
        'performed_by_user_id',
        'starts_at',
        'ends_at',
        'meeting_mode',
        'meeting_url',
        'agenda',
        'host_meeting_id',
        'idempotency_key',
        'reminder_sent_at',
        'escalated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ActivityStatus::class,
            'related_type' => CrmEntityType::class,
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'escalated_at' => 'datetime',
        ];
    }

    public function getTypeAttribute($value): ActivityType|string|null
    {
        if ($value === null) {
            return null;
        }

        return ActivityType::tryFrom($value) ?? $value;
    }

    public function setTypeAttribute(mixed $value): void
    {
        $this->attributes['type'] = $value instanceof ActivityType ? $value->value : (string) $value;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'activity_participants')->withTimestamps();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by_user_id');
    }

    /**
     * @return HasMany<ActivityLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(ActivityLink::class);
    }

    /**
     * @return HasMany<ActivityExternalAttendee, $this>
     */
    public function externalAttendees(): HasMany
    {
        return $this->hasMany(ActivityExternalAttendee::class);
    }

    /**
     * @return HasMany<FollowUpAutomationRun, $this>
     */
    public function automationRuns(): HasMany
    {
        return $this->hasMany(FollowUpAutomationRun::class);
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function hostMeeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class, 'host_meeting_id');
    }
}
