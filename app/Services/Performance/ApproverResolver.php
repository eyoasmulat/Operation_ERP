<?php

namespace App\Services\Performance;

use App\Authorization\AccessResolver;
use App\Models\EmployeeProfile;
use App\Models\PerformanceReview;
use App\Models\User;
use DomainException;

/** Finds who can approve a review. Employee, reviewer and approver must always be three different people. */
final class ApproverResolver
{
    public function __construct(private readonly AccessResolver $access) {}

    /** The assigned approver, else the reviewer's manager, else the unit lead; first valid candidate wins. */
    public function resolve(PerformanceReview $review): User
    {
        $employee = $review->employee;
        $reviewerId = (int) ($review->manager_submitted_by ?? $review->reviewer_id);

        $candidates = [
            $review->approver_id !== null ? User::query()->find($review->approver_id) : null,
            $this->managerOfReviewer($reviewerId),
            $this->unitLead($employee),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== null && $this->isValid($candidate, $review, $reviewerId)) {
                return $candidate;
            }
        }

        throw new DomainException('No approver is available for this review. Assign someone who holds the approve permission and is neither the employee nor the reviewer.');
    }

    public function isValid(User $candidate, PerformanceReview $review, ?int $reviewerId = null): bool
    {
        $reviewerId ??= (int) ($review->manager_submitted_by ?? $review->reviewer_id);
        $employeeUserId = (int) ($review->employee?->user_id ?? 0);

        return $candidate->deactivated_at === null
            && (int) $candidate->getKey() !== $employeeUserId
            && (int) $candidate->getKey() !== $reviewerId
            && $this->access->allows($candidate, 'performance.approve', $review->employee);
    }

    private function managerOfReviewer(int $reviewerUserId): ?User
    {
        $profile = EmployeeProfile::query()->where('user_id', $reviewerUserId)->first();
        $manager = $profile?->reporting_manager_id === null ? null : EmployeeProfile::query()->find($profile->reporting_manager_id);

        return $manager?->user_id === null ? null : User::query()->find($manager->user_id);
    }

    private function unitLead(?EmployeeProfile $employee): ?User
    {
        $lead = $employee?->organizationalUnit?->lead;

        return $lead?->user_id === null ? null : User::query()->find($lead->user_id);
    }
}
