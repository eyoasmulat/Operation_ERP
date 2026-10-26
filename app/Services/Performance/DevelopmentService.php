<?php

namespace App\Services\Performance;

use App\Models\EmployeeProfile;
use App\Models\EmployeeTrainingRecord;
use App\Models\PerformanceDevelopmentItem;
use App\Models\PerformanceDevelopmentPlan;
use App\Models\PerformanceTrainingRecommendation;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Development plans, their items and training recommendations. Completing a recommendation records the training. */
final class DevelopmentService
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param  array<string, mixed>  $data */
    public function savePlan(?PerformanceDevelopmentPlan $plan, EmployeeProfile $employee, array $data, User $actor): PerformanceDevelopmentPlan
    {
        if ($plan !== null && in_array($plan->status, ['completed', 'cancelled'], true)) {
            throw new DomainException('A finished plan cannot be changed.');
        }

        $plan ??= new PerformanceDevelopmentPlan(['employee_profile_id' => $employee->getKey(), 'status' => 'draft', 'created_by' => $actor->getKey()]);
        $plan->fill($data)->save();

        return $plan;
    }

    /** The other side agrees: the employee agrees a plan the manager wrote, or the manager one the employee wrote. */
    public function agree(PerformanceDevelopmentPlan $plan, User $actor): PerformanceDevelopmentPlan
    {
        if ($plan->status !== 'draft') {
            throw new DomainException('Only a draft plan can be agreed.');
        }

        if ($plan->created_by !== null && (int) $plan->created_by === (int) $actor->getKey()) {
            throw new DomainException('A plan must be agreed by the other side, not by the person who wrote it.');
        }

        $plan->forceFill(['status' => 'agreed', 'agreed_at' => now(), 'agreed_by' => $actor->getKey()])->save();
        $this->audit->record('performance_development_plan.agreed', $plan, null, ['status' => 'agreed'], null, $actor);

        return $plan;
    }

    /** @param  array<string, mixed>  $data */
    public function saveItem(PerformanceDevelopmentPlan $plan, ?PerformanceDevelopmentItem $item, array $data): PerformanceDevelopmentItem
    {
        if (in_array($plan->status, ['completed', 'cancelled'], true)) {
            throw new DomainException('A finished plan cannot be changed.');
        }

        $item ??= new PerformanceDevelopmentItem(['performance_development_plan_id' => $plan->getKey(), 'sort_order' => (int) $plan->items()->max('sort_order') + 1]);
        $item->fill($data);

        if (($data['status'] ?? null) === 'done' && $item->completed_at === null) {
            $item->completed_at = now();
        }

        $item->save();

        if ($plan->status === 'agreed') {
            $plan->forceFill(['status' => 'in_progress'])->save();
        }

        return $item;
    }

    /** @param  array<string, mixed>  $data */
    public function recommend(EmployeeProfile $employee, array $data, User $actor): PerformanceTrainingRecommendation
    {
        return PerformanceTrainingRecommendation::query()->create([...$data, 'employee_profile_id' => $employee->getKey(), 'recommended_by' => $actor->getKey(), 'status' => 'recommended']);
    }

    /** The employee accepts or declines a recommendation. */
    public function respond(PerformanceTrainingRecommendation $recommendation, bool $accept): PerformanceTrainingRecommendation
    {
        if ($recommendation->status !== 'recommended') {
            throw new DomainException('This recommendation was already answered.');
        }

        $recommendation->forceFill(['status' => $accept ? 'accepted' : 'declined', 'decided_at' => now()])->save();

        return $recommendation;
    }

    /** Completing an accepted recommendation creates the employee's training record and links both ways. */
    public function complete(PerformanceTrainingRecommendation $recommendation, string $completedOn, User $actor): PerformanceTrainingRecommendation
    {
        if ($recommendation->status !== 'accepted') {
            throw new DomainException('Only an accepted recommendation can be completed.');
        }

        if (strtotime($completedOn) === false) {
            throw ValidationException::withMessages(['completed_on' => 'Enter a valid date.']);
        }

        return DB::transaction(function () use ($recommendation, $completedOn, $actor): PerformanceTrainingRecommendation {
            $record = EmployeeTrainingRecord::query()->create([
                'employee_profile_id' => $recommendation->employee_profile_id,
                'kind' => 'training',
                'title' => $recommendation->title,
                'provider' => $recommendation->provider,
                'completed_on' => $completedOn,
                'created_by' => $actor->getKey(),
            ]);

            $recommendation->forceFill(['status' => 'completed', 'completed_on' => $completedOn, 'employee_training_record_id' => $record->getKey()])->save();

            if ($recommendation->performance_development_item_id !== null) {
                $recommendation->item?->forceFill(['status' => 'done', 'completed_at' => now()])->save();
            }

            return $recommendation;
        });
    }
}
