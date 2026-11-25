<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Notifications\CrmLeadSlaAlert;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Scans active CRM leads for first-response SLA breaches and stale inactivity,
 * claiming each alert atomically so concurrent/repeated runs never double-notify.
 */
class LeadSlaMonitorService
{
    public function __construct(
        private readonly LeadResponseTrackingService $responseTracking,
    ) {}

    /**
     * @return array{breached_alerted: int, stale_alerted: int}
     */
    public function run(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $result = ['breached_alerted' => 0, 'stale_alerted' => 0];

        $targetMinutes = LeadResponseTrackingService::firstResponseTargetMinutes();
        $staleDays = LeadResponseTrackingService::staleLeadThresholdDays();

        $breachCutoff = $now->copy()->subMinutes($targetMinutes);
        $this->activeLeads()
            ->whereNull('first_response_at')
            ->whereNull('first_response_sla_alerted_at')
            ->where('created_at', '<=', $breachCutoff)
            ->with(['assignedTo', 'owner'])
            ->chunkById(100, function (Collection $chunk) use ($now, $targetMinutes, &$result): void {
                foreach ($chunk as $lead) {
                    $recipients = $this->resolveRecipients($lead);
                    if ($recipients === []) {
                        continue;
                    }

                    $claimed = Lead::query()
                        ->whereKey($lead->id)
                        ->whereNull('first_response_sla_alerted_at')
                        ->update(['first_response_sla_alerted_at' => $now]);

                    if ($claimed === 0) {
                        continue;
                    }

                    $elapsedMinutes = max($targetMinutes, (int) $lead->created_at?->diffInMinutes($now, false));
                    $notification = new CrmLeadSlaAlert(
                        $lead,
                        CrmLeadSlaAlert::TYPE_FIRST_RESPONSE_BREACHED,
                        $targetMinutes,
                        $elapsedMinutes,
                    );

                    foreach ($recipients as $recipient) {
                        $recipient->notify($notification);
                    }

                    $result['breached_alerted']++;
                }
            });

        $staleCutoff = $now->copy()->subDays($staleDays);
        $this->activeLeads()
            ->whereNull('stale_alerted_at')
            ->whereRaw('COALESCE(last_contacted_at, first_response_at, created_at) <= ?', [$staleCutoff->toDateTimeString()])
            ->with(['assignedTo', 'owner'])
            ->chunkById(100, function (Collection $chunk) use ($now, $staleDays, &$result): void {
                foreach ($chunk as $lead) {
                    $recipients = $this->resolveRecipients($lead);
                    if ($recipients === []) {
                        continue;
                    }

                    $claimed = Lead::query()
                        ->whereKey($lead->id)
                        ->whereNull('stale_alerted_at')
                        ->update(['stale_alerted_at' => $now]);

                    if ($claimed === 0) {
                        continue;
                    }

                    $elapsedDays = max($staleDays, $this->responseTracking->daysSinceLastContact($lead, $now));
                    $notification = new CrmLeadSlaAlert(
                        $lead,
                        CrmLeadSlaAlert::TYPE_STALE,
                        $staleDays,
                        $elapsedDays,
                    );

                    foreach ($recipients as $recipient) {
                        $recipient->notify($notification);
                    }

                    $result['stale_alerted']++;
                }
            });

        return $result;
    }

    /**
     * @return Builder<Lead>
     */
    private function activeLeads(): Builder
    {
        return Lead::query()
            ->whereNull('converted_at')
            ->whereIn('status', Lead::activeStatuses());
    }

    /**
     * Notify active assignee and owner (deduplicated). If neither is available,
     * fall back to active CRM managers with crm_leads.manage permission.
     *
     * @return list<User>
     */
    private function resolveRecipients(Lead $lead): array
    {
        $candidates = [];

        foreach ([$lead->assignedTo, $lead->owner] as $user) {
            if ($user instanceof User && $user->deactivated_at === null) {
                $candidates[$user->id] = $user;
            }
        }

        if ($candidates !== []) {
            return array_values($candidates);
        }

        return User::query()
            ->activeWithAnyPermission(['crm_leads.manage'])
            ->get()
            ->all();
    }
}
