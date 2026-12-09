<?php

namespace App\Services\Projects;

use App\Authorization\AccessResolver;
use App\Models\Project;
use App\Models\ProjectMonitoringQuestion;
use App\Models\ProjectTaskEscalation;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\IdSequenceService;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProjectTaskEscalationService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly AuditTrail $audit,
        private readonly AccessResolver $resolver,
    ) {}

    /**
     * Share a project or a specific project task to the Operations Monitoring board.
     * Strictly non-mutating on the underlying Project and Task records.
     *
     * @param  array{curated_title?: string|null, summary?: string|null, urgency?: string|null}  $data
     */
    public function submit(Project $project, ?Task $task, array $data, User $actor): ProjectTaskEscalation
    {
        if ($task !== null && (int) $task->project_id !== (int) $project->id) {
            throw ValidationException::withMessages([
                'task_id' => 'The selected task does not belong to this project.',
            ]);
        }

        $urgency = strtolower(trim((string) ($data['urgency'] ?? 'normal')));
        if (! array_key_exists($urgency, ProjectTaskEscalation::URGENCIES)) {
            $urgency = 'normal';
        }

        $curatedTitle = trim((string) ($data['curated_title'] ?? ''));
        if ($curatedTitle === '') {
            $curatedTitle = $task !== null ? $task->title : $project->name;
        }

        $summary = isset($data['summary']) ? trim((string) $data['summary']) : null;
        if ($summary === '') {
            $summary = null;
        }

        return DB::transaction(function () use ($project, $task, $curatedTitle, $summary, $urgency, $actor): ProjectTaskEscalation {
            $duplicateQuery = ProjectTaskEscalation::query()
                ->where('project_id', $project->id)
                ->whereIn('status', ProjectTaskEscalation::OPEN_STATUSES)
                ->lockForUpdate();

            if ($task !== null) {
                $duplicateQuery->where('task_id', $task->id);
            } else {
                $duplicateQuery->whereNull('task_id');
            }

            if ($duplicateQuery->exists()) {
                throw ValidationException::withMessages([
                    'task_id' => $task !== null
                        ? 'This task is already being monitored in the Operations board.'
                        : 'This project is already being monitored in the Operations board.',
                ]);
            }

            $escalation = ProjectTaskEscalation::query()->create([
                'escalation_number' => $this->ids->next('project_task_escalation'),
                'project_id' => $project->id,
                'task_id' => $task?->id,
                'submitted_by' => $actor->getKey(),
                'curated_title' => $curatedTitle,
                'summary' => $summary,
                'urgency' => $urgency,
                'status' => ProjectTaskEscalation::STATUS_SUBMITTED,
            ]);

            $this->audit->record(
                'project_task_escalation.submitted',
                $escalation,
                null,
                [
                    'escalation_number' => $escalation->escalation_number,
                    'project_id' => $project->id,
                    'task_id' => $task?->id,
                    'curated_title' => $escalation->curated_title,
                    'urgency' => $escalation->urgency,
                ],
                null,
                $actor,
            );

            return $escalation->load(['project:id,project_number,name', 'task:id,task_number,title,status,priority,due_date,assignee_user_id', 'task.assignee:id,name', 'submitter:id,name']);
        });
    }

    /**
     * Update curated title/summary while pending or info-requested (resubmitting returned items).
     * Never mutates the underlying Project or Task.
     *
     * @param  array{curated_title?: string|null, summary?: string|null, urgency?: string|null}  $data
     */
    public function updateCurated(ProjectTaskEscalation $escalation, array $data, User $actor): ProjectTaskEscalation
    {
        return DB::transaction(function () use ($escalation, $data, $actor): ProjectTaskEscalation {
            $locked = ProjectTaskEscalation::query()->lockForUpdate()->findOrFail($escalation->id);

            if (! $locked->isEditableBySubmitter()) {
                throw ValidationException::withMessages([
                    'escalation' => 'Only waiting or info-requested monitoring items can be edited.',
                ]);
            }

            $urgency = strtolower(trim((string) ($data['urgency'] ?? $locked->urgency)));
            if (! array_key_exists($urgency, ProjectTaskEscalation::URGENCIES)) {
                $urgency = $locked->urgency;
            }

            $curatedTitle = trim((string) ($data['curated_title'] ?? ''));
            if ($curatedTitle === '') {
                $curatedTitle = $locked->curated_title;
            }

            $summary = array_key_exists('summary', $data) ? trim((string) ($data['summary'] ?? '')) : $locked->summary;
            if ($summary === '') {
                $summary = null;
            }

            $wasReturned = $locked->status === ProjectTaskEscalation::STATUS_RETURNED;

            $locked->update([
                'curated_title' => $curatedTitle,
                'summary' => $summary,
                'urgency' => $urgency,
                'status' => ProjectTaskEscalation::STATUS_SUBMITTED,
                'reviewed_by' => $wasReturned ? null : $locked->reviewed_by,
                'reviewed_at' => $wasReturned ? null : $locked->reviewed_at,
            ]);

            if ($wasReturned) {
                $this->audit->record(
                    'project_task_escalation.submitted',
                    $locked,
                    ['status' => ProjectTaskEscalation::STATUS_RETURNED],
                    ['status' => ProjectTaskEscalation::STATUS_SUBMITTED, 'curated_title' => $locked->curated_title],
                    null,
                    $actor,
                );
            }

            return $locked->fresh(['project:id,project_number,name', 'task:id,task_number,title,status,priority,due_date,assignee_user_id', 'submitter:id,name', 'reviewer:id,name']);
        });
    }

    /**
     * Withdraw an escalation before it has been acknowledged or resolved.
     */
    public function withdraw(ProjectTaskEscalation $escalation, User $actor): ProjectTaskEscalation
    {
        return DB::transaction(function () use ($escalation, $actor): ProjectTaskEscalation {
            $locked = ProjectTaskEscalation::query()->lockForUpdate()->findOrFail($escalation->id);

            if (! $locked->isEditableBySubmitter()) {
                throw ValidationException::withMessages([
                    'escalation' => 'Only submitted or returned escalations can be withdrawn.',
                ]);
            }

            $before = ['status' => $locked->status];
            $locked->update([
                'status' => ProjectTaskEscalation::STATUS_WITHDRAWN,
            ]);

            $this->audit->record(
                'project_task_escalation.withdrawn',
                $locked,
                $before,
                ['status' => ProjectTaskEscalation::STATUS_WITHDRAWN],
                null,
                $actor,
            );

            return $locked->fresh();
        });
    }

    /**
     * Operations Manager review action: acknowledge, return for info, or resolve.
     */
    public function review(ProjectTaskEscalation $escalation, string $decision, ?string $note, User $actor): ProjectTaskEscalation
    {
        $decision = strtolower(trim($decision));
        $allowedDecisions = [
            ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
            ProjectTaskEscalation::STATUS_RETURNED,
            ProjectTaskEscalation::STATUS_RESOLVED,
        ];

        if (! in_array($decision, $allowedDecisions, true)) {
            throw ValidationException::withMessages([
                'decision' => 'Invalid review decision.',
            ]);
        }

        $cleanNote = $note !== null ? trim($note) : null;
        if ($cleanNote === '') {
            $cleanNote = null;
        }

        if ($decision === ProjectTaskEscalation::STATUS_RETURNED && $cleanNote === null) {
            throw ValidationException::withMessages([
                'review_note' => 'Please provide a review note explaining what clarification is needed.',
            ]);
        }

        return DB::transaction(function () use ($escalation, $decision, $cleanNote, $actor): ProjectTaskEscalation {
            $locked = ProjectTaskEscalation::query()->lockForUpdate()->findOrFail($escalation->id);

            if (! $locked->isReviewable()) {
                throw ValidationException::withMessages([
                    'escalation' => "Escalation {$locked->escalation_number} is in status '{$locked->status}' and cannot be reviewed.",
                ]);
            }

            if ($decision === ProjectTaskEscalation::STATUS_ACKNOWLEDGED && $locked->status === ProjectTaskEscalation::STATUS_ACKNOWLEDGED) {
                throw ValidationException::withMessages([
                    'escalation' => "Escalation {$locked->escalation_number} is already acknowledged.",
                ]);
            }

            $before = ['status' => $locked->status];

            $locked->update([
                'status' => $decision,
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
                'review_note' => $cleanNote ?? $locked->review_note,
            ]);

            $this->audit->record(
                'project_task_escalation.reviewed',
                $locked,
                $before,
                [
                    'status' => $decision,
                    'review_note' => $locked->review_note,
                ],
                null,
                $actor,
            );

            return $locked->fresh(['project:id,project_number,name', 'task:id,task_number,title,status,priority,due_date,assignee_user_id', 'submitter:id,name', 'reviewer:id,name']);
        });
    }

    /**
     * Bulk share multiple project tasks to Operations Monitoring as-is in one transaction.
     * Skips tasks already actively monitored; never mutates original tasks.
     *
     * @param  list<int>  $taskIds
     * @return array{created: int, skipped: int}
     */
    public function bulkSubmit(Project $project, array $taskIds, User $actor): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $taskIds)));
        if ($uniqueIds === []) {
            throw ValidationException::withMessages([
                'task_ids' => 'Select at least one task to share with Operations.',
            ]);
        }

        $tasks = Task::query()
            ->where('project_id', $project->id)
            ->whereIn('id', $uniqueIds)
            ->get()
            ->keyBy('id');

        if ($tasks->count() !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'task_ids' => 'One or more selected tasks do not belong to this project.',
            ]);
        }

        return DB::transaction(function () use ($project, $tasks, $actor): array {
            $alreadyOpen = ProjectTaskEscalation::query()
                ->where('project_id', $project->id)
                ->whereIn('task_id', $tasks->keys()->all())
                ->whereIn('status', [
                    ProjectTaskEscalation::STATUS_SUBMITTED,
                    ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                    ProjectTaskEscalation::STATUS_RETURNED,
                ])
                ->lockForUpdate()
                ->pluck('task_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $created = 0;
            $skipped = 0;

            foreach ($tasks as $task) {
                if (in_array((int) $task->id, $alreadyOpen, true)) {
                    $skipped++;

                    continue;
                }

                $escalation = ProjectTaskEscalation::query()->create([
                    'escalation_number' => $this->ids->next('project_task_escalation'),
                    'project_id' => $project->id,
                    'task_id' => $task->id,
                    'submitted_by' => $actor->getKey(),
                    'curated_title' => $task->title,
                    'summary' => null,
                    'urgency' => 'normal',
                    'status' => ProjectTaskEscalation::STATUS_SUBMITTED,
                ]);

                $this->audit->record(
                    'project_task_escalation.submitted',
                    $escalation,
                    null,
                    [
                        'escalation_number' => $escalation->escalation_number,
                        'project_id' => $project->id,
                        'task_id' => $task->id,
                        'curated_title' => $escalation->curated_title,
                        'bulk' => true,
                    ],
                    null,
                    $actor,
                );

                $created++;
            }

            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    /**
     * Toggle pin status for an Operations Manager watchlist item.
     */
    public function togglePin(ProjectTaskEscalation $escalation, User $actor): ProjectTaskEscalation
    {
        return DB::transaction(function () use ($escalation, $actor): ProjectTaskEscalation {
            $locked = ProjectTaskEscalation::query()->lockForUpdate()->findOrFail($escalation->id);
            $nextPinned = ! $locked->is_pinned;

            $locked->update([
                'is_pinned' => $nextPinned,
                'pinned_at' => $nextPinned ? now() : null,
            ]);

            $this->audit->record(
                'project_task_escalation.pinned',
                $locked,
                ['is_pinned' => ! $nextPinned],
                ['is_pinned' => $nextPinned],
                null,
                $actor,
            );

            return $locked->fresh();
        });
    }

    /**
     * Operations Manager asks a question (or suggests support/reassignment) on a monitored Project or Task.
     * Creates a persistent Q&A record, flags item as Info Requested, and notifies Project Lead/Submitter post-commit.
     */
    public function askQuestion(
        ProjectTaskEscalation $escalation,
        string $questionText,
        User $actor,
        string $questionType = ProjectMonitoringQuestion::TYPE_INFO_REQUEST,
        ?int $suggestedUserId = null,
    ): ProjectMonitoringQuestion {
        $cleanQuestion = trim($questionText);
        if ($cleanQuestion === '') {
            throw ValidationException::withMessages([
                'question' => 'Please enter a question or note for the Project Lead.',
            ]);
        }

        $type = in_array($questionType, [
            ProjectMonitoringQuestion::TYPE_INFO_REQUEST,
            ProjectMonitoringQuestion::TYPE_SUPPORT_SUGGESTION,
        ], true) ? $questionType : ProjectMonitoringQuestion::TYPE_INFO_REQUEST;

        $created = DB::transaction(function () use ($escalation, $cleanQuestion, $type, $suggestedUserId, $actor): ProjectMonitoringQuestion {
            $locked = ProjectTaskEscalation::query()
                ->with(['project.owner', 'project.lead', 'submitter'])
                ->lockForUpdate()
                ->findOrFail($escalation->id);

            if (in_array($locked->status, [ProjectTaskEscalation::STATUS_RESOLVED, ProjectTaskEscalation::STATUS_WITHDRAWN], true)) {
                throw ValidationException::withMessages([
                    'question' => 'Questions cannot be added to a closed or withdrawn monitoring item.',
                ]);
            }

            $q = ProjectMonitoringQuestion::query()->create([
                'escalation_id' => $locked->id,
                'asked_by' => $actor->getKey(),
                'question_type' => $type,
                'suggested_user_id' => $type === ProjectMonitoringQuestion::TYPE_SUPPORT_SUGGESTION ? $suggestedUserId : null,
                'question' => $cleanQuestion,
            ]);

            $locked->update([
                'status' => ProjectTaskEscalation::STATUS_RETURNED,
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
                'review_note' => $cleanQuestion,
            ]);

            $this->audit->record(
                'project_monitoring_question.asked',
                $q,
                null,
                [
                    'escalation_id' => $locked->id,
                    'escalation_number' => $locked->escalation_number,
                    'question_type' => $type,
                    'suggested_user_id' => $q->suggested_user_id,
                    'question' => $cleanQuestion,
                ],
                null,
                $actor,
            );

            return $q->load(['escalation.project.owner', 'escalation.project.lead', 'escalation.submitter', 'asker:id,name', 'suggestedUser:id,name']);
        });

        $esc = $created->escalation;
        $recipients = collect([
            $esc?->submitter,
            $esc?->project?->lead,
            $esc?->project?->owner,
        ])
            ->filter(fn (?User $u): bool => $u !== null && (int) $u->getKey() !== (int) $actor->getKey())
            ->values();

        if ($recipients->isNotEmpty() && $esc !== null) {
            $title = $created->question_type === ProjectMonitoringQuestion::TYPE_SUPPORT_SUGGESTION
                ? "Operations suggested support on {$esc->curated_title}"
                : "Operations asked a question on {$esc->curated_title}";

            $bodyPrefix = $created->suggestedUser
                ? "{$actor->name} suggested {$created->suggestedUser->name} to help: "
                : "{$actor->name}: ";

            app(NotificationDispatcher::class)->send(
                eventKey: 'project_monitoring.question_asked',
                recipients: $recipients,
                title: $title,
                body: $bodyPrefix."\"{$created->question}\"",
                url: "/projects/{$esc->project_id}/escalations",
                meta: [
                    'escalation_id' => $esc->id,
                    'escalation_number' => $esc->escalation_number,
                    'question_id' => $created->id,
                    'question_type' => $created->question_type,
                    'project_id' => $esc->project_id,
                ],
                subjectType: ProjectMonitoringQuestion::class,
                subjectId: $created->id,
                dedupeKey: "monitoring-q-asked-{$created->id}",
            );
        }

        return $created;
    }

    /**
     * Post-commit hook from TaskService::changeStatus() — alerts scoped Operations Managers when a monitored task changes status.
     */
    public function notifyOnTaskStatusChanged(Task $task, string $from, string $to, User $actor): void
    {
        if ($from === $to) {
            return;
        }

        $activeItems = ProjectTaskEscalation::query()
            ->with(['project', 'reviewer'])
            ->where('task_id', $task->id)
            ->whereIn('status', [
                ProjectTaskEscalation::STATUS_SUBMITTED,
                ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                ProjectTaskEscalation::STATUS_RETURNED,
            ])
            ->get();

        foreach ($activeItems as $item) {
            $recipients = $this->resolveMonitoringReviewers($item, $actor);
            if ($recipients === []) {
                continue;
            }

            app(NotificationDispatcher::class)->send(
                eventKey: 'project_monitoring.status_changed',
                recipients: $recipients,
                title: "Monitored task status changed: {$item->curated_title}",
                body: "{$actor->name} moved task {$task->task_number} from '{$from}' to '{$to}'.",
                url: "/projects/escalations/{$item->id}",
                meta: [
                    'escalation_id' => $item->id,
                    'task_id' => $task->id,
                    'from' => $from,
                    'to' => $to,
                ],
                subjectType: ProjectTaskEscalation::class,
                subjectId: $item->id,
                dedupeKey: "monitoring-task-status-{$item->id}-{$from}-{$to}-".now()->format('YmdH'),
            );
        }
    }

    /**
     * Post-commit hook from ProjectService::changeStatus() — alerts scoped Operations Managers when a monitored project changes status.
     */
    public function notifyOnProjectStatusChanged(Project $project, string $from, string $to, User $actor): void
    {
        if ($from === $to) {
            return;
        }

        $activeItems = ProjectTaskEscalation::query()
            ->with(['project', 'reviewer'])
            ->where('project_id', $project->id)
            ->whereNull('task_id')
            ->whereIn('status', [
                ProjectTaskEscalation::STATUS_SUBMITTED,
                ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                ProjectTaskEscalation::STATUS_RETURNED,
            ])
            ->get();

        foreach ($activeItems as $item) {
            $recipients = $this->resolveMonitoringReviewers($item, $actor);
            if ($recipients === []) {
                continue;
            }

            app(NotificationDispatcher::class)->send(
                eventKey: 'project_monitoring.status_changed',
                recipients: $recipients,
                title: "Monitored project status changed: {$item->curated_title}",
                body: "{$actor->name} moved project {$project->project_number} from '{$from}' to '{$to}'.",
                url: "/projects/escalations/{$item->id}",
                meta: [
                    'escalation_id' => $item->id,
                    'project_id' => $project->id,
                    'from' => $from,
                    'to' => $to,
                ],
                subjectType: ProjectTaskEscalation::class,
                subjectId: $item->id,
                dedupeKey: "monitoring-project-status-{$item->id}-{$from}-{$to}-".now()->format('YmdH'),
            );
        }
    }

    /**
     * Daily idempotent SLA check for stale monitored items (3+ days) and unanswered questions (24h+).
     *
     * @return array{stale_notified: int, overdue_questions_notified: int}
     */
    public function checkStaleAndOverdueSlas(): array
    {
        $todayKey = now()->toDateString();
        $staleNotified = 0;
        $overdueQuestionsNotified = 0;

        $activeItems = ProjectTaskEscalation::query()
            ->with(['project.owner', 'project.lead', 'task', 'submitter', 'reviewer'])
            ->whereIn('status', [
                ProjectTaskEscalation::STATUS_SUBMITTED,
                ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                ProjectTaskEscalation::STATUS_RETURNED,
            ])
            ->get();

        foreach ($activeItems as $item) {
            if (! $item->isStale()) {
                continue;
            }

            $recipients = $this->resolveMonitoringReviewers($item, null);
            if ($recipients === []) {
                continue;
            }

            $days = $item->staleDays();
            app(NotificationDispatcher::class)->send(
                eventKey: 'project_monitoring.stale_reminder',
                recipients: $recipients,
                title: "Stale monitored item ({$days}d without update): {$item->curated_title}",
                body: "No status or progress update has been recorded in {$days} day(s).",
                url: "/projects/escalations/{$item->id}",
                meta: ['escalation_id' => $item->id, 'stale_days' => $days],
                subjectType: ProjectTaskEscalation::class,
                subjectId: $item->id,
                dedupeKey: "monitoring-stale-{$item->id}-{$todayKey}",
            );
            $staleNotified++;
        }

        $overdueQuestions = ProjectMonitoringQuestion::query()
            ->with(['escalation.project.owner', 'escalation.project.lead', 'escalation.submitter', 'asker'])
            ->whereNull('answered_at')
            ->where('created_at', '<=', now()->subHours(ProjectMonitoringQuestion::RESPONSE_OVERDUE_HOURS))
            ->get();

        foreach ($overdueQuestions as $q) {
            $esc = $q->escalation;
            if ($esc === null || in_array($esc->status, [ProjectTaskEscalation::STATUS_RESOLVED, ProjectTaskEscalation::STATUS_WITHDRAWN], true)) {
                continue;
            }

            $recipients = collect([$esc->submitter, $esc->project?->lead, $esc->project?->owner])
                ->filter(fn (?User $u): bool => $u !== null && (int) $u->getKey() !== (int) $q->asked_by)
                ->unique('id')
                ->values()
                ->all();

            if ($recipients === []) {
                continue;
            }

            app(NotificationDispatcher::class)->send(
                eventKey: 'project_monitoring.question_overdue',
                recipients: $recipients,
                title: "Unanswered Operations question (24h+): {$esc->curated_title}",
                body: "Please respond to: \"{$q->question}\"",
                url: "/projects/{$esc->project_id}/escalations",
                meta: ['escalation_id' => $esc->id, 'question_id' => $q->id],
                subjectType: ProjectMonitoringQuestion::class,
                subjectId: $q->id,
                dedupeKey: "monitoring-q-overdue-{$q->id}-{$todayKey}",
            );
            $overdueQuestionsNotified++;
        }

        return [
            'stale_notified' => $staleNotified,
            'overdue_questions_notified' => $overdueQuestionsNotified,
        ];
    }

    /**
     * Resolve the Operations Manager(s) watching this item (active reviewer first, otherwise scoped users with projects.review_escalations).
     *
     * @return list<User>
     */
    private function resolveMonitoringReviewers(ProjectTaskEscalation $item, ?User $excludeActor): array
    {
        $excludeId = $excludeActor?->getKey();

        if ($item->reviewer !== null && (int) $item->reviewer->getKey() !== (int) $excludeId) {
            return [$item->reviewer];
        }

        return User::query()
            ->activeWithAnyPermission(['projects.review_escalations'])
            ->get()
            ->filter(fn (User $u): bool => (int) $u->getKey() !== (int) $excludeId && $this->canReview($u, $item))
            ->values()
            ->all();
    }

    /**
     * Project Lead / Owner answers a monitoring question.
     * Answers are strictly immutable once submitted; notifies the asking Operations Manager post-commit.
     */
    public function answerQuestion(ProjectMonitoringQuestion $question, string $answerText, User $actor): ProjectMonitoringQuestion
    {
        $cleanAnswer = trim($answerText);
        if ($cleanAnswer === '') {
            throw ValidationException::withMessages([
                'answer' => 'Please enter an answer before submitting.',
            ]);
        }

        $answered = DB::transaction(function () use ($question, $cleanAnswer, $actor): ProjectMonitoringQuestion {
            $lockedQ = ProjectMonitoringQuestion::query()
                ->with(['asker', 'escalation'])
                ->lockForUpdate()
                ->findOrFail($question->id);

            if ($lockedQ->isAnswered()) {
                throw ValidationException::withMessages([
                    'answer' => 'This question has already been answered and is locked from further edits.',
                ]);
            }

            $lockedEsc = ProjectTaskEscalation::query()
                ->lockForUpdate()
                ->findOrFail($lockedQ->escalation_id);

            $lockedQ->update([
                'answer' => $cleanAnswer,
                'answered_by' => $actor->getKey(),
                'answered_at' => now(),
            ]);

            $hasRemainingUnanswered = ProjectMonitoringQuestion::query()
                ->where('escalation_id', $lockedEsc->id)
                ->whereNull('answered_at')
                ->exists();

            if (! $hasRemainingUnanswered && $lockedEsc->status === ProjectTaskEscalation::STATUS_RETURNED) {
                $lockedEsc->update([
                    'status' => ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                ]);
            }

            $this->audit->record(
                'project_monitoring_question.answered',
                $lockedQ,
                null,
                [
                    'escalation_id' => $lockedEsc->id,
                    'escalation_number' => $lockedEsc->escalation_number,
                    'answer' => $cleanAnswer,
                ],
                null,
                $actor,
            );

            return $lockedQ->fresh(['asker:id,name', 'answerer:id,name', 'escalation']);
        });

        $esc = $answered->escalation;
        $asker = $answered->asker;

        if ($asker !== null && (int) $asker->getKey() !== (int) $actor->getKey() && $esc !== null) {
            app(NotificationDispatcher::class)->send(
                eventKey: 'project_monitoring.question_answered',
                recipients: [$asker],
                title: "Question answered on {$esc->curated_title}",
                body: "{$actor->name} answered: \"{$answered->answer}\"",
                url: "/projects/escalations/{$esc->id}",
                meta: [
                    'escalation_id' => $esc->id,
                    'escalation_number' => $esc->escalation_number,
                    'question_id' => $answered->id,
                    'project_id' => $esc->project_id,
                ],
                subjectType: ProjectMonitoringQuestion::class,
                subjectId: $answered->id,
                dedupeKey: "monitoring-q-answered-{$answered->id}",
            );
        }

        return $answered;
    }

    /**
     * Check whether the actor can view this monitoring item and its Q&A thread.
     */
    public function canView(User $actor, ProjectTaskEscalation $escalation): bool
    {
        if ($this->canReview($actor, $escalation)) {
            return true;
        }

        return $this->canAnswer($actor, $escalation);
    }

    /**
     * Check whether the actor (Project Owner, Project Lead, or submitter) can answer monitoring questions on this item.
     */
    public function canAnswer(User $actor, ProjectTaskEscalation $escalation): bool
    {
        if ((int) $escalation->submitted_by === (int) $actor->getKey()) {
            return true;
        }

        $project = $escalation->relationLoaded('project')
            ? $escalation->project
            : $escalation->project()->first();

        if ($project === null) {
            return false;
        }

        return (int) $project->owner_user_id === (int) $actor->getKey()
            || (int) $project->lead_user_id === (int) $actor->getKey()
            || $actor->can('escalateTasks', $project);
    }

    /**
     * Check whether the actor is authorized to review this specific escalation within their scope.
     */
    public function canReview(User $actor, ProjectTaskEscalation $escalation): bool
    {
        if (! $actor->can('projects.review_escalations')) {
            return false;
        }

        $reach = $this->resolver->reach($actor, 'projects.review_escalations');
        if ($reach->isDenied() || ! $reach->capable) {
            return false;
        }

        $project = $escalation->relationLoaded('project')
            ? $escalation->project
            : $escalation->project()->first();

        if ($project === null) {
            return false;
        }

        return $reach->covers($project);
    }

    /**
     * Constrain an escalation query to records visible to the actor:
     * - Operations Managers (`projects.review_escalations`): all escalations on projects within their review reach, plus their own submissions.
     * - Project Owners / Leads: escalations on projects they own or lead, plus their own submissions.
     *
     * @param  Builder<ProjectTaskEscalation>  $query
     * @return Builder<ProjectTaskEscalation>
     */
    public function constrainForActor(Builder $query, User $actor): Builder
    {
        if ($actor->can('projects.review_escalations')) {
            $reach = $this->resolver->reach($actor, 'projects.review_escalations');

            if ($reach->unrestricted) {
                return $query;
            }

            if ($reach->capable && ! $reach->isDenied()) {
                return $query->where(function (Builder $outer) use ($reach, $actor): void {
                    $outer
                        ->whereHas('project', fn (Builder $p) => $reach->constrain($p))
                        ->orWhere('project_task_escalations.submitted_by', $actor->getKey());
                });
            }
        }

        return $query->where(function (Builder $outer) use ($actor): void {
            $outer
                ->where('project_task_escalations.submitted_by', $actor->getKey())
                ->orWhereHas('project', fn (Builder $p) => $p
                    ->where('owner_user_id', $actor->getKey())
                    ->orWhere('lead_user_id', $actor->getKey()));
        });
    }
}
