<?php

namespace App\Services\Performance;

use App\Models\EmployeeProfile;
use App\Models\PerformanceGoal;
use App\Models\PerformanceGoalUpdate;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Support\PerformanceSettings;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Goals, targets and progress. Only agreed goals count; progress is derived from the latest update. */
final class GoalService
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly PerformanceNotifier $notifier,
    ) {}

    /**
     * Goals that count in a review: agreed goals of the employee linked to the review or to its cycle, plus the
     * agreed team objectives of the employee's unit in that cycle.
     *
     * @return Collection<int, PerformanceGoal>
     */
    public function forReview(PerformanceReview $review): Collection
    {
        return $this->reviewGoalsQuery($review)->whereNotNull('agreed_at')->whereNotIn('status', [PerformanceGoal::CANCELLED])
            ->orderBy('deadline')->get();
    }

    /** Goals still waiting for agreement for this review (shown, but not counted). @return Collection<int, PerformanceGoal> */
    public function pendingForReview(PerformanceReview $review): Collection
    {
        return $this->reviewGoalsQuery($review)->whereIn('status', [PerformanceGoal::DRAFT, PerformanceGoal::PROPOSED])->orderBy('deadline')->get();
    }

    /** @return Builder<PerformanceGoal> */
    private function reviewGoalsQuery(PerformanceReview $review): Builder
    {
        $employee = $review->employee;

        return PerformanceGoal::query()->where(function (Builder $q) use ($review, $employee): void {
            $q->where(function (Builder $own) use ($review): void {
                $own->where('goal_type', PerformanceGoal::EMPLOYEE)->where('employee_profile_id', $review->employee_profile_id)
                    ->where(function (Builder $link) use ($review): void {
                        $link->where('performance_review_id', $review->getKey());

                        if ($review->performance_cycle_id !== null) {
                            $link->orWhere('performance_cycle_id', $review->performance_cycle_id);
                        }
                    });
            });

            if ($review->performance_cycle_id !== null && $employee?->organizational_unit_id !== null) {
                $q->orWhere(fn (Builder $team) => $team->where('goal_type', PerformanceGoal::TEAM)
                    ->where('organizational_unit_id', $employee->organizational_unit_id)
                    ->where('performance_cycle_id', $review->performance_cycle_id));
            }
        });
    }

    /**
     * Creates a goal. The proposer is recorded; whoever is NOT the proposer agrees it (employee or unit lead proposes,
     * manager agrees, or the other way round). A reviewer creating a goal for an employee proposes it too.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PerformanceGoal
    {
        $this->assertMeasure($data);

        return DB::transaction(function () use ($data, $actor): PerformanceGoal {
            $goal = PerformanceGoal::query()->create([
                ...$data,
                'status' => $data['status'] ?? PerformanceGoal::DRAFT,
                'created_by' => $actor->getKey(),
                'proposed_by' => ($data['status'] ?? null) === PerformanceGoal::PROPOSED ? $actor->getKey() : null,
            ]);

            $this->assertWeightWithinLimit($goal);

            return $goal;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(PerformanceGoal $goal, array $data, User $actor): PerformanceGoal
    {
        if ($goal->isFinished()) {
            throw new DomainException('A finished goal can no longer be edited.');
        }

        if ($goal->isAgreed() && collect($data)->keys()->intersect(['measure_type', 'target_value', 'baseline', 'unit', 'weight', 'deadline'])->isNotEmpty()) {
            // Changing an agreed target means agreeing it again.
            $data['status'] = PerformanceGoal::PROPOSED;
            $data['agreed_at'] = null;
            $data['agreed_by'] = null;
            $data['proposed_by'] = $actor->getKey();
        }

        $this->assertMeasure([...$goal->only(['measure_type', 'target_value', 'baseline']), ...$data]);

        $goal->fill($data)->save();
        $this->assertWeightWithinLimit($goal);

        return $goal;
    }

    public function propose(PerformanceGoal $goal, User $actor, ?User $counterpart = null): PerformanceGoal
    {
        if ($goal->status !== PerformanceGoal::DRAFT) {
            throw new DomainException('Only a draft goal can be proposed.');
        }

        $goal->forceFill(['status' => PerformanceGoal::PROPOSED, 'proposed_by' => $actor->getKey()])->save();
        $this->notifier->goalProposed($goal, [$counterpart]);

        return $goal;
    }

    /** The agreeing person must not be the one who proposed it. */
    public function agree(PerformanceGoal $goal, User $actor): PerformanceGoal
    {
        if ($goal->status !== PerformanceGoal::PROPOSED) {
            throw new DomainException('Only a proposed goal can be agreed.');
        }

        if ($goal->proposed_by !== null && (int) $goal->proposed_by === (int) $actor->getKey()) {
            throw new DomainException('A goal must be agreed by the other side, not by the person who proposed it.');
        }

        $this->assertWeightWithinLimit($goal, agreeing: true);

        $goal->forceFill(['status' => PerformanceGoal::AGREED, 'agreed_at' => now(), 'agreed_by' => $actor->getKey()])->save();
        $this->audit->record('performance_goal.agreed', $goal, null, ['status' => $goal->status], null, $actor);

        return $goal;
    }

    /**
     * Appends a progress update and refreshes the goal's current value and status. The percentage is derived, never typed.
     */
    public function recordProgress(PerformanceGoal $goal, float $value, ?string $note, User $actor, ?string $evidenceType = null, ?int $evidenceId = null): PerformanceGoal
    {
        if (! $goal->isAgreed() || $goal->isFinished()) {
            throw new DomainException('Progress can only be recorded on an agreed goal that is not finished.');
        }

        return DB::transaction(function () use ($goal, $value, $note, $actor, $evidenceType, $evidenceId): PerformanceGoal {
            PerformanceGoalUpdate::query()->create([
                'performance_goal_id' => $goal->getKey(),
                'value' => $value,
                'note' => $note === '' ? null : $note,
                'evidence_type' => $evidenceType,
                'evidence_id' => $evidenceId,
                'created_by' => $actor->getKey(),
            ]);

            $goal->forceFill(['current_value' => $value, 'status' => PerformanceGoal::IN_PROGRESS])->save();
            $this->audit->record('performance_goal.progress_updated', $goal, null, ['progress_percent' => $goal->progressPercent()], null, $actor);

            return $goal;
        });
    }

    /** Closes a goal with its outcome (achieved, partially achieved, missed or cancelled). */
    public function finish(PerformanceGoal $goal, string $outcome, User $actor): PerformanceGoal
    {
        if (! in_array($outcome, PerformanceGoal::FINISHED, true)) {
            throw ValidationException::withMessages(['status' => 'Choose a valid outcome.']);
        }

        if ($goal->isFinished()) {
            throw new DomainException('This goal is already finished.');
        }

        if ($outcome !== PerformanceGoal::CANCELLED && ! $goal->isAgreed()) {
            throw new DomainException('Only an agreed goal can be given an outcome.');
        }

        $goal->forceFill(['status' => $outcome, 'completed_at' => now()])->save();
        $this->audit->record('performance_goal.finished', $goal, null, ['status' => $outcome], null, $actor);

        return $goal;
    }

    /** Agreed goals past their deadline that are not finished. @return Builder<PerformanceGoal> */
    public function overdue(): Builder
    {
        return PerformanceGoal::query()->whereIn('status', PerformanceGoal::ACTIVE)->whereDate('deadline', '<', now()->toDateString());
    }

    /** @param  array<string, mixed>  $data */
    private function assertMeasure(array $data): void
    {
        $type = $data['measure_type'] ?? 'boolean';

        if (! in_array($type, PerformanceGoal::MEASURES, true)) {
            throw ValidationException::withMessages(['measure_type' => 'Unknown measure type.']);
        }

        if (in_array($type, ['numeric', 'percentage'], true) && ($data['target_value'] ?? null) === null) {
            throw ValidationException::withMessages(['target_value' => 'A numeric or percentage goal needs a target value.']);
        }

        if ($type === 'percentage' && ((float) $data['target_value'] <= 0 || (float) $data['target_value'] > 100)) {
            throw ValidationException::withMessages(['target_value' => 'A percentage target must be between 1 and 100.']);
        }
    }

    /** Weights of one employee's counted goals in one cycle may not exceed the configured limit (100). */
    private function assertWeightWithinLimit(PerformanceGoal $goal, bool $agreeing = false): void
    {
        if ($goal->weight === null || $goal->performance_cycle_id === null || $goal->goal_type !== PerformanceGoal::EMPLOYEE) {
            return;
        }

        $others = PerformanceGoal::query()
            ->where('employee_profile_id', $goal->employee_profile_id)
            ->where('performance_cycle_id', $goal->performance_cycle_id)
            ->where('goal_type', PerformanceGoal::EMPLOYEE)
            ->whereKeyNot($goal->getKey())
            ->whereNotNull('agreed_at')
            ->whereNotIn('status', [PerformanceGoal::CANCELLED])
            ->sum('weight');

        $own = ($goal->agreed_at !== null || $agreeing) ? (int) $goal->weight : 0;
        $limit = PerformanceSettings::goalWeightLimit();

        if ($others + $own > $limit) {
            throw ValidationException::withMessages(['weight' => "The weights of agreed goals in this cycle would add up to more than {$limit}%."]);
        }
    }

    /** Employee profile of the goal's owner, for policies and notifications. */
    public function ownerOf(PerformanceGoal $goal): ?EmployeeProfile
    {
        return $goal->employee;
    }
}
