<?php

namespace App\Services\Tickets;

use App\Authorization\AccessResolver;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Status;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketFieldDefinition;
use App\Models\TicketFieldValue;
use App\Models\TicketSlaPolicy;
use App\Models\TicketStatusHistory;
use App\Models\TicketType;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class TicketService
{
    private const DETAIL_FIELDS = [
        'title', 'description', 'severity', 'priority', 'target_resolution_on',
        'likelihood', 'impact', 'investigation_notes', 'root_cause', 'resolution', 'closure_notes',
        'customer_id', 'first_response_due_at', 'resolution_due_at',
    ];

    private const PEOPLE_FIELDS = ['owner_user_id', 'reviewer_user_id'];

    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly StatusTransitions $statuses,
        private readonly AuditTrail $audit,
        private readonly ProjectAccess $projectAccess,
        private readonly TaskAccess $taskAccess,
        private readonly TaskService $tasks,
        private readonly OperationalNotifier $notifier,
        private readonly WorkflowEngine $workflow,
        private readonly AccessResolver $accessResolver,
        private readonly TicketEscalationService $escalations,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Ticket
    {
        ['ticket' => $ticket, 'afterCommit' => $afterCommit] = $this->createDeferred($data, $actor);
        $afterCommit();

        return $ticket;
    }

    /**
     * Creates the ticket inside a transaction and returns deferred post-commit side effects
     * and file-cleanup callbacks so outer transactions (such as CrmTicketService) can commit
     * before dispatching notifications and clean up files on outer rollback.
     *
     * @param  array<string, mixed>  $data
     * @return array{ticket: Ticket, afterCommit: \Closure(): void, cleanupFiles: \Closure(): void}
     */
    public function createDeferred(array $data, User $actor): array
    {
        $type = empty($data['ticket_type_id'])
            ? null
            : TicketType::query()->active()->findOrFail($data['ticket_type_id']);
        $project = empty($data['project_id']) ? null : Project::query()->findOrFail($data['project_id']);
        $task = empty($data['task_id']) ? null : Task::query()->findOrFail($data['task_id']);

        if ($task !== null && $project === null && $task->project_id !== null) {
            $project = $task->project;
            $data['project_id'] = $task->project_id;
        }

        $this->assertLinks($actor, $project, $task, $data);

        if ($project !== null) {
            $data['organizational_unit_id'] = $project->organizational_unit_id;
        } elseif ($task !== null && $task->organizational_unit_id !== null) {
            $data['organizational_unit_id'] = $task->organizational_unit_id;
        }

        if ($type?->isRisk()) {
            $this->assertRiskFields($data);
        } else {
            $data['likelihood'] = null;
            $data['impact'] = null;
        }

        $priority = $data['priority'] ?? 'medium';
        $categoryId = empty($data['ticket_category_id']) ? null : (int) $data['ticket_category_id'];
        [$responseDue, $resolutionDue] = $this->resolveSlaTargets((string) $priority, $categoryId, now());

        if (empty($data['first_response_due_at'])) {
            $data['first_response_due_at'] = $responseDue;
        }

        if (empty($data['resolution_due_at'])) {
            if (! empty($data['target_resolution_on'])) {
                $data['resolution_due_at'] = Carbon::parse($data['target_resolution_on'])->endOfDay();
            } else {
                $data['resolution_due_at'] = $resolutionDue;
                $data['target_resolution_on'] = $data['resolution_due_at']->toDateString();
            }
        } elseif (empty($data['target_resolution_on'])) {
            $data['target_resolution_on'] = Carbon::parse($data['resolution_due_at'])->toDateString();
        }

        $workflowArea = ! empty($data['workflow_area'])
            ? (string) $data['workflow_area']
            : (($project === null && $task === null && $type === null)
                ? Ticket::WORKFLOW_BPO
                : (($project === null && $task === null) ? Ticket::WORKFLOW_DEPARTMENT : Ticket::WORKFLOW_PROJECT));

        $entityType = $workflowArea === Ticket::WORKFLOW_BPO ? 'bpo_ticket' : 'ticket';

        $initial = $this->statuses->initial($entityType)
            ?? throw new DomainException("No initial {$entityType} status is configured.");

        $this->assertFieldValues((array) ($data['field_values'] ?? []));

        $assigneeIds = array_values(array_filter(array_map('intval', (array) ($data['assignee_ids'] ?? []))));
        $primaryOwnerId = $data['owner_user_id'] ?? (($assigneeIds !== [] && $actor->can('tickets.assign')) ? $assigneeIds[0] : $actor->getKey());

        /** @var list<array{disk: string, path: string}> $storedFiles Files written during the transaction, removed again if it rolls back. */
        $storedFiles = [];

        $cleanupFiles = static function () use (&$storedFiles): void {
            foreach ($storedFiles as $file) {
                Storage::disk($file['disk'])->delete($file['path']);
            }
        };

        try {
            $ticket = DB::transaction(function () use ($data, $actor, $type, $task, $workflowArea, $initial, $assigneeIds, $primaryOwnerId, &$storedFiles): Ticket {
                $ticket = Ticket::query()->create([
                    ...Arr::only($data, [
                        ...self::DETAIL_FIELDS,
                        ...self::PEOPLE_FIELDS,
                        'ticket_type_id', 'ticket_category_id', 'organizational_unit_id', 'project_id', 'task_id',
                    ]),
                    'ticket_number' => $this->ids->next('ticket'),
                    'workflow_area' => $workflowArea,
                    'status' => $initial,
                    'reporter_user_id' => $data['reporter_user_id'] ?? $actor->getKey(),
                    'owner_user_id' => $primaryOwnerId,
                    'reported_on' => $data['reported_on'] ?? now()->toDateString(),
                    'created_by' => $actor->getKey(),
                    'sla_status' => 'within_sla',
                    'sla_breached' => false,
                ]);

                if ($assigneeIds !== []) {
                    $this->syncAssignees($ticket, $assigneeIds, $actor);
                }

                if (! empty($data['field_values']) && is_array($data['field_values'])) {
                    $this->syncFieldValues($ticket, $data['field_values']);
                }

                if (! empty($data['attachments']) && is_array($data['attachments'])) {
                    foreach ($data['attachments'] as $file) {
                        if ($file instanceof UploadedFile) {
                            $attachment = $this->storeAttachment($ticket, $file, $actor);
                            $storedFiles[] = ['disk' => $attachment->disk, 'path' => $attachment->path];
                        }
                    }
                }

                TicketStatusHistory::query()->create([
                    'ticket_id' => $ticket->id,
                    'from_status' => null,
                    'to_status' => $initial,
                    'changed_by' => $actor->getKey(),
                ]);

                $this->syncBlockerTask($ticket->load('type'), $task, $actor, opening: true);

                $this->audit->record('ticket.created', $ticket, null, ['number' => $ticket->ticket_number, 'type' => $type?->code], null, $actor);

                return $ticket;
            });
        } catch (\Throwable $e) {
            $cleanupFiles();

            throw $e;
        }

        $afterCommit = function () use ($ticket, $assigneeIds, $actor): void {
            if ($assigneeIds !== []) {
                $this->accessResolver->flush();
            }

            if ($this->notifier->isCriticalTicket($ticket)) {
                $this->notifier->ticketCritical($ticket);
            }

            $this->escalations->evaluateCritical($ticket);
            $this->notifier->ticketAssigned($ticket, null, $actor);
            $this->notifyAddedAssignees($ticket, $assigneeIds, $actor);
        };

        return [
            'ticket' => $ticket,
            'afterCommit' => $afterCommit,
            'cleanupFiles' => $cleanupFiles,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Ticket $ticket, array $data, User $actor): Ticket
    {
        if ($ticket->isClosed()) {
            throw new DomainException('A closed ticket cannot be edited. Reopen it first.');
        }

        // An explicitly empty type (BPO & service desk) clears the type; an absent key keeps it.
        $type = ! array_key_exists('ticket_type_id', $data)
            ? $ticket->type
            : (blank($data['ticket_type_id'])
                ? null
                : TicketType::query()->active()->findOrFail($data['ticket_type_id']));

        $project = array_key_exists('project_id', $data)
            ? (empty($data['project_id']) ? null : Project::query()->findOrFail($data['project_id']))
            : $ticket->project;

        $task = array_key_exists('task_id', $data)
            ? (empty($data['task_id']) ? null : Task::query()->findOrFail($data['task_id']))
            : $ticket->task;

        $this->assertLinks($actor, $project, $task, [
            'organizational_unit_id' => $data['organizational_unit_id'] ?? $ticket->organizational_unit_id,
            'project_id' => $project?->id,
            'task_id' => $task?->id,
        ]);

        if ($project !== null && array_key_exists('project_id', $data)) {
            $data['organizational_unit_id'] = $project->organizational_unit_id;
        }

        $merged = [...$ticket->only(['likelihood', 'impact']), ...$data];

        if ($type?->isRisk()) {
            $this->assertRiskFields($merged);
        } else {
            $data['likelihood'] = null;
            $data['impact'] = null;
        }

        if (array_key_exists('field_values', $data)) {
            $this->assertFieldValues((array) $data['field_values'], $ticket);
        }

        $wasCritical = $this->notifier->isCriticalTicket($ticket);
        $previousOwner = $ticket->owner_user_id;

        $addedAssigneeIds = [];

        $ticket = DB::transaction(function () use ($ticket, $data, $actor, &$addedAssigneeIds): Ticket {
            $before = $ticket->only(['title', 'status', 'priority', 'severity']);
            $previousPriority = $ticket->priority;
            $previousCategoryId = $ticket->ticket_category_id;

            $ticket->fill(Arr::only($data, [
                ...self::DETAIL_FIELDS,
                ...self::PEOPLE_FIELDS,
                'workflow_area', 'ticket_type_id', 'ticket_category_id', 'organizational_unit_id', 'project_id', 'task_id',
            ]));

            if ($ticket->priority !== $previousPriority || $ticket->ticket_category_id !== $previousCategoryId) {
                $base = $ticket->created_at ?? now();
                [$newResponseDue, $newResolutionDue] = $this->resolveSlaTargets(
                    (string) $ticket->priority,
                    $ticket->ticket_category_id === null ? null : (int) $ticket->ticket_category_id,
                    $base
                );
                $pausedOffset = (int) ($ticket->sla_paused_seconds ?? 0);

                if ($ticket->first_responded_at === null && ! array_key_exists('first_response_due_at', $data)) {
                    $ticket->first_response_due_at = $newResponseDue->copy()->addSeconds($pausedOffset);
                }

                if ($ticket->resolved_at === null && ! array_key_exists('resolution_due_at', $data)) {
                    $ticket->resolution_due_at = $newResolutionDue->copy()->addSeconds($pausedOffset);
                    if (! array_key_exists('target_resolution_on', $data)) {
                        $ticket->target_resolution_on = $ticket->resolution_due_at->toDateString();
                    }
                }

                $ticket->sla_breached = false;
                if (! $ticket->isWithinSlaWarningThreshold()) {
                    $ticket->sla_warning_at = null;
                    $ticket->sla_warning_alerted_at = null;
                }
            }

            $ticket->sla_breached = $ticket->isSlaBreached();
            $ticket->sla_status = $ticket->computeSlaStatus();

            if ($ticket->isDirty()) {
                $ticket->save();
                $this->audit->record('ticket.updated', $ticket, $before, $ticket->only(['title', 'status', 'priority', 'severity']), null, $actor);
            }

            if ($ticket->ticket_category_id !== $previousCategoryId) {
                $this->audit->record('ticket.category_changed', $ticket, ['ticket_category_id' => $previousCategoryId], ['ticket_category_id' => $ticket->ticket_category_id], null, $actor);
            }

            if (array_key_exists('assignee_ids', $data) && is_array($data['assignee_ids'])) {
                $assigneeChange = $this->syncAssignees($ticket, array_values(array_filter(array_map('intval', $data['assignee_ids']))), $actor);
                $addedAssigneeIds = $assigneeChange['added'];

                if ($assigneeChange['added'] !== [] || $assigneeChange['removed'] !== []) {
                    $this->audit->record('ticket.assignees_changed', $ticket, ['removed_user_ids' => $assigneeChange['removed']], ['added_user_ids' => $assigneeChange['added']], null, $actor);
                }
            }

            if (array_key_exists('field_values', $data) && is_array($data['field_values'])) {
                $this->syncFieldValues($ticket, $data['field_values']);
            }

            return $ticket->load('type');
        });

        if (array_key_exists('assignee_ids', $data)) {
            $this->accessResolver->flush();
        }

        if (! $wasCritical && $this->notifier->isCriticalTicket($ticket)) {
            $this->notifier->ticketCritical($ticket);
        }

        $this->escalations->evaluateCritical($ticket);

        if (array_key_exists('owner_user_id', $data)) {
            $this->notifier->ticketAssigned($ticket, $previousOwner, $actor);
        }

        $this->notifyAddedAssignees($ticket, $addedAssigneeIds, $actor);

        return $ticket;
    }

    public function changeStatus(Ticket $ticket, string $to, ?string $reason, User $actor): Ticket
    {
        $from = $ticket->status;
        $entityType = $ticket->statusEntityType();
        $this->statuses->assertAllowed($entityType, $from, $to);
        $this->workflow->assertTransition($entityType, $from, $to, [
            'owner_user_id' => $ticket->owner_user_id,
            'reviewer_user_id' => $ticket->reviewer_user_id,
            'priority' => $ticket->priority,
            'severity' => $ticket->severity,
        ]);

        if (in_array($to, Status::reasonRequiredKeys($entityType, (array) config('tickets.statuses.reason_required', [])), true) && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for this status.']);
        }

        $resolvedKeys = Status::resolvedKeys($entityType, ['resolved']);
        $closedKeys = Status::closedKeys($entityType, (array) config('tickets.statuses.closed', ['closed', 'cancelled']));
        $blockedKeys = Status::blockedKeys($entityType, ['blocked']);
        $pausingStatuses = Status::slaPausingKeys($entityType, (array) config('tickets.statuses.sla_pausing', ['waiting_customer']));
        $openBlockerKeys = Status::openBlockerKeys($entityType, (array) config('tickets.statuses.open_blocker', []));
        $initialStatus = $this->statuses->initial($entityType);

        $toIsResolved = in_array($to, $resolvedKeys, true);
        $toIsClosed = in_array($to, $closedKeys, true);
        $fromIsResolved = in_array($from, $resolvedKeys, true);
        $fromIsBlocked = in_array($from, $blockedKeys, true);
        $toIsBlocked = in_array($to, $blockedKeys, true);

        if ($toIsResolved && ($ticket->customer_id !== null || $ticket->crmMeta()->exists()) && trim((string) $reason) === '' && trim((string) $ticket->resolution) === '') {
            throw ValidationException::withMessages(['reason' => 'A resolution note is required when resolving a customer ticket.']);
        }

        $ticket = DB::transaction(function () use ($ticket, $from, $to, $reason, $actor, $toIsResolved, $toIsClosed, $pausingStatuses, $openBlockerKeys, $initialStatus): Ticket {
            $resolvedAt = ($toIsResolved || $toIsClosed)
                ? ($ticket->resolved_at ?? now())
                : null;
            $closedAt = $toIsClosed ? ($ticket->closed_at ?? now()) : null;
            $firstRespondedAt = $ticket->first_responded_at;

            if ($firstRespondedAt === null && ($from === null || $from === $initialStatus) && $to !== $initialStatus) {
                $firstRespondedAt = now();
            }

            $wasPaused = in_array($from, $pausingStatuses, true) || $ticket->sla_paused_at !== null;
            $willPause = in_array($to, $pausingStatuses, true);

            if (! $wasPaused && $willPause) {
                $ticket->sla_paused_at = now();
            } elseif ($wasPaused && ! $willPause) {
                $pausedSeconds = $ticket->sla_paused_at !== null
                    ? max(0, (int) $ticket->sla_paused_at->diffInSeconds(now()))
                    : 0;
                $ticket->sla_paused_seconds = (int) ($ticket->sla_paused_seconds ?? 0) + $pausedSeconds;
                $ticket->sla_paused_at = null;

                if ($pausedSeconds > 0) {
                    if ($firstRespondedAt === null && $ticket->first_response_due_at !== null) {
                        $ticket->first_response_due_at = $ticket->first_response_due_at->copy()->addSeconds($pausedSeconds);
                    }
                    if ($resolvedAt === null && $ticket->resolution_due_at !== null) {
                        $ticket->resolution_due_at = $ticket->resolution_due_at->copy()->addSeconds($pausedSeconds);
                    }
                }
            }

            if ($toIsResolved && trim((string) $reason) !== '') {
                $ticket->resolution = trim((string) $reason);
            }

            $ticket->forceFill([
                'status' => $to,
                'first_responded_at' => $firstRespondedAt,
                'resolved_at' => $resolvedAt,
                'closed_at' => $closedAt,
            ]);

            $ticket->sla_status = $ticket->computeSlaStatus();
            $ticket->sla_breached = $ticket->isSlaBreached();
            if ($ticket->sla_breached && $ticket->sla_breached_at === null) {
                $ticket->sla_breached_at = now();
            }

            $ticket->save();

            TicketStatusHistory::query()->create([
                'ticket_id' => $ticket->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason ?: null,
                'changed_by' => $actor->getKey(),
            ]);

            $this->syncBlockerTask($ticket->load(['type', 'task']), $ticket->task, $actor, opening: in_array($to, $openBlockerKeys, true));

            $this->audit->record('ticket.status_changed', $ticket, ['status' => $from], ['status' => $to, 'reason' => $reason], null, $actor);

            return $ticket;
        });

        if ($toIsBlocked && ! $fromIsBlocked) {
            $this->notifier->ticketBlocked($ticket);
        }

        if ($toIsResolved && ! $fromIsResolved) {
            $this->notifier->ticketResolved($ticket, $actor);
        }

        $this->workflow->afterTransition($entityType, $ticket, $from, $to, $actor, ['reason' => $reason]);

        return $ticket;
    }

    public function addComment(
        Ticket $ticket,
        string $body,
        User $actor,
        string $visibility = TicketComment::VISIBILITY_PUBLIC
    ): TicketComment {
        $normalizedVisibility = in_array($visibility, TicketComment::VISIBILITIES, true)
            ? $visibility
            : TicketComment::VISIBILITY_PUBLIC;
        $trimmedBody = trim($body);
        $mentionedUsers = $normalizedVisibility === TicketComment::VISIBILITY_INTERNAL
            ? $this->resolveMentionedUsers($trimmedBody, $actor)
            : [];
        $mentionedUserIds = array_values(array_map(fn (User $u): int => (int) $u->id, $mentionedUsers));

        $comment = DB::transaction(function () use ($ticket, $trimmedBody, $actor, $normalizedVisibility, $mentionedUserIds): TicketComment {
            $comment = $ticket->comments()->create([
                'user_id' => $actor->getKey(),
                'body' => $trimmedBody,
                'visibility' => $normalizedVisibility,
                'mentioned_user_ids' => $mentionedUserIds !== [] ? $mentionedUserIds : null,
            ]);

            // Customer-facing tickets (host customer link or CRM bridge meta) always treat a
            // public staff comment as the first response to the customer; internal tickets keep
            // the legacy "reporter reply does not count" semantics.
            $customerFacing = $normalizedVisibility === TicketComment::VISIBILITY_PUBLIC
                && ($ticket->customer_id !== null || $ticket->crmMeta()->exists());

            if (
                $normalizedVisibility === TicketComment::VISIBILITY_PUBLIC
                && ($customerFacing || (int) $actor->getKey() !== (int) $ticket->reporter_user_id)
            ) {
                $now = now();
                $stamped = Ticket::query()
                    ->whereKey($ticket->id)
                    ->whereNull('first_responded_at')
                    ->update(['first_responded_at' => $now]);

                if ($stamped > 0) {
                    $ticket->first_responded_at = $now;
                    $ticket->sla_status = $ticket->computeSlaStatus();
                    $ticket->sla_breached = $ticket->isSlaBreached();
                    if ($ticket->sla_breached && $ticket->sla_breached_at === null) {
                        $ticket->sla_breached_at = $now;
                    }
                    $ticket->save();

                    if ($ticket->customer_id !== null) {
                        $slaNote = $ticket->isResponseBreached()
                            ? ' (SLA Response Deadline Breached)'
                            : ' (Within SLA Target)';

                        Activity::query()->create([
                            'number' => $this->ids->next('crm_activity'),
                            'type' => ActivityType::Call,
                            'subject' => "First Response: {$ticket->ticket_number}",
                            'description' => "First response logged on {$now->toDateTimeString()}{$slaNote}.",
                            'related_type' => CrmEntityType::Customer,
                            'related_id' => $ticket->customer_id,
                            'due_date' => $now->toDateString(),
                            'completed_at' => $now,
                            'owner_id' => $actor->getKey(),
                            'created_by_user_id' => $actor->getKey(),
                        ]);
                    }
                }
            }

            $entityType = $ticket->statusEntityType();
            $resolvedKeys = Status::resolvedKeys($entityType, ['resolved']);
            $reopenTarget = Status::reopenTargetKey($entityType, 'reopened');

            if (
                $normalizedVisibility === TicketComment::VISIBILITY_PUBLIC
                && $reopenTarget !== null
                && in_array($ticket->status, $resolvedKeys, true)
                && (int) $actor->getKey() === (int) $ticket->reporter_user_id
                && ! $customerFacing
            ) {
                $reopenWindowDays = (int) config('tickets.reopen_window_days', 7);
                if ($ticket->resolved_at === null || $ticket->resolved_at->diffInDays(now()) <= $reopenWindowDays) {
                    $previousStatus = $ticket->status;
                    $ticket->forceFill([
                        'status' => $reopenTarget,
                        'resolved_at' => null,
                        'closed_at' => null,
                    ]);
                    $ticket->sla_status = $ticket->computeSlaStatus();
                    $ticket->save();

                    TicketStatusHistory::query()->create([
                        'ticket_id' => $ticket->id,
                        'from_status' => $previousStatus,
                        'to_status' => $reopenTarget,
                        'reason' => 'Auto-reopened by reporter reply within reopen window.',
                        'changed_by' => $actor->getKey(),
                    ]);

                    $this->audit->record('ticket.auto_reopened', $ticket, ['status' => $previousStatus], ['status' => $reopenTarget, 'comment_id' => $comment->id], null, $actor);
                }
            }

            $this->audit->record('ticket.commented', $ticket, null, [
                'comment_id' => $comment->id,
                'visibility' => $normalizedVisibility,
                'mentioned_user_ids' => $mentionedUserIds,
            ], null, $actor);

            return $comment;
        });

        if ($mentionedUsers !== []) {
            $this->notifier->ticketCommentMentioned($ticket, $mentionedUsers, $actor);
        }

        return $comment;
    }

    /**
     * Check open tickets for SLA warnings and breaches and dispatch notifications.
     */
    public function checkSlaBreaches(): int
    {
        $closedKeys = array_values(array_unique([
            ...Status::closedKeys('ticket', (array) config('tickets.statuses.closed', [])),
            ...Status::closedKeys('bpo_ticket', []),
        ]));
        $pausingKeys = array_values(array_unique([
            ...Status::slaPausingKeys('ticket', (array) config('tickets.statuses.sla_pausing', [])),
            ...Status::slaPausingKeys('bpo_ticket', []),
        ]));
        $openTickets = Ticket::query()
            ->whereNotIn('status', array_values(array_unique([...$closedKeys, ...$pausingKeys])))
            ->whereNull('closed_at')
            ->whereNull('sla_paused_at')
            ->where('sla_breached', false)
            ->get();

        $breachedCount = 0;

        foreach ($openTickets as $ticket) {
            $clock = $ticket->effectiveSlaClock();
            $breachType = null;
            if ($ticket->first_responded_at === null && $ticket->first_response_due_at !== null && $clock->gt($ticket->first_response_due_at)) {
                $breachType = 'first response';
            } elseif ($ticket->resolved_at === null && $ticket->resolution_due_at !== null && $clock->gt($ticket->resolution_due_at)) {
                $breachType = 'resolution';
            }

            if ($breachType !== null) {
                $ticket->update([
                    'sla_breached' => true,
                    'sla_status' => 'breached',
                    'sla_breached_at' => now(),
                    'sla_breach_alerted_at' => now(),
                ]);

                $this->audit->record('ticket.sla_breached', $ticket, null, ['breach_type' => $breachType], null, null);
                $this->notifier->ticketSlaBreached($ticket, $breachType);
                $breachedCount++;
            } else {
                $newStatus = $ticket->computeSlaStatus();
                if ($newStatus === 'near_breach' && $ticket->sla_warning_alerted_at === null) {
                    $now = now();
                    $claimed = Ticket::query()
                        ->whereKey($ticket->id)
                        ->whereNull('sla_warning_alerted_at')
                        ->update([
                            'sla_status' => 'near_breach',
                            'sla_warning_at' => $ticket->sla_warning_at ?? $now,
                            'sla_warning_alerted_at' => $now,
                        ]);

                    if ($claimed > 0) {
                        $ticket->refresh();
                        $warningKind = ($ticket->first_responded_at === null && $ticket->first_response_due_at !== null)
                            ? 'first response'
                            : 'resolution';
                        $this->audit->record('ticket.sla_warning', $ticket, null, ['warning_kind' => $warningKind], null, null);
                        $this->notifier->ticketSlaWarning($ticket, $warningKind);
                    }
                } elseif ($newStatus !== $ticket->sla_status) {
                    $ticket->update(['sla_status' => $newStatus]);
                }
            }
        }

        $this->escalations->processOverdueEscalations();

        return $breachedCount;
    }

    /**
     * Auto-close tickets that have remained in 'resolved' status past the configured threshold.
     */
    public function autoCloseResolvedTickets(?int $afterDays = null): int
    {
        $days = $afterDays ?? (int) config('tickets.auto_close_resolved_after_days', 5);
        $cutoff = now()->subDays(max(1, $days));

        $resolvedKeys = Status::resolvedKeys('ticket', ['resolved']);
        $closedKeys = Status::closedKeys('ticket', (array) config('tickets.statuses.closed', ['closed', 'cancelled']));
        $eligibleResolvedKeys = array_values(array_diff($resolvedKeys, $closedKeys));
        $autoCloseTarget = Status::autoCloseTargetKey('ticket', 'closed');

        if ($eligibleResolvedKeys === [] || $autoCloseTarget === null) {
            return 0;
        }

        $tickets = Ticket::query()
            ->whereIn('status', $eligibleResolvedKeys)
            ->whereNull('closed_at')
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '<=', $cutoff)
            ->get();

        $closedCount = 0;

        foreach ($tickets as $ticket) {
            DB::transaction(function () use ($ticket, $days, $eligibleResolvedKeys, $autoCloseTarget, &$closedCount): void {
                $locked = Ticket::query()
                    ->whereKey($ticket->id)
                    ->whereIn('status', $eligibleResolvedKeys)
                    ->whereNull('closed_at')
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    return;
                }

                $previousStatus = $locked->status;
                $now = now();
                $locked->update([
                    'status' => $autoCloseTarget,
                    'closed_at' => $now,
                ]);

                TicketStatusHistory::query()->create([
                    'ticket_id' => $locked->id,
                    'from_status' => $previousStatus,
                    'to_status' => $autoCloseTarget,
                    'reason' => "Auto-closed after {$days} days in resolved status.",
                    'changed_by' => null,
                ]);

                $this->audit->record('ticket.auto_closed', $locked, ['status' => $previousStatus], ['status' => $autoCloseTarget, 'after_days' => $days], null, null);
                $closedCount++;
            });
        }

        return $closedCount;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertLinks(User $actor, ?Project $project, ?Task $task, array $data): void
    {
        if ($project !== null && ! $this->projectAccess->allows($actor, 'projects.view', $project)) {
            throw ValidationException::withMessages(['project_id' => 'You cannot link a project you cannot see.']);
        }

        if ($task !== null) {
            if (! $this->taskAccess->allows($actor, 'tasks.view', $task)) {
                throw ValidationException::withMessages(['task_id' => 'You cannot link a task you cannot see.']);
            }

            if ($project !== null && (int) $task->project_id !== (int) $project->id) {
                throw ValidationException::withMessages(['task_id' => 'That task does not belong to the selected project.']);
            }

            if ($project === null && $task->project_id !== null) {
                // Inherit project from the task when only a task was chosen.
            }
        }

        if (! empty($data['organizational_unit_id']) && $project === null) {
            // Unit is free-form for standalone tickets; create path already validates existence.
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertRiskFields(array $data): void
    {
        $errors = [];

        if (empty($data['likelihood']) || ! in_array($data['likelihood'], (array) config('tickets.likelihood'), true)) {
            $errors['likelihood'] = 'Choose a likelihood for a risk ticket.';
        }

        if (empty($data['impact']) || ! in_array($data['impact'], (array) config('tickets.impact'), true)) {
            $errors['impact'] = 'Choose an impact for a risk ticket.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function syncBlockerTask(Ticket $ticket, ?Task $task, User $actor, bool $opening): void
    {
        if (! config('tickets.blocker_sync_task_status', true)) {
            return;
        }

        if (! $ticket->type?->isBlocker() || $task === null) {
            return;
        }

        if ($opening) {
            if ($task->status !== 'blocked' && ! $task->isClosed()) {
                try {
                    $this->tasks->changeStatus($task, 'blocked', 'Linked blocker ticket '.$ticket->ticket_number, $actor);
                } catch (\Throwable) {
                    // Task transition may be disallowed; ticket still stands alone.
                }
            }

            return;
        }

        $resolvedOrClosed = array_values(array_unique([
            ...Status::resolvedKeys('ticket', ['resolved']),
            ...Status::closedKeys('ticket', (array) config('tickets.statuses.closed', ['closed', 'cancelled'])),
        ]));

        if (! in_array($ticket->status, $resolvedOrClosed, true)) {
            return;
        }

        $stillOpen = Ticket::query()
            ->where('task_id', $task->id)
            ->where('id', '!=', $ticket->id)
            ->whereIn('status', Status::openBlockerKeys('ticket', (array) config('tickets.statuses.open_blocker', [])))
            ->whereHas('type', fn ($q) => $q->where('kind', TicketType::KIND_BLOCKER))
            ->exists();

        if ($stillOpen || $task->status !== 'blocked') {
            return;
        }

        try {
            $this->tasks->changeStatus($task, 'in_progress', 'Blocker ticket '.$ticket->ticket_number.' resolved', $actor);
        } catch (\Throwable) {
            // Leave the task as-is if the graph refuses the move.
        }
    }

    /**
     * Tell newly added assignees, except the actor and the owner (who is told by ticketAssigned()).
     *
     * @param  list<int>  $addedIds
     */
    private function notifyAddedAssignees(Ticket $ticket, array $addedIds, User $actor): void
    {
        $recipientIds = array_values(array_diff(
            $addedIds,
            [(int) $actor->getKey(), (int) $ticket->owner_user_id],
        ));

        if ($recipientIds === []) {
            return;
        }

        $this->notifier->ticketAssigneesAdded($ticket, User::query()->whereKey($recipientIds)->get()->all(), $actor);
    }

    /**
     * A category policy for the priority wins over the priority's default policy.
     *
     * @return array{0: int, 1: int}
     */
    public function resolveSlaHours(string $priority, ?int $categoryId = null): array
    {
        $policy = $this->findSlaPolicy($priority, $categoryId);

        if ($policy !== null) {
            return [$policy->response_hours, $policy->resolution_hours];
        }

        $slaConfig = (array) config("tickets.sla.{$priority}", []);

        return [
            (int) ($slaConfig['response_hours'] ?? 8),
            (int) ($slaConfig['resolution_hours'] ?? 72),
        ];
    }

    /**
     * Resolve first-response and resolution deadline timestamps, respecting business hours when configured.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolveSlaTargets(string $priority, ?int $categoryId = null, ?Carbon $start = null): array
    {
        $base = $start !== null ? $start->copy() : now();
        $policy = $this->findSlaPolicy($priority, $categoryId);

        if ($policy !== null) {
            $responseHours = (int) $policy->response_hours;
            $resolutionHours = (int) $policy->resolution_hours;
            $useBusinessHours = ! (bool) ($policy->is_24_7 ?? true);
        } else {
            [$responseHours, $resolutionHours] = $this->resolveSlaHours($priority, null);
            $useBusinessHours = (bool) config('tickets.business_hours.enabled', false);
        }

        if ($useBusinessHours) {
            $calculator = app(BusinessHoursCalculator::class);

            return [
                $calculator->addBusinessHours($base, $responseHours),
                $calculator->addBusinessHours($base, $resolutionHours),
            ];
        }

        return [
            $base->copy()->addHours($responseHours),
            $base->copy()->addHours($resolutionHours),
        ];
    }

    private function findSlaPolicy(string $priority, ?int $categoryId = null): ?TicketSlaPolicy
    {
        if ($categoryId !== null) {
            $categoryPolicy = TicketSlaPolicy::query()
                ->active()
                ->where('priority', $priority)
                ->where('ticket_category_id', $categoryId)
                ->orderBy('id')
                ->first();

            if ($categoryPolicy !== null) {
                return $categoryPolicy;
            }
        }

        return TicketSlaPolicy::query()
            ->active()
            ->where('priority', $priority)
            ->whereNull('ticket_category_id')
            ->orderBy('response_hours')
            ->orderBy('resolution_hours')
            ->orderBy('id')
            ->first();
    }

    /**
     * Resolve active users mentioned with @Name or @email in an internal note.
     *
     * @return list<User>
     */
    private function resolveMentionedUsers(string $body, User $actor): array
    {
        if (! str_contains($body, '@')) {
            return [];
        }

        $activeUsers = User::query()
            ->whereNull('deactivated_at')
            ->whereKeyNot($actor->getKey())
            ->get(['id', 'name', 'email']);

        $matched = [];
        foreach ($activeUsers as $candidate) {
            $name = trim((string) $candidate->name);
            $email = trim((string) $candidate->email);
            $localPart = $email !== '' ? strtok($email, '@') : '';

            if ($name !== '' && preg_match('/@'.preg_quote($name, '/').'(?![A-Za-z0-9_])/iu', $body) === 1) {
                $matched[$candidate->id] = $candidate;

                continue;
            }

            if ($email !== '' && preg_match('/@'.preg_quote($email, '/').'(?![A-Za-z0-9_])/iu', $body) === 1) {
                $matched[$candidate->id] = $candidate;

                continue;
            }

            if (is_string($localPart) && $localPart !== '' && preg_match('/@'.preg_quote($localPart, '/').'(?![A-Za-z0-9_])/iu', $body) === 1) {
                $matched[$candidate->id] = $candidate;
            }
        }

        return array_values($matched);
    }

    /**
     * Existing assignees keep their original assigned_at/assigned_by; only the difference is written.
     *
     * @param  list<int>  $assigneeIds
     * @return array{added: list<int>, removed: list<int>}
     */
    public function syncAssignees(Ticket $ticket, array $assigneeIds, ?User $actor = null): array
    {
        $wanted = array_values(array_unique(array_map('intval', $assigneeIds)));
        $current = $ticket->assignees()->pluck('users.id')->map(fn ($id): int => (int) $id)->all();

        $added = array_values(array_diff($wanted, $current));
        $removed = array_values(array_diff($current, $wanted));

        if ($removed !== []) {
            $ticket->assignees()->detach($removed);
        }

        if ($added !== []) {
            $now = now();
            $ticket->assignees()->attach(collect($added)->mapWithKeys(fn (int $userId): array => [
                $userId => ['assigned_by' => $actor?->getKey(), 'assigned_at' => $now],
            ])->all());
        }

        $ticket->unsetRelation('assignees');

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * Validate custom field input against the active field definitions:
     * unknown fields, value types, select options and required fields.
     *
     * @param  array<int|string, mixed>  $fieldValues
     */
    public function assertFieldValues(array $fieldValues, ?Ticket $ticket = null): void
    {
        $definitions = TicketFieldDefinition::query()->active()->get();
        $byId = $definitions->keyBy('id');
        $byKey = $definitions->keyBy('key');
        $errors = [];
        $provided = [];

        foreach ($fieldValues as $identifier => $value) {
            $definition = is_numeric($identifier)
                ? $byId->get((int) $identifier)
                : $byKey->get((string) $identifier);

            if (! $definition instanceof TicketFieldDefinition) {
                $errors["field_values.{$identifier}"] = 'This field does not exist or is inactive.';

                continue;
            }

            $provided[$definition->id] = $value;

            if ($value === null || $value === '') {
                continue;
            }

            if (! is_scalar($value)) {
                $errors["field_values.{$identifier}"] = "{$definition->name} must be a single value.";

                continue;
            }

            $message = $this->fieldValueError($definition, (string) $value);

            if ($message !== null) {
                $errors["field_values.{$identifier}"] = $message;
            }
        }

        $stored = $ticket === null
            ? []
            : TicketFieldValue::query()->where('ticket_id', $ticket->id)->get()
                ->mapWithKeys(fn (TicketFieldValue $v): array => [$v->ticket_field_definition_id => $v->displayValue()])
                ->all();

        foreach ($definitions as $definition) {
            if (! $definition->is_required) {
                continue;
            }

            $value = array_key_exists($definition->id, $provided) ? $provided[$definition->id] : ($stored[$definition->id] ?? null);

            if ($value === null || $value === '') {
                $errors["field_values.{$definition->id}"] = "{$definition->name} is required.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function fieldValueError(TicketFieldDefinition $definition, string $value): ?string
    {
        $valid = match ($definition->field_type) {
            'number' => is_numeric($value),
            'date' => strtotime($value) !== false,
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'phone' => preg_match('/^[0-9+\-\s().]{5,30}$/', $value) === 1,
            'boolean' => in_array(strtolower($value), ['0', '1', 'true', 'false'], true),
            'select' => in_array($value, array_map('strval', (array) ($definition->options ?? [])), true),
            default => true,
        };

        return $valid ? null : "{$definition->name} has an invalid value.";
    }

    /**
     * @param  array<int|string, mixed>  $fieldValues
     */
    public function syncFieldValues(Ticket $ticket, array $fieldValues): void
    {
        $definitions = TicketFieldDefinition::query()->active()->get();
        $byId = $definitions->keyBy('id');
        $byKey = $definitions->keyBy('key');

        foreach ($fieldValues as $identifier => $value) {
            $definition = is_numeric($identifier)
                ? $byId->get((int) $identifier)
                : $byKey->get((string) $identifier);

            if (! $definition instanceof TicketFieldDefinition) {
                continue;
            }

            if ($value === null || $value === '') {
                TicketFieldValue::query()
                    ->where('ticket_id', $ticket->id)
                    ->where('ticket_field_definition_id', $definition->id)
                    ->delete();

                continue;
            }

            $stringValue = is_scalar($value) ? (string) $value : json_encode($value);
            $isLong = strlen($stringValue) > 500 || $definition->field_type === 'textarea';

            TicketFieldValue::query()->updateOrCreate(
                [
                    'ticket_id' => $ticket->id,
                    'ticket_field_definition_id' => $definition->id,
                ],
                [
                    'value_text' => $isLong ? mb_substr($stringValue, 0, 500) : $stringValue,
                    'value_long' => $isLong ? $stringValue : null,
                ]
            );
        }
    }

    public function storeAttachment(
        Ticket $ticket,
        UploadedFile $file,
        ?User $actor = null,
        string $kind = TicketAttachment::KIND_ATTACHMENT
    ): TicketAttachment {
        if (! in_array($kind, TicketAttachment::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => 'Unsupported attachment kind.']);
        }

        if (! in_array(strtolower($file->getClientOriginalExtension()), TicketAttachment::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'attachment' => 'This file type is not allowed.',
            ]);
        }

        $size = (int) $file->getSize();
        if ($size > TicketAttachment::MAX_SIZE_BYTES) {
            throw ValidationException::withMessages([
                'attachment' => 'Attachment exceeds the 5MB maximum file size.',
            ]);
        }

        $disk = 'local';
        $path = $file->store("tickets/{$ticket->id}/attachments", $disk);

        if ($path === false) {
            throw new DomainException('Failed to store ticket attachment.');
        }

        try {
            $attachment = TicketAttachment::query()->create([
                'ticket_id' => $ticket->id,
                'uploaded_by' => $actor?->getKey(),
                'disk' => $disk,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size_bytes' => $size,
                'kind' => $kind,
            ]);

            $this->audit->record('ticket.attachment_added', $ticket, null, [
                'attachment_id' => $attachment->id,
                'original_name' => $attachment->original_name,
                'kind' => $kind,
            ], null, $actor);
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }

        return $attachment;
    }

    public function deleteAttachment(TicketAttachment $attachment, ?User $actor = null): void
    {
        $ticket = $attachment->ticket;
        $disk = $attachment->disk ?: 'local';
        $path = $attachment->path;
        $meta = ['attachment_id' => $attachment->id, 'original_name' => $attachment->original_name];

        DB::transaction(function () use ($attachment, $ticket, $meta, $actor): void {
            $attachment->delete();

            if ($ticket !== null) {
                $this->audit->record('ticket.attachment_removed', $ticket, $meta, null, null, $actor);
            }
        });

        if ($path) {
            Storage::disk($disk)->delete($path);
        }
    }

    public function delete(Ticket $ticket, User $actor): void
    {
        $ticket->load(['type', 'task', 'attachments']);
        $files = $ticket->attachments->map(fn (TicketAttachment $a): array => [
            'disk' => $a->disk ?: 'local',
            'path' => $a->path,
        ])->all();
        $task = $ticket->task;
        $wasBlocker = $ticket->type?->isBlocker() ?? false;
        $ticketNumber = $ticket->ticket_number;

        DB::transaction(function () use ($ticket, $actor): void {
            $this->audit->record('ticket.deleted', $ticket, [
                'ticket_number' => $ticket->ticket_number,
                'title' => $ticket->title,
                'status' => $ticket->status,
            ], null, null, $actor);

            $ticket->delete();
        });

        foreach ($files as $file) {
            if (! empty($file['path'])) {
                Storage::disk($file['disk'])->delete($file['path']);
            }
        }

        if ($wasBlocker && $task !== null && config('tickets.blocker_sync_task_status', true)) {
            $stillOpen = Ticket::query()
                ->where('task_id', $task->id)
                ->whereIn('status', Status::openBlockerKeys('ticket', (array) config('tickets.statuses.open_blocker', [])))
                ->whereHas('type', fn ($q) => $q->where('kind', TicketType::KIND_BLOCKER))
                ->exists();

            if (! $stillOpen && $task->status === 'blocked') {
                try {
                    $this->tasks->changeStatus($task, 'in_progress', 'Blocker ticket '.$ticketNumber.' deleted', $actor);
                } catch (\Throwable) {
                    // Leave the task as-is if the graph refuses the move.
                }
            }
        }

        $this->accessResolver->flush();
    }
}
