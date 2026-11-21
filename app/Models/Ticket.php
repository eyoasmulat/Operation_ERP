<?php

namespace App\Models;

use App\Authorization\AccessControlled;
use App\Authorization\ScopedByAccess;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasPlainDates;
use App\Services\Tickets\TicketAccess;
use Carbon\CarbonInterface;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

#[Fillable([
    'ticket_number', 'workflow_area', 'ticket_type_id', 'ticket_category_id', 'title', 'description', 'status', 'severity', 'priority',
    'organizational_unit_id', 'project_id', 'task_id', 'reporter_user_id', 'owner_user_id', 'reviewer_user_id',
    'reported_on', 'target_resolution_on', 'likelihood', 'impact',
    'investigation_notes', 'root_cause', 'resolution', 'closure_notes',
    'resolved_at', 'closed_at', 'created_by', 'customer_id',
    'first_response_due_at', 'first_responded_at', 'resolution_due_at', 'sla_status', 'sla_breached', 'sla_breached_at', 'sla_breach_alerted_at',
    'sla_paused_at', 'sla_paused_seconds', 'sla_warning_at', 'sla_warning_alerted_at',
])]
class Ticket extends Model implements AccessControlled
{
    use Audited;

    /** @use HasFactory<TicketFactory> */
    use HasFactory, HasPlainDates, ScopedByAccess;

    public const WORKFLOW_BPO = 'bpo';

    public const WORKFLOW_PROJECT = 'project';

    public const WORKFLOW_DEPARTMENT = 'department';

    public function isBpo(): bool
    {
        return $this->workflow_area === self::WORKFLOW_BPO;
    }

    public function statusEntityType(): string
    {
        return $this->isBpo() ? 'bpo_ticket' : 'ticket';
    }

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'first_response_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'sla_breached' => 'boolean',
            'sla_breached_at' => 'datetime',
            'sla_breach_alerted_at' => 'datetime',
            'sla_paused_at' => 'datetime',
            'sla_paused_seconds' => 'integer',
            'sla_warning_at' => 'datetime',
            'sla_warning_alerted_at' => 'datetime',
        ];
    }

    protected function reportedOn(): Attribute
    {
        return $this->plainDate();
    }

    protected function targetResolutionOn(): Attribute
    {
        return $this->plainDate();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(TicketType::class, 'ticket_type_id');
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function crmMeta(): HasOne
    {
        return $this->hasOne(CrmTicketMeta::class, 'ticket_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class)->latest('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->latest('id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'ticket_category_id');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_assignees')
            ->withPivot(['assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class)->latest('id');
    }

    public function fieldValues(): HasMany
    {
        return $this->hasMany(TicketFieldValue::class);
    }

    public function escalationLogs(): HasMany
    {
        return $this->hasMany(TicketEscalationLog::class)->latest('triggered_at');
    }

    public function isClosed(): bool
    {
        return in_array($this->status, Status::closedKeys($this->statusEntityType(), (array) config('tickets.statuses.closed', [])), true);
    }

    public function isOverdue(): bool
    {
        return ! $this->isClosed()
            && $this->target_resolution_on !== null
            && $this->target_resolution_on->toDateString() < now()->toDateString();
    }

    public function isSlaPaused(): bool
    {
        return $this->sla_paused_at !== null
            || in_array($this->status, Status::slaPausingKeys($this->statusEntityType(), (array) config('tickets.statuses.sla_pausing', [])), true);
    }

    public function effectiveSlaClock(?CarbonInterface $now = null): Carbon
    {
        $reference = Carbon::instance($now ?? now());

        if ($this->sla_paused_at !== null && $reference->greaterThan($this->sla_paused_at)) {
            return Carbon::instance($this->sla_paused_at);
        }

        return $reference;
    }

    public function isResponseBreached(): bool
    {
        if ($this->first_response_due_at === null) {
            return false;
        }

        if ($this->first_responded_at !== null) {
            return $this->first_responded_at->gt($this->first_response_due_at);
        }

        return $this->effectiveSlaClock()->gt($this->first_response_due_at);
    }

    public function isResolutionBreached(): bool
    {
        if ($this->resolution_due_at === null) {
            return false;
        }

        if ($this->resolved_at !== null) {
            return $this->resolved_at->gt($this->resolution_due_at);
        }

        return $this->effectiveSlaClock()->gt($this->resolution_due_at);
    }

    public function isSlaBreached(): bool
    {
        return (bool) $this->sla_breached || $this->isResponseBreached() || $this->isResolutionBreached();
    }

    public function isWithinSlaWarningThreshold(?CarbonInterface $now = null): bool
    {
        if ($this->isClosed() || $this->resolved_at !== null || $this->isSlaPaused() || $this->isSlaBreached()) {
            return false;
        }

        $clock = $this->effectiveSlaClock($now);
        $baseline = $this->created_at ?? $clock;

        if ($this->first_responded_at === null && $this->first_response_due_at !== null) {
            $remainingMinutes = $clock->diffInMinutes($this->first_response_due_at, false);
            $totalMinutes = max(1, $baseline->diffInMinutes($this->first_response_due_at, false));
            if ($remainingMinutes <= 120 || ($remainingMinutes / $totalMinutes) <= 0.25) {
                return true;
            }
        }

        if ($this->resolution_due_at !== null) {
            $remainingMinutes = $clock->diffInMinutes($this->resolution_due_at, false);
            $totalMinutes = max(1, $baseline->diffInMinutes($this->resolution_due_at, false));
            if ($remainingMinutes <= 120 || ($remainingMinutes / $totalMinutes) <= 0.25) {
                return true;
            }
        }

        return false;
    }

    public function computeSlaStatus(): string
    {
        if ($this->isSlaBreached()) {
            return 'breached';
        }

        if ($this->isSlaPaused()) {
            return 'paused';
        }

        if ($this->isWithinSlaWarningThreshold()) {
            return 'near_breach';
        }

        return 'within_sla';
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeVisibleTo(Builder $query, User $user, string $permission = 'tickets.view'): Builder
    {
        return app(TicketAccess::class)->constrain($query, $user, $permission);
    }

    public function accessOwnerUserId(): ?int
    {
        return $this->owner_user_id === null ? null : (int) $this->owner_user_id;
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
            'ticket' => $id,
            'ticket_reporter' => $id,
            'ticket_project' => $project,
            'ticket_project_manager' => $project,
        ];
    }

    public static function accessColumns(): array
    {
        return [
            'owner' => 'owner_user_id',
            'unit' => 'organizational_unit_id',
            'scopes' => [
                'ticket' => 'id',
                'ticket_reporter' => 'id',
                'ticket_project' => 'project_id',
                'ticket_project_manager' => 'project_id',
            ],
        ];
    }
}
