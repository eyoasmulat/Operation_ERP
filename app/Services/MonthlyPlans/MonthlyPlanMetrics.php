<?php

namespace App\Services\MonthlyPlans;

use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use Illuminate\Support\Collection;

final class MonthlyPlanMetrics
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
     *     total: int,
     *     estimated_hours: float|null,
     *     capacity_hours_per_assignee: float|null,
     *     assignee_load: list<array{assignee_user_id: int|null, hours: float, over: bool}>,
     *     over_capacity: bool,
     *     variance_reasons: list<array{commitment_id: int, title: string, reason: string}>,
     * }
     */
    public function for(MonthlyPlan $plan): array
    {
        $plan->loadMissing('commitments');
        $today = now()->toDateString();
        $terminal = (array) config('monthly_plans.commitment_terminal', []);

        $planned = 0;
        $submitted = 0;
        $approved = 0;
        $returned = 0;
        $overdue = 0;
        $missed = 0;
        $carried = 0;
        $hours = 0.0;
        $hasHours = false;
        $varianceReasons = [];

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

            if ($c->variance_reason !== null && trim($c->variance_reason) !== '') {
                $varianceReasons[] = [
                    'commitment_id' => $c->id,
                    'title' => $c->title,
                    'reason' => $c->variance_reason,
                ];
            }

            if ($c->carried_from_commitment_id !== null) {
                $carried++;
            }

            if ($c->estimated_hours !== null) {
                $hasHours = true;
                $hours += (float) $c->estimated_hours;
            }

            if (! in_array($c->status, $terminal, true)
                && $c->due_date !== null
                && $c->due_date->toDateString() < $today) {
                $overdue++;
            }
        }

        $load = $this->assigneeLoad($plan->commitments, $plan->capacity_hours_per_assignee);

        return [
            'planned' => $planned,
            'submitted' => $submitted,
            'approved' => $approved,
            'returned' => $returned,
            'overdue' => $overdue,
            'missed' => $missed,
            'carried' => $carried,
            'total' => $planned,
            'estimated_hours' => $hasHours ? round($hours, 2) : null,
            'capacity_hours_per_assignee' => $plan->capacity_hours_per_assignee === null
                ? null
                : (float) $plan->capacity_hours_per_assignee,
            'assignee_load' => $load,
            'over_capacity' => collect($load)->contains(fn (array $row) => $row['over']),
            'variance_reasons' => $varianceReasons,
        ];
    }

    /**
     * @param  Collection<int, MonthlyCommitment>  $commitments
     * @return list<array{assignee_user_id: int|null, hours: float, over: bool}>
     */
    public function assigneeLoad(Collection $commitments, mixed $capacityPerAssignee): array
    {
        $capacity = $capacityPerAssignee === null || $capacityPerAssignee === ''
            ? null
            : (float) $capacityPerAssignee;

        /** @var array<string, float> $byAssignee */
        $byAssignee = [];

        foreach ($commitments as $c) {
            if ($c->estimated_hours === null) {
                continue;
            }

            $key = $c->assignee_user_id === null ? 'unassigned' : (string) $c->assignee_user_id;
            $byAssignee[$key] = ($byAssignee[$key] ?? 0) + (float) $c->estimated_hours;
        }

        $rows = [];

        foreach ($byAssignee as $key => $hours) {
            $assigneeId = $key === 'unassigned' ? null : (int) $key;
            $rows[] = [
                'assignee_user_id' => $assigneeId,
                'hours' => round($hours, 2),
                'over' => $capacity !== null && $hours > $capacity,
            ];
        }

        return $rows;
    }
}
