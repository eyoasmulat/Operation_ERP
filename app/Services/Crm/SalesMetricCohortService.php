<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class SalesMetricCohortService
{
    /**
     * Aggregates lead response time cohorts (<1h, 1–4h, 4–24h, >24h) for the given date range.
     *
     * @return array{
     *     total_leads: int,
     *     responded_leads: int,
     *     unresponded_leads: int,
     *     response_rate: float,
     *     avg_response_minutes: float|null,
     *     median_response_minutes: float|null,
     *     sla_under_1h_rate: float,
     *     sla_under_24h_rate: float,
     *     windows: list<array{
     *         key: string,
     *         label: string,
     *         count: int,
     *         percent_of_responded: float,
     *         percent_of_total: float,
     *         badge_tone: string,
     *     }>,
     * }
     */
    public function getResponseTimeCohorts(CarbonInterface $from, CarbonInterface $to, ?User $user = null, ?User $targetUser = null): array
    {
        $leadsQuery = Lead::query();
        if ($user !== null) {
            $leadsQuery->accessibleBy($user, 'crm_leads.view');
        }

        if ($targetUser !== null) {
            $leadsQuery->where(function ($q) use ($targetUser) {
                $q->where('first_response_by', $targetUser->id)
                    ->orWhere(function ($sub) use ($targetUser) {
                        $sub->whereNull('first_response_by')
                            ->whereRaw('COALESCE(assigned_to_id, owner_id) = ?', [$targetUser->id]);
                    });
            });
        }

        $leads = $leadsQuery
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('created_at', [$from, $to])
                    ->orWhereBetween('first_response_at', [$from, $to]);
            })
            ->get(['id', 'created_at', 'first_response_at', 'first_response_time_minutes', 'status']);

        $totalLeads = $leads->count();
        $responded = $leads->filter(fn (Lead $l) => $l->first_response_time_minutes !== null || $l->first_response_at !== null);
        $respondedCount = $responded->count();
        $unrespondedCount = max(0, $totalLeads - $respondedCount);
        $responseRate = $totalLeads > 0 ? round(($respondedCount / $totalLeads) * 100, 1) : 0.0;

        $responseMinutesList = $responded->map(function (Lead $lead): float {
            if ($lead->first_response_time_minutes !== null) {
                return (float) $lead->first_response_time_minutes;
            }

            if ($lead->created_at && $lead->first_response_at) {
                return (float) max(0, $lead->created_at->diffInMinutes($lead->first_response_at));
            }

            return 0.0;
        })->values()->all();

        $avgMinutes = count($responseMinutesList) > 0
            ? round(array_sum($responseMinutesList) / count($responseMinutesList), 1)
            : null;

        $medianMinutes = $this->calculateMedian($responseMinutesList);

        $under1h = 0;
        $between1h4h = 0;
        $between4h24h = 0;
        $over24h = 0;

        foreach ($responseMinutesList as $mins) {
            if ($mins <= 60) {
                $under1h++;
            } elseif ($mins <= 240) {
                $between1h4h++;
            } elseif ($mins <= 1440) {
                $between4h24h++;
            } else {
                $over24h++;
            }
        }

        $calcPctResponded = fn (int $count) => $respondedCount > 0 ? round(($count / $respondedCount) * 100, 1) : 0.0;
        $calcPctTotal = fn (int $count) => $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0.0;

        $slaUnder1hRate = $calcPctResponded($under1h);
        $slaUnder24hRate = $calcPctResponded($under1h + $between1h4h + $between4h24h);

        $windows = [
            [
                'key' => 'under_1h',
                'label' => '< 1 hour',
                'count' => $under1h,
                'percent_of_responded' => $calcPctResponded($under1h),
                'percent_of_total' => $calcPctTotal($under1h),
                'badge_tone' => 'emerald',
            ],
            [
                'key' => '1h_to_4h',
                'label' => '1 – 4 hours',
                'count' => $between1h4h,
                'percent_of_responded' => $calcPctResponded($between1h4h),
                'percent_of_total' => $calcPctTotal($between1h4h),
                'badge_tone' => 'blue',
            ],
            [
                'key' => '4h_to_24h',
                'label' => '4 – 24 hours',
                'count' => $between4h24h,
                'percent_of_responded' => $calcPctResponded($between4h24h),
                'percent_of_total' => $calcPctTotal($between4h24h),
                'badge_tone' => 'amber',
            ],
            [
                'key' => 'over_24h',
                'label' => '> 24 hours',
                'count' => $over24h,
                'percent_of_responded' => $calcPctResponded($over24h),
                'percent_of_total' => $calcPctTotal($over24h),
                'badge_tone' => 'rose',
            ],
        ];

        return [
            'total_leads' => $totalLeads,
            'responded_leads' => $respondedCount,
            'unresponded_leads' => $unrespondedCount,
            'response_rate' => $responseRate,
            'avg_response_minutes' => $avgMinutes,
            'median_response_minutes' => $medianMinutes,
            'sla_under_1h_rate' => $slaUnder1hRate,
            'sla_under_24h_rate' => $slaUnder24hRate,
            'windows' => $windows,
        ];
    }

    /**
     * Calculates sales cycle duration cohorts (<7d, 7–30d, 31–90d, >90d) from lead creation
     * (or opportunity creation if direct) through opportunity close (Won/Lost).
     *
     * @return array{
     *     total_closed: int,
     *     won_count: int,
     *     lost_count: int,
     *     overall_win_rate: float,
     *     avg_cycle_days_won: float|null,
     *     avg_cycle_days_lost: float|null,
     *     avg_cycle_days_overall: float|null,
     *     median_cycle_days_overall: float|null,
     *     windows: list<array{
     *         key: string,
     *         label: string,
     *         total_deals: int,
     *         won_deals: int,
     *         lost_deals: int,
     *         won_amount: float,
     *         win_rate: float,
     *         percent_of_closed: float,
     *         avg_days_in_cohort: float|null,
     *     }>,
     * }
     */
    public function getSalesCycleCohorts(CarbonInterface $from, CarbonInterface $to, ?User $user = null, ?User $targetUser = null): array
    {
        $oppsQuery = Opportunity::query()->with('lead:id,created_at');
        if ($user !== null) {
            $oppsQuery->accessibleBy($user, 'crm_opportunities.view');
        }

        if ($targetUser !== null) {
            $oppsQuery->whereRaw('COALESCE(opportunities.assigned_to_id, opportunities.owner_id) = ?', [$targetUser->id]);
        }

        $closedOpps = $oppsQuery
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('won_at', [$from, $to])
                    ->orWhereBetween('lost_at', [$from, $to])
                    ->orWhere(function ($sub) use ($from, $to) {
                        $sub->whereNotNull('actual_close_date')
                            ->whereBetween('actual_close_date', [$from->toDateString(), $to->toDateString()]);
                    });
            })
            ->get([
                'id',
                'lead_id',
                'won_at',
                'lost_at',
                'actual_close_date',
                'estimated_amount',
                'currency',
                'created_at',
            ]);

        $totalClosed = $closedOpps->count();
        $wonDays = [];
        $lostDays = [];
        $allDays = [];

        $buckets = [
            'under_7d' => [
                'key' => 'under_7d',
                'label' => '< 7 days',
                'total_deals' => 0,
                'won_deals' => 0,
                'lost_deals' => 0,
                'won_amount' => 0.0,
                'days' => [],
            ],
            '7d_to_30d' => [
                'key' => '7d_to_30d',
                'label' => '7 – 30 days',
                'total_deals' => 0,
                'won_deals' => 0,
                'lost_deals' => 0,
                'won_amount' => 0.0,
                'days' => [],
            ],
            '31d_to_90d' => [
                'key' => '31d_to_90d',
                'label' => '31 – 90 days',
                'total_deals' => 0,
                'won_deals' => 0,
                'lost_deals' => 0,
                'won_amount' => 0.0,
                'days' => [],
            ],
            'over_90d' => [
                'key' => 'over_90d',
                'label' => '> 90 days',
                'total_deals' => 0,
                'won_deals' => 0,
                'lost_deals' => 0,
                'won_amount' => 0.0,
                'days' => [],
            ],
        ];

        foreach ($closedOpps as $opp) {
            $isWon = $opp->won_at !== null;
            $closedAt = $opp->won_at ?? $opp->lost_at;
            if ($closedAt === null && $opp->actual_close_date) {
                $closedAt = Carbon::parse($opp->actual_close_date)->endOfDay();
            }
            if ($closedAt === null) {
                $closedAt = $opp->created_at ?? now();
            }

            // Start date: lead creation date if converted, otherwise opportunity creation date
            $startedAt = $opp->lead?->created_at ?? $opp->created_at ?? $closedAt;
            $cycleDays = max(0.0, round($startedAt->diffInMinutes($closedAt) / 1440, 1));

            $allDays[] = $cycleDays;
            if ($isWon) {
                $wonDays[] = $cycleDays;
            } else {
                $lostDays[] = $cycleDays;
            }

            // Classify into window
            $bucketKey = match (true) {
                $cycleDays < 7.0 => 'under_7d',
                $cycleDays <= 30.0 => '7d_to_30d',
                $cycleDays <= 90.0 => '31d_to_90d',
                default => 'over_90d',
            };

            $buckets[$bucketKey]['total_deals']++;
            $buckets[$bucketKey]['days'][] = $cycleDays;

            if ($isWon) {
                $buckets[$bucketKey]['won_deals']++;
                $buckets[$bucketKey]['won_amount'] += (float) ($opp->estimated_amount ?? 0);
            } else {
                $buckets[$bucketKey]['lost_deals']++;
            }
        }

        $wonCount = count($wonDays);
        $lostCount = count($lostDays);
        $overallWinRate = $totalClosed > 0 ? round(($wonCount / $totalClosed) * 100, 1) : 0.0;

        $avgWon = $wonCount > 0 ? round(array_sum($wonDays) / $wonCount, 1) : null;
        $avgLost = $lostCount > 0 ? round(array_sum($lostDays) / $lostCount, 1) : null;
        $avgOverall = $totalClosed > 0 ? round(array_sum($allDays) / $totalClosed, 1) : null;
        $medianOverall = $this->calculateMedian($allDays);

        $windows = array_values(array_map(function (array $b) use ($totalClosed): array {
            $count = $b['total_deals'];
            $won = $b['won_deals'];
            $days = $b['days'];

            return [
                'key' => $b['key'],
                'label' => $b['label'],
                'total_deals' => $count,
                'won_deals' => $won,
                'lost_deals' => $b['lost_deals'],
                'won_amount' => round($b['won_amount'], 2),
                'win_rate' => $count > 0 ? round(($won / $count) * 100, 1) : 0.0,
                'percent_of_closed' => $totalClosed > 0 ? round(($count / $totalClosed) * 100, 1) : 0.0,
                'avg_days_in_cohort' => count($days) > 0 ? round(array_sum($days) / count($days), 1) : null,
            ];
        }, $buckets));

        return [
            'total_closed' => $totalClosed,
            'won_count' => $wonCount,
            'lost_count' => $lostCount,
            'overall_win_rate' => $overallWinRate,
            'avg_cycle_days_won' => $avgWon,
            'avg_cycle_days_lost' => $avgLost,
            'avg_cycle_days_overall' => $avgOverall,
            'median_cycle_days_overall' => $medianOverall,
            'windows' => $windows,
        ];
    }

    /**
     * @param  list<float>  $numbers
     */
    private function calculateMedian(array $numbers): ?float
    {
        $count = count($numbers);
        if ($count === 0) {
            return null;
        }

        sort($numbers, SORT_NUMERIC);
        $middle = (int) floor($count / 2);

        if ($count % 2 === 1) {
            return round($numbers[$middle], 1);
        }

        return round(($numbers[$middle - 1] + $numbers[$middle]) / 2, 1);
    }
}
