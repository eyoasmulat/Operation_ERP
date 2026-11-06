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
use App\Services\Meetings\MeetingService;
use BackedEnum;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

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

        try {
            return DB::transaction(function () use ($data, $actor, $participantIds) {
                $externalAttendees = $data['external_attendees'] ?? [];
                unset($data['external_attendees']);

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

                // If create_host_meeting is requested
                if ($createHostMeeting && ($unitId || $projectId)) {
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
                        'organizer_user_id' => $data['owner_id'] ?? $actor->id,
                    ], $actor);

                    $data['host_meeting_id'] = $hostMeeting->id;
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

            $statusVal = isset($data['status']) ? ($data['status'] instanceof BackedEnum ? $data['status']->value : (string) $data['status']) : null;
            if ($statusVal === 'completed') {
                if (empty($data['completed_at']) && $activity->completed_at === null) {
                    $data['completed_at'] = now();
                }
                if (empty($data['performed_by_user_id']) && $activity->performed_by_user_id === null) {
                    $data['performed_by_user_id'] = $actor->id;
                }
            }

            if (array_key_exists('external_attendees', $data)) {
                $externalAttendees = $data['external_attendees'];
                unset($data['external_attendees']);
                $activity->externalAttendees()->delete();
                $this->syncExternalAttendees($activity, $externalAttendees ?? []);
            }

            $activity->update($data);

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
}
