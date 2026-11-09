<?php

namespace App\Services\Crm;

use App\Models\CrmUserCapacity;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\User;
use App\Services\Settings\SettingsService;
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

        $crmPermissionFilter = function ($q) {
            $q->where(function ($sub) {
                $sub->whereHas('roles.permissions', fn ($p) => $p->where('name', 'like', 'crm_%'))
                    ->orWhereHas('permissionGrants', fn ($g) => $g->where('effect', 'allow')->whereNull('revoked_at')->whereNull('expires_at')->whereHas('permission', fn ($p) => $p->where('name', 'like', 'crm_%')));
            });
        };

        $hasCrmUsers = User::query()->where($crmPermissionFilter)->exists();

        $candidates = User::query()
            ->whereNull('deactivated_at')
            ->when($hasCrmUsers, $crmPermissionFilter)
            ->when(! empty($unavailableUserIds), fn ($q) => $q->whereNotIn('id', $unavailableUserIds))
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        $capacities = CrmUserCapacity::query()
            ->whereIn('user_id', $candidates->pluck('id'))
            ->pluck('max_active_leads', 'user_id');

        $fallbackCap = $this->maxActiveLeads();

        return $candidates->filter(function (User $user) use ($capacities, $fallbackCap) {
            $userCap = $capacities[$user->id] ?? $fallbackCap;
            if ($userCap === null) {
                $userCap = $fallbackCap;
            }

            $activeCount = Lead::query()
                ->whereIn('status', ['new', 'contacted', 'qualified'])
                ->where(function ($q) use ($user) {
                    $q->whereRaw('COALESCE(assigned_to_id, owner_id) = ?', [$user->id]);
                })
                ->count();

            return $activeCount < $userCap;
        })->values();
    }

    /**
     * Assign lead using the given strategy if not already assigned.
     */
    public function assignLead(Lead $lead, ?User $actor = null, string $strategy = 'round_robin', ?string $reason = null, bool $replaceExisting = false): ?User
    {
        if ($lead->assigned_to_id !== null && ! $replaceExisting) {
            return User::find($lead->assigned_to_id);
        }

        $eligibleUsers = $this->getEligibleUsers();
        if ($eligibleUsers->isEmpty()) {
            return null;
        }

        $selectedUser = null;
        if ($strategy === 'load_balanced') {
            $selectedUser = $eligibleUsers->sortBy(function (User $user) {
                return Lead::query()
                    ->whereIn('status', ['new', 'contacted', 'qualified'])
                    ->where(function ($q) use ($user) {
                        $q->whereRaw('COALESCE(assigned_to_id, owner_id) = ?', [$user->id]);
                    })
                    ->count();
            })->first();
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

        return DB::transaction(function () use ($lead, $selectedUser, $actor, $strategy, $reason, $replaceExisting) {
            $prevOwner = $lead->owner_id;
            $prevAssignedTo = $lead->assigned_to_id;

            $lead->assigned_to_id = $selectedUser->id;
            if ($replaceExisting || $lead->owner_id === null) {
                $lead->owner_id = $selectedUser->id;
            }
            $lead->save();

            LeadAssignmentHistory::query()->create([
                'lead_id' => $lead->id,
                'previous_owner_id' => $prevOwner,
                'new_owner_id' => $lead->owner_id,
                'previous_assigned_to_id' => $prevAssignedTo,
                'new_assigned_to_id' => $selectedUser->id,
                'assigned_by_user_id' => $actor?->id,
                'assignment_strategy' => $strategy,
                'reason' => $reason,
                'assigned_at' => now(),
            ]);

            $audit = $this->audit ?? app(CrmAuditService::class);
            $audit->record($lead, 'assigned', $actor ?? $selectedUser, [
                'strategy' => $strategy,
                'assigned_to_id' => $selectedUser->id,
                'reason' => $reason,
            ]);

            return $selectedUser;
        });
    }

    /**
     * Reassign a lead to a new owner / assignee, updating history and audit atomically.
     */
    public function reassignLead(Lead $lead, ?int $newOwnerId, ?int $newAssignedToId, User $actor, string $strategy = 'manual', ?string $reason = null): Lead
    {
        return DB::transaction(function () use ($lead, $newOwnerId, $newAssignedToId, $actor, $strategy, $reason) {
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
            }

            return $lockedLead->fresh();
        });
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
