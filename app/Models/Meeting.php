<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Authorization\ScopedByAccess;
use App\Models\Concerns\Audited;
use App\Services\Meetings\MeetingAccess;
use Database\Factories\MeetingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'meeting_number', 'title', 'description', 'starts_at', 'ends_at', 'location',
    'organizational_unit_id', 'project_id', 'crm_context_type', 'lead_id', 'organization_id', 'customer_id', 'organizer_user_id',
    'agenda', 'notes', 'decisions', 'status', 'created_by',
])]
class Meeting extends Model implements AccessControlled
{
    use Audited;

    /** @use HasFactory<MeetingFactory> */
    use HasFactory, ScopedByAccess;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function agendaItems(): HasMany
    {
        return $this->hasMany(MeetingAgendaItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function actionItems(): HasMany
    {
        return $this->hasMany(MeetingActionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MeetingAttachment::class)->latest('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(MeetingStatusHistory::class)->latest('id');
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isClosed(): bool
    {
        return in_array($this->status, (array) config('meetings.statuses.closed', []), true);
    }

    public function notesEditable(): bool
    {
        return in_array($this->status, (array) config('meetings.statuses.notes_editable', []), true);
    }

    /**
     * @param  Builder<Meeting>  $query
     * @return Builder<Meeting>
     */
    public function scopeVisibleTo(Builder $query, User $user, string $permission = 'meetings.view'): Builder
    {
        return app(MeetingAccess::class)->constrain($query, $user, $permission);
    }

    public function accessOwnerUserId(): ?int
    {
        return $this->organizer_user_id === null ? null : (int) $this->organizer_user_id;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        return $this->organizational_unit_id === null ? null : (int) $this->organizational_unit_id;
    }

    public function accessScopes(): array
    {
        $id = $this->getKey() === null ? null : (int) $this->getKey();
        $project = $this->project_id === null ? null : (int) $this->project_id;

        return [
            'meeting' => $id,
            'meeting_participant' => $id,
            'meeting_project' => $project,
            'meeting_project_manager' => $project,
        ];
    }

    public static function accessColumns(): array
    {
        return [
            'owner' => 'organizer_user_id',
            'unit' => 'organizational_unit_id',
            'scopes' => [
                'meeting' => 'id',
                'meeting_participant' => 'id',
                'meeting_project' => 'project_id',
                'meeting_project_manager' => 'project_id',
            ],
        ];
    }
}
