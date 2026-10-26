<?php

namespace App\Policies;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceGoal;
use App\Models\User;

/**
 * Employees manage their own goals, unit leads their team's, managers (performance.update in scope) both.
 * Agreeing is always done by the other side than the one that proposed.
 */
class PerformanceGoalPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('performance.view') || $actor->employeeProfile()->exists();
    }

    public function view(User $actor, PerformanceGoal $goal): bool
    {
        return $this->owns($actor, $goal) || $this->manages($actor, $goal) || $this->isTeamMember($actor, $goal)
            || (! $goal->isTeam() && $goal->employee !== null && $actor->can('performance.view', $goal->employee));
    }

    /** Creating a goal for an employee or unit. The caller passes the target. */
    public function createFor(User $actor, ?EmployeeProfile $employee, ?int $unitId = null): bool
    {
        if ($employee !== null) {
            return (int) $employee->user_id === (int) $actor->getKey() || $actor->can('performance.update', $employee);
        }

        return $unitId !== null && ($this->leadsUnit($actor, $unitId) || $actor->can('performance.update'));
    }

    public function update(User $actor, PerformanceGoal $goal): bool
    {
        if ($goal->isFinished()) {
            return false;
        }

        return $this->manages($actor, $goal) || ($this->owns($actor, $goal) && in_array($goal->status, [PerformanceGoal::DRAFT, PerformanceGoal::PROPOSED], true));
    }

    public function propose(User $actor, PerformanceGoal $goal): bool
    {
        return $goal->status === PerformanceGoal::DRAFT && ($this->owns($actor, $goal) || $this->manages($actor, $goal));
    }

    /** The other side agrees: never the person who proposed it. */
    public function agree(User $actor, PerformanceGoal $goal): bool
    {
        return $goal->status === PerformanceGoal::PROPOSED
            && ($goal->proposed_by === null || (int) $goal->proposed_by !== (int) $actor->getKey())
            && ($this->owns($actor, $goal) || $this->manages($actor, $goal));
    }

    public function recordProgress(User $actor, PerformanceGoal $goal): bool
    {
        return $goal->isAgreed() && ! $goal->isFinished() && ($this->owns($actor, $goal) || $this->manages($actor, $goal));
    }

    /** Only the managing side gives an outcome; an employee cannot declare their own goal achieved. */
    public function finish(User $actor, PerformanceGoal $goal): bool
    {
        return ! $goal->isFinished() && $this->manages($actor, $goal);
    }

    public function delete(User $actor, PerformanceGoal $goal): bool
    {
        return in_array($goal->status, [PerformanceGoal::DRAFT, PerformanceGoal::PROPOSED], true)
            && ((int) $goal->created_by === (int) $actor->getKey() || $this->manages($actor, $goal));
    }

    private function owns(User $actor, PerformanceGoal $goal): bool
    {
        return ! $goal->isTeam() && $goal->employee !== null && (int) $goal->employee->user_id === (int) $actor->getKey();
    }

    private function manages(User $actor, PerformanceGoal $goal): bool
    {
        if ($goal->isTeam()) {
            return $this->leadsUnit($actor, (int) $goal->organizational_unit_id) || $actor->can('performance.update');
        }

        return $goal->employee !== null && (int) $goal->employee->user_id !== (int) $actor->getKey() && $actor->can('performance.update', $goal->employee);
    }

    private function isTeamMember(User $actor, PerformanceGoal $goal): bool
    {
        return $goal->isTeam() && $actor->employeeProfile()->where('organizational_unit_id', $goal->organizational_unit_id)->exists();
    }

    private function leadsUnit(User $actor, int $unitId): bool
    {
        $profileId = $actor->employeeProfile()->value('id');

        return $profileId !== null && OrganizationalUnit::query()->whereKey($unitId)->where('lead_employee_profile_id', $profileId)->exists();
    }
}
