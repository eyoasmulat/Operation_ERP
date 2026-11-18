<?php

namespace App\Services\Crm;

use App\Enums\ActivityStatus;
use App\Enums\CrmEntityType;
use App\Models\Activity;
use App\Models\ActivityExternalAttendee;
use App\Models\ActivityLink;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\MeetingAssigned;
use App\Services\Meetings\MeetingService;
use BackedEnum;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

class ActivityService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly CrmAuditService $audit,
        private readonly LeadResponseTrackingService $responses,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $participantIds
     */
    public function create(array $data, User $actor, array $participantIds = []): Activity
    {
        $this->assertRelatedExists($data['related_type'], (int) $data['related_id']);
        $externalAttendees = $data['external_attendees'] ?? [];

        try {
            $activity = DB::transaction(function () use ($data, $actor, $participantIds, $externalAttendees) {
                unset($data['external_attendees']);

                $attachments = $data['attachments'] ?? [];
                unset($data['attachments']);

                $createHostMeeting = ! empty($data['create_host_meeting']);
                $unitId = $data['organizational_unit_id'] ?? null;
                $projectId = $data['project_id'] ?? null;
                unset($data['create_host_meeting'], $data['organizational_unit_id'], $data['project_id']);

                $typeVal = $data['type'] instanceof BackedEnum ? $data['type']->value : (string) $data['type'];
                if ($typeVal === 'meeting') {
                    if (! empty($data['starts_at']) && ! empty($data['ends_at']) && empty($data['duration_minutes'])) {
                        $data['duration_minutes'] = max(1, (int) Carbon::parse($data['starts_at'])->diffInMinutes(Carbon::parse($data['ends_at'])));
                    }
                    if (empty($data['due_at']) && ! empty($data['starts_at'])) {
                        $data['due_at'] = $data['starts_at'];
                    }
                }

                $statusVal = isset($data['status']) ? ($data['status'] instanceof BackedEnum ? $data['status']->value : (string) $data['status']) : null;
                if ($statusVal === 'completed') {
                    if (empty($data['performed_by_user_id'])) {
                        $data['performed_by_user_id'] = $actor->id;
                    }
                    if (empty($data['completed_at'])) {
                        $data['completed_at'] = now();
                    }
                }

                // If meeting type or create_host_meeting is requested
                if ($createHostMeeting || $typeVal === 'meeting') {
                    $crmContext = $this->resolveCrmContext($data);
                    $hasUnitOrProject = (bool) ($unitId || $projectId);
                    $hasCrm = (bool) ($crmContext['crm_context_type'] || $crmContext['lead_id'] || $crmContext['organization_id'] || $crmContext['customer_id']);

                    if ($hasUnitOrProject || $hasCrm) {
                        $meetingService = app(MeetingService::class);
                        $hostMeeting = $meetingService->create([
                            'title' => $data['subject'],
                            'description' => $data['body'] ?? null,
                            'starts_at' => $data['starts_at'] ?? $data['due_at'] ?? now()->toIso8601String(),
                            'ends_at' => $data['ends_at'] ?? null,
                            'location' => $data['location'] ?? null,
                            'agenda' => $data['agenda'] ?? null,
                            'organizational_unit_id' => $unitId,
                            'project_id' => $projectId,
                            'crm_context_type' => $crmContext['crm_context_type'],
                            'lead_id' => $crmContext['lead_id'],
                            'organization_id' => $crmContext['organization_id'],
                            'customer_id' => $crmContext['customer_id'],
                            'organizer_user_id' => $data['owner_id'] ?? $actor->id,
                            'participants' => collect($participantIds)->map(fn ($id) => ['user_id' => (int) $id, 'role' => 'required'])->all(),
                            'attachments' => $attachments,
                        ], $actor);

                        $data['host_meeting_id'] = $hostMeeting->id;
                    }
                }

                /** @var Activity $activity */
                $activity = Activity::query()->create([
                    ...$data,
                    'number' => $this->numbers->next('activity'),
                    'owner_id' => $data['owner_id'] ?? $actor->id,
                ]);

                $activity->participants()->sync(array_values(array_unique($participantIds)));

                // Sync primary and secondary activity links
                $this->syncPrimaryAndSecondaryLinks($activity);

                // Handle external attendees
                $this->syncExternalAttendees($activity, $externalAttendees);

                $this->audit->record($activity, 'created', $actor);
                $this->responses->recordFromActivity($activity, $actor);

                return $activity;
            });

            $this->notifyExternalAttendees($activity, $externalAttendees, $actor);

            return $activity;
        } catch (UniqueConstraintViolationException $exception) {
            return $this->resolveDuplicate($data, $participantIds, $actor, $exception);
        }
    }

    /**
     * A repeated or concurrent submission that already holds the idempotency key loses the race on
     * the unique index; after the failed transaction rolled back, hand back the record that won -
     * but only when the actor is allowed to open it and the payload is the one that created it.
     * Unrelated unique violations (for example a number collision) are rethrown untouched.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $participantIds
     */
    private function resolveDuplicate(array $data, array $participantIds, User $actor, UniqueConstraintViolationException $exception): Activity
    {
        $key = $data['idempotency_key'] ?? null;

        if (! filled($key)) {
            throw $exception;
        }

        $existing = Activity::withTrashed()->where('idempotency_key', $key)->first();

        if ($existing === null) {
            throw $exception;
        }

        // Authorization first: without it the response would reveal ownership, deletion state or
        // payload equality of an Activity the actor has no right to open through someone else's key.
        if (! $this->resolvableBy($actor, $existing)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This idempotency key has already been used.',
            ]);
        }

        if ($existing->trashed()) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This activity was already created and has since been deleted.',
            ]);
        }

        if ($this->normalizedCreatePayload($data, $participantIds, $actor) !== $this->normalizedActivity($existing)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This idempotency key was already used for an activity with different data.',
            ]);
        }

        return $existing;
    }

    /** The actor may resolve to an Activity they own, are assigned to, take part in, or can open per policy. */
    private function resolvableBy(User $actor, Activity $activity): bool
    {
        if ($activity->owner_id === $actor->getKey() || $activity->assigned_to_id === $actor->getKey()) {
            return true;
        }

        if ($activity->participants()->whereKey($actor->getKey())->exists()) {
            return true;
        }

        return Gate::forUser($actor)->allows('view', $activity);
    }

    /**
     * Fingerprint of what create() will actually persist (fillable columns plus participants), so a
     * replay carrying the same key but different content is rejected instead of silently resolved.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $participantIds
     * @return array<string, mixed>
     */
    private function normalizedCreatePayload(array $data, array $participantIds, User $actor): array
    {
        return [
            'type' => $this->normalizedEnum($data['type'] ?? null),
            'subject' => $this->normalizedText($data['subject'] ?? null),
            'body' => $this->normalizedText($data['body'] ?? null),
            'status' => $this->normalizedEnum($data['status'] ?? null) ?? ActivityStatus::Open->value,
            'outcome' => $this->normalizedText($data['outcome'] ?? null),
            'due_at' => $this->normalizedDateTime($data['due_at'] ?? null),
            'duration_minutes' => filled($data['duration_minutes'] ?? null) ? (int) $data['duration_minutes'] : null,
            'location' => $this->normalizedText($data['location'] ?? null),
            'related_type' => $this->normalizedEnum($data['related_type'] ?? null),
            'related_id' => (int) ($data['related_id'] ?? 0),
            'owner_id' => filled($data['owner_id'] ?? null) ? (int) $data['owner_id'] : (int) $actor->getKey(),
            'assigned_to_id' => filled($data['assigned_to_id'] ?? null) ? (int) $data['assigned_to_id'] : null,
            'participants' => collect($participantIds)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all(),
        ];
    }

    /**
     * The stored counterpart of normalizedCreatePayload(), built from the persisted Activity.
     *
     * @return array<string, mixed>
     */
    private function normalizedActivity(Activity $activity): array
    {
        return [
            'type' => $activity->type?->value,
            'subject' => $this->normalizedText($activity->subject),
            'body' => $this->normalizedText($activity->body),
            'status' => $activity->status?->value,
            'outcome' => $this->normalizedText($activity->outcome),
            'due_at' => $this->normalizedDateTime($activity->due_at),
            'duration_minutes' => $activity->duration_minutes !== null ? (int) $activity->duration_minutes : null,
            'location' => $this->normalizedText($activity->location),
            'related_type' => $activity->related_type?->value,
            'related_id' => (int) $activity->related_id,
            'owner_id' => (int) $activity->owner_id,
            'assigned_to_id' => $activity->assigned_to_id !== null ? (int) $activity->assigned_to_id : null,
            'participants' => $activity->participants()->pluck('users.id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all(),
        ];
    }

    private function normalizedEnum(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return filled($value) ? (string) $value : null;
    }

    private function normalizedText(mixed $value): ?string
    {
        return filled($value) ? trim((string) $value) : null;
    }

    private function normalizedDateTime(mixed $value): ?string
    {
        return filled($value) ? Carbon::parse($value)->format('Y-m-d H:i:s') : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $participantIds
     */
    public function update(Activity $activity, array $data, User $actor, ?array $participantIds = null): Activity
    {
        if (isset($data['related_type'], $data['related_id'])) {
            $this->assertRelatedExists($data['related_type'], (int) $data['related_id']);
        }

        return DB::transaction(function () use ($activity, $data, $actor, $participantIds) {
            $wasCompleted = $activity->status === ActivityStatus::Completed;

            $attachments = $data['attachments'] ?? [];
            unset($data['attachments']);

            $statusVal = isset($data['status']) ? ($data['status'] instanceof BackedEnum ? $data['status']->value : (string) $data['status']) : null;
            if ($statusVal === 'completed') {
                if (empty($data['completed_at']) && $activity->completed_at === null) {
                    $data['completed_at'] = now();
                }
                if (empty($data['performed_by_user_id']) && $activity->performed_by_user_id === null) {
                    $data['performed_by_user_id'] = $actor->id;
                }
            } elseif ($statusVal === 'cancelled') {
                if (empty($data['cancelled_at']) && $activity->cancelled_at === null) {
                    $data['cancelled_at'] = now();
                }
            }

            if (array_key_exists('external_attendees', $data)) {
                $externalAttendees = $data['external_attendees'];
                unset($data['external_attendees']);
                $activity->externalAttendees()->delete();
                $this->syncExternalAttendees($activity, $externalAttendees ?? []);
            }

            $activity->update($data);

            if ($activity->host_meeting_id && $activity->hostMeeting) {
                $meetingService = app(MeetingService::class);
                $meetingPatch = [];
                if (isset($data['subject'])) {
                    $meetingPatch['title'] = $data['subject'];
                }
                if (array_key_exists('body', $data)) {
                    $meetingPatch['description'] = $data['body'];
                }
                if (isset($data['starts_at'])) {
                    $meetingPatch['starts_at'] = $data['starts_at'];
                }
                if (array_key_exists('ends_at', $data)) {
                    $meetingPatch['ends_at'] = $data['ends_at'];
                }
                if (array_key_exists('location', $data)) {
                    $meetingPatch['location'] = $data['location'];
                }
                if (array_key_exists('agenda', $data)) {
                    $meetingPatch['agenda'] = $data['agenda'];
                }
                if ($participantIds !== null) {
                    $meetingPatch['participants'] = collect($participantIds)->map(fn ($id) => ['user_id' => (int) $id, 'role' => 'required'])->all();
                }
                if (! empty($meetingPatch)) {
                    $meetingService->update($activity->hostMeeting, $meetingPatch, $actor);
                }
                if ($statusVal === 'cancelled' && ! $activity->hostMeeting->isCancelled()) {
                    try {
                        $meetingService->changeStatus($activity->hostMeeting, 'cancelled', $data['cancellation_reason'] ?? 'Activity cancelled', $actor);
                    } catch (Throwable) {
                        // Ignore if host meeting already transitioned
                    }
                }
                if (! empty($attachments) && is_array($attachments)) {
                    foreach ($attachments as $file) {
                        if ($file instanceof UploadedFile) {
                            $meetingService->addAttachment($activity->hostMeeting, $file, $file->getClientOriginalName(), $actor);
                        }
                    }
                }
            }

            if ($participantIds !== null) {
                $activity->participants()->sync(array_values(array_unique($participantIds)));
            }

            $this->syncPrimaryAndSecondaryLinks($activity);

            $this->audit->record($activity, 'updated', $actor, ['changes' => array_keys($data)]);

            if (! $wasCompleted && $activity->status === ActivityStatus::Completed) {
                $this->responses->recordFromActivity($activity, $actor);
            }

            return $activity->refresh();
        });
    }

    public function complete(Activity $activity, User $actor): Activity
    {
        return $this->update($activity, [
            'status' => ActivityStatus::Completed,
            'completed_at' => now(),
            'performed_by_user_id' => $actor->id,
        ], $actor);
    }

    public function cancel(Activity $activity, string $reason, User $actor): Activity
    {
        return $this->update($activity, [
            'status' => ActivityStatus::Cancelled,
            'cancellation_reason' => $reason,
            'cancelled_at' => now(),
        ], $actor);
    }

    public function syncPrimaryAndSecondaryLinks(Activity $activity): void
    {
        $typeVal = $activity->related_type instanceof BackedEnum ? $activity->related_type->value : (string) $activity->related_type;
        $targetCol = match ($typeVal) {
            'lead' => 'lead_id',
            'customer' => 'customer_id',
            'opportunity' => 'opportunity_id',
            'contact' => 'contact_id',
            'organization' => 'organization_id',
            default => null,
        };

        if ($targetCol !== null) {
            ActivityLink::query()->updateOrCreate(
                [
                    'activity_id' => $activity->id,
                    $targetCol => $activity->related_id,
                ],
                [
                    'link_type' => 'primary',
                    'lead_id' => $targetCol === 'lead_id' ? $activity->related_id : null,
                    'customer_id' => $targetCol === 'customer_id' ? $activity->related_id : null,
                    'opportunity_id' => $targetCol === 'opportunity_id' ? $activity->related_id : null,
                    'contact_id' => $targetCol === 'contact_id' ? $activity->related_id : null,
                    'organization_id' => $targetCol === 'organization_id' ? $activity->related_id : null,
                    'ticket_id' => null,
                ]
            );
        }

        // Secondary links for opportunity relationships
        if ($targetCol === 'opportunity_id') {
            $opp = Opportunity::query()->find($activity->related_id);
            if ($opp) {
                if ($opp->customer_id) {
                    ActivityLink::query()->updateOrCreate(
                        ['activity_id' => $activity->id, 'customer_id' => $opp->customer_id],
                        ['link_type' => 'opportunity_customer']
                    );
                }
                if ($opp->organization_id) {
                    ActivityLink::query()->updateOrCreate(
                        ['activity_id' => $activity->id, 'organization_id' => $opp->organization_id],
                        ['link_type' => 'opportunity_organization']
                    );
                }
                if ($opp->primary_contact_id) {
                    ActivityLink::query()->updateOrCreate(
                        ['activity_id' => $activity->id, 'contact_id' => $opp->primary_contact_id],
                        ['link_type' => 'opportunity_contact']
                    );
                }
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $externalAttendees
     */
    public function syncExternalAttendees(Activity $activity, array $externalAttendees): void
    {
        if (! empty($externalAttendees)) {
            foreach ($externalAttendees as $attendeeData) {
                $contactId = $attendeeData['contact_id'] ?? null;
                $leadId = $attendeeData['lead_id'] ?? null;
                $name = $attendeeData['attendee_name'] ?? null;
                $email = $attendeeData['attendee_email'] ?? null;
                $phone = $attendeeData['attendee_phone'] ?? null;

                if ($contactId && (! $name || ! $email || ! $phone)) {
                    $contact = Contact::query()->find($contactId);
                    if ($contact) {
                        $name = $name ?: trim($contact->first_name.' '.$contact->last_name);
                        $email = $email ?: $contact->email;
                        $phone = $phone ?: $contact->phone;
                    }
                } elseif ($leadId && (! $name || ! $email || ! $phone)) {
                    $lead = Lead::query()->find($leadId);
                    if ($lead) {
                        $name = $name ?: trim($lead->first_name.' '.$lead->last_name);
                        $email = $email ?: $lead->email;
                        $phone = $phone ?: $lead->phone;
                    }
                }

                ActivityExternalAttendee::query()->create([
                    'activity_id' => $activity->id,
                    'contact_id' => $contactId,
                    'lead_id' => $leadId,
                    'attendee_name' => $name,
                    'attendee_email' => $email,
                    'attendee_phone' => $phone,
                    'attendance_status' => $attendeeData['attendance_status'] ?? 'invited',
                ]);

                if ($contactId) {
                    ActivityLink::query()->updateOrCreate(
                        ['activity_id' => $activity->id, 'contact_id' => $contactId],
                        ['link_type' => 'attendee']
                    );
                }
                if ($leadId) {
                    ActivityLink::query()->updateOrCreate(
                        ['activity_id' => $activity->id, 'lead_id' => $leadId],
                        ['link_type' => 'attendee']
                    );
                }
            }
        } else {
            $typeVal = $activity->type instanceof BackedEnum ? $activity->type->value : (string) $activity->type;
            if ($typeVal === 'meeting') {
                $relatedTypeVal = $activity->related_type instanceof BackedEnum ? $activity->related_type->value : (string) $activity->related_type;
                if ($relatedTypeVal === 'lead') {
                    $lead = Lead::query()->find($activity->related_id);
                    if ($lead) {
                        ActivityExternalAttendee::query()->create([
                            'activity_id' => $activity->id,
                            'lead_id' => $lead->id,
                            'attendee_name' => trim($lead->first_name.' '.$lead->last_name),
                            'attendee_email' => $lead->email,
                            'attendee_phone' => $lead->phone,
                            'attendance_status' => 'invited',
                        ]);
                    }
                } elseif ($relatedTypeVal === 'contact') {
                    $contact = Contact::query()->find($activity->related_id);
                    if ($contact) {
                        ActivityExternalAttendee::query()->create([
                            'activity_id' => $activity->id,
                            'contact_id' => $contact->id,
                            'attendee_name' => trim($contact->first_name.' '.$contact->last_name),
                            'attendee_email' => $contact->email,
                            'attendee_phone' => $contact->phone,
                            'attendance_status' => 'invited',
                        ]);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $participantIds
     */
    public function findSchedulingConflict(array $data, ?int $excludeActivityId = null, array $participantIds = []): ?Activity
    {
        if (empty($data['starts_at'])) {
            return null;
        }

        $start = Carbon::parse($data['starts_at']);
        $end = ! empty($data['ends_at'])
            ? Carbon::parse($data['ends_at'])
            : (! empty($data['duration_minutes']) ? $start->copy()->addMinutes((int) $data['duration_minutes']) : $start->copy()->addMinutes(30));

        $userIds = array_values(array_filter(array_unique([
            ! empty($data['assigned_to_id']) ? (int) $data['assigned_to_id'] : null,
            ! empty($data['owner_id']) ? (int) $data['owner_id'] : null,
            ...array_map('intval', $participantIds),
        ])));

        $relatedType = isset($data['related_type']) ? ($data['related_type'] instanceof BackedEnum ? $data['related_type']->value : (string) $data['related_type']) : null;
        $relatedId = (int) ($data['related_id'] ?? 0);

        return Activity::query()
            ->when($excludeActivityId, fn ($q) => $q->where('id', '!=', $excludeActivityId))
            ->where('status', '!=', ActivityStatus::Cancelled->value)
            ->whereNotNull('starts_at')
            ->where(function ($q) use ($start, $end) {
                $q->where(function ($sub) use ($start, $end) {
                    $sub->whereNotNull('ends_at')
                        ->where('starts_at', '<', $end)
                        ->where('ends_at', '>', $start);
                })->orWhere(function ($sub) use ($start, $end) {
                    $sub->whereNull('ends_at')
                        ->where('starts_at', '<', $end)
                        ->where('starts_at', '>=', $start->copy()->subMinutes(60));
                });
            })
            ->where(function ($q) use ($userIds, $relatedType, $relatedId) {
                $matched = false;
                if (! empty($userIds)) {
                    $q->where(function ($userQuery) use ($userIds) {
                        $userQuery->whereIn('owner_id', $userIds)
                            ->orWhereIn('assigned_to_id', $userIds)
                            ->orWhereHas('participants', fn ($pq) => $pq->whereIn('users.id', $userIds));
                    });
                    $matched = true;
                }
                if ($relatedType && $relatedId > 0) {
                    if ($matched) {
                        $q->orWhere(fn ($rel) => $rel->where('related_type', $relatedType)->where('related_id', $relatedId));
                    } else {
                        $q->where('related_type', $relatedType)->where('related_id', $relatedId);
                    }
                }
            })
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{crm_context_type: string|null, lead_id: int|null, organization_id: int|null, customer_id: int|null}
     */
    private function resolveCrmContext(array $data): array
    {
        $relatedType = isset($data['related_type']) ? ($data['related_type'] instanceof BackedEnum ? $data['related_type']->value : (string) $data['related_type']) : null;
        $relatedId = (int) ($data['related_id'] ?? 0);

        $crmContextType = null;
        $leadId = null;
        $organizationId = null;
        $customerId = null;

        if ($relatedType === 'lead') {
            $crmContextType = 'lead';
            $leadId = $relatedId;
        } elseif ($relatedType === 'organization') {
            $crmContextType = 'organization';
            $organizationId = $relatedId;
        } elseif ($relatedType === 'customer') {
            $crmContextType = 'customer';
            $customerId = $relatedId;
        } elseif ($relatedType === 'opportunity') {
            $opp = Opportunity::query()->find($relatedId);
            if ($opp) {
                if ($opp->customer_id) {
                    $crmContextType = 'customer';
                    $customerId = $opp->customer_id;
                } elseif ($opp->organization_id) {
                    $crmContextType = 'organization';
                    $organizationId = $opp->organization_id;
                } elseif ($opp->lead_id) {
                    $crmContextType = 'lead';
                    $leadId = $opp->lead_id;
                }
            }
        } elseif ($relatedType === 'contact') {
            $contact = Contact::query()->with('customer')->find($relatedId);
            if ($contact) {
                if ($contact->customer) {
                    $crmContextType = 'customer';
                    $customerId = $contact->customer->id;
                } elseif ($contact->organization_id) {
                    $crmContextType = 'organization';
                    $organizationId = $contact->organization_id;
                }
            }
        }

        return [
            'crm_context_type' => $crmContextType,
            'lead_id' => $leadId,
            'organization_id' => $organizationId,
            'customer_id' => $customerId,
        ];
    }

    private function assertRelatedExists(CrmEntityType|string $type, int $id): void
    {
        $entity = $type instanceof CrmEntityType ? $type : CrmEntityType::from($type);
        $class = match ($entity) {
            CrmEntityType::Lead => Lead::class,
            CrmEntityType::Contact => Contact::class,
            CrmEntityType::Organization => Organization::class,
            CrmEntityType::Customer => Customer::class,
            CrmEntityType::Opportunity => Opportunity::class,
        };

        if (! $class::query()->whereKey($id)->exists()) {
            throw ValidationException::withMessages([
                'related_id' => 'The selected record does not exist or is not accessible.',
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $externalAttendees
     */
    private function notifyExternalAttendees(Activity $activity, array $externalAttendees, User $actor, bool $isUpdate = false): void
    {
        if (! $activity->host_meeting_id || empty($externalAttendees)) {
            return;
        }

        $meeting = $activity->hostMeeting;

        if ($meeting === null) {
            return;
        }

        foreach ($externalAttendees as $attendee) {
            $email = $attendee['attendee_email'] ?? $attendee['email'] ?? null;
            if (filled($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                try {
                    Notification::route('mail', (string) $email)->notify(
                        new MeetingAssigned($meeting, $actor, $isUpdate)
                    );
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
    }
}
