<?php

namespace App\Services\Crm;

use App\Models\CrmUserCapacity;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Settings\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class LeadAssignmentService
{
    public function __construct(
        private readonly ?CrmAuditService $audit = null,
    ) {}

    /**
     * Check if automatic assignment is globally enabled.
     */
    public function isEnabled(): bool
    {
        if (config('crm.assignment.enabled') !== null) {
            return (bool) config('crm.assignment.enabled');
        }

        if (app()->bound(SettingsService::class)) {
            try {
                return (bool) app(SettingsService::class)->get('crm.assignment_enabled');
            } catch (Throwable) {
            }
        }

        return false;
    }

    public function strategy(): string
    {
        if (config('crm.assignment.strategy')) {
            return (string) config('crm.assignment.strategy');
        }

        if (app()->bound(SettingsService::class)) {
            try {
                return (string) app(SettingsService::class)->get('crm.assignment_strategy');
            } catch (Throwable) {
            }
        }

        return 'round_robin';
    }

    public function maxActiveLeads(): int
    {
        if (config('crm.assignment.max_active_leads') !== null) {
            return (int) config('crm.assignment.max_active_leads');
        }

        if (app()->bound(SettingsService::class)) {
            try {
                return (int) app(SettingsService::class)->get('crm.assignment_max_active_leads');
            } catch (Throwable) {
            }
        }

        return 50;
    }

    /**
     * Scope users having CRM permissions if any exist, preserving fallback when none exist.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function filterCrmUsers(Builder $query): Builder
    {
        $permissions = CrmUnitResolver::CRM_TEAM_PERMISSIONS;
        $crmUnitIds = CrmUnitResolver::crmAccessibleUnitIds();

        $crmPermissionFilter = function (Builder $q) use ($permissions, $crmUnitIds): void {
            $q->where(function (Builder $sub) use ($permissions, $crmUnitIds): void {
                $sub->whereHas('roles.permissions', fn (Builder $p) => $p->whereIn('name', $permissions))
                    ->orWhereHas('permissionGrants', fn (Builder $g) => $g->where('effect', 'allow')
                        ->whereNull('revoked_at')
                        ->where(fn (Builder $e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                        ->whereHas('permission', fn (Builder $p) => $p->whereIn('name', $permissions)))
                    ->orWhereHas('employeeProfile.memberships', fn (Builder $m) => $m->whereNull('ended_at')
                        ->whereHas('roles.permissions', fn (Builder $p) => $p->whereIn('name', $permissions)));

                if ($crmUnitIds !== []) {
                    $sub->orWhereHas('employeeProfile.memberships', fn (Builder $m) => $m->whereNull('ended_at')
                        ->whereIn('organizational_unit_id', $crmUnitIds));
                }
            });
        };

        $hasCrmUsers = User::query()->where($crmPermissionFilter)->exists();

        return $query->when($hasCrmUsers, $crmPermissionFilter);
    }

    /**
     * Return eligible users respecting deactivation, CRM permissions, and capacity.
     *
     * @return Collection<int, User>
     */
    public function getEligibleUsers(): Collection
    {
        $unavailableUserIds = CrmUserCapacity::query()
            ->where('is_available', false)
            ->pluck('user_id')
            ->all();

        $candidateQuery = User::query()->whereNull('deactivated_at');
        self::filterCrmUsers($candidateQuery);

        $candidates = $candidateQuery
            ->when(! empty($unavailableUserIds), fn ($q) => $q->whereNotIn('id', $unavailableUserIds))
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        $capacities = CrmUserCapacity::query()
            ->whereIn('user_id', $candidates->pluck('id'))
            ->pluck('max_active_leads', 'user_id');

        $activeCounts = Lead::query()
            ->whereIn('status', Lead::activeStatuses())
            ->selectRaw('COALESCE(assigned_to_id, owner_id) as user_id, count(*) as total')
            ->groupByRaw('COALESCE(assigned_to_id, owner_id)')
            ->pluck('total', 'user_id');

        $fallbackCap = $this->maxActiveLeads();

        return $candidates->filter(function (User $user) use ($capacities, $fallbackCap, $activeCounts) {
            $userCap = $capacities[$user->id] ?? $fallbackCap;
            if ($userCap === null) {
                $userCap = $fallbackCap;
            }

            $activeCount = (int) ($activeCounts[$user->id] ?? 0);

            return $activeCount < $userCap;
        })->values();
    }

    /**
     * Assign lead using the given strategy if not already assigned.
     */
    public function assignLead(Lead $lead, ?User $actor = null, string $strategy = 'round_robin', ?string $reason = null, bool $notify = true): ?User
    {
        if ($lead->assigned_to_id !== null) {
            return User::find($lead->assigned_to_id);
        }

        $eligibleUsers = $this->getEligibleUsers();
        if ($eligibleUsers->isEmpty()) {
            return null;
        }

        $selectedUser = null;
        if ($strategy === 'load_balanced') {
            $activeCounts = Lead::query()
                ->whereIn('status', Lead::activeStatuses())
                ->selectRaw('COALESCE(assigned_to_id, owner_id) as user_id, count(*) as total')
                ->groupByRaw('COALESCE(assigned_to_id, owner_id)')
                ->pluck('total', 'user_id');

            $selectedUser = $eligibleUsers->sortBy(fn (User $user) => (int) ($activeCounts[$user->id] ?? 0))->first();
        } else {
            // Round robin: user whose most recent assignment is oldest (or null)
            $selectedUser = $eligibleUsers->sortBy(function (User $user) {
                $lastAssigned = LeadAssignmentHistory::query()
                    ->where('new_assigned_to_id', $user->id)
                    ->max('assigned_at');

                if ($lastAssigned === null) {
                    $lastAssigned = Lead::query()
                        ->where('assigned_to_id', $user->id)
                        ->max('created_at');
                }

                return $lastAssigned ? strtotime((string) $lastAssigned) : 0;
            })->first();
        }

        if (! $selectedUser) {
            return null;
        }

        $shouldNotify = false;

        $assigned = DB::transaction(function () use ($lead, $selectedUser, $actor, $strategy, $reason, &$shouldNotify) {
            /** @var Lead $lockedLead */
            $lockedLead = Lead::query()->lockForUpdate()->find($lead->id);
            if (! $lockedLead || $lockedLead->assigned_to_id !== null) {
                return $lockedLead?->assigned_to_id ? User::find($lockedLead->assigned_to_id) : null;
            }

            // Re-verify selected user capacity inside lock to protect concurrent intake
            $fallbackCap = $this->maxActiveLeads();
            $capacity = CrmUserCapacity::query()->where('user_id', $selectedUser->id)->first();
            $userCap = $capacity?->max_active_leads ?? $fallbackCap;
            $isAvailable = $capacity?->is_available ?? true;

            $activeCount = Lead::query()
                ->whereIn('status', Lead::activeStatuses())
                ->where(fn ($q) => $q->whereRaw('COALESCE(assigned_to_id, owner_id) = ?', [$selectedUser->id]))
                ->count();

            if (! $isAvailable || $activeCount >= $userCap) {
                return null;
            }

            $prevOwner = $lockedLead->owner_id;
            $prevAssignedTo = $lockedLead->assigned_to_id;

            $lockedLead->assigned_to_id = $selectedUser->id;
            if ($lockedLead->owner_id === null) {
                $lockedLead->owner_id = $selectedUser->id;
            }
            if ($lockedLead->converted_at === null) {
                $resolvedUnit = app(CrmUnitResolver::class)->resolve($lockedLead->assigned_to_id, $lockedLead->owner_id);
                if ($resolvedUnit !== null) {
                    $lockedLead->organizational_unit_id = $resolvedUnit;
                }
            }
            $lockedLead->save();

            $lead->assigned_to_id = $lockedLead->assigned_to_id;
            $lead->owner_id = $lockedLead->owner_id;
            $lead->organizational_unit_id = $lockedLead->organizational_unit_id;

            LeadAssignmentHistory::query()->create([
                'lead_id' => $lockedLead->id,
                'previous_owner_id' => $prevOwner,
                'new_owner_id' => $lockedLead->owner_id,
                'previous_assigned_to_id' => $prevAssignedTo,
                'new_assigned_to_id' => $selectedUser->id,
                'assigned_by_user_id' => $actor?->id,
                'assignment_strategy' => $strategy,
                'reason' => $reason,
                'assigned_at' => now(),
            ]);

            $audit = $this->audit ?? app(CrmAuditService::class);
            $audit->record($lockedLead, 'assigned', $actor ?? $selectedUser, [
                'strategy' => $strategy,
                'assigned_to_id' => $selectedUser->id,
                'reason' => $reason,
            ]);

            if ($actor === null || (int) $selectedUser->id !== (int) $actor->id) {
                $shouldNotify = true;
            }

            return $selectedUser;
        });

        if ($shouldNotify && $assigned && $notify) {
            $leadName = $lead->fullName();
            $actorName = $actor?->name ?? 'System';
            app(NotificationDispatcher::class)->send(
                eventKey: 'crm.lead.assigned',
                recipients: [$assigned],
                title: "Lead assigned to you: {$leadName} ({$lead->number})",
                body: "{$actorName} assigned lead {$lead->number} ({$leadName}) to you.",
                url: "/crm/leads/{$lead->id}",
                meta: ['lead_id' => $lead->id, 'number' => $lead->number],
                subjectType: Lead::class,
                subjectId: $lead->id,
            );
        }

        return $assigned;
    }

    /**
     * Reassign a lead to a new owner / assignee, updating history and audit atomically.
     */
    public function reassignLead(Lead $lead, ?int $newOwnerId, ?int $newAssignedToId, User $actor, string $strategy = 'manual', ?string $reason = null): Lead
    {
        $recipientIds = [];

        $updatedLead = DB::transaction(function () use ($lead, $newOwnerId, $newAssignedToId, $actor, $strategy, $reason, &$recipientIds) {
            /** @var Lead $lockedLead */
            $lockedLead = Lead::query()->lockForUpdate()->findOrFail($lead->id);

            $prevOwner = $lockedLead->owner_id;
            $prevAssignedTo = $lockedLead->assigned_to_id;

            $ownerChanged = ($newOwnerId !== null && (int) $newOwnerId !== (int) $prevOwner);
            $assignedChanged = ((int) ($newAssignedToId ?? 0) !== (int) ($prevAssignedTo ?? 0));

            if ($ownerChanged || $assignedChanged) {
                if ($newOwnerId !== null) {
                    $lockedLead->owner_id = $newOwnerId;
                }
                $lockedLead->assigned_to_id = $newAssignedToId;
                if ($lockedLead->converted_at === null) {
                    $resolvedUnit = app(CrmUnitResolver::class)->resolve($lockedLead->assigned_to_id, $lockedLead->owner_id);
                    if ($resolvedUnit !== null) {
                        $lockedLead->organizational_unit_id = $resolvedUnit;
                    }
                }
                $lockedLead->save();

                LeadAssignmentHistory::query()->create([
                    'lead_id' => $lockedLead->id,
                    'previous_owner_id' => $prevOwner,
                    'new_owner_id' => $lockedLead->owner_id,
                    'previous_assigned_to_id' => $prevAssignedTo,
                    'new_assigned_to_id' => $lockedLead->assigned_to_id,
                    'assigned_by_user_id' => $actor->id,
                    'assignment_strategy' => $strategy,
                    'reason' => $reason,
                    'assigned_at' => now(),
                ]);

                $audit = $this->audit ?? app(CrmAuditService::class);
                $audit->record($lockedLead, 'reassigned', $actor, [
                    'strategy' => $strategy,
                    'previous_owner_id' => $prevOwner,
                    'new_owner_id' => $lockedLead->owner_id,
                    'previous_assigned_to_id' => $prevAssignedTo,
                    'new_assigned_to_id' => $lockedLead->assigned_to_id,
                    'reason' => $reason,
                ]);

                $recipientIds = array_values(array_unique(array_filter([
                    $assignedChanged && $lockedLead->assigned_to_id ? (int) $lockedLead->assigned_to_id : null,
                    $ownerChanged && $lockedLead->owner_id ? (int) $lockedLead->owner_id : null,
                ], fn ($id) => $id !== null && $id !== (int) $actor->id)));
            }

            return $lockedLead->fresh();
        });

        if ($recipientIds !== []) {
            $recipients = User::query()->whereIn('id', $recipientIds)->get();
            if ($recipients->isNotEmpty()) {
                $leadName = $updatedLead->fullName();
                $noteSuffix = filled($reason) ? " Reason: {$reason}" : '';
                app(NotificationDispatcher::class)->send(
                    eventKey: 'crm.lead.assigned',
                    recipients: $recipients,
                    title: "Lead assigned to you: {$leadName} ({$updatedLead->number})",
                    body: "{$actor->name} reassigned lead {$updatedLead->number} ({$leadName}) to you.{$noteSuffix}",
                    url: "/crm/leads/{$updatedLead->id}",
                    meta: ['lead_id' => $updatedLead->id, 'number' => $updatedLead->number],
                    subjectType: Lead::class,
                    subjectId: $updatedLead->id,
                );
            }
        }

        return $updatedLead;
    }

    /**
     * Bulk reassign leads with per-record authorization.
     *
     * @param  list<int>  $leadIds
     * @return array{reassigned: int, skipped: int}
     */
    public function bulkReassign(array $leadIds, ?int $newOwnerId, ?int $newAssignedToId, User $actor, ?string $reason = null): array
    {
        $reassigned = 0;
        $skipped = 0;

        foreach ($leadIds as $id) {
            $lead = Lead::query()->find($id);
            if (! $lead || ! ($actor->can('assign', $lead) || $actor->can('update', $lead))) {
                $skipped++;

                continue;
            }

            $this->reassignLead($lead, $newOwnerId, $newAssignedToId, $actor, 'bulk_reassign', $reason);
            $reassigned++;
        }

        return [
            'reassigned' => $reassigned,
            'skipped' => $skipped,
        ];
    }

    /**
     * Backward-compatible alias.
     */
    public function assignIfNeeded(Lead $lead): ?User
    {
        if ($lead->assigned_to_id !== null || ! $this->isEnabled()) {
            return null;
        }

        return $this->assignLead($lead, null, $this->strategy(), 'Automated assignment');
    }
}
