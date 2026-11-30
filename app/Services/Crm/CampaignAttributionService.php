<?php

namespace App\Services\Crm;

use App\Models\Campaign;
use App\Models\CampaignAttributionTouch;
use App\Models\CampaignLead;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampaignAttributionService
{
    public function __construct(
        private readonly CrmAuditService $audit,
    ) {}

    /**
     * Record a campaign touch for a lead.
     * Enforces the invariant: first_touch_campaign_id is set once and NEVER overwritten.
     *
     * @param  array<string, mixed>  $meta
     */
    public function recordTouch(Lead $lead, Campaign $campaign, array $meta = [], ?User $actor = null): CampaignAttributionTouch
    {
        return DB::transaction(function () use ($lead, $campaign, $meta, $actor): CampaignAttributionTouch {
            $lockedLead = Lead::query()->lockForUpdate()->findOrFail($lead->getKey());

            $isFirstTouch = false;
            if ($lockedLead->first_touch_campaign_id === null) {
                $lockedLead->first_touch_campaign_id = $campaign->id;
                $isFirstTouch = true;
            }

            // Always update last touch campaign
            $lockedLead->last_touch_campaign_id = $campaign->id;
            $lockedLead->save();

            // Determine touch role
            $touchRole = $meta['touch_role'] ?? ($isFirstTouch ? 'first_touch' : 'last_touch');

            // Upsert campaign_leads
            CampaignLead::query()->updateOrCreate(
                [
                    'campaign_id' => $campaign->id,
                    'lead_id' => $lockedLead->id,
                ],
                [
                    'contact_id' => $lockedLead->contact_id,
                    'customer_id' => $lockedLead->customer_id,
                    'touch_type' => $meta['touch_type'] ?? ($isFirstTouch ? 'first_touch' : 'last_touch'),
                    'member_status' => $meta['member_status'] ?? 'responded',
                    'responded_at' => $meta['responded_at'] ?? now(),
                    'created_by_user_id' => $actor?->id,
                ]
            );

            // Append attribution touch history (append-only)
            $touch = CampaignAttributionTouch::query()->create([
                'campaign_id' => $campaign->id,
                'lead_id' => $lockedLead->id,
                'opportunity_id' => $meta['opportunity_id'] ?? null,
                'customer_id' => $lockedLead->customer_id ?? $meta['customer_id'] ?? null,
                'touch_role' => $touchRole,
                'touch_channel' => $meta['touch_channel'] ?? $campaign->channel,
                'utm_source' => $meta['utm_source'] ?? null,
                'utm_medium' => $meta['utm_medium'] ?? null,
                'utm_campaign' => $meta['utm_campaign'] ?? $campaign->code,
                'utm_content' => $meta['utm_content'] ?? null,
                'touched_at' => $meta['touched_at'] ?? now(),
                'created_by_user_id' => $actor?->id,
            ]);

            $this->audit->record($lockedLead, 'campaign_touch', $actor, [
                'campaign_id' => $campaign->id,
                'campaign_number' => $campaign->number,
                'touch_role' => $touchRole,
                'is_first_touch' => $isFirstTouch,
            ]);

            return $touch;
        });
    }

    /**
     * Propagate campaign attribution upon lead conversion.
     */
    public function propagateOnConversion(Lead $lead, ?Customer $customer, ?Opportunity $opportunity, ?User $actor = null): void
    {
        $conversionCampaignId = $lead->last_touch_campaign_id ?? $lead->first_touch_campaign_id;

        if ($conversionCampaignId === null) {
            return;
        }

        $lead->conversion_campaign_id = $conversionCampaignId;
        $lead->save();

        if ($opportunity && $opportunity->campaign_id === null) {
            $opportunity->campaign_id = $conversionCampaignId;
            $opportunity->save();
        }

        CampaignLead::query()
            ->where('campaign_id', $conversionCampaignId)
            ->where('lead_id', $lead->id)
            ->update([
                'member_status' => 'converted',
                'customer_id' => $customer?->id ?? $lead->customer_id,
                'contact_id' => $lead->contact_id,
            ]);

        CampaignAttributionTouch::query()->create([
            'campaign_id' => $conversionCampaignId,
            'lead_id' => $lead->id,
            'opportunity_id' => $opportunity?->id,
            'customer_id' => $customer?->id ?? $lead->customer_id,
            'touch_role' => 'conversion',
            'touch_channel' => null,
            'touched_at' => now(),
            'created_by_user_id' => $actor?->id,
        ]);

        $this->audit->record($lead, 'campaign_conversion_attributed', $actor, [
            'conversion_campaign_id' => $conversionCampaignId,
            'opportunity_id' => $opportunity?->id,
            'customer_id' => $customer?->id ?? $lead->customer_id,
        ]);
    }

    /**
     * Review marketing to sales handoff (MQL, SQL Accepted, SQL Rejected).
     */
    public function reviewSalesHandoff(Lead $lead, string $decision, ?string $reason, User $actor, ?Campaign $campaign = null): Lead
    {
        $allowed = ['mql', 'sql_accepted', 'sql_rejected'];

        if (! in_array($decision, $allowed, true)) {
            throw ValidationException::withMessages([
                'decision' => 'Invalid sales handoff decision. Must be mql, sql_accepted, or sql_rejected.',
            ]);
        }

        if ($decision === 'sql_rejected' && blank($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required when rejecting a sales-qualified handoff.',
            ]);
        }

        if ($campaign !== null && ! CampaignLead::query()->where('campaign_id', $campaign->id)->where('lead_id', $lead->id)->exists()) {
            throw ValidationException::withMessages([
                'lead_id' => 'The selected lead is not attached to this campaign.',
            ]);
        }

        $updatedLead = DB::transaction(function () use ($lead, $decision, $reason, $actor, $campaign): Lead {
            $lockedLead = Lead::query()->lockForUpdate()->findOrFail($lead->getKey());

            $lockedLead->handoff_status = $decision;
            $lockedLead->handoff_reason = $reason;
            $lockedLead->save();

            $memberQuery = CampaignLead::query()
                ->where('lead_id', $lockedLead->id)
                ->where('member_status', '!=', 'converted');

            if ($campaign !== null) {
                $memberQuery->where('campaign_id', $campaign->id);
            }

            $memberQuery->update([
                'member_status' => $decision,
                'sales_handoff_reason' => $reason,
                'handoff_reviewed_by_user_id' => $actor->id,
                'handoff_reviewed_at' => now(),
            ]);

            $this->audit->record($lockedLead, 'sales_handoff_reviewed', $actor, [
                'campaign_id' => $campaign?->id,
                'decision' => $decision,
                'reason' => $reason,
            ]);

            return $lockedLead;
        });

        $recipientIds = array_values(array_unique(array_filter([
            $updatedLead->owner_id ? (int) $updatedLead->owner_id : null,
            $updatedLead->assigned_to_id ? (int) $updatedLead->assigned_to_id : null,
            $campaign?->owner_id ? (int) $campaign->owner_id : null,
        ], fn ($id) => $id !== null && $id !== (int) $actor->id)));

        if ($recipientIds !== []) {
            $recipients = User::query()->whereIn('id', $recipientIds)->get();
            if ($recipients->isNotEmpty()) {
                $label = strtoupper(str_replace('_', ' ', $decision));
                $leadName = $updatedLead->fullName();
                $reasonSuffix = filled($reason) ? " Reason: {$reason}" : '';
                app(NotificationDispatcher::class)->send(
                    eventKey: 'crm.campaign.handoff_reviewed',
                    recipients: $recipients,
                    title: "Sales handoff {$label}: {$leadName} ({$updatedLead->number})",
                    body: "{$actor->name} marked {$updatedLead->number} ({$leadName}) as {$label}.{$reasonSuffix}",
                    url: $campaign ? "/crm/campaigns/{$campaign->id}/leads" : "/crm/leads/{$updatedLead->id}",
                    meta: ['lead_id' => $updatedLead->id, 'campaign_id' => $campaign?->id, 'decision' => $decision],
                    subjectType: Lead::class,
                    subjectId: $updatedLead->id,
                );
            }
        }

        return $updatedLead;
    }

    /**
     * Calculate comprehensive campaign funnel metrics.
     *
     * @return array<string, mixed>
     */
    public function getFunnelMetrics(Campaign $campaign): array
    {
        $spend = (float) $campaign->actual_spend;
        $budget = (float) $campaign->planned_budget;

        $firstTouchCount = Lead::query()->where('first_touch_campaign_id', $campaign->id)->count();
        $lastTouchCount = Lead::query()->where('last_touch_campaign_id', $campaign->id)->count();
        $totalLeads = CampaignLead::query()->where('campaign_id', $campaign->id)->count();

        $mqlCount = CampaignLead::query()->where('campaign_id', $campaign->id)->where('member_status', 'mql')->count();
        $sqlAcceptedCount = CampaignLead::query()->where('campaign_id', $campaign->id)->where('member_status', 'sql_accepted')->count();
        $sqlRejectedCount = CampaignLead::query()->where('campaign_id', $campaign->id)->where('member_status', 'sql_rejected')->count();
        $convertedCount = CampaignLead::query()->where('campaign_id', $campaign->id)->where('member_status', 'converted')->count();

        $opportunitiesCount = Opportunity::query()->where('campaign_id', $campaign->id)->count();
        $winsCount = Opportunity::query()->where('campaign_id', $campaign->id)->whereNotNull('won_at')->count();

        /** @var array<string, float> $revenueByCurrency */
        $revenueByCurrency = Opportunity::query()
            ->where('campaign_id', $campaign->id)
            ->whereNotNull('won_at')
            ->selectRaw('currency, sum(estimated_amount) as total')
            ->groupBy('currency')
            ->pluck('total', 'currency')
            ->map(fn ($val) => (float) $val)
            ->all();

        $cpl = ($totalLeads > 0 && $spend > 0)
            ? round($spend / $totalLeads, 2)
            : null;

        $qualifiedLeads = $mqlCount + $sqlAcceptedCount + $convertedCount;
        $cpql = ($qualifiedLeads > 0 && $spend > 0)
            ? round($spend / $qualifiedLeads, 2)
            : null;

        return [
            'budget' => $budget,
            'spend' => $spend,
            'budget_variance' => $budget - $spend,
            'first_touch_leads' => $firstTouchCount,
            'last_touch_leads' => $lastTouchCount,
            'total_leads' => $totalLeads,
            'mql_count' => $mqlCount,
            'sql_accepted_count' => $sqlAcceptedCount,
            'sql_rejected_count' => $sqlRejectedCount,
            'converted_count' => $convertedCount,
            'qualified_leads' => $qualifiedLeads,
            'opportunities_count' => $opportunitiesCount,
            'wins_count' => $winsCount,
            'won_revenue_by_currency' => $revenueByCurrency,
            'cpl' => $cpl,
            'cpql' => $cpql,
        ];
    }
}
