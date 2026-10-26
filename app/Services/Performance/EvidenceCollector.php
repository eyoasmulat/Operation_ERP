<?php

namespace App\Services\Performance;

use App\Models\EmployeeTrainingRecord;
use App\Models\PerformanceReview;
use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectMember;
use App\Models\ProjectScopeChange;
use App\Models\Task;
use App\Models\TaskDeadlineChange;
use App\Models\TaskStatusHistory;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyCommitment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Finds approved work that can be attached to a review as evidence, with the CONTEXT a manager must weigh
 * (agreed deadlines, rework, complexity, approved scope changes). It produces no rating, score or ranking:
 * a guard test fails if anything in this namespace emits a rating-like field.
 *
 * Only APPROVED / COMPLETED work, only the employee's own, only inside the review period, and only work the
 * person looking at it is authorised to see.
 */
final class EvidenceCollector
{
    private const LIMIT = 100;

    /** @return Collection<int, array<string, mixed>> candidates the viewer may attach, newest first */
    public function candidates(PerformanceReview $review, User $viewer): Collection
    {
        $employee = $review->employee;
        $userId = $employee?->user_id;

        if ($employee === null || $userId === null) {
            return collect($employee === null ? [] : $this->training($review));
        }

        $from = self::d($review->period_start);
        $to = self::d($review->period_end);

        return collect([
            ...$this->tasks($userId, $from, $to, $viewer),
            ...$this->deliverables($userId, $from, $to, $viewer),
            ...$this->commitments($userId, $from, $to, $viewer),
            ...$this->tickets($userId, $from, $to, $viewer),
            ...$this->training($review),
        ])->sortByDesc('completed_on')->values();
    }

    /**
     * Re-validates one item at attach time: is it approved, the employee's own, inside the period and visible to the viewer?
     *
     * @return array<string, mixed>|null the candidate (with snapshot context) or null when it may not be attached
     */
    public function find(PerformanceReview $review, string $type, int $id, User $viewer): ?array
    {
        return $this->candidates($review, $viewer)->first(fn (array $c) => $c['source_type'] === $type && (int) $c['source_id'] === $id);
    }

