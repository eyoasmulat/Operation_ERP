<?php

namespace App\Services\Tickets;

use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketEscalationLog;
use App\Models\TicketEscalationRule;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Notifications\OperationalNotifier;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

final class TicketEscalationService
{
    /** Relations every rule evaluation reads; eager-loaded so batch runs stay query-flat. */
    private const RECIPIENT_RELATIONS = ['assignees', 'owner', 'reviewer', 'organizationalUnit.lead.user'];

    /**
     * Rules that matched a ticket but resolved to nobody during the current run, keyed by rule id.
     *
     * @var array<int, array{rule: TicketEscalationRule, ticket_ids: list<int>}>
     */
    private array $unresolvedTargets = [];

    public function __construct(
        private readonly OperationalNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    public function evaluateCritical(Ticket $ticket): int
    {
        if ($ticket->severity !== 'critical' && $ticket->priority !== 'critical') {
            return 0;
        }

        $rules = TicketEscalationRule::query()
            ->active()
            ->where('trigger_type', TicketEscalationRule::TRIGGER_CRITICAL_CREATED)
            ->get();

        $this->unresolvedTargets = [];
        $count = $this->applyRules($ticket, $rules);
        $this->reportUnresolvedTargets();

        return $count;
    }

    public function processOverdueEscalations(): int
    {
        $rules = TicketEscalationRule::query()
            ->active()
            ->whereIn('trigger_type', [
                TicketEscalationRule::TRIGGER_RESPONSE_OVERDUE,
                TicketEscalationRule::TRIGGER_RESOLUTION_OVERDUE,
            ])
            ->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $closedStatuses = array_values(array_unique([
            ...Status::closedKeys('ticket', (array) config('tickets.statuses.closed', ['closed', 'cancelled'])),
            ...Status::closedKeys('bpo_ticket', []),
        ]));
        $triggered = 0;

        $tickets = Ticket::query()
            ->whereNotIn('status', $closedStatuses)
            ->where(function ($q): void {
                $q->where(fn ($sub) => $sub->whereNull('first_responded_at')->whereNotNull('first_response_due_at'))
                    ->orWhere(fn ($sub) => $sub->whereNull('resolved_at')->whereNotNull('resolution_due_at'));
            })
            ->with(self::RECIPIENT_RELATIONS)
            ->get();

        $this->unresolvedTargets = [];

        foreach ($tickets as $ticket) {
            $triggered += $this->applyRules($ticket, $rules);
        }

        $this->reportUnresolvedTargets();

        return $triggered;
    }

    /**
     * @param  iterable<TicketEscalationRule>  $rules
     */
    private function applyRules(Ticket $ticket, iterable $rules): int
    {
        $ticket->loadMissing(self::RECIPIENT_RELATIONS);
        $count = 0;

        foreach ($rules as $rule) {
            if (! $this->ruleMatchesTicket($rule, $ticket)) {
                continue;
            }

            $recipients = $this->resolveRecipients($ticket, $rule);
            $recipientIds = array_values(array_unique(array_map(fn (User $u) => $u->id, $recipients)));

            if ($recipientIds === []) {
                $this->unresolvedTargets[$rule->id] ??= ['rule' => $rule, 'ticket_ids' => []];
                $this->unresolvedTargets[$rule->id]['ticket_ids'][] = (int) $ticket->id;

                continue;
            }

            try {
                $log = TicketEscalationLog::query()->firstOrCreate(
                    [
                        'ticket_id' => $ticket->id,
                        'ticket_escalation_rule_id' => $rule->id,
                    ],
                    [
                        'triggered_at' => now(),
                        'notified_user_ids' => $recipientIds,
                    ]
                );
            } catch (QueryException) {
                continue;
            }

            if (! $log->wasRecentlyCreated) {
                continue;
            }

            try {
                $this->notifier->ticketEscalated($ticket, $rule, $recipients);
                $this->audit->record('ticket.escalated', $ticket, null, [
                    'rule' => $rule->name,
                    'trigger' => $rule->trigger_type,
                    'notified_user_ids' => $recipientIds,
                ], null, null);
            } catch (Throwable $e) {
                // Release the claim so the next scheduler run retries instead of losing the escalation.
                $log->delete();
                report($e);

                continue;
            }

            $count++;
        }

        return $count;
    }

    private function ruleMatchesTicket(TicketEscalationRule $rule, Ticket $ticket): bool
    {
        if ($rule->priority !== null && $rule->priority !== $ticket->priority) {
            return false;
        }

        if ($rule->severity !== null && $rule->severity !== $ticket->severity) {
            return false;
        }

        if ($rule->ticket_category_id !== null && (int) $rule->ticket_category_id !== (int) $ticket->ticket_category_id) {
            return false;
        }

        return match ($rule->trigger_type) {
            TicketEscalationRule::TRIGGER_CRITICAL_CREATED => $ticket->severity === 'critical' || $ticket->priority === 'critical',
            TicketEscalationRule::TRIGGER_RESPONSE_OVERDUE => $ticket->first_responded_at === null
                && $ticket->first_response_due_at !== null
                && now()->greaterThanOrEqualTo($ticket->first_response_due_at->copy()->addMinutes($rule->delay_minutes)),
            TicketEscalationRule::TRIGGER_RESOLUTION_OVERDUE => $ticket->resolved_at === null
                && ! $ticket->isClosed()
                && $ticket->resolution_due_at !== null
                && now()->greaterThanOrEqualTo($ticket->resolution_due_at->copy()->addMinutes($rule->delay_minutes)),
            default => false,
        };
    }

    /**
     * @return list<User>
     */
    private function resolveRecipients(Ticket $ticket, TicketEscalationRule $rule): array
    {
        $users = match ($rule->notify_target) {
            TicketEscalationRule::TARGET_OWNER => array_filter([$ticket->owner]),
            TicketEscalationRule::TARGET_REVIEWER => array_filter([$ticket->reviewer]),
            TicketEscalationRule::TARGET_ASSIGNEES => $ticket->assignees->all(),
            TicketEscalationRule::TARGET_SPECIFIC_USER => array_filter([$rule->notifyUser]),
            TicketEscalationRule::TARGET_UNIT_LEAD => $this->resolveUnitLead($ticket),
            default => [],
        };

        return array_values(array_filter($users, fn ($u) => $u instanceof User && $u->deactivated_at === null));
    }

    /**
     * Exact unit's lead only; tickets without a unit, or units without a usable lead, resolve to nobody.
     *
     * @return list<User>
     */
    private function resolveUnitLead(Ticket $ticket): array
    {
        $user = $ticket->organizationalUnit?->leadUser();

        return $user instanceof User ? [$user] : [];
    }

    /**
     * Leave one warning per rule per run when a matching rule could not be routed to anyone,
     * so a misconfigured rule is visible instead of silently doing nothing. Logged (not audited)
     * because the scheduler re-evaluates every few minutes and would otherwise flood the audit trail.
     */
    private function reportUnresolvedTargets(): void
    {
        foreach ($this->unresolvedTargets as $entry) {
            $ticketIds = array_values(array_unique($entry['ticket_ids']));

            Log::warning('ticket.escalation.unresolvable_target', [
                'rule_id' => $entry['rule']->id,
                'rule' => $entry['rule']->name,
                'notify_target' => $entry['rule']->notify_target,
                'ticket_count' => count($ticketIds),
                'ticket_ids' => array_slice($ticketIds, 0, 50),
            ]);
        }

        $this->unresolvedTargets = [];
    }
}
