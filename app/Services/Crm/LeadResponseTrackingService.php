<?php

namespace App\Services\Crm;

use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\ResponseChannel;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\Lookup;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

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

        $now = now();

        Lead::query()
            ->whereKey($activity->related_id)
            ->update([
                'last_contacted_at' => $now,
                'last_contacted_channel' => $channel,
            ]);

        Lead::query()
            ->whereKey($activity->related_id)
            ->whereNull('first_response_at')
            ->update([
                'first_response_at' => $now,
                'first_response_channel' => $channel,
                'first_response_by' => $actor->getKey(),
            ]);
    }
}
