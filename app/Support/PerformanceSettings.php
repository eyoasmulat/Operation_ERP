<?php

namespace App\Support;

use App\Services\Settings\SettingsService;
use Throwable;

class PerformanceSettings
{
    public static function get(string $key, mixed $fallback): mixed
    {
        if (app()->bound(SettingsService::class)) {
            try {
                return app(SettingsService::class)->get($key);
            } catch (Throwable) {
                return $fallback;
            }
        }

        return $fallback;
    }

    /**
     * @return array<int, string>
     */
    public static function ratingLabels(): array
    {
        $default = (array) config('performance.rating_labels', [
            1 => 'Needs improvement',
            2 => 'Below expectations',
            3 => 'Meets expectations',
            4 => 'Exceeds expectations',
            5 => 'Outstanding',
        ]);

        $labels = [];
        for ($i = 1; $i <= 5; $i++) {
            $labels[$i] = (string) self::get("performance.rating_label_{$i}", $default[$i] ?? "Rating {$i}");
        }

        return $labels;
    }

    /**
     * @return array<string, string>
     */
    public static function considerationFactors(): array
    {
        $default = (array) config('performance.consideration_factors', [
            'agreed_targets' => 'Agreed targets: progress against the objectives that were agreed',
            'complexity' => 'Work complexity: how difficult or large the work was',
            'quality' => 'Quality: standard of the output, rework and review outcomes',
            'scope_changes' => 'Approved scope changes: changes that moved the goalposts (write "none" if there were none)',
            'context' => 'Relevant context: absences, dependencies, support given, circumstances',
        ]);

        $factors = [];
        foreach ($default as $key => $fallbackLabel) {
            $factors[$key] = (string) self::get("performance.factor_{$key}", $fallbackLabel);
        }

        return $factors;
    }

    public static function minConsiderationChars(): int
    {
        return (int) self::get('performance.min_consideration_chars', config('performance.min_consideration_chars', 20));
    }

    public static function goalWeightLimit(): int
    {
        return (int) self::get('performance.goal_weight_limit', config('performance.goal_weight_limit', 100));
    }

    public static function minDistributionGroup(): int
    {
        return (int) self::get('performance.min_distribution_group', config('performance.min_distribution_group', 3));
    }

    public static function anonymousPeerFeedback(): bool
    {
        return (bool) self::get('performance.anonymous_peer_feedback', config('performance.anonymous_peer_feedback', true));
    }

    /**
     * @return list<string>
     */
    public static function evidenceSources(): array
    {
        $sources = self::get('performance.evidence_sources', config('performance.evidence_sources', ['task', 'project_deliverable', 'weekly_commitment', 'ticket', 'training_record']));

        return array_values(array_map('strval', (array) $sources));
    }
}
