<?php

namespace App\Services\Tasks;

use App\Authorization\AccessResolver;
use App\Models\CrmSchoolChecklistItem;
use App\Models\Project;
use App\Models\Status;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\TaskCategory;
use App\Models\TaskChecklistItem;
use App\Models\TaskComment;
use App\Models\TaskDeadlineChange;
use App\Models\TaskDependency;
use App\Models\TaskStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Crm\SchoolOnboardingService;
use App\Services\IdSequenceService;
use App\Services\Notifications\OperationalNotifier;
use App\Services\Projects\ProjectAccess;
use App\Services\Projects\ProjectService;
use App\Services\Projects\ProjectTaskEscalationService;
use App\Services\StatusTransitions;
use App\Services\Workflow\WorkflowEngine;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class TaskService
{
    // due_date is deliberately not here after creation: it only changes through a recorded deadline change.
    private const DETAIL_FIELDS = ['title', 'description', 'expected_output', 'milestone_id', 'deliverable_id', 'parent_task_id', 'priority', 'start_date'];

    private const PEOPLE_FIELDS = ['owner_user_id', 'assignee_user_id'];

    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
        private readonly AuditTrail $audit,
        private readonly ProjectAccess $projectAccess,
        private readonly AccessResolver $access,
        private readonly ProjectService $projects,
        private readonly TaskAccess $taskAccess,
        private readonly OperationalNotifier $notifier,
        private readonly WorkflowEngine $workflow,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated fields incl. project_id (optional) and organizational_unit_id (standalone tasks)
     */
    public function create(array $data, User $actor): Task
    {
        $project = empty($data['project_id']) ? null : Project::query()->findOrFail($data['project_id']);

        if ($project !== null) {
            $this->assertProjectOpen($project);
            $this->assertProjectDates($project, $data['start_date'] ?? null, $data['due_date'] ?? null);
            $data['organizational_unit_id'] = $project->organizational_unit_id;
        } elseif (empty($data['organizational_unit_id'])) {
            throw ValidationException::withMessages(['organizational_unit_id' => 'Choose a unit for a task without a project.']);
        }

        $data['owner_user_id'] = $data['owner_user_id'] ?? $actor->getKey();

        $this->assertActiveUser($data['owner_user_id'], 'owner_user_id', true);
        $this->assertAssignee($project, $data['assignee_user_id'] ?? null);

        if (! empty($data['reviewer_user_id'])) {
            if (! $this->taskAccess->canAssignReviewer($actor, null)) {
                throw new AuthorizationException('You do not have permission to assign a task reviewer.');
            }
            $this->assertReviewer($project, (int) $data['organizational_unit_id'], $data['reviewer_user_id'], $data['assignee_user_id'] ?? null);
        }

        $this->assertCollaborators($project, $data['collaborator_ids'] ?? []);
        $this->assertLinks($project, $data);
        $this->assertParentTask($project, (int) $data['organizational_unit_id'], $data['parent_task_id'] ?? null, null, $data['due_date'] ?? null);

        $draft = new Task([
            'project_id' => $project?->id,
            'organizational_unit_id' => (int) $data['organizational_unit_id'],
            'owner_user_id' => $data['owner_user_id'],
            'assignee_user_id' => $data['assignee_user_id'] ?? null,
            'reviewer_user_id' => $data['reviewer_user_id'] ?? null,
        ]);
        if ($project !== null) {
            $draft->setRelation('project', $project);
        }

        $canEstimateDraft = $this->taskAccess->canEstimate($actor, $draft);
        $hasCategoryInput = ! empty($data['task_category_id']);
        $hasExplicitWeight = isset($data['progress_weight']) && $data['progress_weight'] !== '';
        $hasNonDefaultWeight = $hasExplicitWeight && (int) $data['progress_weight'] !== 1;
        $hasEstimatedHours = isset($data['estimated_hours']) && $data['estimated_hours'] !== '';

        if (($hasCategoryInput || $hasNonDefaultWeight || $hasEstimatedHours) && ! $canEstimateDraft) {
            throw new AuthorizationException('Only an eligible reviewer or estimator may set task category, weight or estimated hours.');
        }

        [$categoryId, $progressWeight, $weightSource] = ($canEstimateDraft && ($hasCategoryInput || $hasExplicitWeight))
            ? $this->resolveWeightSnapshot($data['task_category_id'] ?? null, $hasExplicitWeight ? (int) $data['progress_weight'] : null, null)
            : [null, 1, null];

        $estimatedHours = ($canEstimateDraft && $hasEstimatedHours) ? $data['estimated_hours'] : null;

        $task = DB::transaction(function () use ($data, $project, $actor, $categoryId, $progressWeight, $weightSource, $estimatedHours): Task {
            $initial = $this->statuses->initial('task');

            $isRecurring = (bool) ($data['is_recurring'] ?? false);
            $recurrencePattern = $isRecurring ? ($data['recurrence_pattern'] ?? null) : null;
            $recurrenceInterval = $isRecurring ? max(1, (int) ($data['recurrence_interval'] ?? 1)) : 1;
            $recurrenceDaysOfWeek = $isRecurring ? ($data['recurrence_days_of_week'] ?? null) : null;
            $recurrenceEndsAt = $isRecurring ? ($data['recurrence_ends_at'] ?? null) : null;

            $nextRecurrenceDate = null;
            if ($isRecurring && $recurrencePattern !== null) {
                $baseDate = Carbon::parse($data['due_date'] ?? $data['start_date'] ?? Carbon::today());
                $nextDate = $this->calculateNextRecurrenceDate($recurrencePattern, $recurrenceInterval, $baseDate, $recurrenceDaysOfWeek);
                if ($recurrenceEndsAt === null || $nextDate->lte(Carbon::parse($recurrenceEndsAt))) {
                    $nextRecurrenceDate = $nextDate->toDateString();
                }
            }

            $task = Task::query()->create([
                ...Arr::only($data, [...self::DETAIL_FIELDS, ...self::PEOPLE_FIELDS, 'organizational_unit_id', 'due_date']),
                'reviewer_user_id' => $data['reviewer_user_id'] ?? null,
                'task_category_id' => $categoryId,
                'progress_weight' => $progressWeight,
                'weight_source' => $weightSource,
                'estimated_hours' => $estimatedHours,
                'original_due_date' => $data['due_date'],
                'project_id' => $project?->id,
                'task_number' => $this->ids->next('task'),
                'status' => $initial,
                'created_by' => $actor->getKey(),
                'is_recurring' => $isRecurring,
                'recurrence_pattern' => $recurrencePattern,
                'recurrence_interval' => $recurrenceInterval,
                'recurrence_days_of_week' => $recurrenceDaysOfWeek,
                'recurrence_ends_at' => $recurrenceEndsAt,
                'next_recurrence_date' => $nextRecurrenceDate,
            ]);

            if (! empty($task->parent_task_id)) {
                $this->clearParentDirectWeight((int) $task->parent_task_id);
            }

            $task->collaborators()->sync($this->collaboratorIds($data['collaborator_ids'] ?? [], $task));
            $this->access->flush();

            TaskStatusHistory::query()->create(['task_id' => $task->id, 'from_status' => null, 'to_status' => $initial, 'changed_by' => $actor->getKey()]);

            $after = $this->snapshot($task);
            $this->audit->record('task.created', $task, null, $after, null, $actor);

            if ($task->weight_source !== null || $task->estimated_hours !== null) {
                $this->audit->record('task.estimated', $task, null, $after, null, $actor);
            }

            return $task;
        });

        $this->notifier->taskAssigned($task, null, $actor);

        if ($task->reviewer_user_id !== null) {
            $notified = $this->notifier->taskReviewerAssigned($task, null, $actor);
            $this->audit->record(
                'task.reviewer_assigned',
                $task,
                ['reviewer_user_id' => null],
                ['reviewer_user_id' => (int) $task->reviewer_user_id, 'notified' => $notified],
                null,
                $actor,
            );
        }

        return $task;
    }

    /**
     * @param  array<string, mixed>  $data  details; owner / assignee only when the actor may assign.
     *                                      The due_date cannot be changed directly; use the deadline change workflow.
     */
    public function update(Task $task, array $data, User $actor): Task
    {
        $this->assertEditable($task);

        if (array_key_exists('owner_user_id', $data)) {
            $this->assertActiveUser($data['owner_user_id'], 'owner_user_id', true);
        }

        if (array_key_exists('assignee_user_id', $data)) {
            $this->assertAssignee($task->project, $data['assignee_user_id']);
        }

        $assignee = array_key_exists('assignee_user_id', $data) ? $data['assignee_user_id'] : $task->assignee_user_id;
        $incomingReviewer = array_key_exists('reviewer_user_id', $data) ? ($data['reviewer_user_id'] ?: null) : $task->reviewer_user_id;
        $reviewerChanged = array_key_exists('reviewer_user_id', $data)
            && (int) ($incomingReviewer ?? 0) !== (int) ($task->reviewer_user_id ?? 0);

        if ($reviewerChanged) {
            if (! $this->taskAccess->canAssignReviewer($actor, $task)) {
                throw new AuthorizationException('You do not have permission to change the reviewer on this task.');
            }
            $this->assertReviewer($task->project, (int) $task->organizational_unit_id, $incomingReviewer, $assignee);
        } elseif (array_key_exists('assignee_user_id', $data) && $incomingReviewer !== null && $assignee !== null && (int) $incomingReviewer === (int) $assignee) {
            throw ValidationException::withMessages(['reviewer_user_id' => 'The reviewer must be someone other than the assignee.']);
        }

        if (array_key_exists('collaborator_ids', $data)) {
            $this->assertCollaborators($task->project, $data['collaborator_ids'] ?? []);
        }

        $this->assertLinks($task->project, $data);

        $parentChanged = array_key_exists('parent_task_id', $data) && (int) ($data['parent_task_id'] ?: 0) !== (int) ($task->parent_task_id ?: 0);

        // Only a real change of parent is checked again; an unchanged parent must not block unrelated edits.
        if ($parentChanged) {
            $this->assertParentTask($task->project, (int) $task->organizational_unit_id, $data['parent_task_id'], $task, $task->due_date?->toDateString());
        }

        if ($task->project !== null && array_key_exists('start_date', $data)) {
            $this->assertProjectDates($task->project, $data['start_date'] ?? null, null);
        }

        // due_date must not be changed directly; deadline changes go through requestDeadlineChange().
        // An empty value is a blank form field, not an attempted change, so it must not block the update.
        if (filled($data['due_date'] ?? null)) {
            throw ValidationException::withMessages(['due_date' => 'The deadline cannot be changed directly. Use the deadline change request workflow.']);
        }

        $hasSubtasks = $task->subtasks()->exists();
        $catSent = array_key_exists('task_category_id', $data);
        $catChanged = $catSent && (int) ($data['task_category_id'] ?: 0) !== (int) ($task->task_category_id ?: 0);
        $weightSent = array_key_exists('progress_weight', $data) && $data['progress_weight'] !== null && $data['progress_weight'] !== '';
        $weightChanged = $weightSent && (
            (int) $data['progress_weight'] !== (int) $task->progress_weight
            || ($task->weight_source === null && $this->taskAccess->canEstimate($actor, $task))
        );

        $hoursSent = array_key_exists('estimated_hours', $data);
        $incomingHoursBlank = ! $hoursSent || $data['estimated_hours'] === null || $data['estimated_hours'] === '';
        $currentHoursBlank = $task->estimated_hours === null;
        $hoursChanged = $hoursSent && (
            $incomingHoursBlank !== $currentHoursBlank
            || (! $incomingHoursBlank && round((float) $data['estimated_hours'], 2) !== round((float) $task->estimated_hours, 2))
        );

        if ($hasSubtasks && ($catChanged || ($weightSent && ((int) $data['progress_weight'] !== (int) $task->progress_weight || ! empty($data['task_category_id']))))) {
            throw ValidationException::withMessages([
                'progress_weight' => 'Parent task weight is rolled up automatically from its subtasks and cannot be set directly.',
            ]);
        }

        $touchesEstimate = $catChanged || $weightChanged || $hoursChanged;
        if ($touchesEstimate && ! $this->taskAccess->canEstimate($actor, $task)) {
            throw new AuthorizationException('Only an eligible reviewer or estimator may set task category, weight or estimated hours.');
        }

        $previousAssignee = $task->assignee_user_id;
        $previousReviewer = $task->reviewer_user_id;

        $task = DB::transaction(function () use ($task, $data, $actor, $reviewerChanged, $incomingReviewer, $parentChanged, $touchesEstimate, $hasSubtasks, $catSent, $weightSent, $hoursChanged, $incomingHoursBlank): Task {
            $before = $this->snapshot($task);

            $task->fill(Arr::only($data, [...self::DETAIL_FIELDS, ...self::PEOPLE_FIELDS]));

            if ($reviewerChanged) {
                $task->reviewer_user_id = $incomingReviewer;
            }

            if ($touchesEstimate) {
                if (! $hasSubtasks && ($catSent || $weightSent)) {
                    [$categoryId, $progressWeight, $weightSource] = $this->resolveWeightSnapshot(
                        $catSent ? ($data['task_category_id'] ?: null) : $task->task_category_id,
                        $weightSent ? (int) $data['progress_weight'] : null,
                        $task,
                    );
                    $task->task_category_id = $categoryId;
                    $task->progress_weight = $progressWeight;
                    $task->weight_source = $weightSource;
                }

                if ($hoursChanged) {
                    $task->estimated_hours = $incomingHoursBlank ? null : $data['estimated_hours'];
                }
            }

            if (array_key_exists('is_recurring', $data)) {
                $isRecurring = (bool) ($data['is_recurring'] ?? false);
                $task->is_recurring = $isRecurring;
                if ($isRecurring) {
                    $task->recurrence_pattern = $data['recurrence_pattern'] ?? $task->recurrence_pattern;
                    $task->recurrence_interval = max(1, (int) ($data['recurrence_interval'] ?? $task->recurrence_interval ?? 1));
                    $task->recurrence_days_of_week = $data['recurrence_days_of_week'] ?? $task->recurrence_days_of_week;
                    $task->recurrence_ends_at = $data['recurrence_ends_at'] ?? $task->recurrence_ends_at;

                    if ($task->next_recurrence_date === null && $task->recurrence_pattern !== null) {
                        $baseDate = Carbon::parse($task->due_date ?? $task->start_date ?? Carbon::today());
                        $nextDate = $this->calculateNextRecurrenceDate($task->recurrence_pattern, (int) $task->recurrence_interval, $baseDate, $task->recurrence_days_of_week);
                        if ($task->recurrence_ends_at === null || $nextDate->lte(Carbon::parse($task->recurrence_ends_at))) {
                            $task->next_recurrence_date = $nextDate->toDateString();
                        }
                    }
                } else {
                    $task->recurrence_pattern = null;
                    $task->recurrence_interval = 1;
                    $task->recurrence_days_of_week = null;
                    $task->recurrence_ends_at = null;
                    $task->next_recurrence_date = null;
                }
            }

            if ($task->isDirty()) {
                $task->save();
                $after = $this->snapshot($task);
                $this->audit->record('task.updated', $task, $before, $after, null, $actor);

                if ($touchesEstimate) {
                    $this->audit->record('task.estimated', $task, $before, $after, null, $actor);
                }
            }

            if ($parentChanged && ! empty($task->parent_task_id)) {
                $this->clearParentDirectWeight((int) $task->parent_task_id);
            }

            if (array_key_exists('collaborator_ids', $data)) {
                $task->collaborators()->sync($this->collaboratorIds($data['collaborator_ids'] ?? [], $task));
                $this->access->flush();
            }

            return $task;
        });

        if (array_key_exists('assignee_user_id', $data)) {
            $this->notifier->taskAssigned($task, $previousAssignee, $actor);
        }

        if ($reviewerChanged) {
            $notified = $this->notifier->taskReviewerAssigned($task, $previousReviewer, $actor);
            $this->audit->record(
                'task.reviewer_assigned',
                $task,
                ['reviewer_user_id' => $previousReviewer !== null ? (int) $previousReviewer : null],
                [
                    'reviewer_user_id' => $task->reviewer_user_id !== null ? (int) $task->reviewer_user_id : null,
                    'notified' => $notified,
                ],
                null,
                $actor,
            );
        }

        return $task;
    }

    /**
     * Ask to move the deadline. A person who may edit the task (the caller passes $autoApprove) moves it right
     * away - still as a recorded, approved change; anyone else files a pending request that an editor decides.
     */
    public function requestDeadlineChange(Task $task, string $toDate, string $reason, User $actor, bool $autoApprove): TaskDeadlineChange
    {
        return DB::transaction(function () use ($task, $toDate, $reason, $actor, $autoApprove): TaskDeadlineChange {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            $this->assertEditable($locked);

            $toDate = Carbon::parse($toDate)->toDateString();
            $this->assertDeadlineChangeAllowed($locked, $toDate, $reason, 'to_date', 'reason');

            if ($locked->deadlineChanges()->where('status', TaskDeadlineChange::PENDING)->exists()) {
                throw ValidationException::withMessages(['to_date' => 'A deadline change for this task is already waiting for a decision.']);
            }

            if ($autoApprove) {
                return $this->recordApprovedChange($locked, $toDate, trim($reason), $actor, $actor);
            }

            $change = $locked->deadlineChanges()->create([
                'from_date' => $locked->due_date->toDateString(),
                'to_date' => $toDate,
                'reason' => trim($reason),
                'status' => TaskDeadlineChange::PENDING,
                'requested_by' => $actor->getKey(),
            ]);

            $this->audit->record('task.deadline_requested', $locked, ['due_date' => $change->from_date->toDateString()], ['due_date' => $toDate], trim($reason), $actor);

            return $change;
        });
    }

    public function decideDeadlineChange(Task $task, TaskDeadlineChange $change, bool $approve, ?string $note, User $actor): TaskDeadlineChange
    {
        return DB::transaction(function () use ($task, $change, $approve, $note, $actor): TaskDeadlineChange {
            $lockedTask = Task::query()->lockForUpdate()->findOrFail($task->id);
            $this->assertEditable($lockedTask);

            $lockedChange = TaskDeadlineChange::query()->lockForUpdate()->findOrFail($change->id);

            if ((int) $lockedChange->task_id !== (int) $lockedTask->id) {
                throw ValidationException::withMessages(['deadline_change' => 'That deadline change does not belong to this task.']);
            }

            if ($lockedChange->status !== TaskDeadlineChange::PENDING) {
                throw ValidationException::withMessages(['decision' => 'This request has already been decided.']);
            }

            if ($approve) {
                $this->assertDeadlineChangeAllowed($lockedTask, $lockedChange->to_date->toDateString(), $lockedChange->reason, 'decision', 'decision');
                $this->applyDeadline($lockedTask, $lockedChange->to_date->toDateString(), $actor, $lockedChange->reason);
            }

            $lockedChange->update([
                'status' => $approve ? TaskDeadlineChange::APPROVED : TaskDeadlineChange::REJECTED,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
                'decision_note' => $note === null || trim($note) === '' ? null : trim($note),
            ]);

            $this->audit->record($approve ? 'task.deadline_approved' : 'task.deadline_rejected', $lockedTask, null, ['to' => $lockedChange->to_date->toDateString()], $note, $actor);

            return $lockedChange;
        });
    }

    public function addComment(Task $task, string $body, User $actor): TaskComment
    {
        $this->assertProjectUnlocked($task);

        return DB::transaction(function () use ($task, $body, $actor): TaskComment {
            $comment = $task->comments()->create(['user_id' => $actor->getKey(), 'body' => trim($body)]);
            $this->audit->record('task.commented', $task, null, null, null, $actor);

            return $comment;
        });
    }

    /**
     * What kind of reviewer decision moving the task to $to is, if any.
     *
     * "review": judging submitted work (reviewed, rejected, returned). "approval": the final approval.
     * Both are decisions only when the task has a reviewer; a task without one is simply moved on.
     *
     * @return 'review'|'approval'|null
     */
    public function decisionKind(Task $task, string $to): ?string
    {
        $review = $this->reviewConfig();
        $from = (string) $task->status;

        if (in_array($to, $review['approve'], true)) {
            return $task->reviewer_user_id === null ? null : 'approval';
        }

        $judging = [$review['status'], $review['reviewed']];

        if (in_array($from, $judging, true) && ($to === $review['reviewed'] || $to === $review['rejected'] || in_array($to, $review['return'], true))) {
            return $from === $review['reviewed'] && $to === $review['reviewed'] ? null : 'review';
        }

        return null;
    }

    /** Back-compat name used by older callers. */
    public function isReviewDecision(Task $task, string $to): bool
    {
        return $this->decisionKind($task, $to) !== null;
    }

    /**
     * May the actor take this step? Review and approval are the named reviewer's decisions, or belong to
     * people holding tasks.review / tasks.approve for the task. Nobody ever decides on work they are
     * assigned to, whatever else they may do.
     */
    public function mayDecide(Task $task, User $actor, string $to): bool
    {
        $kind = $this->decisionKind($task, $to);

        if ($kind === null) {
            return true;
        }

        if ((int) $task->assignee_user_id === (int) $actor->getKey()) {
            return false;
        }

        if ((int) $task->reviewer_user_id === (int) $actor->getKey()) {
            return true;
        }

        return $this->taskAccess->allows($actor, $kind === 'approval' ? 'tasks.approve' : 'tasks.review', $task);
    }

    public function changeStatus(Task $task, string $to, ?string $reason, User $actor): Task
    {
        $this->assertProjectUnlocked($task);

        $from = (string) $task->status;
        $this->statuses->assertAllowed('task', $from, $to);

        $reason = $reason === null ? null : trim($reason);
        $review = $this->reviewConfig();
        $completed = (string) config('tasks.statuses.completed');
        $closed = Status::closedKeys('task', (array) config('tasks.statuses.closed', []));

        $this->statuses->assertRequirements('task', $from, $to, [
            'reviewer_user_id' => $task->reviewer_user_id,
            'assignee_user_id' => $task->assignee_user_id,
            'expected_output' => $task->expected_output,
            'reason' => $reason,
        ], $actor, can: fn (string $permission): bool => $this->taskAccess->allows($actor, $permission, $task));

        $this->workflow->assertTransition('task', $from, $to, [
            'assignee_user_id' => $task->assignee_user_id,
            'reviewer_user_id' => $task->reviewer_user_id,
            'priority' => $task->priority,
            'expected_output' => $task->expected_output,
        ]);

        if (in_array($to, Status::reasonRequiredKeys('task', (array) config('tasks.statuses.reason_required', [])), true) && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'Please give a reason for this status change.']);
        }

        $reopening = in_array($from, $closed, true) && ! in_array($to, $closed, true);

        if ($reopening && (bool) config('tasks.reopen_requires_reason', true) && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'Please say why this task is being reopened.']);
        }

        if ($to === $completed && (bool) config('tasks.subtasks.block_complete_with_open_subtasks', true)) {
            $openSubtasks = $task->subtasks()->whereNotIn('status', $closed)->count();

            if ($openSubtasks > 0) {
                throw ValidationException::withMessages(['status' => "This task has {$openSubtasks} subtask(s) that are not closed yet."]);
            }
        }

        if (in_array($to, Status::gatedKeys('task', (array) config('tasks.statuses.gated_by_dependencies', [])), true)) {
            $open = $task->dependencies()->whereHas('dependsOn', fn ($q) => $q->where('status', '!=', $completed))->count();

            if ($open > 0) {
                throw ValidationException::withMessages(['status' => "This task cannot move on while {$open} task(s) it depends on are not completed."]);
            }
        }

        // Review: submitting needs a reviewer; approving / returning is the reviewer's decision.
        if ($to === $review['status'] && $review['require_reviewer'] && $task->reviewer_user_id === null) {
            throw ValidationException::withMessages(['status' => 'Choose a reviewer for this task before submitting it for review.']);
        }

        if (! $this->mayDecide($task, $actor, $to)) {
            throw new DomainException($this->decisionKind($task, $to) === 'approval'
                ? 'Only the reviewer of this task, or someone allowed to approve tasks, can approve it. Nobody can approve work assigned to them.'
                : 'Only the reviewer of this task, or someone allowed to review tasks, can review, reject or return it. Nobody can review work assigned to them.');
        }

        $returning = in_array($from, [$review['status'], $review['reviewed']], true) && in_array($to, $review['return'], true);

        if ($returning && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'Please say why the task is returned.']);
        }

        $late = $task->due_date !== null && $task->due_date->toDateString() < now()->toDateString();
        $needsDelayReason = $late
            && (bool) config('tasks.require_delay_reason_when_late', true)
            && in_array($to, [$review['status'], $completed], true)
            && blank($task->delay_reason);

        if ($needsDelayReason && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'This task is past its deadline. Please give the reason for the delay.']);
        }

        $decision = match (true) {
            $reopening => 'reopened',
            $to === $review['status'] => 'submitted',
            $to === $review['reviewed'] => 'reviewed',
            $to === $review['rejected'] => 'rejected',
            $from === $review['reviewed'] && in_array($to, $review['approve'], true) => 'approved',
            $this->decisionKind($task, $to) === 'approval' => 'approved',
            $returning => 'returned',
            default => null,
        };

        $task = DB::transaction(function () use ($task, $from, $to, $reason, $actor, $completed, $review, $needsDelayReason, $decision): Task {
            $now = now();
            $task->status = $to;
            $task->completed_at = $to === $completed ? $now : null;

            if ($needsDelayReason) {
                $task->delay_reason = $reason;
            }

            if ($to === $review['status']) {
                $task->actual_duration_hours = $this->computeActualDurationHours($task, $now);
            }

            if ($to === $completed && ! $task->subtasks()->exists() && $task->weight_source === null) {
                $task->progress_weight = max(1, (int) ($task->progress_weight ?: 1));
                $task->weight_source = Task::WEIGHT_SOURCE_DEFAULT;
            }

            $task->save();

            TaskStatusHistory::query()->create([
                'task_id' => $task->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason === '' ? null : $reason,
                'decision' => $decision,
                'changed_by' => $actor->getKey(),
            ]);

            $this->audit->record('task.status_changed', $task, ['status' => $from], ['status' => $to], $reason, $actor);

            if (in_array($to, Status::closedKeys('task', (array) config('tasks.statuses.closed', [])), true) && $task->milestone_id !== null) {
                $milestone = $task->milestone;

                if ($milestone !== null) {
                    $this->projects->maybeAutoCompleteMilestone($milestone, $actor);
                }
            }

            if ($to === $completed && Schema::hasTable('crm_school_checklist_items')) {
                $schoolItems = CrmSchoolChecklistItem::query()
                    ->with('school')
                    ->where('task_id', $task->id)
                    ->whereNotIn('status', ['completed', 'skipped'])
                    ->get();

                foreach ($schoolItems as $schoolItem) {
                    $schoolItem->forceFill([
                        'status' => 'completed',
                        'completed_at' => now(),
                        'completed_by_user_id' => $actor->getKey(),
                    ])->save();

                    if ($schoolItem->school !== null) {
                        app(SchoolOnboardingService::class)->recalculateStageAndRollups($schoolItem->school);
                    }
                }
            }

            return $task;
        });

        if ($to === 'blocked' && $from !== 'blocked') {
            $this->notifier->taskBlocked($task);
        }

        if ($to === $review['status'] && $from !== $review['status']) {
            $this->notifier->taskSubmittedForReview($task, $actor);
        } elseif (in_array($decision, ['reviewed', 'approved', 'returned', 'rejected'], true)) {
            $this->notifier->taskReviewDecided($task, $decision, $reason, $actor);
        }

        if ($from !== $to) {
            app(ProjectTaskEscalationService::class)
                ->notifyOnTaskStatusChanged($task, $from, $to, $actor);
        }

        $this->workflow->afterTransition('task', $task, $from, $to, $actor, ['reason' => $reason]);

        return $task;
    }

    /**
     * Stores the file on the private disk (never public). Soft-delete keeps the file for retention.
     */
    public function addAttachment(Task $task, UploadedFile $file, string $title, User $actor): TaskAttachment
    {
        $this->assertEditable($task);

        $path = $file->store('task-attachments', 'local');

        try {
            return DB::transaction(function () use ($task, $file, $title, $path, $actor): TaskAttachment {
                $attachment = $task->attachments()->create([
                    'title' => $title,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'size' => (int) $file->getSize(),
                    'uploaded_by' => $actor->getKey(),
                ]);

                $this->audit->record('task.attachment_added', $task, null, ['title' => $title], null, $actor);

                return $attachment;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    /** Soft delete: the file stays on disk so retention is a policy decision, not a click. */
    public function removeAttachment(Task $task, TaskAttachment $attachment, User $actor): void
    {
        $this->assertEditable($task);

        if ((int) $attachment->task_id !== (int) $task->id) {
            throw new DomainException('That file does not belong to this task.');
        }

        DB::transaction(function () use ($task, $attachment, $actor): void {
            $attachment->delete();

            $this->audit->record('task.attachment_removed', $task, ['title' => $attachment->title], null, null, $actor);
        });
    }

    public function addChecklistItem(Task $task, string $title, User $actor): TaskChecklistItem
    {
        $this->assertEditable($task);

        return DB::transaction(function () use ($task, $title, $actor): TaskChecklistItem {
            $item = $task->checklistItems()->create(['title' => $title, 'sort_order' => ((int) $task->checklistItems()->max('sort_order')) + 1]);
            $this->audit->record('task.checklist_added', $task, null, ['item' => $title], null, $actor);

            return $item;
        });
    }

    /** Ticking items is part of doing the work, so it only needs the task not to be locked by its project. */
    public function setChecklistItemDone(Task $task, TaskChecklistItem $item, bool $done, User $actor): void
    {
        $this->assertProjectUnlocked($task);

        $item->update(['is_done' => $done]);
        $this->audit->record('task.checklist_toggled', $task, null, ['item' => $item->title, 'done' => $done], null, $actor);
    }

    public function removeChecklistItem(Task $task, TaskChecklistItem $item, User $actor): void
    {
        $this->assertEditable($task);

        DB::transaction(function () use ($task, $item, $actor): void {
            $item->delete();
            $this->audit->record('task.checklist_removed', $task, ['item' => $item->title], null, null, $actor);
        });
    }

    /** "This task cannot start or finish before that one is completed." The caller makes sure the actor may see the other task. */
    public function addDependency(Task $task, Task $dependsOn, User $actor): TaskDependency
    {
        $this->assertEditable($task);

        if ($task->is($dependsOn)) {
            throw ValidationException::withMessages(['depends_on_task_id' => 'A task cannot depend on itself.']);
        }

        if ($task->dependencies()->where('depends_on_task_id', $dependsOn->id)->exists()) {
            throw ValidationException::withMessages(['depends_on_task_id' => 'This dependency already exists.']);
        }

        if ($this->dependsOnThrough($dependsOn->id, $task->id)) {
            throw ValidationException::withMessages(['depends_on_task_id' => 'That would create a circular dependency.']);
        }

        return DB::transaction(function () use ($task, $dependsOn, $actor): TaskDependency {
            $dependency = $task->dependencies()->create(['depends_on_task_id' => $dependsOn->id, 'created_by' => $actor->getKey()]);
            $this->audit->record('task.dependency_added', $task, null, ['depends_on' => $dependsOn->task_number], null, $actor);

            return $dependency;
        });
    }

    public function removeDependency(Task $task, TaskDependency $dependency, User $actor): void
    {
        $this->assertEditable($task);

        DB::transaction(function () use ($task, $dependency, $actor): void {
            $dependency->delete();
            $this->audit->record('task.dependency_removed', $task, ['depends_on_task_id' => $dependency->depends_on_task_id], null, null, $actor);
        });
    }

    /** Closed (completed / cancelled) tasks and tasks of closed or archived projects are read-only. */
    public function assertEditable(Task $task): void
    {
        $this->assertProjectUnlocked($task);

        if ($task->isClosed()) {
            throw new DomainException('This task is closed, so it can no longer be edited. Reopen it by changing its status first.');
        }
    }

    private function assertProjectUnlocked(Task $task): void
    {
        if ($task->project_id !== null) {
            $this->assertProjectOpen($task->project);
        }
    }

    private function assertProjectOpen(Project $project): void
    {
        if ($project->isArchived()) {
            throw new DomainException('The project of this task is archived. Restore it first.');
        }

        if ($project->isClosed()) {
            throw new DomainException('The project of this task is closed, so its tasks are read-only. Reopen the project first.');
        }
    }

    /** The assignee must be an active account and, for a project task, someone involved in that project. */
    private function assertAssignee(?Project $project, int|string|null $userId): void
    {
        if ($userId === null || $userId === '') {
            return;
        }

        $this->assertActiveUser($userId, 'assignee_user_id');

        if ($project !== null && ! $this->projectAccess->canContribute(User::query()->findOrFail($userId), $project)) {
            throw ValidationException::withMessages(['assignee_user_id' => 'Only the owner, lead, a member or someone from a participating organization can be assigned the tasks of this project. Add them to the project first.']);
        }
    }

    /** Milestone and deliverable must belong to the task's project. */
    private function assertLinks(?Project $project, array $data): void
    {
        foreach (['milestone_id' => 'milestones', 'deliverable_id' => 'deliverables'] as $field => $relation) {
            $id = $data[$field] ?? null;

            if ($id === null || $id === '') {
                continue;
            }

            if ($project === null || ! $project->{$relation}()->whereKey($id)->exists()) {
                throw ValidationException::withMessages([$field => 'That does not belong to this task\'s project.']);
            }
        }
    }

    /** @return array{status: string, reviewed: string, rejected: string, approve: list<string>, return: list<string>, require_reviewer: bool} */
    private function reviewConfig(): array
    {
        return [
            'status' => (string) config('tasks.review.status', 'in_review'),
            'reviewed' => (string) config('tasks.review.reviewed', 'reviewed'),
            'rejected' => (string) config('tasks.review.rejected', 'rejected'),
            'approve' => (array) config('tasks.review.approve', ['completed']),
            'return' => (array) config('tasks.review.return', ['in_progress']),
            'require_reviewer' => (bool) config('tasks.review.require_reviewer_to_submit', true),
        ];
    }

    /** The task must be open, the new date valid, the reason written. Field names are where errors are shown. */
    private function assertDeadlineChangeAllowed(Task $task, string $toDate, ?string $reason, string $dateField, string $reasonField): void
    {
        if ($toDate === $task->due_date?->toDateString()) {
            throw ValidationException::withMessages([$dateField => 'That is already the deadline.']);
        }

        if ($task->start_date !== null && $toDate < $task->start_date->toDateString()) {
            throw ValidationException::withMessages([$dateField => 'The deadline cannot be before the start date.']);
        }

        if ($reason === null || trim($reason) === '') {
            throw ValidationException::withMessages([$reasonField => 'Please give the reason for changing the deadline.']);
        }

        // A subtask is never due after its parent, and a parent never before its open subtasks.
        $parentDue = $task->parentTask?->due_date?->toDateString();

        if ($parentDue !== null && $toDate > $parentDue) {
            throw ValidationException::withMessages([$dateField => "A subtask cannot be due after its parent task ({$parentDue})."]);
        }

        $latestChild = $task->subtasks()->whereNotIn('status', Status::closedKeys('task', (array) config('tasks.statuses.closed', [])))->max('due_date');

        if ($latestChild !== null && $toDate < substr((string) $latestChild, 0, 10)) {
            throw ValidationException::withMessages([$dateField => 'A parent task cannot be due before its open subtasks ('.substr((string) $latestChild, 0, 10).').']);
        }

        if ($task->project !== null) {
            $projStart = $task->project->start_date?->toDateString();
            $projEnd = $task->project->planned_end_date?->toDateString();

            if ($projStart !== null && $toDate < $projStart) {
                throw ValidationException::withMessages([$dateField => "The deadline cannot be before the project's start date ({$projStart})."]);
            }

            if ($projEnd !== null && $toDate > $projEnd) {
                throw ValidationException::withMessages([$dateField => "The deadline cannot be after the project's planned end date ({$projEnd})."]);
            }
        }
    }

    private function assertProjectDates(?Project $project, ?string $startDate, ?string $dueDate): void
    {
        if ($project === null) {
            return;
        }

        $projStart = $project->start_date?->toDateString();
        $projEnd = $project->planned_end_date?->toDateString();

        if ($projStart !== null) {
            if (filled($startDate) && $startDate < $projStart) {
                throw ValidationException::withMessages(['start_date' => "The start date cannot be before the project's start date ({$projStart})."]);
            }

            if (filled($dueDate) && $dueDate < $projStart) {
                throw ValidationException::withMessages(['due_date' => "The completion deadline cannot be before the project's start date ({$projStart})."]);
            }
        }

        if ($projEnd !== null) {
            if (filled($startDate) && $startDate > $projEnd) {
                throw ValidationException::withMessages(['start_date' => "The start date cannot be after the project's planned end date ({$projEnd})."]);
            }

            if (filled($dueDate) && $dueDate > $projEnd) {
                throw ValidationException::withMessages(['due_date' => "The completion deadline cannot be after the project's planned end date ({$projEnd})."]);
            }
        }
    }

    /**
     * A subtask belongs to the same project as its parent (or, without a project, the same organization);
     * the hierarchy has no loops, stays within the configured depth, never sits under a closed task, and
     * is never due after its parent.
     */
    private function assertParentTask(?Project $project, int $unitId, int|string|null $parentId, ?Task $child, ?string $dueDate): void
    {
        if ($parentId === null || $parentId === '') {
            return;
        }

        $parent = Task::query()->find($parentId);

        if ($parent === null) {
            throw ValidationException::withMessages(['parent_task_id' => 'That parent task does not exist.']);
        }

        if ($child !== null && $parent->is($child)) {
            throw ValidationException::withMessages(['parent_task_id' => 'A task cannot be its own parent.']);
        }

        $sameContext = $project !== null
            ? (int) $parent->project_id === (int) $project->id
            : $parent->project_id === null && (int) $parent->organizational_unit_id === $unitId;

        if (! $sameContext) {
            throw ValidationException::withMessages(['parent_task_id' => $project !== null
                ? 'A subtask must belong to the same project as its parent task.'
                : 'A subtask without a project must be in the same organization as its parent task.']);
        }

        if ($parent->isClosed()) {
            throw ValidationException::withMessages(['parent_task_id' => 'The parent task is closed. Reopen it to add subtasks.']);
        }

        // Ancestors of the new parent (including itself) = how deep the new parent already sits.
        $above = 1;
        $cursor = $parent;

        while ($cursor->parent_task_id !== null) {
            if ($child !== null && (int) $cursor->parent_task_id === (int) $child->id) {
                throw ValidationException::withMessages(['parent_task_id' => 'A task cannot be moved under one of its own subtasks.']);
            }

            $cursor = Task::query()->find($cursor->parent_task_id);

            if ($cursor === null) {
                break;
            }

            $above++;
        }

        $below = $child === null ? 0 : $this->subtreeHeight($child);
        $max = (int) config('tasks.subtasks.max_depth', 3);

        if ($above + 1 + $below > $max) {
            throw ValidationException::withMessages(['parent_task_id' => "Tasks can be nested at most {$max} levels deep."]);
        }

        if ($dueDate !== null && $parent->due_date !== null && Carbon::parse($dueDate)->toDateString() > $parent->due_date->toDateString()) {
            throw ValidationException::withMessages(['due_date' => 'A subtask cannot be due after its parent task ('.$parent->due_date->toDateString().').']);
        }
    }

    /** Levels of subtasks below the task (0 when it has none). */
    private function subtreeHeight(Task $task): int
    {
        $height = 0;
        $frontier = [$task->id];

        while ($frontier !== []) {
            $frontier = Task::query()->whereIn('parent_task_id', $frontier)->pluck('id')->all();

            if ($frontier !== []) {
                $height++;
            }
        }

        return $height;
    }

    private function recordApprovedChange(Task $task, string $toDate, string $reason, User $requester, User $approver): TaskDeadlineChange
    {
        $from = $task->due_date->toDateString();
        $this->applyDeadline($task, $toDate, $approver, $reason);

        return $task->deadlineChanges()->create([
            'from_date' => $from,
            'to_date' => $toDate,
            'reason' => trim($reason),
            'status' => TaskDeadlineChange::APPROVED,
            'requested_by' => $requester->getKey(),
            'decided_by' => $approver->getKey(),
            'decided_at' => now(),
        ]);
    }

    private function applyDeadline(Task $task, string $toDate, User $actor, ?string $reason): void
    {
        $before = ['due_date' => $task->due_date?->toDateString()];

        $task->original_due_date ??= $task->due_date;
        $task->due_date = $toDate;
        $task->save();

        $this->audit->record('task.deadline_changed', $task, $before, ['due_date' => $toDate], $reason, $actor);
    }

    /** The reviewer must be an active account, involved in the project for a project task, and not the assignee. */
    private function assertReviewer(?Project $project, ?int $unitId, int|string|null $reviewerId, int|string|null $assigneeId): void
    {
        if ($reviewerId === null || $reviewerId === '') {
            return;
        }

        $this->assertActiveUser($reviewerId, 'reviewer_user_id');

        if ($assigneeId !== null && $assigneeId !== '' && (int) $reviewerId === (int) $assigneeId) {
            throw ValidationException::withMessages(['reviewer_user_id' => 'The reviewer must be someone other than the assignee.']);
        }

        $reviewer = User::query()->findOrFail($reviewerId);

        if ($project !== null && ! $this->projectAccess->canContribute($reviewer, $project)) {
            throw ValidationException::withMessages(['reviewer_user_id' => 'The reviewer must be the owner, lead, a member or someone from a participating organization.']);
        }

        if (! $this->taskAccess->isEligibleReviewer($reviewer, $project, $unitId, $assigneeId !== null && $assigneeId !== '' ? (int) $assigneeId : null)) {
            throw ValidationException::withMessages(['reviewer_user_id' => 'The selected reviewer does not have permission to review and size tasks in this scope.']);
        }
    }

    /** @param  list<int|string>  $ids */
    private function assertCollaborators(?Project $project, array $ids): void
    {
        foreach ($ids as $id) {
            $this->assertActiveUser($id, 'collaborator_ids');

            if ($project !== null && ! $this->projectAccess->canContribute(User::query()->findOrFail($id), $project)) {
                throw ValidationException::withMessages(['collaborator_ids' => 'Collaborators must be the owner, lead, a member or someone from a participating organization.']);
            }
        }
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function collaboratorIds(array $ids, Task $task): array
    {
        return collect($ids)->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === (int) $task->assignee_user_id)
            ->unique()->values()->all();
    }

    private function dependsOnThrough(int $fromId, int $targetId): bool
    {
        $seen = [$fromId => true];
        $frontier = [$fromId];

        while ($frontier !== []) {
            $next = TaskDependency::query()->whereIn('task_id', $frontier)->pluck('depends_on_task_id')->map(fn ($id) => (int) $id)->all();

            if (in_array($targetId, $next, true)) {
                return true;
            }

            $frontier = [];

            foreach ($next as $id) {
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $frontier[] = $id;
                }
            }
        }

        return false;
    }

    public function calculateNextRecurrenceDate(
        string $pattern,
        int $interval,
        Carbon $fromDate,
        ?array $daysOfWeek = null
    ): Carbon {
        $interval = max(1, $interval);
        $date = $fromDate->copy();

        return match ($pattern) {
            'daily' => $date->addDays($interval),
            'weekly' => $this->calculateNextWeeklyDate($date, $interval, $daysOfWeek),
            'biweekly' => $date->addWeeks(2 * $interval),
            'monthly' => $date->addMonthsNoOverflow($interval),
            'quarterly' => $date->addMonthsNoOverflow(3 * $interval),
            'yearly' => $date->addYearsNoOverflow($interval),
            default => $date->addDays($interval),
        };
    }

    private function calculateNextWeeklyDate(Carbon $date, int $interval, ?array $daysOfWeek = null): Carbon
    {
        if (empty($daysOfWeek)) {
            return $date->copy()->addWeeks($interval);
        }

        $days = collect($daysOfWeek)->map(fn ($d) => (int) $d)->sort()->values()->all();
        $currentDay = $date->dayOfWeek;

        foreach ($days as $day) {
            if ($day > $currentDay) {
                return $date->copy()->addDays($day - $currentDay);
            }
        }

        $firstDay = $days[0];
        $daysUntilNextWeek = (7 - $currentDay) + (($interval - 1) * 7) + $firstDay;

        return $date->copy()->addDays($daysUntilNextWeek);
    }

    /**
     * Generate instances for recurring tasks that have reached their next recurrence date.
     *
     * @return Collection<int, Task>
     */
    public function generateRecurringInstances(?Carbon $asOfDate = null): Collection
    {
        $asOf = ($asOfDate ?? Carbon::today())->startOfDay();

        $recurringTasks = Task::query()
            ->where('is_recurring', true)
            ->whereNull('recurrence_parent_id')
            ->whereNotNull('next_recurrence_date')
            ->whereDate('next_recurrence_date', '<=', $asOf->toDateString())
            ->where(function ($q): void {
                $q->whereNull('recurrence_ends_at')
                    ->orWhereDate('recurrence_ends_at', '>=', DB::raw('next_recurrence_date'));
            })
            ->get();

        $spawned = collect();

        foreach ($recurringTasks as $parent) {
            $newInstance = DB::transaction(function () use ($parent, $asOf): ?Task {
                $lockedParent = Task::query()->lockForUpdate()->find($parent->id);
                if (! $lockedParent || ! $lockedParent->is_recurring || $lockedParent->next_recurrence_date === null) {
                    return null;
                }

                if ($lockedParent->next_recurrence_date->gt($asOf)) {
                    return null;
                }

                if ($lockedParent->recurrence_ends_at && $lockedParent->next_recurrence_date->gt($lockedParent->recurrence_ends_at)) {
                    $lockedParent->update(['next_recurrence_date' => null]);

                    return null;
                }

                $durationDays = 0;
                if ($lockedParent->start_date && $lockedParent->due_date) {
                    $durationDays = max(0, Carbon::parse($lockedParent->start_date)->diffInDays(Carbon::parse($lockedParent->due_date), false));
                }

                $newDueDate = $lockedParent->next_recurrence_date->copy();
                $newStartDate = $lockedParent->start_date ? $newDueDate->copy()->subDays($durationDays) : null;

                $initialStatus = $this->statuses->initial('task');
                $newTaskNumber = $this->ids->next('task');

                $task = Task::query()->create([
                    'task_number' => $newTaskNumber,
                    'project_id' => $lockedParent->project_id,
                    'milestone_id' => $lockedParent->milestone_id,
                    'deliverable_id' => $lockedParent->deliverable_id,
                    'parent_task_id' => $lockedParent->parent_task_id,
                    'title' => $lockedParent->title,
                    'description' => $lockedParent->description,
                    'organizational_unit_id' => $lockedParent->organizational_unit_id,
                    'owner_user_id' => $lockedParent->owner_user_id,
                    'assignee_user_id' => $lockedParent->assignee_user_id,
                    'reviewer_user_id' => $lockedParent->reviewer_user_id,
                    'priority' => $lockedParent->priority,
                    'status' => $initialStatus,
                    'task_category_id' => $lockedParent->task_category_id,
                    'progress_weight' => $lockedParent->progress_weight,
                    'weight_source' => in_array($lockedParent->weight_source, [Task::WEIGHT_SOURCE_CATEGORY, Task::WEIGHT_SOURCE_MANUAL], true)
                        ? $lockedParent->weight_source
                        : null,
                    'estimated_hours' => $lockedParent->estimated_hours,
                    'expected_output' => $lockedParent->expected_output,
                    'start_date' => $newStartDate?->toDateString(),
                    'due_date' => $newDueDate->toDateString(),
                    'original_due_date' => $newDueDate->toDateString(),
                    'created_by' => $lockedParent->owner_user_id,
                    'is_recurring' => false,
                    'recurrence_parent_id' => $lockedParent->id,
                ]);

                $collabIds = $lockedParent->collaborators()->pluck('users.id')->all();
                if (! empty($collabIds)) {
                    $task->collaborators()->sync($collabIds);
                }

                foreach ($lockedParent->checklistItems as $item) {
                    TaskChecklistItem::query()->create([
                        'task_id' => $task->id,
                        'title' => $item->title,
                        'is_done' => false,
                        'sort_order' => $item->sort_order,
                    ]);
                }

                TaskStatusHistory::query()->create([
                    'task_id' => $task->id,
                    'from_status' => null,
                    'to_status' => $initialStatus,
                    'changed_by' => $lockedParent->owner_user_id,
                    'reason' => "Spawned from recurring schedule of {$lockedParent->task_number}",
                ]);

                $nextDate = $this->calculateNextRecurrenceDate(
                    (string) $lockedParent->recurrence_pattern,
                    (int) $lockedParent->recurrence_interval,
                    $newDueDate,
                    $lockedParent->recurrence_days_of_week
                );

                if ($lockedParent->recurrence_ends_at && $nextDate->gt($lockedParent->recurrence_ends_at)) {
                    $nextDate = null;
                }

                $lockedParent->update([
                    'last_recurrence_at' => now(),
                    'next_recurrence_date' => $nextDate?->toDateString(),
                ]);

                $creator = User::query()->find($lockedParent->owner_user_id);
                $this->audit->record('task.recurrence_spawned', $task, null, $this->snapshot($task), null, $creator);

                return $task;
            });

            if ($newInstance !== null) {
                $spawned->push($newInstance);
                if ($newInstance->assignee_user_id) {
                    $owner = User::query()->find($newInstance->owner_user_id);
                    $this->notifier->taskAssigned($newInstance, null, $owner);
                }
            }
        }

        return $spawned;
    }

    private function assertActiveUser(int|string|null $userId, string $field, bool $required = false): void
    {
        if ($userId === null || $userId === '') {
            if ($required) {
                throw ValidationException::withMessages([$field => 'Please choose a person.']);
            }

            return;
        }

        if (! User::query()->whereKey($userId)->whereNull('deactivated_at')->exists()) {
            throw ValidationException::withMessages([$field => 'That person does not exist or their account is deactivated.']);
        }
    }

    /**
     * Dedicated task sizing action (Category snapshot, manual 1–100 weight, and optional estimated hours).
     *
     * @param  array{task_category_id?: int|string|null, progress_weight?: int|string|null, estimated_hours?: float|int|string|null}  $data
     */
    public function estimate(Task $task, array $data, User $actor): Task
    {
        $this->assertEditable($task);

        if (! $this->taskAccess->canEstimate($actor, $task)) {
            throw new AuthorizationException('Only an eligible reviewer or estimator may size this task.');
        }

        $hasSubtasks = $task->subtasks()->exists();
        $catSent = array_key_exists('task_category_id', $data);
        $weightSent = array_key_exists('progress_weight', $data) && $data['progress_weight'] !== null && $data['progress_weight'] !== '';

        if ($hasSubtasks && (($catSent && ! empty($data['task_category_id'])) || $weightSent)) {
            throw ValidationException::withMessages([
                'progress_weight' => 'Parent task weight is rolled up automatically from its subtasks and cannot be set directly.',
            ]);
        }

        return DB::transaction(function () use ($task, $data, $actor, $hasSubtasks, $catSent, $weightSent): Task {
            $locked = Task::query()->lockForUpdate()->findOrFail($task->getKey());
            $before = $this->snapshot($locked);

            if (! $hasSubtasks && ($catSent || $weightSent)) {
                [$categoryId, $progressWeight, $weightSource] = $this->resolveWeightSnapshot(
                    $catSent ? ($data['task_category_id'] ?: null) : $locked->task_category_id,
                    $weightSent ? (int) $data['progress_weight'] : null,
                    $locked,
                );
                $locked->task_category_id = $categoryId;
                $locked->progress_weight = $progressWeight;
                $locked->weight_source = $weightSource;
            }

            if (array_key_exists('estimated_hours', $data)) {
                $blank = $data['estimated_hours'] === null || $data['estimated_hours'] === '';
                $locked->estimated_hours = $blank ? null : $data['estimated_hours'];
            }

            if ($locked->isDirty()) {
                $locked->save();
                $this->audit->record('task.estimated', $locked, $before, $this->snapshot($locked), null, $actor);
            }

            return $locked;
        });
    }

    /**
     * Resolve category provenance + frozen progress_weight (1–100) + weight_source.
     *
     * @return array{0: ?int, 1: int, 2: ?string}
     */
    private function resolveWeightSnapshot(
        int|string|null $categoryId,
        ?int $explicitWeight,
        ?Task $existing,
    ): array {
        if ($categoryId !== null && $categoryId !== '') {
            $category = TaskCategory::query()->find((int) $categoryId);
            if ($category === null) {
                throw ValidationException::withMessages(['task_category_id' => 'The selected task category does not exist.']);
            }

            $isNewSelection = $existing === null || (int) ($existing->task_category_id ?? 0) !== (int) $category->id;
            if ($isNewSelection && ! $category->is_active) {
                throw ValidationException::withMessages(['task_category_id' => "Task category [{$category->name}] is inactive and cannot be assigned."]);
            }

            $frozenCategoryWeight = max(1, min(100, (int) $category->weight));

            // If the estimator picked a category and did NOT override with a different manual number, freeze category weight.
            // If the category did not change and the estimator explicitly sent a different manual weight, mark manual override.
            if ($explicitWeight !== null && $explicitWeight !== $frozenCategoryWeight && (! $isNewSelection || $explicitWeight !== (int) ($existing?->progress_weight ?? 0))) {
                return [
                    (int) $category->id,
                    max(1, min(100, $explicitWeight)),
                    Task::WEIGHT_SOURCE_MANUAL,
                ];
            }

            if (! $isNewSelection && $existing !== null && $explicitWeight === null) {
                return [
                    (int) $category->id,
                    max(1, min(100, (int) $existing->progress_weight)),
                    $existing->weight_source ?? Task::WEIGHT_SOURCE_CATEGORY,
                ];
            }

            return [
                (int) $category->id,
                $frozenCategoryWeight,
                Task::WEIGHT_SOURCE_CATEGORY,
            ];
        }

        if ($explicitWeight !== null) {
            return [
                null,
                max(1, min(100, $explicitWeight)),
                Task::WEIGHT_SOURCE_MANUAL,
            ];
        }

        return [null, 1, null];
    }

    private function clearParentDirectWeight(int $parentId): void
    {
        $parent = Task::query()->lockForUpdate()->find($parentId);
        if ($parent === null) {
            return;
        }

        if ($parent->task_category_id !== null || (int) $parent->progress_weight !== 1 || $parent->weight_source !== null) {
            $parent->forceFill([
                'task_category_id' => null,
                'progress_weight' => 1,
                'weight_source' => null,
            ])->save();
        }
    }

    /**
     * Active execution duration in hours up to transition into `in_review`:
     * starts at first `in_progress` (fallback `created_at`), excludes `blocked` intervals
     * and prior `in_review` / `reviewed` / closed intervals during rework loops.
     */
    private function computeActualDurationHours(Task $task, Carbon $reviewEnteredAt): float
    {
        $review = $this->reviewConfig();
        $pausedStatuses = array_values(array_unique(array_filter([
            'blocked',
            $review['status'] ?? 'in_review',
            $review['reviewed'] ?? 'reviewed',
            ...(array) config('tasks.statuses.closed', ['completed', 'cancelled']),
        ])));

        $history = TaskStatusHistory::query()
            ->where('task_id', $task->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'from_status', 'to_status', 'created_at']);

        $firstInProgress = $history->firstWhere('to_status', 'in_progress');
        $startAt = $firstInProgress?->created_at
            ? Carbon::parse($firstInProgress->created_at)
            : ($task->created_at ? Carbon::parse($task->created_at) : $reviewEnteredAt);

        if ($reviewEnteredAt->lte($startAt)) {
            return 0.0;
        }

        $activeSeconds = 0;
        $cursorAt = $startAt;
        $currentStatus = $firstInProgress !== null
            ? 'in_progress'
            : (string) ($history->first()?->to_status ?? 'todo');
        $started = $firstInProgress === null;

        foreach ($history as $entry) {
            $entryAt = $entry->created_at ? Carbon::parse($entry->created_at) : $cursorAt;

            if (! $started) {
                if ((int) $entry->id === (int) $firstInProgress->id || $entry->to_status === 'in_progress') {
                    $started = true;
                    $cursorAt = $entryAt;
                    $currentStatus = 'in_progress';
                }

                continue;
            }

            if ($entryAt->gt($reviewEnteredAt)) {
                break;
            }

            if ($entryAt->gt($cursorAt) && ! in_array($currentStatus, $pausedStatuses, true)) {
                $activeSeconds += $cursorAt->diffInSeconds($entryAt);
            }

            if ($entryAt->gt($cursorAt)) {
                $cursorAt = $entryAt;
            }
            $currentStatus = (string) $entry->to_status;
        }

        if ($reviewEnteredAt->gt($cursorAt) && ! in_array($currentStatus, $pausedStatuses, true)) {
            $activeSeconds += $cursorAt->diffInSeconds($reviewEnteredAt);
        }

        return round(max(0, $activeSeconds) / 3600, 2);
    }

    /** @return array<string, mixed> */
    private function snapshot(Task $task): array
    {
        return Arr::only($task->getAttributes(), [
            'title',
            'project_id',
            'owner_user_id',
            'assignee_user_id',
            'reviewer_user_id',
            'task_category_id',
            'progress_weight',
            'weight_source',
            'estimated_hours',
            'priority',
            'status',
            'start_date',
            'due_date',
        ]);
    }
}
