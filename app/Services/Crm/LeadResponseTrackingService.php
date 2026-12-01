<?php

namespace App\Services\Crm;

use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\LeadStatus;
use App\Enums\ResponseChannel;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\Lookup;
use App\Models\User;
use App\Services\Settings\SettingsService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Records human outbound interactions on a Lead.
 *
 * First response (at, channel, performer) is written exactly once through an atomic
 * conditional UPDATE guarded by WHERE first_response_at IS NULL, so concurrent requests
 * cannot double-write it without needing a check-then-insert. Last contact moves forward
 * on every qualifying interaction.
 */
class LeadResponseTrackingService
{
    public static function firstResponseTargetMinutes(): int
    {
        if (app()->bound(SettingsService::class)) {
            try {
                return (int) app(SettingsService::class)->get('crm.lead_first_response_target_minutes');
            } catch (Throwable) {
                // Fall back
            }
        }

        return (int) config('crm.sla.first_response_target_minutes', 60);
    }

    public static function staleLeadThresholdDays(): int
    {
        if (app()->bound(SettingsService::class)) {
            try {
                return (int) app(SettingsService::class)->get('crm.stale_lead_threshold_days');
            } catch (Throwable) {
                // Fall back
            }
        }

        return (int) config('crm.sla.stale_lead_threshold_days', 14);
    }

    public function isActiveForSla(Lead $lead): bool
    {
        if ($lead->isConverted()) {
            return false;
        }

        $statusKey = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;

        return in_array($statusKey, Lead::activeStatuses(), true);
    }

    public function isFirstResponseBreached(Lead $lead, ?CarbonInterface $now = null): bool
    {
        $target = self::firstResponseTargetMinutes();
        $now ??= now();

        if ($lead->first_response_at !== null) {
            if ($lead->created_at === null) {
                return false;
            }

            $diffMinutes = (int) $lead->created_at->diffInMinutes($lead->first_response_at, false);

            return $diffMinutes > $target;
        }

        if (! $this->isActiveForSla($lead) || $lead->created_at === null) {
            return false;
        }

        return (int) $lead->created_at->diffInMinutes($now, false) > $target;
    }

    public function daysSinceLastContact(Lead $lead, ?CarbonInterface $now = null): int
    {
        $now ??= now();
        $reference = $lead->last_contacted_at ?? $lead->first_response_at ?? $lead->created_at;

        if ($reference === null) {
            return 0;
        }

        return max(0, (int) $reference->diffInDays($now, false));
    }

    public function isStale(Lead $lead, ?CarbonInterface $now = null): bool
    {
        if (! $this->isActiveForSla($lead)) {
            return false;
        }

        return $this->daysSinceLastContact($lead, $now) >= self::staleLeadThresholdDays();
    }

    /**
     * @return array{
     *     first_response_target_minutes: int,
     *     first_response_due_at: ?string,
     *     first_response_breached: bool,
     *     first_response_status: string,
     *     stale_threshold_days: int,
     *     is_stale: bool,
     *     days_since_contact: int,
     * }
     */
    public function slaSummary(Lead $lead, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $targetMinutes = self::firstResponseTargetMinutes();
        $staleDays = self::staleLeadThresholdDays();
        $breached = $this->isFirstResponseBreached($lead, $now);
        $active = $this->isActiveForSla($lead);

        $firstResponseStatus = match (true) {
            $breached => 'breached',
            $lead->first_response_at !== null => 'met',
            $active => 'pending',
            default => 'not_applicable',
        };

        return [
            'first_response_target_minutes' => $targetMinutes,
            'first_response_due_at' => $lead->created_at?->copy()->addMinutes($targetMinutes)->toIso8601String(),
            'first_response_breached' => $breached,
            'first_response_status' => $firstResponseStatus,
            'stale_threshold_days' => $staleDays,
            'is_stale' => $this->isStale($lead, $now),
            'days_since_contact' => $this->daysSinceLastContact($lead, $now),
        ];
    }

    /**
     * Qualifying events, defined explicitly:
     * 1. a call/meeting activity related to the Lead is created by a human actor, or
     * 2. such an activity is later marked completed (covers deferred or legacy logging).
     *
     * In addition to hardcoded enums, respects database lookup behavioral flag `counts_as_lead_response`.
     */
    public function recordFromActivity(Activity $activity, User $actor): void
    {
        if ($activity->related_type !== CrmEntityType::Lead) {
            return;
        }

        $typeKey = $activity->type instanceof ActivityType ? $activity->type->value : (string) $activity->type;
        $channel = null;

        if (Schema::hasTable('lookups')) {
            $lookup = Lookup::query()
                ->where('type', 'activity_types')
                ->where('code', $typeKey)
                ->first();

            if ($lookup !== null) {
                if ($lookup->counts_as_lead_response) {
                    $channel = $lookup->code;
                }
            }
        }

        if ($channel === null && $activity->type instanceof ActivityType) {
            $channelEnum = ResponseChannel::forActivityType($activity->type);
            $channel = $channelEnum?->value;
        }

        if ($channel === null) {
            return;
        }

        $respondedAt = now();

        $lockedLead = DB::transaction(function () use ($activity, $channel, $actor, $respondedAt) {
            $lead = Lead::query()->lockForUpdate()->find($activity->related_id);
            if (! $lead) {
                return null;
            }

            $lead->last_contacted_at = $respondedAt;
            $lead->last_contacted_channel = $channel;
            $lead->stale_alerted_at = null;

            if ($lead->first_response_at === null) {
                $lead->first_response_at = $respondedAt;
                $lead->first_response_channel = $channel;
                $lead->first_response_by = $actor->getKey();

                if ($lead->first_contacted_at === null) {
                    $lead->first_contacted_at = $respondedAt;
                }

                $lead->first_response_time_minutes = max(0, (int) $lead->created_at?->diffInMinutes($respondedAt));
            }

            $lead->save();

            return $lead;
        });

        if ($lockedLead !== null) {
            app(LeadScoringService::class)->calculateScore($lockedLead->fresh());
        }
    }
}
