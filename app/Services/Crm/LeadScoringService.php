<?php

namespace App\Services\Crm;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Services\Settings\SettingsService;
use Carbon\Carbon;
use Throwable;

class LeadScoringService
{
    /**
     * Calculate and persist the lead's qualification progress, numerical score, and score badge.
     *
     * @return array{numerical_score: int, score_badge: string, qualification_progress: int, score_source: string}
     */
    public function calculateScore(Lead $lead): array
    {
        $progress = $this->calculateQualificationProgress($lead);
        $numericalScore = $this->calculateNumericalScore($lead);

        $hotThreshold = $this->hotThreshold();
        $warmThreshold = $this->warmThreshold();

        if ($lead->score_source !== 'manual') {
            if ($numericalScore >= $hotThreshold) {
                $lead->score_badge = 'hot';
            } elseif ($numericalScore >= $warmThreshold) {
                $lead->score_badge = 'warm';
            } else {
                $lead->score_badge = 'cold';
            }
        }

        $lead->numerical_score = $numericalScore;
        $lead->qualification_progress = $progress;
        $lead->save();

        return [
            'numerical_score' => $lead->numerical_score,
            'score_badge' => $lead->score_badge,
            'qualification_progress' => $lead->qualification_progress,
            'score_source' => $lead->score_source,
        ];
    }

    /**
     * Manually pin a badge to the lead, preventing auto recalculation from overwriting it.
     */
    public function pinBadge(Lead $lead, string $badge): Lead
    {
        $lead->score_badge = $badge;
        $lead->score_source = 'manual';
        $lead->save();

        return $lead;
    }

    /**
     * Unpin a manual badge, returning the lead to automatic badge computation.
     */
    public function unpinBadge(Lead $lead): Lead
    {
        $lead->score_source = 'auto';
        $lead->save();

        $this->calculateScore($lead);

        return $lead->fresh();
    }

    private function calculateQualificationProgress(Lead $lead): int
    {
        $signals = 0;
        $totalSignals = 6;

        // 1. Email or phone
        if (! empty($lead->email) || ! empty($lead->phone)) {
            $signals++;
        }

        // 2. Lead source
        if (! empty($lead->source_id)) {
            $signals++;
        }

        // 3. Budget amount / range / estimate
        $budget = max(
            (float) ($lead->budget_max ?? 0),
            (float) ($lead->budget_amount ?? 0),
            (float) ($lead->budget_min ?? 0),
            (float) ($lead->estimated_value ?? 0)
        );
        if ($budget > 0) {
            $signals++;
        }

        // 4. Expected close date
        if (! empty($lead->expected_close_date)) {
            $signals++;
        }

        // 5. Requirements
        if (! empty($lead->requirements)) {
            $signals++;
        }

        // 6. Qualification notes
        if (! empty($lead->qualification_notes)) {
            $signals++;
        }

        return (int) round(($signals / $totalSignals) * 100);
    }

    private function calculateNumericalScore(Lead $lead): int
    {
        // 1. Budget points (up to 30)
        $budget = max(
            (float) ($lead->budget_max ?? 0),
            (float) ($lead->budget_amount ?? 0),
            (float) ($lead->budget_min ?? 0),
            (float) ($lead->estimated_value ?? 0)
        );
        $budgetPts = match (true) {
            $budget >= 1000000 => 30,
            $budget >= 500000 => 24,
            $budget >= 200000 => 20,
            $budget >= 50000 => 16,
            $budget > 0 => 10,
            default => 0,
        };

        // 2. Expected close date points (up to 20)
        $closePts = 0;
        if (! empty($lead->expected_close_date)) {
            $days = now()->diffInDays(Carbon::parse($lead->expected_close_date), false);
            $closePts = match (true) {
                $days >= 0 && $days <= 30 => 20,
                $days > 30 && $days <= 90 => 15,
                $days > 90 && $days <= 180 => 8,
                default => 5,
            };
        }

        // 3. Status readiness (up to 25)
        $status = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;
        $statusPts = match ($status) {
            'converted' => 25,
            'qualified' => 18,
            'contacted' => 10,
            'new' => 6,
            default => 0,
        };

        // 4. Contact & notes (up to 15)
        $hasEmail = ! empty($lead->email);
        $hasPhone = ! empty($lead->phone);
        $contactPts = ($hasEmail && $hasPhone) ? 10 : (($hasEmail || $hasPhone) ? 6 : 0);
        $notesPts = (! empty($lead->requirements) || ! empty($lead->qualification_notes)) ? 5 : 0;
        $contactNotesPts = $contactPts + $notesPts;

        // 5. Responsiveness (up to 10)
        $respPts = 0;
        if ($lead->first_response_time_minutes !== null && $lead->first_response_time_minutes <= 15) {
            $respPts = 10;
        } elseif ($lead->last_contacted_at !== null) {
            $respPts = 5;
        }

        // Base 15 points + earned points, clamped between 15 and 100
        $total = 15 + $budgetPts + $closePts + $statusPts + $contactNotesPts + $respPts;

        return min(100, max(15, $total));
    }

    private function hotThreshold(): int
    {
        if (config('crm.scoring.score_hot_threshold') !== null) {
            return (int) config('crm.scoring.score_hot_threshold');
        }

        if (app()->bound(SettingsService::class)) {
            try {
                return (int) app(SettingsService::class)->get('crm.score_hot_threshold');
            } catch (Throwable) {
            }
        }

        return 70;
    }

    private function warmThreshold(): int
    {
        if (config('crm.scoring.score_warm_threshold') !== null) {
            return (int) config('crm.scoring.score_warm_threshold');
        }

        if (app()->bound(SettingsService::class)) {
            try {
                return (int) app(SettingsService::class)->get('crm.score_warm_threshold');
            } catch (Throwable) {
            }
        }

        return 40;
    }
}
