<?php

namespace App\Services\Crm;

use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\ResponseChannel;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\Lookup;
use App\Models\User;
use App\Services\Settings\SettingsService;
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

    public function isFirstResponseBreached(Lead $lead): bool
    {
        $target = self::firstResponseTargetMinutes();

        if ($lead->first_response_at !== null) {
            $diffMinutes = (int) $lead->created_at->diffInMinutes($lead->first_response_at);

            return $diffMinutes > $target;
        }

        return (int) now()->diffInMinutes($lead->created_at) > $target;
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
