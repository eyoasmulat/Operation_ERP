<?php

namespace App\Services\Crm;

use App\Authorization\AccessResolver;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\CrmTicketMeta;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Tickets\TicketService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CrmTicketService
{
    public const CHANNELS = [
        'email' => 'Email',
        'portal' => 'Client Portal',
        'phone' => 'Phone',
        'chat' => 'Live Chat',
        'in_person' => 'In Person',
    ];

    public function __construct(
        private readonly TicketService $hostTickets,
        private readonly NumberSequenceService $numbers,
        private readonly AccessResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Ticket
    {
        $this->validateCrmRelations($data);

        $priority = $data['priority'] ?? 'medium';
        $slaDue = ! empty($data['sla_response_due_at'])
            ? Carbon::parse($data['sla_response_due_at'])
            : (! empty($data['first_response_due_at'])
                ? Carbon::parse($data['first_response_due_at'])
                : null);

        $channel = $data['channel'] ?? 'email';
        if (! array_key_exists($channel, self::CHANNELS)) {
            $channel = 'email';
        }

        if (empty($data['ticket_type_id'])) {
            $data['ticket_type_id'] = TicketType::query()->where('code', 'customer_support')->value('id')
                ?? TicketType::query()->where('name', 'Customer support')->value('id')
                ?? TicketType::query()->active()->first()?->id;
        }

        $afterCommit = null;
        $cleanupFiles = null;

        try {
            $ticket = DB::transaction(function () use ($data, $actor, $channel, $slaDue, &$afterCommit, &$cleanupFiles): Ticket {
                $hostData = Arr::only($data, [
                    'title', 'description', 'ticket_type_id', 'priority', 'severity',
                    'likelihood', 'impact',
                    'customer_id', 'project_id', 'task_id', 'reporter_user_id', 'owner_user_id',
                    'reviewer_user_id', 'target_resolution_on', 'organizational_unit_id',
                    'ticket_category_id', 'assignee_ids', 'field_values', 'attachments',
                    'first_response_due_at', 'resolution_due_at',
                ]);

                if ($slaDue !== null && empty($hostData['first_response_due_at'])) {
                    $hostData['first_response_due_at'] = $slaDue;
                }

                [
                    'ticket' => $ticket,
                    'afterCommit' => $afterCommit,
                    'cleanupFiles' => $cleanupFiles,
                ] = $this->hostTickets->createDeferred($hostData, $actor);

                if (! empty($data['first_response_at']) || ! empty($data['first_responded_at'])) {
                    $firstRespondedAt = Carbon::parse($data['first_responded_at'] ?? $data['first_response_at']);
                    $ticket->forceFill(['first_responded_at' => $firstRespondedAt]);
                    $ticket->sla_status = $ticket->computeSlaStatus();
                    $ticket->sla_breached = $ticket->isSlaBreached();
                    $ticket->save();
                }

                $organizationId = $data['organization_id'] ?? null;
                if ($organizationId === null && ! empty($data['customer_id'])) {
                    $organizationId = Customer::query()->whereKey($data['customer_id'])->value('organization_id');
                }

                $meta = CrmTicketMeta::query()->create([
                    'ticket_id' => $ticket->id,
                    'organization_id' => $organizationId,
                    'contact_id' => $data['contact_id'] ?? null,
                    'lead_id' => $data['lead_id'] ?? null,
                    'opportunity_id' => $data['opportunity_id'] ?? null,
                    'channel' => $channel,
                ]);

                $meta->setRelation('ticket', $ticket);

                if (! empty($data['customer_id'])) {
                    Activity::query()->create([
                        'number' => $this->numbers->next('activity'),
                        'type' => ActivityType::Task,
                        'subject' => "Support Ticket: {$ticket->ticket_number} - {$ticket->title}",
                        'description' => "Ticket {$ticket->ticket_number} logged via {$channel} channel. Priority: {$ticket->priority}.",
                        'related_type' => CrmEntityType::Customer,
                        'related_id' => $data['customer_id'],
                        'due_date' => $ticket->target_resolution_on?->toDateString() ?? now()->addDays(3)->toDateString(),
                        'owner_id' => $ticket->owner_user_id ?? $actor->getKey(),
                        'created_by_user_id' => $actor->getKey(),
                    ]);
                }

                $ticket->setRelation('crmMeta', $meta);

                return $ticket;
            });
        } catch (\Throwable $e) {
            if ($cleanupFiles !== null) {
                $cleanupFiles();
            }

            throw $e;
        }

        if ($afterCommit !== null) {
            $afterCommit();
        }

        return $ticket;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Ticket $ticket, array $data, User $actor): Ticket
    {
        $this->validateCrmRelations($data);

        return DB::transaction(function () use ($ticket, $data, $actor): Ticket {
            $hostFields = Arr::only($data, [
                'title', 'description', 'priority', 'severity', 'customer_id',
                'owner_user_id', 'reviewer_user_id', 'target_resolution_on',
                'ticket_category_id', 'first_response_due_at', 'resolution_due_at',
            ]);

            if (array_key_exists('sla_response_due_at', $data) && ! array_key_exists('first_response_due_at', $hostFields)) {
                $hostFields['first_response_due_at'] = ! empty($data['sla_response_due_at'])
                    ? Carbon::parse($data['sla_response_due_at'])
                    : null;
            }

            if (! empty($hostFields)) {
                $ticket = $this->hostTickets->update($ticket, $hostFields, $actor);
            }

            if (array_key_exists('first_response_at', $data) || array_key_exists('first_responded_at', $data)) {
                $raw = $data['first_responded_at'] ?? $data['first_response_at'] ?? null;

                // First-response stamps are write-once (mirrors recordFirstResponse):
                // empty values are ignored instead of clearing an existing stamp.
                if (! empty($raw)) {
                    $ticket->forceFill([
                        'first_responded_at' => Carbon::parse($raw),
                    ]);
                    $ticket->sla_status = $ticket->computeSlaStatus();
                    $ticket->sla_breached = $ticket->isSlaBreached();
                    $ticket->save();
                }
            }

            $meta = $ticket->crmMeta ?? CrmTicketMeta::query()->firstOrNew(['ticket_id' => $ticket->id]);
            if (array_key_exists('contact_id', $data)) {
                $meta->contact_id = $data['contact_id'];
            }
            if (array_key_exists('lead_id', $data)) {
                $meta->lead_id = $data['lead_id'];
            }
            if (array_key_exists('opportunity_id', $data)) {
                $meta->opportunity_id = $data['opportunity_id'];
            }
            if (array_key_exists('channel', $data) && array_key_exists($data['channel'], self::CHANNELS)) {
                $meta->channel = $data['channel'];
            }
            $meta->save();

            $meta->setRelation('ticket', $ticket);
            $ticket->setRelation('crmMeta', $meta);

            return $ticket;
        });
    }

    public function recordFirstResponse(Ticket $ticket, ?Carbon $timestamp = null, ?User $actor = null): CrmTicketMeta
    {
        return DB::transaction(function () use ($ticket, $timestamp, $actor): CrmTicketMeta {
            $meta = $ticket->crmMeta ?? CrmTicketMeta::query()->firstOrCreate(['ticket_id' => $ticket->id]);
            $respondedAt = $timestamp ?? now();

            $stamped = Ticket::query()
                ->whereKey($ticket->id)
                ->whereNull('first_responded_at')
                ->update(['first_responded_at' => $respondedAt]);

            if ($stamped > 0) {
                $ticket->first_responded_at = $respondedAt;
                $ticket->sla_status = $ticket->computeSlaStatus();
                $ticket->sla_breached = $ticket->isSlaBreached();
                if ($ticket->sla_breached && $ticket->sla_breached_at === null) {
                    $ticket->sla_breached_at = $respondedAt;
                }
                $ticket->save();

                $meta->setRelation('ticket', $ticket);

                $isBreached = $ticket->isResponseBreached();
                $slaNote = $isBreached ? ' (SLA Response Deadline Breached)' : ' (Within SLA Target)';

                if ($ticket->customer_id !== null) {
                    Activity::query()->create([
                        'number' => $this->numbers->next('activity'),
                        'type' => ActivityType::Call,
                        'subject' => "First Response: {$ticket->ticket_number}",
                        'description' => "First response logged on {$respondedAt->toDateTimeString()}{$slaNote}.",
                        'related_type' => CrmEntityType::Customer,
                        'related_id' => $ticket->customer_id,
                        'due_date' => $respondedAt->toDateString(),
                        'completed_at' => $respondedAt,
                        'owner_id' => $actor?->getKey() ?? $ticket->owner_user_id ?? 1,
                        'created_by_user_id' => $actor?->getKey(),
                    ]);
                }
            } else {
                $ticket->refresh();
                $meta->setRelation('ticket', $ticket);
            }

            $ticket->setRelation('crmMeta', $meta);

            return $meta;
        });
    }

    public function addComment(
        Ticket $ticket,
        string $body,
        User $actor,
        string $visibility = TicketComment::VISIBILITY_PUBLIC
    ): TicketComment {
        return DB::transaction(function () use ($ticket, $body, $actor, $visibility): TicketComment {
            $comment = $this->hostTickets->addComment($ticket, $body, $actor, $visibility);

            if ($ticket->relationLoaded('crmMeta') && $ticket->crmMeta !== null) {
                $ticket->crmMeta->setRelation('ticket', $ticket);
            }

            return $comment;
        });
    }

    public function changeStatus(Ticket $ticket, string $toStatus, ?string $reason, User $actor): Ticket
    {
        return $this->hostTickets->changeStatus($ticket, $toStatus, $reason, $actor);
    }

    public function calculateDefaultSlaDue(string $priority): Carbon
    {
        return match (strtolower($priority)) {
            'critical' => now()->addHours(2),
            'high' => now()->addHours(4),
            'medium' => now()->addHours(24),
            'low' => now()->addHours(48),
            default => now()->addHours(24),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Ticket>
     */
    public function query(array $filters, User $actor): Builder
    {
        $query = Ticket::query()
            ->where(function (Builder $q): void {
                $q->whereNotNull('tickets.customer_id')
                    ->orWhereHas('crmMeta');
            });

        if ($actor->can('tickets.view')) {
            $query->visibleTo($actor);
        } else {
            $reach = $this->resolver->reach($actor, 'crm_customers.view');
            if ($reach->isDenied()) {
                $query->whereRaw('1 = 0');
            } elseif ($reach->isRestricted()) {
                $query->where(function (Builder $q) use ($reach): void {
                    $q->whereHas('customer', fn (Builder $cq) => $reach->constrain($cq))
                        ->orWhereHas('crmMeta');
                });
            }
        }

        $query->with([
            'crmMeta.organization:id,name',
            'crmMeta.contact',
            'crmMeta.lead',
            'crmMeta.opportunity',
            'customer.organization',
            'customer.contact',
            'category:id,name,code,color',
            'assignees:id,name',
            'type:id,name,code,kind',
            'owner:id,name',
            'reporter:id,name',
        ]);

        $openExclude = ['resolved', 'closed', 'cancelled'];
        $queue = isset($filters['queue']) ? (string) $filters['queue'] : '';

        if ($queue === 'unassigned' || ! empty($filters['unassigned'])) {
            $query->whereNotIn('tickets.status', $openExclude)
                ->whereNull('tickets.owner_user_id')
                ->whereDoesntHave('assignees');
        } elseif ($queue === 'my_open' || (($filters['owner'] ?? null) === 'me')) {
            $query->whereNotIn('tickets.status', $openExclude)
                ->where(function (Builder $q) use ($actor): void {
                    $q->where('tickets.owner_user_id', $actor->id)
                        ->orWhereHas('assignees', fn (Builder $a) => $a->whereKey($actor->id));
                });
        } elseif ($queue === 'waiting_customer') {
            $query->where('tickets.status', 'waiting_customer');
        } elseif ($queue === 'sla_at_risk') {
            $this->applyAtRiskSlaConstraint($query);
        } elseif ($queue === 'all_open') {
            $query->whereNotIn('tickets.status', $openExclude);
        }

        if (! empty($filters['owner']) && $filters['owner'] !== 'me' && is_numeric($filters['owner'])) {
            $ownerId = (int) $filters['owner'];
            $query->where(function (Builder $q) use ($ownerId): void {
                $q->where('tickets.owner_user_id', $ownerId)
                    ->orWhereHas('assignees', fn (Builder $a) => $a->whereKey($ownerId));
            });
        }

        if (! empty($filters['category'])) {
            $query->where('tickets.ticket_category_id', (int) $filters['category']);
        }

        if (! empty($filters['organization_id'])) {
            $orgId = (int) $filters['organization_id'];
            $query->where(function (Builder $q) use ($orgId): void {
                $q->whereHas('crmMeta', fn (Builder $m) => $m->where('organization_id', $orgId))
                    ->orWhereHas('customer', fn (Builder $c) => $c->where('organization_id', $orgId));
            });
        }

        if (! empty($filters['search'])) {
            $search = strtolower(trim((string) $filters['search']));
            $query->where(function (Builder $q) use ($search): void {
                $q->whereRaw('LOWER(tickets.title) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(tickets.ticket_number) LIKE ?', ["%{$search}%"])
                    ->orWhereHas('customer', function (Builder $c) use ($search): void {
                        $c->whereHas('organization', fn (Builder $o) => $o->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"]))
                            ->orWhereHas('contact', fn (Builder $co) => $co->whereRaw('LOWER(first_name) LIKE ?', ["%{$search}%"])->orWhereRaw('LOWER(last_name) LIKE ?', ["%{$search}%"]));
                    });
            });
        }

        if (! empty($filters['status'])) {
            $query->where('tickets.status', $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('tickets.priority', $filters['priority']);
        }

        if (! empty($filters['customer_id'])) {
            $query->where('tickets.customer_id', $filters['customer_id']);
        }

        if (! empty($filters['contact_id'])) {
            $query->whereHas('crmMeta', fn (Builder $m) => $m->where('contact_id', $filters['contact_id']));
        }

        if (! empty($filters['channel'])) {
            $query->whereHas('crmMeta', fn (Builder $m) => $m->where('channel', $filters['channel']));
        }

        if (! empty($filters['sla_status'])) {
            $now = now();
            $pausingStatuses = (array) config('tickets.statuses.sla_pausing', []);
            if ($filters['sla_status'] === 'breached') {
                $query->where(function (Builder $q) use ($now, $pausingStatuses): void {
                    $q->where('tickets.sla_breached', true)
                        ->orWhere(function (Builder $sub) use ($now, $pausingStatuses): void {
                            $sub->whereNull('tickets.sla_paused_at')
                                ->whereNotIn('tickets.status', $pausingStatuses)
                                ->whereNull('tickets.first_responded_at')
                                ->whereNotNull('tickets.first_response_due_at')
                                ->where('tickets.first_response_due_at', '<', $now);
                        })
                        ->orWhere(function (Builder $sub): void {
                            $sub->whereNotNull('tickets.first_responded_at')
                                ->whereNotNull('tickets.first_response_due_at')
                                ->whereColumn('tickets.first_responded_at', '>', 'tickets.first_response_due_at');
                        });
                });
            } elseif ($filters['sla_status'] === 'at_risk') {
                $this->applyAtRiskSlaConstraint($query);
            } elseif ($filters['sla_status'] === 'pending') {
                $query->whereNull('tickets.first_responded_at')
                    ->where(function (Builder $sub) use ($now): void {
                        $sub->whereNull('tickets.first_response_due_at')
                            ->orWhere('tickets.first_response_due_at', '>=', $now);
                    });
            } elseif ($filters['sla_status'] === 'responded') {
                $query->whereNotNull('tickets.first_responded_at');
            }
        }

        return $query->orderByDesc('tickets.id');
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    private function applyAtRiskSlaConstraint(Builder $query): void
    {
        $now = now();
        $soon = $now->copy()->addHours(2);
        $pausingStatuses = (array) config('tickets.statuses.sla_pausing', []);
        $query->whereNotIn('tickets.status', ['resolved', 'closed', 'cancelled'])
            ->where(function (Builder $q) use ($soon, $pausingStatuses): void {
                $q->where('tickets.sla_breached', true)
                    ->orWhereIn('tickets.sla_status', ['near_breach', 'breached'])
                    ->orWhere(function (Builder $sub) use ($soon, $pausingStatuses): void {
                        $sub->whereNull('tickets.sla_paused_at')
                            ->whereNotIn('tickets.status', $pausingStatuses)
                            ->whereNull('tickets.first_responded_at')
                            ->whereNotNull('tickets.first_response_due_at')
                            ->where('tickets.first_response_due_at', '<=', $soon);
                    })
                    ->orWhere(function (Builder $sub) use ($soon, $pausingStatuses): void {
                        $sub->whereNull('tickets.sla_paused_at')
                            ->whereNotIn('tickets.status', $pausingStatuses)
                            ->whereNull('tickets.resolved_at')
                            ->whereNotNull('tickets.resolution_due_at')
                            ->where('tickets.resolution_due_at', '<=', $soon);
                    });
            });
    }

    /**
     * @return array<string, mixed>
     */
    public function metrics(?User $actor = null): array
    {
        $base = Ticket::query()->where(fn ($q) => $q->whereNotNull('customer_id')->orWhereHas('crmMeta'));

        if ($actor !== null) {
            if ($actor->can('tickets.view')) {
                $base->visibleTo($actor);
            } else {
                $reach = $this->resolver->reach($actor, 'crm_customers.view');
                if ($reach->isDenied()) {
                    $base->whereRaw('1 = 0');
                } elseif ($reach->isRestricted()) {
                    $base->where(function (Builder $q) use ($reach): void {
                        $q->whereHas('customer', fn (Builder $cq) => $reach->constrain($cq))
                            ->orWhereHas('crmMeta');
                    });
                }
            }
        }

        $openStatusesExclude = ['resolved', 'closed', 'cancelled'];
        $openBase = (clone $base)->whereNotIn('status', $openStatusesExclude);
        $totalOpen = (clone $openBase)->count();

        $now = now();
        $pausingStatuses = (array) config('tickets.statuses.sla_pausing', []);
        $slaBreached = (clone $openBase)
            ->where(function (Builder $q) use ($now, $pausingStatuses): void {
                $q->where('sla_breached', true)
                    ->orWhere(function (Builder $sub) use ($now, $pausingStatuses): void {
                        $sub->whereNull('sla_paused_at')
                            ->whereNotIn('status', $pausingStatuses)
                            ->whereNull('first_responded_at')
                            ->whereNotNull('first_response_due_at')
                            ->where('first_response_due_at', '<', $now);
                    });
            })
            ->count();

        $pendingResponse = (clone $openBase)
            ->whereNull('first_responded_at')
            ->count();

        $resolvedCount = (clone $base)->whereIn('status', ['resolved', 'closed'])->count();

        $unassignedCount = (clone $openBase)
            ->whereNull('owner_user_id')
            ->whereDoesntHave('assignees')
            ->count();

        $myOpenCount = $actor !== null
            ? (clone $openBase)
                ->where(function (Builder $q) use ($actor): void {
                    $q->where('owner_user_id', $actor->id)
                        ->orWhereHas('assignees', fn (Builder $a) => $a->whereKey($actor->id));
                })
                ->count()
            : 0;

        $waitingCustomerCount = (clone $base)
            ->where('status', 'waiting_customer')
            ->count();

        $atRiskQuery = clone $base;
        $this->applyAtRiskSlaConstraint($atRiskQuery);
        $slaAtRiskCount = $atRiskQuery->count();

        return [
            'total_open' => $totalOpen,
            'sla_breached' => $slaBreached,
            'pending_first_response' => $pendingResponse,
            'total_resolved' => $resolvedCount,
            'unassigned' => $unassignedCount,
            'my_open' => $myOpenCount,
            'waiting_customer' => $waitingCustomerCount,
            'sla_at_risk' => $slaAtRiskCount,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateCrmRelations(array $data): void
    {
        if (! empty($data['customer_id']) && ! Customer::query()->where('id', $data['customer_id'])->exists()) {
            throw ValidationException::withMessages(['customer_id' => 'The selected customer does not exist.']);
        }

        if (! empty($data['contact_id']) && ! Contact::query()->where('id', $data['contact_id'])->exists()) {
            throw ValidationException::withMessages(['contact_id' => 'The selected contact does not exist.']);
        }

        if (! empty($data['lead_id']) && ! Lead::query()->where('id', $data['lead_id'])->exists()) {
            throw ValidationException::withMessages(['lead_id' => 'The selected lead does not exist.']);
        }

        if (! empty($data['opportunity_id']) && ! Opportunity::query()->where('id', $data['opportunity_id'])->exists()) {
            throw ValidationException::withMessages(['opportunity_id' => 'The selected opportunity does not exist.']);
        }
    }
}
