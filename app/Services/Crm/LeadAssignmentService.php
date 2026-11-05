<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Services\Settings\SettingsService;
use Throwable;

class LeadAssignmentService
{
    /**
     * Assign the lead to an eligible agent if assignment is enabled and unassigned.
     */
    public function assignIfNeeded(Lead $lead): ?User
    {
        if ($lead->owner_id !== null || ! $this->isEnabled()) {
            return null;
        }

        $strategy = $this->strategy();
        $maxActiveLeads = $this->maxActiveLeads();

        // Active non-terminal leads count query per user
        $eligibleUsers = User::query()
            ->whereNull('deactivated_at')
            ->get()
            ->filter(function (User $user) use ($maxActiveLeads) {
                $activeCount = Lead::query()
                    ->where('owner_id', $user->id)
                    ->whereNotIn('status', ['converted', 'unqualified'])
                    ->count();

                return $activeCount < $maxActiveLeads;
            });

        if ($eligibleUsers->isEmpty()) {
            return null;
        }

        $selectedUser = null;

        if ($strategy === 'load_balanced') {
            // Pick user with fewest active leads
            $selectedUser = $eligibleUsers->sortBy(function (User $user) {
                return Lead::query()
                    ->where('owner_id', $user->id)
                    ->whereNotIn('status', ['converted', 'unqualified'])
                    ->count();
            })->first();
        } else {
            // Round robin: user whose most recent lead assignment is oldest (or null)
            $selectedUser = $eligibleUsers->sortBy(function (User $user) {
                $lastAssigned = Lead::query()
                    ->where('owner_id', $user->id)
                    ->max('created_at');

                return $lastAssigned ? strtotime((string) $lastAssigned) : 0;
            })->first();
        }

        if ($selectedUser) {
            $lead->owner_id = $selectedUser->id;
            $lead->save();
        }

        return $selectedUser;
    }

    private function isEnabled(): bool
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

    private function strategy(): string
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

    private function maxActiveLeads(): int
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
}
