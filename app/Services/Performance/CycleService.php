<?php

namespace App\Services\Performance;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\PerformanceCriterion;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\PerformanceReviewStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Review cycles: configure, open (creates the reviews, idempotently) and close. */
final class CycleService
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly PerformanceNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $criteriaIds
     * @param  list<int>  $unitIds
     * @param  list<int>  $employeeIds
     */
    public function save(?PerformanceCycle $cycle, array $data, array $criteriaIds, array $unitIds, array $employeeIds, User $actor): PerformanceCycle
    {
        if ($cycle !== null && $cycle->status === PerformanceCycle::CLOSED) {
            throw new DomainException('A closed cycle cannot be changed.');
        }

        $scope = $data['scope_type'] ?? 'all';

        if ($scope === 'units' && $unitIds === []) {
            throw ValidationException::withMessages(['unit_ids' => 'Choose at least one unit.']);
        }

        if ($scope === 'employees' && $employeeIds === []) {
            throw ValidationException::withMessages(['employee_ids' => 'Choose at least one employee.']);
        }

        if ($criteriaIds !== [] && PerformanceCriterion::query()->whereIn('id', $criteriaIds)->where('is_active', true)->count() !== count(array_unique($criteriaIds))) {
            throw ValidationException::withMessages(['criteria_ids' => 'One of the chosen criteria is unknown or inactive.']);
        }

        return DB::transaction(function () use ($cycle, $data, $criteriaIds, $unitIds, $employeeIds, $actor, $scope): PerformanceCycle {
            $cycle ??= new PerformanceCycle(['status' => PerformanceCycle::DRAFT, 'created_by' => $actor->getKey()]);

            // Once open, only dates and the self-assessment switch can change; who takes part is already fixed.
            $cycle->fill($data)->save();

            if ($cycle->status === PerformanceCycle::DRAFT) {
                $cycle->participants()->delete();

                foreach ($scope === 'units' ? $unitIds : [] as $unitId) {
                    $cycle->participants()->create(['organizational_unit_id' => $unitId]);
                }

                foreach ($scope === 'employees' ? $employeeIds : [] as $employeeId) {
                    $cycle->participants()->create(['employee_profile_id' => $employeeId]);
                }

                $cycle->criteria()->sync($criteriaIds);
            }

            return $cycle;
        });
    }

    /**
     * Opens the cycle and creates one review per eligible employee. Running it again never duplicates a review.
     *
     * @return array{created: int, existing: int, skipped: list<array{employee: string, reason: string}>}
     */
    public function open(PerformanceCycle $cycle, User $actor): array
    {
        if ($cycle->status === PerformanceCycle::CLOSED) {
            throw new DomainException('A closed cycle cannot be opened again.');
        }

        $report = ['created' => 0, 'existing' => 0, 'skipped' => []];

        foreach ($this->participants($cycle) as $employee) {
            $outcome = $this->createReview($cycle, $employee);

            if ($outcome instanceof PerformanceReview) {
                $report['created']++;
            } elseif ($outcome === 'existing') {
                $report['existing']++;
            } else {
                $report['skipped'][] = ['employee' => $employee->full_name, 'reason' => $outcome];
            }
        }

        if ($cycle->status !== PerformanceCycle::OPEN) {
            $cycle->forceFill(['status' => PerformanceCycle::OPEN, 'opened_at' => now()])->save();
            $this->audit->record('performance_cycle.opened', $cycle, null, ['created' => $report['created'], 'skipped' => count($report['skipped'])], null, $actor);
        }

        return $report;
    }

    /**
     * Adds one cycle review for an employee who is in scope but does not have one yet (same shape as reviews
     * created by open(): cycle dates, criteria, reviewer and starting stage). A draft cycle is opened first.
     */
    public function addReview(PerformanceCycle $cycle, EmployeeProfile $employee, User $actor): PerformanceReview
    {
        if ($cycle->status === PerformanceCycle::CLOSED) {
            throw new DomainException('A closed cycle cannot accept new reviews.');
        }

        if ($cycle->status === PerformanceCycle::DRAFT) {
            $cycle->forceFill(['status' => PerformanceCycle::OPEN, 'opened_at' => now()])->save();
            $this->audit->record('performance_cycle.opened', $cycle, null, ['via' => 'add_review'], null, $actor);
        }

        if (! $this->participants($cycle)->contains(fn (EmployeeProfile $participant): bool => (int) $participant->id === (int) $employee->id)) {
            throw ValidationException::withMessages(['employee_profile_id' => 'This employee is not in the cycle’s scope.']);
        }

        $outcome = $this->createReview($cycle, $employee);

        if ($outcome instanceof PerformanceReview) {
            return $outcome;
        }

        if ($outcome === 'existing') {
            throw ValidationException::withMessages(['employee_profile_id' => 'This employee already has a review in this cycle.']);
        }

        throw ValidationException::withMessages(['employee_profile_id' => $outcome]);
    }

    /** Active employees in the cycle’s scope who do not already have a review. @return Collection<int, EmployeeProfile> */
    public function availableEmployees(PerformanceCycle $cycle): Collection
    {
        $taken = $cycle->reviews()->pluck('employee_profile_id');

        return $this->participants($cycle)->reject(fn (EmployeeProfile $employee): bool => $taken->contains($employee->id))->values();
    }

    public function close(PerformanceCycle $cycle, User $actor): PerformanceCycle
    {
        if ($cycle->status !== PerformanceCycle::OPEN) {
            throw new DomainException('Only an open cycle can be closed.');
        }

        $unfinished = $cycle->reviews()->whereIn('status', PerformanceReview::OPEN_STATUSES)->count();

        if ($unfinished > 0) {
            throw new DomainException("{$unfinished} review(s) in this cycle are not finished. Release or cancel them before closing the cycle.");
        }

        $cycle->forceFill(['status' => PerformanceCycle::CLOSED, 'closed_at' => now()])->save();
        $this->audit->record('performance_cycle.closed', $cycle, null, null, null, $actor);

        return $cycle;
    }

    /** Employees who would get a review, with the reason when one cannot be created: used by the cycle screen. @return array{eligible: int, blocked: list<array{employee: string, reason: string}>} */
    public function preview(PerformanceCycle $cycle): array
    {
        $blocked = [];
        $eligible = 0;

        foreach ($this->participants($cycle) as $employee) {
            $reason = $this->blockReason($cycle, $employee);
            $reason === null ? $eligible++ : $blocked[] = ['employee' => $employee->full_name, 'reason' => $reason];
        }

        return ['eligible' => $eligible, 'blocked' => $blocked];
    }

    /** @return Collection<int, EmployeeProfile> */
    private function participants(PerformanceCycle $cycle): Collection
    {
        $query = EmployeeProfile::query()->where('employment_status', 'active')
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $cycle->period_start->toDateString()))
            ->orderBy('id');

        if ($cycle->scope_type === 'units') {
            $query->whereIn('organizational_unit_id', $cycle->participants()->whereNotNull('organizational_unit_id')->pluck('organizational_unit_id'));
        } elseif ($cycle->scope_type === 'employees') {
            $query->whereIn('id', $cycle->participants()->whereNotNull('employee_profile_id')->pluck('employee_profile_id'));
        }

        return $query->get();
    }

    private function blockReason(PerformanceCycle $cycle, EmployeeProfile $employee): ?string
    {
        if ($cycle->requires_self_assessment && $employee->user_id === null) {
            return 'The employee has no account, so they cannot write a self-assessment.';
        }

        return $this->defaultReviewer($employee) === null ? 'No reporting manager or unit lead to act as reviewer.' : null;
    }

    /** @return PerformanceReview|string  The new review, or 'existing' / a human reason when it cannot be created. */
    private function createReview(PerformanceCycle $cycle, EmployeeProfile $employee): PerformanceReview|string
    {
        if (PerformanceReview::query()->where('performance_cycle_id', $cycle->getKey())->where('employee_profile_id', $employee->getKey())->exists()) {
            return 'existing';
        }

        $reason = $this->blockReason($cycle, $employee);

        if ($reason !== null) {
            return $reason;
        }

        $reviewer = $this->defaultReviewer($employee);
        $status = $cycle->requires_self_assessment ? PerformanceReview::SELF_ASSESSMENT : PerformanceReview::MANAGER_ASSESSMENT;

        try {
            $review = DB::transaction(function () use ($cycle, $employee, $reviewer, $status): PerformanceReview {
                $review = PerformanceReview::query()->create([
                    'performance_cycle_id' => $cycle->getKey(),
                    'employee_profile_id' => $employee->getKey(),
                    'reviewer_id' => $reviewer->getKey(),
                    'title' => $cycle->name,
                    'period_start' => $cycle->period_start,
                    'period_end' => $cycle->period_end,
                    'due_date' => $cycle->manager_due,
                    'self_assessment_due' => $cycle->self_assessment_due,
                    'manager_due' => $cycle->manager_due,
                    'approval_due' => $cycle->approval_due,
                    'status' => $status,
                ]);

                PerformanceReviewStatusHistory::query()->create([
                    'performance_review_id' => $review->getKey(),
                    'from_status' => null,
                    'to_status' => $status,
                    'changed_by' => $cycle->created_by,
                ]);

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            return 'existing'; // created by a parallel run
        }

        $this->notifier->cycleOpened($cycle, $review->load('employee.user', 'reviewer'));

        return $review;
    }

    /** The reporting manager, else the unit lead, as long as it is not the employee themselves. */
    public function defaultReviewer(EmployeeProfile $employee): ?User
    {
        $manager = $employee->reporting_manager_id === null ? null : EmployeeProfile::query()->find($employee->reporting_manager_id);
        $lead = $employee->organizationalUnit?->lead;

        foreach ([$manager, $lead] as $candidate) {
            if ($candidate?->user_id !== null && (int) $candidate->user_id !== (int) $employee->user_id) {
                return User::query()->whereNull('deactivated_at')->find($candidate->user_id);
            }
        }

        return null;
    }

    /** Unit names for the cycle form. @return Collection<int, OrganizationalUnit> */
    public function unitOptions(): Collection
    {
        return OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }
}
