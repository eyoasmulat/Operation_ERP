<?php

namespace App\Services\Crm;

use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\User;
use App\Services\Settings\SettingsService;
use App\Services\StatusTransitions;
use Throwable;

class AutoQualificationService
{
    public function __construct(
        private readonly LeadScoringService $scoring,
        private readonly FollowUpService $followUp,
    ) {}

    /**
     * Promote a lead to qualified if signal criteria are met.
     *
     * @param  array<string, mixed>  $context
     */
    public function maybePromote(Lead $lead, string $signal, array $context = []): bool
    {
        $enabledSignals = $this->enabledSignals();
        if (! in_array($signal, $enabledSignals, true)) {
            return false;
        }

        // Only promote leads currently in a pre-qualified state or allowed by workflow
        $currentStatus = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;
        if (in_array($currentStatus, ['qualified', 'converted', 'unqualified'], true)) {
            return false;
        }
        if (! in_array($currentStatus, ['new', 'contacted'], true) && ! StatusTransitions::can('lead', $currentStatus, 'qualified')) {
            return false;
        }

        // Signal specific criteria checks
        if ($signal === 'qualification') {
            $minProgress = $this->minProgress();
            // Ensure score & progress are up-to-date
            $this->scoring->calculateScore($lead);
            if ($lead->qualification_progress < $minProgress) {
                return false;
            }
        } elseif ($signal === 'call_interested') {
            $outcome = strtolower((string) ($context['outcome'] ?? ''));
            if (! in_array($outcome, ['interested', 'positive'], true)) {
                return false;
            }
        }

        // Apply promotion
        $lead->status = LeadStatus::Qualified;
        $lead->save();

        // Recalculate score with updated status
        $this->scoring->calculateScore($lead);

        // Record automated qualification activity
        $actorId = $lead->owner_id ?? $lead->created_by_user_id ?? User::query()->whereNull('deactivated_at')->value('id');
        Activity::query()->create([
            'number' => 'ACT-AUTO-'.uniqid(),
            'type' => ActivityType::Call,
            'subject' => "Lead auto-qualified via {$signal} signal",
            'body' => json_encode([
                'automated' => true,
                'signal' => $signal,
                'context' => $context,
                'promoted_at' => now()->toIso8601String(),
            ]),
            'status' => 'completed',
            'outcome' => $context['outcome'] ?? 'positive',
            'completed_at' => now(),
            'related_type' => CrmEntityType::Lead,
            'related_id' => $lead->id,
            'owner_id' => $actorId,
            'assigned_to_id' => $actorId,
        ]);

        // Trigger follow-up automation
        $this->followUp->scheduleFor($lead, 'status_changed');

        return true;
    }

    /**
     * @return list<string>
     */
    private function enabledSignals(): array
    {
        if (config('crm.scoring.auto_qualify_signals') !== null) {
            return (array) config('crm.scoring.auto_qualify_signals');
        }

        if (app()->bound(SettingsService::class)) {
            try {
                $signals = app(SettingsService::class)->get('crm.auto_qualify_signals');
                if (is_array($signals)) {
                    return $signals;
                }
                if (is_string($signals) && ! empty($signals)) {
                    return array_map('trim', explode(',', $signals));
                }
            } catch (Throwable) {
            }
        }

        return ['qualification', 'call_interested'];
    }

    private function minProgress(): int
    {
        if (config('crm.scoring.auto_qualify_min_progress') !== null) {
            return (int) config('crm.scoring.auto_qualify_min_progress');
        }

        if (app()->bound(SettingsService::class)) {
            try {
                return (int) app(SettingsService::class)->get('crm.auto_qualify_min_progress');
            } catch (Throwable) {
            }
        }

        return 60;
    }
}
