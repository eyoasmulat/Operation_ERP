<?php

namespace App\Services\Crm;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\LeadScoreHistory;
use App\Models\User;
use App\Services\Settings\SettingsService;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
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
        $previousScore = $lead->numerical_score;
        $previousBadge = $lead->score_badge;

        $progress = $this->calculateQualificationProgress($lead);
        $details = $this->calculateNumericalScoreDetails($lead);
        $numericalScore = $details['total'];

        $hotThreshold = $this->hotThreshold();
        $warmThreshold = $this->warmThreshold();

        $badge = $lead->score_badge;
        if ($lead->score_source !== 'manual') {
            if ($numericalScore >= $hotThreshold) {
                $badge = 'hot';
            } elseif ($numericalScore >= $warmThreshold) {
                $badge = 'warm';
            } else {
                $badge = 'cold';
            }
        }

        $scoreChanged = ($previousScore === null || $previousScore !== $numericalScore || $previousBadge === null || $previousBadge !== $badge);

        $lead->score_badge = $badge;
        $lead->numerical_score = $numericalScore;
        $lead->qualification_progress = $progress;
        $lead->save();

        if ($scoreChanged) {
            LeadScoreHistory::query()->create([
                'lead_id' => $lead->id,
                'numerical_score' => $numericalScore,
                'score_badge' => $lead->score_badge,
                'score_source' => $lead->score_source === 'manual' ? 'manual' : 'calculated',
                'breakdown_json' => $details['breakdown'],
                'override_reason' => $lead->score_source === 'manual' ? $lead->score_override_reason : null,
                'changed_by_user_id' => auth()->id(),
            ]);
        }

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
    public function pinBadge(Lead $lead, string $badge, ?string $reason = null, ?User $actor = null): Lead
    {
        $cleanReason = trim((string) $reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required when manually overriding a lead score badge.',
            ]);
        }

        $lead->score_badge = $badge;
        $lead->score_source = 'manual';
        $lead->score_override_reason = $cleanReason;
        $lead->save();

        LeadScoreHistory::query()->create([
            'lead_id' => $lead->id,
            'numerical_score' => (int) ($lead->numerical_score ?? 0),
            'score_badge' => $badge,
            'score_source' => 'manual',
            'breakdown_json' => null,
            'override_reason' => $cleanReason,
            'changed_by_user_id' => $actor?->id ?? auth()->id(),
        ]);

        return $lead;
    }

    /**
     * Unpin a manual badge, returning the lead to automatic badge computation.
     */
    public function unpinBadge(Lead $lead): Lead
    {
        $lead->score_source = 'auto';
        $lead->score_override_reason = null;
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

    public function calculateNumericalScore(Lead $lead): int
    {
        return $this->calculateNumericalScoreDetails($lead)['total'];
    }

    /**
     * @return array{total: int, breakdown: array<string, mixed>}
     */
    public function calculateNumericalScoreDetails(Lead $lead): array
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
        $total = min(100, max(15, 15 + $budgetPts + $closePts + $statusPts + $contactNotesPts + $respPts));

        return [
            'total' => $total,
            'breakdown' => [
                'demographic' => [
                    'contact_points' => $contactPts,
                    'notes_points' => $notesPts,
                    'has_email' => $hasEmail,
                    'has_phone' => $hasPhone,
                ],
                'bant' => [
                    'budget_points' => $budgetPts,
                    'timeline_points' => $closePts,
                    'status_points' => $statusPts,
                ],
                'engagement' => [
                    'qualification_progress' => $this->calculateQualificationProgress($lead),
                    'last_contacted_at' => $lead->last_contacted_at?->toIso8601String(),
                ],
                'response' => [
                    'first_response_time_minutes' => $lead->first_response_time_minutes,
                    'response_points' => $respPts,
                ],
            ],
        ];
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
