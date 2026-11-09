<?php

namespace App\Services\WeeklyPlans;

use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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
     *     total: int,
     *     estimated_hours: float|null,
     *     capacity_hours_per_assignee: float|null,
     *     assignee_load: list<array{assignee_user_id: int|null, hours: float, over: bool}>,
     *     over_capacity: bool,
     *     variance_reasons: list<array{commitment_id: int, title: string, reason: string}>,
     *     daily_breakdown: list<array{
     *         date: string,
     *         day_key: string,
     *         label: string,
     *         total: int,
     *         planned: int,
     *         submitted: int,
     *         approved: int,
     *         returned: int,
     *         overdue: int,
     *         missed: int,
     *         estimated_hours: float|null
     *     }>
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
        $dailyBreakdown = $this->dailyBreakdown($plan);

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
            'daily_breakdown' => $dailyBreakdown,
        ];
    }

    /**
     * @return list<array{
     *     date: string,
     *     day_key: string,
     *     label: string,
     *     total: int,
     *     planned: int,
     *     submitted: int,
     *     approved: int,
     *     returned: int,
     *     overdue: int,
     *     missed: int,
     *     estimated_hours: float|null
     * }>
     */
    public function dailyBreakdown(WeeklyPlan $plan): array
    {
        $start = $plan->period_start ? Carbon::parse($plan->period_start)->startOfWeek() : now()->startOfWeek();
        $daysCount = $plan->include_saturday ? 6 : 5;

        // If any commitment falls on Saturday or Sunday, include it in the breakdown
        foreach ($plan->commitments as $c) {
            if ($c->due_date !== null) {
                $dueDate = Carbon::parse($c->due_date);
                if ($dueDate->isSaturday() && $daysCount < 6) {
                    $daysCount = 6;
                }
                if ($dueDate->isSunday()) {
                    $daysCount = 7;
                }
            }
        }

        $dayKeys = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
        $dayLabels = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $today = now()->toDateString();
        $terminal = (array) config('weekly_plans.commitment_terminal', []);

        $breakdown = [];
        for ($i = 0; $i < $daysCount; $i++) {
            $dayDate = $start->copy()->addDays($i)->toDateString();
            $dayCommitments = $plan->commitments->filter(fn ($c) => $c->due_date?->toDateString() === $dayDate);

            $dayTotal = count($dayCommitments);
            $dayHours = 0.0;
            $dayHasHours = false;
            $dayPlanned = 0;
            $daySubmitted = 0;
            $dayApproved = 0;
            $dayReturned = 0;
            $dayMissed = 0;
            $dayOverdue = 0;

            foreach ($dayCommitments as $c) {
                if ($c->status === 'planned') {
                    $dayPlanned++;
                }
                if ($c->status === 'submitted') {
                    $daySubmitted++;
                }
                if ($c->status === 'approved') {
                    $dayApproved++;
                }
                if ($c->status === 'returned') {
                    $dayReturned++;
                }
                if ($c->status === 'missed') {
                    $dayMissed++;
                }
                if ($c->estimated_hours !== null) {
                    $dayHasHours = true;
                    $dayHours += (float) $c->estimated_hours;
                }
                if (! in_array($c->status, $terminal, true) && $c->due_date !== null && $c->due_date->toDateString() < $today) {
                    $dayOverdue++;
                }
            }

            $breakdown[] = [
                'date' => $dayDate,
                'day_key' => $dayKeys[$i] ?? 'day',
                'label' => $dayLabels[$i] ?? 'Day',
                'day_name' => $dayLabels[$i] ?? 'Day',
                'is_weekend' => $i >= 5,
                'counts' => [
                    'planned' => $dayPlanned,
                    'submitted' => $daySubmitted,
                    'approved' => $dayApproved,
                    'returned' => $dayReturned,
                    'overdue' => $dayOverdue,
                    'missed' => $dayMissed,
                ],
                'total' => $dayTotal,
                'planned' => $dayPlanned,
                'submitted' => $daySubmitted,
                'approved' => $dayApproved,
                'returned' => $dayReturned,
                'overdue' => $dayOverdue,
                'missed' => $dayMissed,
                'estimated_hours' => $dayHasHours ? round($dayHours, 2) : 0.0,
            ];
        }

        return $breakdown;
    }

    /**
     * @param  Collection<int, WeeklyCommitment>  $commitments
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
