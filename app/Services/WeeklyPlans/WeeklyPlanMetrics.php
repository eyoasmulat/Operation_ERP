<?php

namespace App\Services\WeeklyPlans;

use App\Models\WeeklyPlan;

final class WeeklyPlanMetrics
{
    /**
     * @return array{
     *     planned: int,
     *     submitted: int,
     *     approved: int,
     *     returned: int,
     *     overdue: int,
     *     missed: int,
     *     carried: int,
     *     total: int
     * }
     */
    public function for(WeeklyPlan $plan): array
    {
        $plan->loadMissing('commitments');
        $today = now()->toDateString();
        $terminal = (array) config('weekly_plans.commitment_terminal', []);

        $planned = 0;
        $submitted = 0;
        $approved = 0;
        $returned = 0;
        $overdue = 0;
        $missed = 0;
        $carried = 0;

        foreach ($plan->commitments as $c) {
            $planned++;

            if ($c->status === 'submitted') {
                $submitted++;
            }

            if ($c->status === 'approved') {
                $approved++;
            }

            if ($c->status === 'returned') {
                $returned++;
            }

            if ($c->status === 'missed') {
                $missed++;
            }

            if ($c->carried_from_commitment_id !== null) {
                $carried++;
            }

            if (! in_array($c->status, $terminal, true)
                && $c->due_date !== null
                && $c->due_date->toDateString() < $today) {
                $overdue++;
            }
        }

        return [
            'planned' => $planned,
            'submitted' => $submitted,
            'approved' => $approved,
            'returned' => $returned,
            'overdue' => $overdue,
            'missed' => $missed,
            'carried' => $carried,
            'total' => $planned,
        ];
    }
}