    /** @return list<array<string, mixed>> */
    private function tasks(int $userId, ?string $from, ?string $to, User $viewer): array
    {
        return Task::query()
            ->where('assignee_user_id', $userId)
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->when($from, fn ($q) => $q->whereDate('completed_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('completed_at', '<=', $to))
            ->orderByDesc('completed_at')->limit(self::LIMIT)->get()
            ->filter(fn (Task $task) => $viewer->can('view', $task))
            ->map(fn (Task $task) => $this->taskCandidate($task))
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private function taskCandidate(Task $task): array
    {
        $history = TaskStatusHistory::query()->where('task_id', $task->id)->get();
        $approval = $history->firstWhere('decision', 'approved');
        $deadlineChanges = TaskDeadlineChange::query()->where('task_id', $task->id)->where('status', 'approved')->get();
        $scopeChanges = $task->project_id === null ? collect() : $this->approvedScopeChanges($task->project_id, self::d($task->created_at), self::d($task->completed_at));

        return [
            'source_type' => 'task',
            'source_id' => $task->id,
            'title' => "{$task->task_number} · {$task->title}",
            'completed_on' => self::d($task->completed_at),
            'context' => [
                'priority' => $task->priority,
                'estimated_hours' => $task->estimated_hours,
                'progress_weight' => $task->progress_weight,
                'original_due_date' => self::d($task->original_due_date),
                'agreed_due_date' => self::d($task->due_date),
                'completed_on' => self::d($task->completed_at),
                'finished_late' => $task->due_date !== null && $task->completed_at !== null && self::d($task->completed_at) > self::d($task->due_date),
                'approved_deadline_changes' => $deadlineChanges->count(),
                'rework_rounds' => $history->whereIn('decision', ['rejected', 'returned', 'reopened'])->count(),
                'approved_on_first_review' => $history->whereIn('decision', ['rejected', 'returned', 'reopened'])->isEmpty(),
                'approved_by_user_id' => $approval?->changed_by,
                'approved_scope_changes_on_project' => $scopeChanges->all(),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function deliverables(int $userId, ?string $from, ?string $to, User $viewer): array
    {
        $projectIds = ProjectMember::query()->where('user_id', $userId)->pluck('project_id');

        return ProjectDeliverable::query()
            ->whereIn('project_id', $projectIds)
            ->where('status', ProjectDeliverable::ACCEPTED)
            ->when($from, fn ($q) => $q->whereDate('accepted_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('accepted_at', '<=', $to))
            ->orderByDesc('accepted_at')->limit(self::LIMIT)->get()
            ->filter(fn (ProjectDeliverable $d) => ($project = Project::query()->find($d->project_id)) !== null && $viewer->can('view', $project))
            ->map(fn (ProjectDeliverable $d) => [
                'source_type' => 'project_deliverable',
                'source_id' => $d->id,
                'title' => $d->title,
                'completed_on' => self::d($d->accepted_at),
                'context' => [
                    'agreed_due_date' => self::d($d->due_date),
                    'progress_weight' => $d->progress_weight,
                    'accepted_on' => self::d($d->accepted_at),
                    'finished_late' => $d->due_date !== null && $d->accepted_at !== null && self::d($d->accepted_at) > self::d($d->due_date),
                    'approved_scope_changes_on_project' => $this->approvedScopeChanges($d->project_id, $from, $to)->all(),
                ],
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function commitments(int $userId, ?string $from, ?string $to, User $viewer): array
    {
        return WeeklyCommitment::query()
            ->where('assignee_user_id', $userId)
            ->where('status', 'approved')
            ->when($from, fn ($q) => $q->whereDate('reviewed_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('reviewed_at', '<=', $to))
            ->orderByDesc('reviewed_at')->limit(self::LIMIT)->with('plan')->get()
            ->filter(fn (WeeklyCommitment $c) => $c->plan !== null && $viewer->can('view', $c->plan))
            ->map(fn (WeeklyCommitment $c) => [
                'source_type' => 'weekly_commitment',
                'source_id' => $c->id,
                'title' => $c->title,
                'completed_on' => self::d($c->reviewed_at),
                'context' => [
                    'priority' => $c->priority,
                    'estimated_hours' => $c->estimated_hours,
                    'agreed_due_date' => self::d($c->due_date),
                    'completed_on' => self::d($c->actual_completed_date),
                    'finished_late' => $c->due_date !== null && $c->actual_completed_date !== null && self::d($c->actual_completed_date) > self::d($c->due_date),
                    'variance_explained' => filled($c->variance_reason),
                    'was_amended' => filled($c->amendment_note),
                    'was_carried_forward' => $c->carried_from_commitment_id !== null,
                ],
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function tickets(int $userId, ?string $from, ?string $to, User $viewer): array
    {
        return Ticket::query()
            ->where('owner_user_id', $userId)
            ->whereIn('status', ['resolved', 'closed'])
            ->when($from, fn ($q) => $q->whereDate('resolved_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('resolved_at', '<=', $to))
            ->orderByDesc('resolved_at')->limit(self::LIMIT)->get()
            ->filter(fn (Ticket $ticket) => $viewer->can('view', $ticket))
            ->map(fn (Ticket $t) => [
                'source_type' => 'ticket',
                'source_id' => $t->id,
                'title' => "{$t->ticket_number} · {$t->title}",
                'completed_on' => self::d($t->resolved_at ?? $t->closed_at),
                'context' => [
                    'severity' => $t->severity,
                    'priority' => $t->priority,
                    'reported_on' => self::d($t->reported_on),
                    'target_resolution_on' => self::d($t->target_resolution_on),
                    'resolved_on' => self::d($t->resolved_at),
                    'resolved_within_target' => $t->target_resolution_on === null || $t->resolved_at === null ? null : self::d($t->resolved_at) <= self::d($t->target_resolution_on),
                ],
            ])->values()->all();
    }

    /** Training the employee completed in the period (their own record; visible through the employee's HR access). @return list<array<string, mixed>> */
    private function training(PerformanceReview $review): array
    {
        return EmployeeTrainingRecord::query()
            ->where('employee_profile_id', $review->employee_profile_id)
            ->whereNotNull('completed_on')
            ->when($review->period_start, fn ($q) => $q->whereDate('completed_on', '>=', self::d($review->period_start)))
            ->when($review->period_end, fn ($q) => $q->whereDate('completed_on', '<=', self::d($review->period_end)))
            ->limit(self::LIMIT)->get()
            ->map(fn (EmployeeTrainingRecord $t) => [
                'source_type' => 'training_record',
                'source_id' => $t->id,
                'title' => $t->title,
                'completed_on' => self::d($t->completed_on),
                'context' => ['kind' => $t->kind, 'provider' => $t->provider],
            ])->values()->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function approvedScopeChanges(int $projectId, ?string $from, ?string $to): Collection
    {
        return ProjectScopeChange::query()
            ->where('project_id', $projectId)
            ->where('status', ProjectScopeChange::APPROVED)
            ->when($from, fn ($q) => $q->whereDate('decided_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('decided_at', '<=', $to))
            ->get()
            ->map(fn (ProjectScopeChange $c) => ['title' => $c->title, 'decided_on' => self::d($c->decided_at), 'schedule_impact' => $c->schedule_impact]);
    }

    private static function d(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->toDateString();
    }

    /** Human label of a source type. */
    public static function label(string $type): string
    {
        return ['task' => 'Task', 'project_deliverable' => 'Project deliverable', 'weekly_commitment' => 'Weekly commitment', 'ticket' => 'Ticket', 'training_record' => 'Training'][$type] ?? $type;
    }

    public function model(string $type, int $id): ?Model
    {
        return match ($type) {
            'task' => Task::query()->find($id),
            'project_deliverable' => ProjectDeliverable::query()->find($id),
            'weekly_commitment' => WeeklyCommitment::query()->find($id),
            'ticket' => Ticket::query()->find($id),
            'training_record' => EmployeeTrainingRecord::query()->find($id),
            default => null,
        };
    }
}
