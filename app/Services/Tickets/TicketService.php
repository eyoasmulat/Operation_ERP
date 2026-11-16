<?php

namespace App\Services\Tickets;

use App\Models\Project;
use App\Models\Status;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketComment;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Ticket
    {
        $type = TicketType::query()->active()->findOrFail($data['ticket_type_id']);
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

        if ($type->isRisk()) {
            $this->assertRiskFields($data);
        } else {
            $data['likelihood'] = null;
            $data['impact'] = null;
        }

        $priority = $data['priority'] ?? 'medium';
        $slaConfig = (array) config("tickets.sla.{$priority}", []);
        $responseHours = (int) ($slaConfig['response_hours'] ?? 8);
        $resolutionHours = (int) ($slaConfig['resolution_hours'] ?? 72);

        if (empty($data['first_response_due_at'])) {
            $data['first_response_due_at'] = now()->addHours($responseHours);
        }

        if (empty($data['resolution_due_at'])) {
            if (! empty($data['target_resolution_on'])) {
                $data['resolution_due_at'] = Carbon::parse($data['target_resolution_on'])->endOfDay();
            } else {
                $data['resolution_due_at'] = now()->addHours($resolutionHours);
                $data['target_resolution_on'] = $data['resolution_due_at']->toDateString();
            }
        } elseif (empty($data['target_resolution_on'])) {
            $data['target_resolution_on'] = Carbon::parse($data['resolution_due_at'])->toDateString();
        }

        $initial = $this->statuses->initial('ticket')
            ?? throw new DomainException('No initial ticket status is configured.');

        $ticket = DB::transaction(function () use ($data, $actor, $type, $task, $initial): Ticket {
            $ticket = Ticket::query()->create([
                ...Arr::only($data, [
                    ...self::DETAIL_FIELDS,
                    ...self::PEOPLE_FIELDS,
                    'ticket_type_id', 'organizational_unit_id', 'project_id', 'task_id',
                ]),
                'ticket_number' => $this->ids->next('ticket'),
                'status' => $initial,
                'reporter_user_id' => $data['reporter_user_id'] ?? $actor->getKey(),
                'owner_user_id' => $data['owner_user_id'] ?? $actor->getKey(),
                'reported_on' => $data['reported_on'] ?? now()->toDateString(),
                'created_by' => $actor->getKey(),
                'sla_status' => 'within_sla',
                'sla_breached' => false,
            ]);

            TicketStatusHistory::query()->create([
                'ticket_id' => $ticket->id,
                'from_status' => null,
                'to_status' => $initial,
                'changed_by' => $actor->getKey(),
            ]);

            $this->syncBlockerTask($ticket->load('type'), $task, $actor, opening: true);

            $this->audit->record('ticket.created', $ticket, null, ['number' => $ticket->ticket_number, 'type' => $type->code], null, $actor);

            return $ticket;
        });

        if ($this->notifier->isCriticalTicket($ticket)) {
            $this->notifier->ticketCritical($ticket);
        }

        $this->notifier->ticketAssigned($ticket, null, $actor);

        return $ticket;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Ticket $ticket, array $data, User $actor): Ticket
    {
        if ($ticket->isClosed()) {
            throw new DomainException('A closed ticket cannot be edited. Reopen it first.');
        }

        $type = isset($data['ticket_type_id'])
            ? TicketType::query()->active()->findOrFail($data['ticket_type_id'])
            : $ticket->type;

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

        if ($type->isRisk()) {
            $this->assertRiskFields($merged);
        } else {
            $data['likelihood'] = null;
            $data['impact'] = null;
        }

        $wasCritical = $this->notifier->isCriticalTicket($ticket);
        $previousOwner = $ticket->owner_user_id;

        $ticket = DB::transaction(function () use ($ticket, $data, $actor): Ticket {
            $before = $ticket->only(['title', 'status', 'priority', 'severity']);

            $ticket->fill(Arr::only($data, [
                ...self::DETAIL_FIELDS,
                ...self::PEOPLE_FIELDS,
                'ticket_type_id', 'organizational_unit_id', 'project_id', 'task_id',
            ]));

            $ticket->sla_status = $ticket->computeSlaStatus();
            $ticket->sla_breached = $ticket->isSlaBreached();

            if ($ticket->isDirty()) {
                $ticket->save();
                $this->audit->record('ticket.updated', $ticket, $before, $ticket->only(['title', 'status', 'priority', 'severity']), null, $actor);
            }

            return $ticket->load('type');
        });

        if (! $wasCritical && $this->notifier->isCriticalTicket($ticket)) {
            $this->notifier->ticketCritical($ticket);
        }

        if (array_key_exists('owner_user_id', $data)) {
            $this->notifier->ticketAssigned($ticket, $previousOwner, $actor);
        }

        return $ticket;
    }

    public function changeStatus(Ticket $ticket, string $to, ?string $reason, User $actor): Ticket
    {
        $from = $ticket->status;
        $this->statuses->assertAllowed('ticket', $from, $to);
        $this->workflow->assertTransition('ticket', $from, $to, [
            'owner_user_id' => $ticket->owner_user_id,
            'reviewer_user_id' => $ticket->reviewer_user_id,
            'priority' => $ticket->priority,
            'severity' => $ticket->severity,
        ]);

        if (in_array($to, Status::reasonRequiredKeys('ticket', (array) config('tickets.statuses.reason_required', [])), true) && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for this status.']);
        }

        $ticket = DB::transaction(function () use ($ticket, $from, $to, $reason, $actor): Ticket {
            $resolvedAt = in_array($to, ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : (in_array($to, ['reopened', 'in_progress', 'triaged', 'new'], true) ? null : $ticket->resolved_at);
            $closedAt = $to === 'closed' ? now() : ($to === 'reopened' ? null : $ticket->closed_at);
            $firstRespondedAt = $ticket->first_responded_at;

            if ($firstRespondedAt === null && in_array($from, ['new', 'submitted', null], true) && ! in_array($to, ['new', 'submitted'], true)) {
                $firstRespondedAt = now();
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

            $this->syncBlockerTask($ticket->load(['type', 'task']), $ticket->task, $actor, opening: in_array($to, (array) config('tickets.statuses.open_blocker', []), true));

            $this->audit->record('ticket.status_changed', $ticket, ['status' => $from], ['status' => $to, 'reason' => $reason], null, $actor);

            return $ticket;
        });

        if ($to === 'blocked' && $from !== 'blocked') {
            $this->notifier->ticketBlocked($ticket);
        }

        $this->workflow->afterTransition('ticket', $ticket, $from, $to, $actor, ['reason' => $reason]);

        return $ticket;
    }

    public function addComment(Ticket $ticket, string $body, User $actor): TicketComment
    {
        $comment = $ticket->comments()->create([
            'user_id' => $actor->getKey(),
            'body' => trim($body),
        ]);

        if ($ticket->first_responded_at === null && (int) $actor->getKey() !== (int) $ticket->reporter_user_id) {
            $ticket->first_responded_at = now();
            $ticket->sla_status = $ticket->computeSlaStatus();
            $ticket->sla_breached = $ticket->isSlaBreached();
            if ($ticket->sla_breached && $ticket->sla_breached_at === null) {
                $ticket->sla_breached_at = now();
            }
            $ticket->save();
        }

        $this->audit->record('ticket.commented', $ticket, null, ['comment_id' => $comment->id], null, $actor);

        return $comment;
    }

    /**
     * Check open tickets for SLA breaches and dispatch notifications.
     */
    public function checkSlaBreaches(): int
    {
        $closedKeys = Status::closedKeys('ticket', (array) config('tickets.statuses.closed', []));
        $openTickets = Ticket::query()
            ->whereNotIn('status', $closedKeys)
            ->whereNull('closed_at')
            ->where('sla_breached', false)
            ->get();

        $breachedCount = 0;

        foreach ($openTickets as $ticket) {
            $breachType = null;
            if ($ticket->first_responded_at === null && $ticket->first_response_due_at !== null && now()->gt($ticket->first_response_due_at)) {
                $breachType = 'first response';
            } elseif ($ticket->resolved_at === null && $ticket->resolution_due_at !== null && now()->gt($ticket->resolution_due_at)) {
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
                if ($newStatus !== $ticket->sla_status) {
                    $ticket->update(['sla_status' => $newStatus]);
                }
            }
        }

        return $breachedCount;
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

        if (! in_array($ticket->status, (array) config('tickets.statuses.resolved', []), true)) {
            return;
        }

        $stillOpen = Ticket::query()
            ->where('task_id', $task->id)
            ->where('id', '!=', $ticket->id)
            ->whereIn('status', (array) config('tickets.statuses.open_blocker', []))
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
}
