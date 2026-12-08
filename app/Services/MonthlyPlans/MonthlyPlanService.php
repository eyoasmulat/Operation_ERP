<?php

namespace App\Services\MonthlyPlans;

use App\Models\EmployeeProfile;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyCommitmentDependency;
use App\Models\MonthlyCommitmentEvidence;
use App\Models\MonthlyPlan;
use App\Models\MonthlyPlanStatusHistory;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use App\Services\Notifications\OperationalNotifier;
use App\Services\Projects\ProjectAccess;
use App\Services\StatusTransitions;
use App\Services\Tasks\TaskAccess;
use App\Services\Tasks\TaskService;
use App\Services\Workflow\WorkflowEngine;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class MonthlyPlanService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
        private readonly AuditTrail $audit,
        private readonly ProjectAccess $projectAccess,
        private readonly TaskAccess $taskAccess,
        private readonly MonthlyPlanMetrics $metrics,
        private readonly OperationalNotifier $notifier,
        private readonly WorkflowEngine $workflow,
        private readonly TaskService $tasks,
    ) {}

    /**
     * Resolve default manager / boss user ID for an employee.
     */
    public function resolveDefaultManagerUserId(User $employee): int
    {
        $profile = EmployeeProfile::query()
            ->with(['manager.user', 'organizationalUnit.lead.user'])
            ->where('user_id', $employee->id)
            ->first();

        // 1. Reporting manager's user_id
        if ($profile?->manager?->user_id && ! $profile->manager->user?->deactivated_at) {
            return (int) $profile->manager->user_id;
        }

        // 2. Unit lead's user_id if not the employee themselves
        $leadUserId = $profile?->organizationalUnit?->lead?->user_id;
        if ($leadUserId && (int) $leadUserId !== (int) $employee->id) {
            return (int) $leadUserId;
        }

        // 3. Fallback to employee themselves
        return (int) $employee->id;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): MonthlyPlan
    {
        $this->assertExactlyOneScope($data);
        $this->normalizePeriod($data);
        $this->assertNoDuplicatePeriod($data);

        $scope = $data['plan_scope'] ?? 'unit';
        $ownerId = $data['owner_user_id'] ?? $actor->getKey();
        $reviewerId = $data['reviewer_user_id'] ?? null;

        if ($reviewerId === null) {
            $ownerUser = $ownerId === $actor->getKey() ? $actor : User::query()->find($ownerId);
            $reviewerId = $ownerUser ? $this->resolveDefaultManagerUserId($ownerUser) : $actor->getKey();
        }

        $project = empty($data['project_id']) ? null : Project::query()->findOrFail($data['project_id']);

        if ($project !== null) {
            if (! $this->projectAccess->allows($actor, 'projects.view', $project)) {
                throw ValidationException::withMessages(['project_id' => 'You cannot plan for a project you cannot see.']);
            }
            $data['organizational_unit_id'] = $project->organizational_unit_id;
        }

        $initial = $this->statuses->initial('monthly_plan');

        return DB::transaction(function () use ($data, $actor, $project, $initial, $scope, $ownerId, $reviewerId): MonthlyPlan {
            $plan = MonthlyPlan::query()->create([
                'plan_number' => $this->ids->next('monthly_plan'),
                'plan_scope' => $scope,
                'title' => $data['title'] ?? null,
                'notes' => $data['notes'] ?? null,
                'expected_monthly_deliverables' => $data['expected_monthly_deliverables'] ?? null,
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'organizational_unit_id' => $project?->organizational_unit_id ?? ($data['organizational_unit_id'] ?? null),
                'project_id' => $project?->id,
                'owner_user_id' => $ownerId,
                'reviewer_user_id' => $reviewerId,
                'capacity_hours_per_assignee' => $this->blankToNull($data['capacity_hours_per_assignee'] ?? null),
                'status' => $initial,
                'created_by' => $actor->getKey(),
            ]);

            MonthlyPlanStatusHistory::query()->create([
                'monthly_plan_id' => $plan->id,
                'from_status' => null,
                'to_status' => $initial,
                'changed_by' => $actor->getKey(),
            ]);

            foreach (($data['commitments'] ?? []) as $i => $row) {
                $this->createCommitment($plan, $row, $actor, $i);
            }

            $this->audit->record('monthly_plan.created', $plan, null, ['number' => $plan->plan_number], null, $actor);

            return $plan->load('commitments');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(MonthlyPlan $plan, array $data, User $actor): MonthlyPlan
    {
        $hasOverride = $actor->can('monthly_plans.manage_settings');

        if (! $plan->isEditable() && ! $hasOverride) {
            throw new DomainException('Only a draft plan can be edited.');
        }

        if (array_key_exists('organizational_unit_id', $data) || array_key_exists('project_id', $data)) {
            $merged = [
                'organizational_unit_id' => array_key_exists('organizational_unit_id', $data)
                    ? $data['organizational_unit_id']
                    : $plan->organizational_unit_id,
                'project_id' => array_key_exists('project_id', $data)
                    ? $data['project_id']
                    : $plan->project_id,
            ];
            $this->assertExactlyOneScope($merged);

            $project = empty($merged['project_id']) ? null : Project::query()->findOrFail($merged['project_id']);

            if ($project !== null) {
                if (! $this->projectAccess->allows($actor, 'projects.view', $project)) {
                    throw ValidationException::withMessages(['project_id' => 'You cannot plan for a project you cannot see.']);
                }
                $data['organizational_unit_id'] = $project->organizational_unit_id;
                $data['project_id'] = $project->id;
            } else {
                $data['project_id'] = null;
            }
        }

        if (isset($data['period_start']) || isset($data['period_end'])) {
            $data['period_start'] ??= $plan->period_start?->toDateString();
            $data['period_end'] ??= $plan->period_end?->toDateString();
            $this->normalizePeriod($data);
            $this->assertNoDuplicatePeriod($data, $plan->id);
        }

        return DB::transaction(function () use ($plan, $data, $actor, $hasOverride): MonthlyPlan {
            $before = $plan->only(['title', 'status', 'period_start', 'period_end']);

            if (array_key_exists('capacity_hours_per_assignee', $data)) {
                $data['capacity_hours_per_assignee'] = $this->blankToNull($data['capacity_hours_per_assignee']);
            }

            $plan->fill(Arr::only($data, [
                'title', 'notes', 'expected_monthly_deliverables', 'period_start', 'period_end',
                'plan_scope',
                'organizational_unit_id', 'project_id', 'owner_user_id', 'reviewer_user_id',
                'capacity_hours_per_assignee',
            ]));

            if ($plan->isDirty()) {
                $plan->save();
                $this->audit->record('monthly_plan.updated', $plan, $before, $plan->only(['title', 'status', 'period_start', 'period_end']), null, $actor);
            }

            if (array_key_exists('commitments', $data) && is_array($data['commitments'])) {
                $canEditCommitments = $plan->isEditable() || $hasOverride;
                if ($canEditCommitments) {
                    $existing = $plan->commitments()->get();
                    $hasLocked = $existing->contains(fn ($c) => in_array($c->status, ['submitted', 'approved', 'missed'], true));
                    if (! $hasLocked) {
                        $plan->commitments()->delete();
                        foreach ($data['commitments'] as $index => $row) {
                            $this->createCommitment($plan, $row, $actor, $index);
                        }
                    }
                }
            }

            return $plan;
        });
    }

    /**
     * Draft: free edit. Active: mid-month amendment only when config allows (amendment_note required on create).
     *
     * @param  array<string, mixed>  $data
     */
    public function saveCommitment(MonthlyPlan $plan, ?MonthlyCommitment $commitment, array $data, User $actor): MonthlyCommitment
    {
        $hasOverride = $actor->can('monthly_plans.manage_settings');

        $amendingActive = $plan->isActive() && (bool) config('monthly_plans.mid_month_amendments', true);

        if (! $plan->isEditable() && ! $amendingActive && ! $hasOverride) {
            throw new DomainException('Commitments can only be defined while the plan is a draft.');
        }

        if ($amendingActive && $commitment === null && ! $hasOverride) {
            $note = trim((string) ($data['amendment_note'] ?? ''));

            if ($note === '') {
                throw ValidationException::withMessages([
                    'amendment_note' => 'Add a short note explaining why this commitment is being added mid-month.',
                ]);
            }
        }

        if ($amendingActive && $commitment !== null && ! $hasOverride) {
            throw new DomainException('Mid-month amendments can add commitments, not rewrite existing ones. Change status or wait for next month.');
        }

        return DB::transaction(function () use ($plan, $commitment, $data, $actor, $amendingActive): MonthlyCommitment {
            if ($commitment === null) {
                $created = $this->createCommitment($plan, $data, $actor, (int) ($data['sort_order'] ?? $plan->commitments()->count()));

                if ($amendingActive) {
                    $this->audit->record(
                        'monthly_plan.commitment_amended',
                        $plan,
                        null,
                        ['commitment_id' => $created->id, 'amendment_note' => $created->amendment_note],
                        null,
                        $actor,
                    );
                }

                return $created;
            }

            $this->assertCommitmentLinks($plan, $data, $actor);

            $commitment->fill(Arr::only($data, [
                'title', 'description', 'expected_output', 'actual_output', 'actual_completed_date',
                'assignee_user_id', 'priority', 'due_date',
                'planned_start_date', 'planned_end_date', 'part_number', 'part_label', 'source',
                'estimated_hours', 'task_id', 'project_deliverable_id', 'meeting_id', 'requires_evidence', 'sort_order',
            ]));
            $commitment->estimated_hours = $this->blankToNull($data['estimated_hours'] ?? $commitment->estimated_hours);
            $commitment->save();
            $this->syncResponsibleEmployees($commitment, $data);

            return $commitment;
        });
    }

    public function deleteCommitment(MonthlyPlan $plan, MonthlyCommitment $commitment, User $actor): void
    {
        $hasOverride = $actor->can('monthly_plans.manage_settings');

        if (! $plan->isEditable() && ! $hasOverride) {
            throw new DomainException('Commitments can only be removed while the plan is a draft.');
        }

        if ((int) $commitment->monthly_plan_id !== (int) $plan->id) {
            throw new DomainException('That commitment does not belong to this plan.');
        }

        $commitment->delete();
        $this->audit->record('monthly_plan.commitment_removed', $plan, ['commitment_id' => $commitment->id], null, null, $actor);
    }

    public function submitForApproval(MonthlyPlan $plan, User $actor): MonthlyPlan
    {
        if ($plan->commitments()->count() === 0) {
            throw ValidationException::withMessages(['plan' => 'Add at least one commitment before submitting the plan.']);
        }

        $this->assertCapacityOnSubmit($plan);

        $plan = $this->changePlanStatus($plan, 'pending_approval', null, $actor);
        $this->notifier->monthlyPlanSubmitted($plan);

        return $plan;
    }

    public function approvePlan(MonthlyPlan $plan, User $actor): MonthlyPlan
    {
        return $this->changePlanStatus($plan, 'active', null, $actor);
    }

    public function returnPlan(MonthlyPlan $plan, ?string $reason, User $actor): MonthlyPlan
    {
        return $this->changePlanStatus($plan, 'draft', $reason, $actor);
    }

    public function cancelPlan(MonthlyPlan $plan, ?string $reason, User $actor): MonthlyPlan
    {
        return $this->changePlanStatus($plan, 'cancelled', $reason, $actor);
    }

    /**
     * @param  array{carry_forward?: bool, variance_reasons?: array<int, string>}  $options
     */
    public function close(MonthlyPlan $plan, array $options, User $actor): MonthlyPlan
    {
        if (! $plan->isActive()) {
            throw new DomainException('Only an active plan can be closed.');
        }

        $carry = (bool) ($options['carry_forward'] ?? false);
        $reasons = (array) ($options['variance_reasons'] ?? []);
        $terminal = (array) config('monthly_plans.commitment_terminal', []);

        return DB::transaction(function () use ($plan, $carry, $reasons, $terminal, $actor): MonthlyPlan {
            $plan->load('commitments');
            $unfinished = $plan->commitments->reject(fn (MonthlyCommitment $c) => in_array($c->status, $terminal, true));

            $next = null;

            if ($carry && $unfinished->isNotEmpty()) {
                $next = $this->createCarryForwardPlan($plan, $unfinished->all(), $actor);
            }

            foreach ($unfinished as $c) {
                $reason = trim((string) ($reasons[$c->id] ?? $c->variance_reason ?? ''));

                if ($reason === '') {
                    throw ValidationException::withMessages([
                        "variance_reasons.{$c->id}" => 'Explain why this commitment was not completed.',
                    ]);
                }

                $c->forceFill([
                    'status' => 'missed',
                    'variance_reason' => $reason,
                ])->save();
            }

            $this->changePlanStatus($plan->fresh(), 'closed', null, $actor);
            $plan->forceFill(['closed_at' => now()])->save();

            $this->audit->record('monthly_plan.closed', $plan, null, [
                'carried_to' => $next?->plan_number,
                'missed' => $unfinished->count(),
            ], null, $actor);

            return $plan->fresh(['commitments']);
        });
    }

    public function startCommitment(MonthlyCommitment $commitment, User $actor): MonthlyCommitment
    {
        $this->assertDependenciesComplete($commitment);

        $res = $this->changeCommitmentStatus($commitment, 'in_progress', [], $actor);
        $this->syncTaskStatusOnStartOrCheckIn($res, $actor);

        return $res;
    }

    /**
     * @param  array{notes?: ?string}  $data
     */
    public function submitCommitment(MonthlyCommitment $commitment, array $data, User $actor): MonthlyCommitment
    {
        $commitment->load('evidence');
        $this->assertDependenciesComplete($commitment);

        if ($commitment->requires_evidence && $commitment->evidence->count() === 0) {
            throw ValidationException::withMessages(['evidence' => 'Upload at least one evidence file before submitting.']);
        }

        $notes = trim((string) ($data['notes'] ?? ''));

        if (config('monthly_plans.evidence.require_submission_notes', true) && $notes === '') {
            throw ValidationException::withMessages(['notes' => 'Add a short submission note.']);
        }

        $commitment = $this->changeCommitmentStatus($commitment, 'submitted', [
            'submission_notes' => $notes === '' ? null : $notes,
            'submitted_at' => now(),
            'submitted_by' => $actor->getKey(),
            'evidence_acknowledged_at' => null,
            'evidence_acknowledged_by' => null,
        ], $actor);

        $plan = $commitment->plan ?? MonthlyPlan::query()->find($commitment->monthly_plan_id);

        if ($plan !== null) {
            $this->notifier->monthlyCommitmentSubmitted($commitment, $plan);
        }

        return $commitment;
    }

    /**
     * @param  array{notes?: ?string, evidence_acknowledged?: bool|null}  $data
     */
    public function approveCommitment(MonthlyCommitment $commitment, array $data, User $actor): MonthlyCommitment
    {
        $commitment->load(['evidence', 'task']);

        if ($commitment->linkedTaskBlocksApprove()) {
            throw ValidationException::withMessages([
                'status' => 'The linked task is still open. Complete or cancel it before approving this commitment.',
            ]);
        }

        $needsAck = config('monthly_plans.evidence.require_evidence_acknowledged_on_approve', true)
            && ($commitment->requires_evidence || $commitment->evidence->isNotEmpty());

        if ($needsAck && ! ($data['evidence_acknowledged'] ?? false) && $commitment->evidence_acknowledged_at === null) {
            throw ValidationException::withMessages([
                'evidence_acknowledged' => 'Confirm you reviewed the evidence before approving.',
            ]);
        }

        $extra = [
            'review_notes' => $data['notes'] ?? null,
            'reviewed_at' => now(),
            'reviewed_by' => $actor->getKey(),
        ];

        if ($needsAck) {
            $extra['evidence_acknowledged_at'] = $commitment->evidence_acknowledged_at ?? now();
            $extra['evidence_acknowledged_by'] = $commitment->evidence_acknowledged_by ?? $actor->getKey();
        }

        $res = $this->changeCommitmentStatus($commitment, 'approved', $extra, $actor);
        $this->syncTaskStatusOnPartComplete($res, $actor);

        return $res;
    }

    /**
     * Mid-month progress without submitting for review.
     *
     * @param  array{progress_percent?: int|string|null, notes?: ?string}  $data
     */
    public function checkInCommitment(MonthlyCommitment $commitment, array $data, User $actor): MonthlyCommitment
    {
        if (! config('monthly_plans.check_in', true)) {
            throw new DomainException('Check-ins are disabled.');
        }

        $plan = $commitment->plan ?? throw new DomainException('Commitment has no plan.');

        if (! $plan->isActive()) {
            throw new DomainException('Check-ins are only allowed on an active plan.');
        }

        if ($commitment->isTerminal() || $commitment->status === 'submitted') {
            throw new DomainException('This commitment cannot take a check-in in its current status.');
        }

        $percent = $data['progress_percent'] ?? null;

        if ($percent === null || $percent === '') {
            throw ValidationException::withMessages(['progress_percent' => 'Enter progress as a percentage (0–100).']);
        }

        $percent = (int) $percent;

        if ($percent < 0 || $percent > 100) {
            throw ValidationException::withMessages(['progress_percent' => 'Progress must be between 0 and 100.']);
        }

        $notes = trim((string) ($data['notes'] ?? ''));

        return DB::transaction(function () use ($commitment, $percent, $notes, $actor, $plan): MonthlyCommitment {
            $commitment->forceFill([
                'progress_percent' => $percent,
                'check_in_notes' => $notes === '' ? null : $notes,
                'checked_in_at' => now(),
            ])->save();

            $this->audit->record(
                'monthly_plan.commitment_check_in',
                $plan,
                null,
                ['commitment_id' => $commitment->id, 'progress_percent' => $percent],
                $notes === '' ? null : $notes,
                $actor,
            );

            $this->syncTaskStatusOnStartOrCheckIn($commitment, $actor);

            return $commitment;
        });
    }

    /** @param array{actual_output?: ?string, actual_completed_date?: ?string} $data */
    public function updateActualResult(MonthlyCommitment $commitment, array $data, User $actor): MonthlyCommitment
    {
        $plan = $commitment->plan ?? throw new DomainException('Commitment has no plan.');

        if (! $plan->isActive() || $commitment->isTerminal()) {
            throw new DomainException('Actual results can only be updated on an active unfinished commitment.');
        }

        $commitment->forceFill([
            'actual_output' => trim((string) ($data['actual_output'] ?? '')) ?: null,
            'actual_completed_date' => $data['actual_completed_date'] ?? null,
        ])->save();

        $this->audit->record('monthly_plan.commitment_actual_updated', $plan, null, [
            'commitment_id' => $commitment->id,
            'actual_output' => $commitment->actual_output,
            'actual_completed_date' => $commitment->actual_completed_date?->toDateString(),
        ], null, $actor);

        return $commitment;
    }

    /**
     * Pull open tasks, deliverables, or meeting action items into draft/active commitments.
     *
     * @param  array{
     *     tasks?: list<array{
     *         task_id: int,
     *         parts?: list<array{
     *             start: string,
     *             end: string,
     *             label?: ?string,
     *             hours?: float|int|string|null,
     *             expected_output?: ?string,
     *             part_number?: ?int
     *         }>
     *     }>,
     *     task_ids?: list<int>,
     *     deliverable_ids?: list<int>,
     *     action_item_ids?: list<int>
     * }  $sources
     * @return list<MonthlyCommitment>
     */
    public function pullCommitments(MonthlyPlan $plan, array $sources, User $actor, ?string $dueDate = null): array
    {
        return DB::transaction(function () use ($plan, $sources, $actor, $dueDate): array {
            $plan = MonthlyPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();

            $amendingActive = $plan->isActive() && (bool) config('monthly_plans.mid_month_amendments', true);

            if (! $plan->isEditable() && ! $amendingActive) {
                throw new DomainException('Commitments can only be pulled while the plan is a draft (or via mid-month amendment when active).');
            }

            $created = [];
            $sort = (int) $plan->commitments()->max('sort_order');
            $targetDueDate = $dueDate ?: $plan->period_end?->toDateString();

            // 1. Process tasks payload (structured tasks with parts)
            $taskSources = (array) ($sources['tasks'] ?? []);

            if (! empty($sources['task_ids'])) {
                $existingTaskIds = collect($taskSources)->pluck('task_id')->all();
                foreach ((array) $sources['task_ids'] as $legacyTaskId) {
                    if (! in_array($legacyTaskId, $existingTaskIds, true)) {
                        $taskSources[] = [
                            'task_id' => $legacyTaskId,
                            'parts' => [
                                [
                                    'start' => $plan->period_start?->toDateString(),
                                    'end' => $targetDueDate,
                                    'label' => null,
                                ],
                            ],
                        ];
                    }
                }
            }

            foreach ($taskSources as $taskSpec) {
                $taskId = $taskSpec['task_id'] ?? null;
                if (! $taskId) {
                    continue;
                }

                $task = Task::query()->findOrFail($taskId);

                if (! $this->taskAccess->allows($actor, 'tasks.view', $task)) {
                    throw ValidationException::withMessages(['tasks' => 'You cannot link a task you cannot see.']);
                }

                $isEligible = $actor->can('monthly_plans.manage_settings')
                    || (! $plan->isEmployeePlan() && (int) $plan->owner_user_id === (int) $actor->id)
                    || ((int) $task->assignee_user_id === (int) $actor->id)
                    || ((int) $task->owner_user_id === (int) $actor->id)
                    || ((int) $task->reviewer_user_id === (int) $actor->id);

                if (! $isEligible) {
                    throw ValidationException::withMessages(['tasks' => 'You can only pull tasks that you are assigned to, own, or review.']);
                }

                if ($task->isClosed()) {
                    throw ValidationException::withMessages(['tasks' => "Task {$task->task_number} is closed and cannot be pulled into the plan."]);
                }

                if (! $plan->isEmployeePlan()) {
                    if ($plan->project_id !== null && (int) $task->project_id !== (int) $plan->project_id) {
                        throw ValidationException::withMessages(['tasks' => "Task {$task->task_number} does not belong to this plan's project."]);
                    }

                    if ($plan->project_id === null && $plan->organizational_unit_id !== null
                        && $task->organizational_unit_id !== null
                        && (int) $task->organizational_unit_id !== (int) $plan->organizational_unit_id) {
                        throw ValidationException::withMessages(['tasks' => "Task {$task->task_number} belongs to a different unit."]);
                    }
                }

                $existingCommitments = $plan->commitments()
                    ->where('task_id', $task->id)
                    ->get(['id', 'part_number', 'planned_start_date', 'planned_end_date']);

                $allRanges = [];
                foreach ($existingCommitments as $ec) {
                    if ($ec->planned_start_date && $ec->planned_end_date) {
                        $allRanges[] = [
                            'start' => $ec->planned_start_date->toDateString(),
                            'end' => $ec->planned_end_date->toDateString(),
                        ];
                    }
                }

                $parts = (array) ($taskSpec['parts'] ?? []);
                if (empty($parts)) {
                    $parts = [
                        [
                            'start' => $plan->period_start?->toDateString(),
                            'end' => $targetDueDate,
                            'label' => null,
                        ],
                    ];
                }

                $planStart = $plan->period_start?->toDateString();
                $planEnd = $plan->period_end?->toDateString();
                $taskStart = $task->start_date?->toDateString();
                $taskDue = $task->due_date?->toDateString();

                foreach ($parts as $part) {
                    $start = $part['start'] ?? null;
                    $end = $part['end'] ?? null;

                    if (empty($start) || empty($end)) {
                        throw ValidationException::withMessages(['tasks' => "Task {$task->task_number} parts must each have a start and end date."]);
                    }

                    $startStr = Carbon::parse($start)->toDateString();
                    $endStr = Carbon::parse($end)->toDateString();

                    if ($startStr > $endStr) {
                        throw ValidationException::withMessages(['tasks' => "Start date cannot be after finish date for task {$task->task_number}."]);
                    }

                    if (($planStart && $startStr < $planStart) || ($planEnd && $endStr > $planEnd)) {
                        throw ValidationException::withMessages(['tasks' => "Dates for task {$task->task_number} must fall within the plan period ({$planStart} to {$planEnd})."]);
                    }

                    if ($taskStart && $startStr < $taskStart) {
                        throw ValidationException::withMessages(['tasks' => "Start date cannot be before task start date ({$taskStart}) for task {$task->task_number}."]);
                    }

                    if ($taskDue && $endStr > $taskDue) {
                        throw ValidationException::withMessages(['tasks' => "Finish date cannot be after task due date ({$taskDue}) for task {$task->task_number}."]);
                    }

                    foreach ($allRanges as $range) {
                        if ($startStr <= $range['end'] && $range['start'] <= $endStr) {
                            throw ValidationException::withMessages(['tasks' => "Task {$task->task_number} has overlapping date ranges."]);
                        }
                    }
                    $allRanges[] = ['start' => $startStr, 'end' => $endStr];

                    $existingMaxPart = (int) $plan->commitments()->where('task_id', $task->id)->max('part_number');
                    $partNumber = isset($part['part_number']) && $part['part_number'] !== null
                        ? (int) $part['part_number']
                        : ($existingMaxPart + 1);

                    if ($plan->commitments()->where('task_id', $task->id)->where('part_number', $partNumber)->exists()) {
                        throw ValidationException::withMessages(['tasks' => "Part {$partNumber} for task {$task->task_number} already exists in this plan."]);
                    }

                    $sort++;
                    $partLabel = ! empty($part['label']) ? trim((string) $part['label']) : null;
                    $commitmentAssigneeId = ((int) $task->assignee_user_id === (int) $actor->id)
                        ? $task->assignee_user_id
                        : $actor->id;

                    $created[] = $this->saveCommitment($plan, null, [
                        'title' => $task->title,
                        'description' => $task->description,
                        'expected_output' => ! empty($part['expected_output']) ? trim((string) $part['expected_output']) : ($task->expected_output ?: $task->title),
                        'assignee_user_id' => $commitmentAssigneeId,
                        'priority' => $task->priority ?: 'medium',
                        'due_date' => $endStr,
                        'planned_start_date' => $startStr,
                        'planned_end_date' => $endStr,
                        'part_number' => $partNumber,
                        'part_label' => $partLabel,
                        'estimated_hours' => isset($part['hours']) && $part['hours'] !== '' ? $part['hours'] : ($task->estimated_hours ?? null),
                        'task_id' => $task->id,
                        'source' => 'task_pull',
                        'requires_evidence' => false,
                        'amendment_note' => $amendingActive ? 'Pulled from open task '.$task->task_number.($partLabel ? ' ('.$partLabel.')' : '') : null,
                        'sort_order' => $sort,
                    ], $actor);
                }
            }

            // 2. Deliverables
            foreach ((array) ($sources['deliverable_ids'] ?? []) as $deliverableId) {
                $deliverable = ProjectDeliverable::query()->findOrFail($deliverableId);

                if ($plan->commitments()->where('project_deliverable_id', $deliverable->id)->exists()) {
                    continue;
                }

                $sort++;
                $created[] = $this->saveCommitment($plan, null, [
                    'title' => $deliverable->title,
                    'description' => $deliverable->description,
                    'priority' => 'medium',
                    'due_date' => $dueDate ?: ($deliverable->due_date?->toDateString() ?? $plan->period_end?->toDateString()),
                    'project_deliverable_id' => $deliverable->id,
                    'requires_evidence' => true,
                    'amendment_note' => $amendingActive ? 'Pulled from deliverable' : null,
                    'sort_order' => $sort,
                ], $actor);
            }

            // 3. Action items
            foreach ((array) ($sources['action_item_ids'] ?? []) as $actionItemId) {
                $item = MeetingActionItem::query()->with('meeting')->findOrFail($actionItemId);

                if ($item->status !== 'open') {
                    continue;
                }

                if ($plan->commitments()->where('meeting_id', $item->meeting_id)->where('title', $item->title)->exists()) {
                    continue;
                }

                $sort++;
                $created[] = $this->saveCommitment($plan, null, [
                    'title' => $item->title,
                    'description' => $item->notes,
                    'assignee_user_id' => $item->owner_user_id ?: $plan->owner_user_id,
                    'priority' => 'medium',
                    'due_date' => $dueDate ?: ($item->due_date?->toDateString() ?? $plan->period_end?->toDateString()),
                    'meeting_id' => $item->meeting_id,
                    'task_id' => $item->task_id,
                    'requires_evidence' => false,
                    'amendment_note' => $amendingActive ? 'Pulled from meeting action item' : null,
                    'sort_order' => $sort,
                ], $actor);
            }

            return $created;
        });
    }

    private function syncTaskStatusOnStartOrCheckIn(MonthlyCommitment $commitment, User $actor): void
    {
        if ($commitment->source !== 'task_pull' || $commitment->task_id === null) {
            return;
        }

        $task = $commitment->relationLoaded('task') ? $commitment->task : Task::query()->find($commitment->task_id);

        if ($task === null) {
            return;
        }

        // Only when the person pulling the task is its assignee
        $plan = $commitment->relationLoaded('plan') ? $commitment->plan : MonthlyPlan::query()->find($commitment->monthly_plan_id);
        if ((int) $commitment->assignee_user_id !== (int) $task->assignee_user_id
            || ($plan && (int) $plan->owner_user_id !== (int) $task->assignee_user_id)) {
            return;
        }

        $initialStatus = $this->statuses->initial('task') ?? 'todo';
        if ($task->status !== $initialStatus && $task->status !== 'todo') {
            return;
        }

        $assigneeUser = $task->relationLoaded('assignee') ? $task->assignee : User::query()->find($task->assignee_user_id);
        if (! $assigneeUser) {
            return;
        }

        DB::afterCommit(function () use ($task, $assigneeUser): void {
            try {
                $this->tasks->changeStatus($task, 'in_progress', null, $assigneeUser);
            } catch (Throwable $e) {
                $reason = $e instanceof ValidationException
                    ? (collect($e->errors())->flatten()->first() ?? $e->getMessage())
                    : $e->getMessage();

                session()->flash('warning', 'Task status was not updated: '.$reason);
            }
        });
    }

    private function syncTaskStatusOnPartComplete(MonthlyCommitment $commitment, User $actor): void
    {
        if ($commitment->source !== 'task_pull' || $commitment->task_id === null) {
            return;
        }

        $task = $commitment->relationLoaded('task') ? $commitment->task : Task::query()->find($commitment->task_id);

        if ($task === null) {
            return;
        }

        // Only when the person pulling the task is its assignee
        $plan = $commitment->relationLoaded('plan') ? $commitment->plan : MonthlyPlan::query()->find($commitment->monthly_plan_id);
        if ((int) $commitment->assignee_user_id !== (int) $task->assignee_user_id
            || ($plan && (int) $plan->owner_user_id !== (int) $task->assignee_user_id)) {
            return;
        }

        $totalParts = MonthlyCommitment::query()
            ->where('monthly_plan_id', $commitment->monthly_plan_id)
            ->where('task_id', $task->id)
            ->where('source', 'task_pull')
            ->count();

        $completedParts = MonthlyCommitment::query()
            ->where('monthly_plan_id', $commitment->monthly_plan_id)
            ->where('task_id', $task->id)
            ->where('source', 'task_pull')
            ->where('status', 'approved')
            ->count();

        // A middle part completed: No status change. Progress shows parts done / total parts.
        if ($completedParts < $totalParts) {
            return;
        }

        // Final part completed: in_review if the task has a reviewer, otherwise completed
        $targetStatus = $task->reviewer_user_id !== null ? 'in_review' : 'completed';

        if ($task->status === $targetStatus || $task->isClosed()) {
            return;
        }

        $assigneeUser = $task->relationLoaded('assignee') ? $task->assignee : User::query()->find($task->assignee_user_id);
        if (! $assigneeUser) {
            return;
        }

        DB::afterCommit(function () use ($task, $targetStatus, $assigneeUser): void {
            try {
                $this->tasks->changeStatus($task, $targetStatus, null, $assigneeUser);
            } catch (Throwable $e) {
                $reason = $e instanceof ValidationException
                    ? (collect($e->errors())->flatten()->first() ?? $e->getMessage())
                    : $e->getMessage();

                session()->flash('warning', 'Task status was not updated: '.$reason);
            }
        });
    }

    /**
     * Unfinished commitments from the previous plan for the same scope (for "start from last month").
     *
     * @return list<array<string, mixed>>
     */
    public function previousUnfinishedCommitmentPayloads(MonthlyPlan|array $scope): array
    {
        if ($scope instanceof MonthlyPlan) {
            $projectId = $scope->project_id;
            $unitId = $scope->organizational_unit_id;
            $before = $scope->period_start?->toDateString();
        } else {
            $projectId = $scope['project_id'] ?? null;
            $unitId = $scope['organizational_unit_id'] ?? null;
            $before = $scope['period_start'] ?? null;
        }

        $q = MonthlyPlan::query()
            ->where('status', 'closed')
            ->when($before, fn ($query) => $query->where('period_start', '<', $before))
            ->orderByDesc('period_start');

        if (! empty($projectId)) {
            $q->where('project_id', $projectId);
        } else {
            $q->whereNull('project_id')->where('organizational_unit_id', $unitId);
        }

        $previous = $q->first();

        if ($previous === null) {
            return [];
        }

        $terminal = (array) config('monthly_plans.commitment_terminal', []);

        return $previous->commitments()
            ->where(function ($w) use ($terminal): void {
                $w->whereNotIn('status', $terminal)->orWhere('status', 'missed');
            })
            ->orderBy('sort_order')
            ->get()
            ->map(fn (MonthlyCommitment $c) => [
                'title' => $c->title,
                'description' => $c->description,
                'expected_output' => $c->expected_output,
                'assignee_user_id' => $c->assignee_user_id,
                'priority' => $c->priority,
                'due_date' => null,
                'estimated_hours' => $c->estimated_hours,
                'task_id' => $c->task_id,
                'project_deliverable_id' => $c->project_deliverable_id,
                'meeting_id' => $c->meeting_id,
                'requires_evidence' => $c->requires_evidence,
                'carried_from_commitment_id' => $c->id,
            ])
            ->all();
    }

    /**
     * @param  array{notes?: ?string}  $data
     */
    public function returnCommitment(MonthlyCommitment $commitment, array $data, User $actor): MonthlyCommitment
    {
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($notes === '') {
            throw ValidationException::withMessages(['notes' => 'Explain what needs to change.']);
        }

        return $this->changeCommitmentStatus($commitment, 'returned', [
            'review_notes' => $notes,
            'reviewed_at' => now(),
            'reviewed_by' => $actor->getKey(),
        ], $actor);
    }

    /**
     * @param  array{reason?: ?string}  $data
     */
    public function missCommitment(MonthlyCommitment $commitment, array $data, User $actor): MonthlyCommitment
    {
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A variance reason is required.']);
        }

        return $this->changeCommitmentStatus($commitment, 'missed', [
            'variance_reason' => $reason,
        ], $actor);
    }

    public function addEvidence(MonthlyCommitment $commitment, UploadedFile $file, string $title, User $actor): MonthlyCommitmentEvidence
    {
        $plan = $commitment->plan;

        if ($plan === null || ! $plan->isActive()) {
            throw new DomainException('Evidence can only be uploaded on an active plan.');
        }

        if ($commitment->isTerminal()) {
            throw new DomainException('This commitment is already finished.');
        }

        $path = $file->store('monthly-plans/'.$plan->id.'/commitments/'.$commitment->id, 'local');

        return DB::transaction(function () use ($commitment, $file, $title, $path, $actor): MonthlyCommitmentEvidence {
            $evidence = MonthlyCommitmentEvidence::query()->create([
                'monthly_commitment_id' => $commitment->id,
                'title' => $title,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize() ?: 0,
                'uploaded_by' => $actor->getKey(),
            ]);

            $this->audit->record('monthly_plan.evidence_added', $commitment->plan, null, ['evidence_id' => $evidence->id], null, $actor);

            return $evidence;
        });
    }

    public function removeEvidence(MonthlyCommitment $commitment, MonthlyCommitmentEvidence $evidence, User $actor): void
    {
        if ((int) $evidence->monthly_commitment_id !== (int) $commitment->id) {
            throw new DomainException('That file does not belong to this commitment.');
        }

        if ($commitment->status === 'submitted' || $commitment->isTerminal()) {
            throw new DomainException('Evidence cannot be removed after submission.');
        }

        $evidence->delete();
        $this->audit->record('monthly_plan.evidence_removed', $commitment->plan, ['evidence_id' => $evidence->id], null, null, $actor);
    }

    private function changePlanStatus(MonthlyPlan $plan, string $to, ?string $reason, User $actor): MonthlyPlan
    {
        $from = $plan->status;
        $this->statuses->assertAllowed('monthly_plan', $from, $to);
        $this->workflow->assertTransition('monthly_plan', $from, $to, [
            'reviewer_user_id' => $plan->reviewer_user_id,
            'organizational_unit_id' => $plan->organizational_unit_id,
        ]);

        if (in_array($to, (array) config('monthly_plans.statuses.reason_required', []), true) && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for this status.']);
        }

        $plan = DB::transaction(function () use ($plan, $from, $to, $reason, $actor): MonthlyPlan {
            $plan->forceFill(['status' => $to])->save();

            MonthlyPlanStatusHistory::query()->create([
                'monthly_plan_id' => $plan->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason ?: null,
                'changed_by' => $actor->getKey(),
            ]);

            $this->audit->record('monthly_plan.status_changed', $plan, ['status' => $from], ['status' => $to, 'reason' => $reason], null, $actor);

            return $plan;
        });

        $this->workflow->afterTransition('monthly_plan', $plan, $from, $to, $actor, ['reason' => $reason]);

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function changeCommitmentStatus(MonthlyCommitment $commitment, string $to, array $extra, User $actor): MonthlyCommitment
    {
        $plan = $commitment->plan ?? throw new DomainException('Commitment has no plan.');

        if (! $plan->isActive()) {
            throw new DomainException('Commitment progress is only allowed on an active plan.');
        }

        $from = $commitment->status;
        $allowed = (array) (config('monthly_plans.commitment_transitions')[$from] ?? []);

        if (! in_array($to, $allowed, true)) {
            throw new DomainException("Cannot move a commitment from {$from} to {$to}.");
        }

        return DB::transaction(function () use ($commitment, $from, $to, $extra, $actor, $plan): MonthlyCommitment {
            $commitment->forceFill(['status' => $to, ...$extra])->save();
            $this->audit->record('monthly_plan.commitment_status', $plan, ['id' => $commitment->id, 'status' => $from], ['status' => $to], null, $actor);

            return $commitment;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createCommitment(MonthlyPlan $plan, array $data, User $actor, int $sort): MonthlyCommitment
    {
        $this->assertCommitmentLinks($plan, $data, $actor);

        $commitment = MonthlyCommitment::query()->create([
            'monthly_plan_id' => $plan->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'expected_output' => $data['expected_output'] ?? $data['title'],
            'actual_output' => $data['actual_output'] ?? null,
            'actual_completed_date' => $data['actual_completed_date'] ?? null,
            'assignee_user_id' => empty($data['assignee_user_id']) ? $plan->owner_user_id : $data['assignee_user_id'],
            'priority' => $data['priority'] ?? 'medium',
            'due_date' => $data['due_date'] ?? $plan->period_end?->toDateString(),
            'planned_start_date' => $data['planned_start_date'] ?? null,
            'planned_end_date' => $data['planned_end_date'] ?? null,
            'part_number' => $data['part_number'] ?? null,
            'part_label' => $data['part_label'] ?? null,
            'source' => $data['source'] ?? 'manual',
            'estimated_hours' => $this->blankToNull($data['estimated_hours'] ?? null),
            'task_id' => empty($data['task_id']) ? null : $data['task_id'],
            'project_deliverable_id' => empty($data['project_deliverable_id']) ? null : $data['project_deliverable_id'],
            'meeting_id' => empty($data['meeting_id']) ? null : $data['meeting_id'],
            'requires_evidence' => (bool) ($data['requires_evidence'] ?? false),
            'amendment_note' => $this->blankToNull($data['amendment_note'] ?? null),
            'status' => 'planned',
            'sort_order' => $data['sort_order'] ?? $sort,
            'carried_from_commitment_id' => $data['carried_from_commitment_id'] ?? null,
        ]);

        $this->syncResponsibleEmployees($commitment, $data);

        return $commitment;
    }

    /** @param array<string, mixed> $data */
    private function syncResponsibleEmployees(MonthlyCommitment $commitment, array $data): void
    {
        if (! array_key_exists('responsible_employee_ids', $data)) {
            return;
        }

        $ids = collect((array) $data['responsible_employee_ids'])
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($commitment->assignee_user_id !== null && ! in_array((int) $commitment->assignee_user_id, $ids, true)) {
            array_unshift($ids, (int) $commitment->assignee_user_id);
        }

        $commitment->responsibleEmployees()->sync($ids);
    }

    private function assertDependenciesComplete(MonthlyCommitment $commitment): void
    {
        if ($commitment->hasOpenDependencies()) {
            throw ValidationException::withMessages([
                'dependencies' => 'Complete all dependent commitments before starting or submitting this commitment.',
            ]);
        }
    }

    public function addDependency(MonthlyCommitment $commitment, MonthlyCommitment $dependsOn, User $actor): void
    {
        if ((int) $commitment->monthly_plan_id !== (int) $dependsOn->monthly_plan_id) {
            throw ValidationException::withMessages(['depends_on_commitment_id' => 'Dependencies must belong to the same monthly plan.']);
        }

        if ((int) $commitment->id === (int) $dependsOn->id) {
            throw ValidationException::withMessages(['depends_on_commitment_id' => 'A commitment cannot depend on itself.']);
        }

        if ($this->dependencyReaches($dependsOn, $commitment)) {
            throw ValidationException::withMessages(['depends_on_commitment_id' => 'That dependency would create a circular dependency.']);
        }

        $commitment->dependencies()->firstOrCreate(
            ['depends_on_commitment_id' => $dependsOn->id],
            ['created_by' => $actor->getKey()],
        );

        $this->audit->record('monthly_plan.commitment_dependency_added', $commitment->plan, null, [
            'commitment_id' => $commitment->id,
            'depends_on_commitment_id' => $dependsOn->id,
        ], null, $actor);
    }

    public function removeDependency(MonthlyCommitment $commitment, MonthlyCommitmentDependency $dependency, User $actor): void
    {
        if ((int) $dependency->monthly_commitment_id !== (int) $commitment->id) {
            throw new DomainException('That dependency does not belong to this commitment.');
        }

        $dependency->delete();
        $this->audit->record('monthly_plan.commitment_dependency_removed', $commitment->plan, [
            'commitment_id' => $commitment->id,
            'depends_on_commitment_id' => $dependency->depends_on_commitment_id,
        ], null, null, $actor);
    }

    private function dependencyReaches(MonthlyCommitment $from, MonthlyCommitment $target, array $visited = []): bool
    {
        if (in_array((int) $from->id, $visited, true)) {
            return false;
        }

        $visited[] = (int) $from->id;

        foreach ($from->dependencies()->get() as $dependency) {
            if ((int) $dependency->depends_on_commitment_id === (int) $target->id
                || $this->dependencyReaches($dependency->dependsOn, $target, $visited)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<MonthlyCommitment>  $unfinished
     */
    private function createCarryForwardPlan(MonthlyPlan $source, array $unfinished, User $actor): MonthlyPlan
    {
        $nextStart = Carbon::parse($source->period_end->toDateString())->addDay()->startOfMonth();
        $nextEnd = $nextStart->copy()->endOfMonth();

        $data = [
            'title' => $source->title ? 'Carry-forward: '.$source->title : null,
            'notes' => 'Carried forward from '.$source->plan_number,
            'period_start' => $nextStart->toDateString(),
            'period_end' => $nextEnd->toDateString(),
            'organizational_unit_id' => $source->project_id ? null : $source->organizational_unit_id,
            'project_id' => $source->project_id,
            'owner_user_id' => $source->owner_user_id,
            'reviewer_user_id' => $source->reviewer_user_id,
            'capacity_hours_per_assignee' => $source->capacity_hours_per_assignee,
            'commitments' => [],
        ];

        // Re-assert scope using inherited fields.
        if ($source->project_id) {
            $data['organizational_unit_id'] = null;
            $data['project_id'] = $source->project_id;
        }

        $plan = $this->create($data, $actor);

        foreach ($unfinished as $i => $c) {
            $copy = $this->createCommitment($plan, [
                'title' => $c->title,
                'description' => $c->description,
                'expected_output' => $c->expected_output,
                'assignee_user_id' => $c->assignee_user_id,
                'priority' => $c->priority,
                'due_date' => $nextEnd->toDateString(),
                'estimated_hours' => $c->estimated_hours,
                'task_id' => $c->task_id,
                'project_deliverable_id' => $c->project_deliverable_id,
                'meeting_id' => $c->meeting_id,
                'requires_evidence' => $c->requires_evidence,
                'carried_from_commitment_id' => $c->id,
                'sort_order' => $i,
            ], $actor, $i);

            $c->forceFill(['carried_to_commitment_id' => $copy->id])->save();
        }

        return $plan->load('commitments');
    }

    private function assertCapacityOnSubmit(MonthlyPlan $plan): void
    {
        if ($plan->capacity_hours_per_assignee === null) {
            return;
        }

        $plan->loadMissing('commitments');
        $metrics = $this->metrics->for($plan);

        if (! $metrics['over_capacity']) {
            return;
        }

        if (config('monthly_plans.capacity.hard_block_on_plan_submit_when_over', false)) {
            throw ValidationException::withMessages([
                'capacity_hours_per_assignee' => 'One or more assignees exceed this plan\'s capacity hours. Reduce estimated hours or raise capacity before submitting.',
            ]);
        }

        // Soft warn: still allow submit; the UI surfaces over_capacity from metrics.
        if (config('monthly_plans.capacity.warn_on_plan_submit_when_over', true)) {
            // no-op server-side; flash/metrics handle visibility
        }
    }

    private function blankToNull(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertExactlyOneScope(array &$data): void
    {
        $scope = $data['plan_scope'] ?? null;
        if (! $scope) {
            $scope = ! empty($data['project_id']) ? 'project' : 'unit';
            $data['plan_scope'] = $scope;
        }

        if ($scope === 'employee') {
            $ownerId = $data['owner_user_id'] ?? null;
            if (empty($data['organizational_unit_id']) && $ownerId) {
                $unitId = EmployeeProfile::query()->where('user_id', $ownerId)->value('organizational_unit_id');
                if ($unitId) {
                    $data['organizational_unit_id'] = $unitId;
                }
            }
            $data['project_id'] = null;

            return;
        }

        $unit = ! empty($data['organizational_unit_id']);
        $project = ! empty($data['project_id']);

        if ($unit === $project) {
            throw ValidationException::withMessages([
                'organizational_unit_id' => 'Choose either an organizational unit or a project, not both or neither.',
                'project_id' => 'Choose either an organizational unit or a project, not both or neither.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * A monthly plan always spans exactly one calendar month: the period snaps to the
     * first/last day of the month containing period_start. Callers may still send an
     * explicit period_end, but it is clamped inside that same month.
     */
    private function normalizePeriod(array &$data): void
    {
        if (empty($data['period_start'])) {
            throw ValidationException::withMessages(['period_start' => 'Choose the start of the reporting month.']);
        }

        $start = Carbon::parse($data['period_start'])->startOfMonth();
        $end = empty($data['period_end'])
            ? $start->copy()->endOfMonth()
            : Carbon::parse($data['period_end']);

        if ($end->lt($start)) {
            throw ValidationException::withMessages(['period_end' => 'The period end must be on or after the start.']);
        }

        if ($end->month !== $start->month || $end->year !== $start->year) {
            throw ValidationException::withMessages([
                'period_end' => 'A monthly plan must end within the same month it starts.',
            ]);
        }

        $data['period_start'] = $start->toDateString();
        $data['period_end'] = $end->toDateString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertNoDuplicatePeriod(array $data, ?int $ignoreId = null): void
    {
        $q = MonthlyPlan::query()
            ->where('period_start', $data['period_start'])
            ->whereNotIn('status', ['cancelled']);

        if ($ignoreId !== null) {
            $q->whereKeyNot($ignoreId);
        }

        $scope = $data['plan_scope'] ?? (! empty($data['project_id']) ? 'project' : 'unit');

        if ($scope === 'employee') {
            $ownerId = $data['owner_user_id'] ?? null;
            $q->where('plan_scope', 'employee')->where('owner_user_id', $ownerId);
        } elseif (! empty($data['project_id'])) {
            $q->where('project_id', $data['project_id']);
        } else {
            $q->where('plan_scope', 'unit')
                ->whereNull('project_id')
                ->where('organizational_unit_id', $data['organizational_unit_id'] ?? null);
        }

        if ($q->exists()) {
            throw ValidationException::withMessages([
                'period_start' => 'An active or draft plan already exists for this scope and month.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertCommitmentLinks(MonthlyPlan $plan, array $data, User $actor): void
    {
        if (! empty($data['task_id'])) {
            $task = Task::query()->findOrFail($data['task_id']);

            if (! $this->taskAccess->allows($actor, 'tasks.view', $task)) {
                throw ValidationException::withMessages(['task_id' => 'You cannot link a task you cannot see.']);
            }

            if (! $plan->isEmployeePlan()) {
                if ($plan->project_id !== null && (int) $task->project_id !== (int) $plan->project_id) {
                    throw ValidationException::withMessages(['task_id' => 'That task does not belong to this plan\'s project.']);
                }

                if ($plan->project_id === null && $plan->organizational_unit_id !== null
                    && $task->organizational_unit_id !== null
                    && (int) $task->organizational_unit_id !== (int) $plan->organizational_unit_id) {
                    throw ValidationException::withMessages(['task_id' => 'That task belongs to a different unit.']);
                }
            }
        }

        if (! empty($data['project_deliverable_id'])) {
            $deliverable = ProjectDeliverable::query()->findOrFail($data['project_deliverable_id']);

            if ($plan->project_id === null || (int) $deliverable->project_id !== (int) $plan->project_id) {
                throw ValidationException::withMessages(['project_deliverable_id' => 'Deliverables can only be linked on a project-scoped plan.']);
            }
        }

        if (! empty($data['meeting_id'])) {
            $meeting = Meeting::query()->findOrFail($data['meeting_id']);

            if (! $plan->isEmployeePlan()) {
                if ($plan->project_id !== null && $meeting->project_id !== null && (int) $meeting->project_id !== (int) $plan->project_id) {
                    throw ValidationException::withMessages(['meeting_id' => 'That meeting belongs to a different project.']);
                }

                if ($plan->project_id === null && $plan->organizational_unit_id !== null
                    && $meeting->organizational_unit_id !== null
                    && (int) $meeting->organizational_unit_id !== (int) $plan->organizational_unit_id) {
                    throw ValidationException::withMessages(['meeting_id' => 'That meeting belongs to a different unit.']);
                }
            }
        }
    }
}
