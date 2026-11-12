<?php

namespace App\Services\Crm;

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
            : $this->calculateDefaultSlaDue($priority);

        $channel = $data['channel'] ?? 'email';
        if (! array_key_exists($channel, self::CHANNELS)) {
            $channel = 'email';
        }

        // Default ticket type for customer support if not explicitly provided
        if (empty($data['ticket_type_id'])) {
            $data['ticket_type_id'] = TicketType::query()->where('code', 'customer_support')->value('id')
                ?? TicketType::query()->where('name', 'Customer support')->value('id')
                ?? TicketType::query()->active()->first()?->id;
        }

        return DB::transaction(function () use ($data, $actor, $channel, $slaDue): Ticket {
            // 1. Delegate ticket creation to host TicketService (ensures host ticket_number, status, history, audit)
            $hostData = Arr::only($data, [
                'title', 'description', 'ticket_type_id', 'priority', 'severity',
                'customer_id', 'project_id', 'task_id', 'reporter_user_id', 'owner_user_id',
                'reviewer_user_id', 'target_resolution_on', 'organizational_unit_id',
            ]);

            $ticket = $this->hostTickets->create($hostData, $actor);

            // 2. Create CRM ticket metadata bridge
            $meta = CrmTicketMeta::query()->create([
                'ticket_id' => $ticket->id,
                'contact_id' => $data['contact_id'] ?? null,
                'lead_id' => $data['lead_id'] ?? null,
                'opportunity_id' => $data['opportunity_id'] ?? null,
                'first_response_at' => ! empty($data['first_response_at']) ? Carbon::parse($data['first_response_at']) : null,
                'sla_response_due_at' => $slaDue,
                'channel' => $channel,
            ]);

            // 3. Record CRM activity for customer/contact timeline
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
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Ticket $ticket, array $data, User $actor): Ticket
    {
        $this->validateCrmRelations($data);

        return DB::transaction(function () use ($ticket, $data): Ticket {
            // Update host ticket fields if passed
            $hostFields = Arr::only($data, [
                'title', 'description', 'priority', 'severity', 'customer_id',
                'owner_user_id', 'reviewer_user_id', 'target_resolution_on',
            ]);

            if (! empty($hostFields)) {
                $ticket->update($hostFields);
            }

            // Update CRM meta fields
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
            if (array_key_exists('sla_response_due_at', $data)) {
                $meta->sla_response_due_at = ! empty($data['sla_response_due_at']) ? Carbon::parse($data['sla_response_due_at']) : null;
            }
            if (array_key_exists('first_response_at', $data)) {
                $meta->first_response_at = ! empty($data['first_response_at']) ? Carbon::parse($data['first_response_at']) : null;
            }
            $meta->save();

            $ticket->setRelation('crmMeta', $meta);

            return $ticket;
        });
    }

    public function recordFirstResponse(Ticket $ticket, ?Carbon $timestamp = null, ?User $actor = null): CrmTicketMeta
    {
        return DB::transaction(function () use ($ticket, $timestamp, $actor): CrmTicketMeta {
            $meta = $ticket->crmMeta ?? CrmTicketMeta::query()->firstOrCreate(['ticket_id' => $ticket->id]);

            if ($meta->first_response_at === null) {
                $respondedAt = $timestamp ?? now();
                $meta->first_response_at = $respondedAt;
                $meta->save();

                $isBreached = $meta->isSlaBreached();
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
            }

            return $meta;
        });
    }

    public function addComment(Ticket $ticket, string $body, User $actor): TicketComment
    {
        return DB::transaction(function () use ($ticket, $body, $actor): TicketComment {
            $comment = $this->hostTickets->addComment($ticket, $body, $actor);

            // If this is the first response by an assigned agent or staff, record first response timestamp
            $meta = $ticket->crmMeta;
            if ($meta !== null && $meta->first_response_at === null) {
                $this->recordFirstResponse($ticket, now(), $actor);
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
            ->visibleTo($actor)
            ->where(function (Builder $q): void {
                $q->whereNotNull('tickets.customer_id')
                    ->orWhereHas('crmMeta');
            })
            ->with([
                'crmMeta.contact',
                'crmMeta.lead',
                'crmMeta.opportunity',
                'customer.organization',
                'customer.contact',
                'type:id,name,code,kind',
                'owner:id,name',
                'reporter:id,name',
            ]);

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
            if ($filters['sla_status'] === 'breached') {
                $query->whereHas('crmMeta', function (Builder $m) use ($now): void {
                    $m->where(function (Builder $sub) use ($now): void {
                        $sub->whereNull('first_response_at')
                            ->whereNotNull('sla_response_due_at')
                            ->where('sla_response_due_at', '<', $now);
                    })->orWhere(function (Builder $sub): void {
                        $sub->whereNotNull('first_response_at')
                            ->whereNotNull('sla_response_due_at')
                            ->whereColumn('first_response_at', '>', 'sla_response_due_at');
                    });
                });
            } elseif ($filters['sla_status'] === 'pending') {
                $query->whereHas('crmMeta', function (Builder $m) use ($now): void {
                    $m->whereNull('first_response_at')
                        ->where(function (Builder $sub) use ($now): void {
                            $sub->whereNull('sla_response_due_at')
                                ->orWhere('sla_response_due_at', '>=', $now);
                        });
                });
            } elseif ($filters['sla_status'] === 'responded') {
                $query->whereHas('crmMeta', fn (Builder $m) => $m->whereNotNull('first_response_at'));
            }
        }

        return $query->orderByDesc('tickets.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function metrics(?User $actor = null): array
    {
        $base = Ticket::query()->where(fn ($q) => $q->whereNotNull('customer_id')->orWhereHas('crmMeta'));

        if ($actor !== null) {
            $base->visibleTo($actor);
        }

        $totalOpen = (clone $base)->whereNotIn('status', ['resolved', 'closed'])->count();

        $now = now();
        $slaBreached = (clone $base)
            ->whereNotIn('status', ['resolved', 'closed'])
            ->whereHas('crmMeta', fn (Builder $m) => $m->whereNull('first_response_at')->whereNotNull('sla_response_due_at')->where('sla_response_due_at', '<', $now))
            ->count();

        $pendingResponse = (clone $base)
            ->whereNotIn('status', ['resolved', 'closed'])
            ->whereHas('crmMeta', fn (Builder $m) => $m->whereNull('first_response_at'))
            ->count();

        $resolvedCount = (clone $base)->whereIn('status', ['resolved', 'closed'])->count();

        return [
            'total_open' => $totalOpen,
            'sla_breached' => $slaBreached,
            'pending_first_response' => $pendingResponse,
            'total_resolved' => $resolvedCount,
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
