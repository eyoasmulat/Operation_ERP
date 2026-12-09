<?php

namespace App\Services\Notifications;

use App\Models\EmployeeProfile;
use App\Models\MonthlyPlan;
use App\Models\Project;
use App\Models\User;
use App\Models\WeeklyPlan;

/** Small helpers for picking who should hear about an operational event. */
final class NotificationRecipients
{
    /** @return list<User> */
    public function usersByIds(int|string|null ...$ids): array
    {
        $keys = collect($ids)
            ->filter(fn ($id): bool => $id !== null && $id !== '')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($keys === []) {
            return [];
        }

        return User::query()->whereIn('id', $keys)->get()->all();
    }

    public function managerOf(?EmployeeProfile $employee): ?User
    {
        if ($employee === null || $employee->reporting_manager_id === null) {
            return null;
        }

        $manager = EmployeeProfile::query()->find($employee->reporting_manager_id);

        if ($manager === null || $manager->user_id === null) {
            return null;
        }

        return User::query()->find($manager->user_id);
    }

    /** @return list<User> */
    public function projectLeads(Project $project): array
    {
        return $this->usersByIds($project->owner_user_id, $project->lead_user_id);
    }

    /** @return list<User> */
    public function weeklyPlanReviewers(WeeklyPlan $plan): array
    {
        return $this->usersByIds($plan->reviewer_user_id ?: $plan->owner_user_id);
    }

    /** @return list<User> */
    public function monthlyPlanReviewers(MonthlyPlan $plan): array
    {
        return $this->usersByIds($plan->reviewer_user_id ?: $plan->owner_user_id);
    }
}
